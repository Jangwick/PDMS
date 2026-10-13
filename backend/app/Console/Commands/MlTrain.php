<?php

namespace App\Console\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Rubix\ML\Classifiers\LogisticRegression;
use Rubix\ML\Classifiers\OneVsRest;
use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\CrossValidation\KFold;
use Rubix\ML\CrossValidation\Metrics\Accuracy;
use Rubix\ML\CrossValidation\Metrics\FBeta;
use Rubix\ML\CrossValidation\Reports\AggregateReport;
use Rubix\ML\CrossValidation\Reports\ConfusionMatrix;
use Rubix\ML\CrossValidation\Reports\MulticlassBreakdown;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Learner;
use Rubix\ML\PersistentModel;
use Rubix\ML\Persisters\Filesystem;
use Rubix\ML\Pipeline;
use Rubix\ML\RanksFeatures;
use Rubix\ML\Transformers\MinMaxNormalizer;

/**
 * Phase 6: train one of the two committed models on a labelled CSV.
 *
 *   php artisan pdms:ml-train m1            readiness_level classifier
 *   php artisan pdms:ml-train m2            next_performance_band classifier
 *   php artisan pdms:ml-train m1 --dataset=storage\exports\my.csv
 *
 * Pipeline: parse + ordinal-encode categoricals (LogisticRegression is a
 * continuous-only learner — encoding up front keeps ONE dataset for both
 * candidates and the metrics file records the mapping so serving applies it
 * identically) → class balance report → shuffle (seed 42) → stratified 80/20
 * split → 5-fold CV macro F1 on the train portion chooses RandomForest vs
 * LogisticRegression → winner retrains on all of train → evaluated on the
 * untouched 20% → <model>-v<N>.rbx + .metrics.json + manifest update.
 *
 * Local workflow only — the hosted server predicts from the committed
 * artifacts, it never trains.
 */
class MlTrain extends Command
{
    protected $signature = 'pdms:ml-train
        {model : which model to train — m1 (readiness) or m2 (performance band)}
        {--dataset= : labelled CSV path (default <ml_path>/datasets/synthetic-v1.csv)}';

    protected $description = 'Train an m1/m2 model from a labelled CSV and write versioned artifacts + metrics to ml/models';

    private const SEED = 42;
    private const FOLDS = 5;
    private const TRAIN_RATIO = 0.8;

    /** Column order of the feature vector — MlPredictor must match it. */
    private const NUMERIC_FEATURES = [
        'competency_avg',
        'position_fit',
        'skills_avg',
        'goal_completion_pct',
        'kpi_attainment_pct',
        'trainings_attended',
        'exams_passed',
        'exams_taken',
        'courses_completed',
        'recognitions_received',
        'attendance_rate',
        'late_count',
        'unexcused_absences',
        'leave_days',
        'tenure_months',
    ];

    private const CATEGORICAL_FEATURES = ['department', 'position_level'];

    private const LABELS = [
        'm1' => 'readiness_level',
        'm2' => 'next_performance_band',
    ];

    public function handle(): int
    {
        $model = (string) $this->argument('model');
        if (! isset(self::LABELS[$model])) {
            $this->error("Model must be 'm1' or 'm2', '{$model}' given.");

            return self::FAILURE;
        }

        $csvPath = $this->resolveDatasetPath();
        if (! is_file($csvPath)) {
            $this->error("Dataset not found: {$csvPath}");

            return self::FAILURE;
        }

        $parsed = $this->loadRows($csvPath, self::LABELS[$model]);
        if ($parsed === null) {
            return self::FAILURE;
        }
        [$samples, $labels, $encodings, $skipped, $balance] = $parsed;
        if (count($labels) < self::FOLDS * 2) {
            $this->error('Too few labelled rows ('.count($labels).') for a train/test split and '.self::FOLDS.'-fold CV.');

            return self::FAILURE;
        }

        $dataset = new Labeled($samples, $labels);

        $this->info("Dataset {$csvPath}: {$dataset->numSamples()} labelled rows, {$skipped} skipped, "
            .$dataset->numFeatures().' features.');
        foreach ($balance as $class => $count) {
            $this->line("  {$class}: {$count} (".round(100 * $count / count($labels), 1).'%)');
        }

        // Fixed seed → reproducible shuffle, split, folds and bootstrap draws
        // (PHP 7.1+ routes rand/shuffle/array_rand/mt_rand through one Mersenne
        // twister, so srand covers every RNG Rubix calls).
        srand(self::SEED);
        [$train, $test] = $dataset->randomize()->stratifiedSplit(self::TRAIN_RATIO);
        $this->info('Split: '.$train->numSamples().' train / '.$test->numSamples().' test (stratified 80/20, seed '.self::SEED.').');

        // Algorithm selection by 5-fold CV macro F1 on the TRAIN portion only.
        // LogisticRegression is binary + continuous-only, so it runs wrapped in
        // OneVsRest behind a MinMaxNormalizer; RandomForest eats the raw rows.
        $candidates = [
            'random_forest' => fn () => new RandomForest(),
            'logistic_regression' => fn () => new Pipeline(
                [new MinMaxNormalizer()],
                new OneVsRest(new LogisticRegression(batchSize: 64, epochs: 300, minChange: 1e-3))
            ),
        ];

        $kfold = new KFold(self::FOLDS);
        $scores = [];
        foreach ($candidates as $name => $factory) {
            $scores[$name] = $kfold->test($factory(), $train, new FBeta(1.0));
            $this->line("CV macro F1 — {$name}: ".round($scores[$name], 4));
        }
        // Deterministic tie-break: RandomForest wins ties (it also ranks features).
        arsort($scores);
        $algorithm = array_key_first($scores);
        $this->info("Winner: {$algorithm}.");

        $winner = $candidates[$algorithm]();
        $winner->train($train);
        $predictions = $winner->predict($test);
        $testLabels = $test->labels();

        $accuracy = (new Accuracy())->score($predictions, $testLabels);
        $report = (new AggregateReport([
            'breakdown' => new MulticlassBreakdown(),
            'confusion' => new ConfusionMatrix(),
        ]))->generate($predictions, $testLabels);
        $breakdown = $report['breakdown']->toArray();
        $confusionRaw = $report['confusion']->toArray();

        $orderedLabels = $dataset->possibleOutcomes();
        sort($orderedLabels);
        $confusion = $this->confusionMatrix($confusionRaw, $orderedLabels);
        $perClass = $this->perClass($breakdown['classes'] ?? [], $orderedLabels);
        $importances = $this->featureImportances($winner);

        $this->info('Held-out — accuracy: '.round($accuracy, 4)
            .', macro F1: '.round($breakdown['overall']['f1 score'], 4)
            .', macro P: '.round($breakdown['overall']['precision'], 4)
            .', macro R: '.round($breakdown['overall']['recall'], 4));

        $version = $this->nextVersion($model);
        $modelsDir = self::modelsDir();
        if (! is_dir($modelsDir) && ! mkdir($modelsDir, 0755, true)) {
            $this->error("Cannot create {$modelsDir}");

            return self::FAILURE;
        }

        (new PersistentModel($winner, new Filesystem($modelsDir.DIRECTORY_SEPARATOR.$version.'.rbx')))->save();

        $metrics = [
            'model' => $model,
            'version' => $version,
            'dataset' => basename($csvPath),
            'rows' => count($labels),
            'split' => '80/20 stratified',
            'cv' => self::FOLDS.'-fold',
            'seed' => self::SEED,
            'algorithm' => $algorithm,
            'cv_scores' => array_map(fn ($s) => round($s, 4), $scores),
            'accuracy' => round($accuracy, 4),
            'macro' => [
                'precision' => round($breakdown['overall']['precision'], 4),
                'recall' => round($breakdown['overall']['recall'], 4),
                'f1' => round($breakdown['overall']['f1 score'], 4),
            ],
            'per_class' => $perClass,
            'confusion' => $confusion,
            'labels' => $orderedLabels,
            'feature_importances' => $importances,
            'feature_importances_note' => $importances ? null
                : 'Logistic regression has no split-based importances; coefficient magnitudes are not comparable across scaled features.',
            'class_balance' => $balance,
            'categorical_encodings' => $encodings,
            'categorical_note' => 'department and position_level are ordinal-encoded to ints before training and at serve time; unseen categories score as -1.',
            'features' => array_merge(self::NUMERIC_FEATURES, self::CATEGORICAL_FEATURES),
            'trained_at' => now()->toIso8601String(),
            'rubix_version' => InstalledVersions::getVersion('rubix/ml'),
            'library' => 'rubix/ml',
        ];

        file_put_contents(
            $modelsDir.DIRECTORY_SEPARATOR.$version.'.metrics.json',
            json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );

        $this->updateManifest($model, $version);

        $this->info("Wrote {$version}.rbx + {$version}.metrics.json; manifest now points at {$version}.");

        return self::SUCCESS;
    }

    private function resolveDatasetPath(): string
    {
        $option = $this->option('dataset');
        if (is_string($option) && $option !== '') {
            return str_starts_with($option, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $option)
                ? $option
                : base_path($option);
        }

        return rtrim((string) config('ai.ml_path', base_path('ml')), DIRECTORY_SEPARATOR.'/')
            .DIRECTORY_SEPARATOR.'datasets'.DIRECTORY_SEPARATOR.'synthetic-v1.csv';
    }

    /**
     * Read the CSV into samples/labels. Rows whose target label is empty are
     * skipped, as are rows missing any feature (counted in $skipped).
     * Categorical columns are ordinal-encoded: distinct values sorted
     * alphabetically → 0..n-1, recorded so serving encodes identically.
     *
     * @return array{0:list<list<float|int>>,1:list<string>,2:array<string,array<string,int>>,3:int,4:array<string,int>}|null
     */
    private function loadRows(string $csvPath, string $labelColumn): ?array
    {
        $handle = fopen($csvPath, 'rb');
        if ($handle === false) {
            $this->error("Cannot open {$csvPath}");

            return null;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            $this->error('Dataset has no header row.');

            return null;
        }
        $columns = array_map('trim', $header);
        $index = array_flip($columns);

        $needed = array_merge(self::NUMERIC_FEATURES, self::CATEGORICAL_FEATURES, [$labelColumn]);
        $missing = array_diff($needed, $columns);
        if ($missing) {
            fclose($handle);
            $this->error('Dataset is missing columns: '.implode(', ', $missing));

            return null;
        }

        $samples = [];
        $labels = [];
        $balance = [];
        $skipped = 0;
        $categories = array_fill_keys(self::CATEGORICAL_FEATURES, []);

        while (($row = fgetcsv($handle)) !== false) {
            $label = trim((string) ($row[$index[$labelColumn]] ?? ''));
            if ($label === '') {
                ++$skipped; // row labelled for the other model only
                continue;
            }

            $sample = [];
            $bad = false;
            foreach (self::NUMERIC_FEATURES as $col) {
                $raw = trim((string) ($row[$index[$col]] ?? ''));
                if (! is_numeric($raw)) {
                    $bad = true;
                    break;
                }
                $sample[] = (float) $raw;
            }
            if ($bad) {
                ++$skipped;
                continue;
            }

            foreach (self::CATEGORICAL_FEATURES as $col) {
                $value = trim((string) ($row[$index[$col]] ?? ''));
                if ($value === '') {
                    $bad = true;
                    break;
                }
                $categories[$col][$value] = true;
                $sample[] = $value; // encoded below once every value is known
            }
            if ($bad) {
                ++$skipped;
                continue;
            }

            $samples[] = $sample;
            $labels[] = $label;
            $balance[$label] = ($balance[$label] ?? 0) + 1;
        }
        fclose($handle);

        // Ordinal encoding: deterministic order → sorted alphabetically.
        $encodings = [];
        foreach ($categories as $col => $values) {
            $values = array_keys($values);
            sort($values, SORT_STRING);
            $encodings[$col] = array_flip($values);
        }

        foreach ($samples as &$sample) {
            foreach (self::CATEGORICAL_FEATURES as $pos => $col) {
                $sample[15 + $pos] = $encodings[$col][$sample[15 + $pos]];
            }
        }
        unset($sample);
        ksort($balance);

        return [$samples, $labels, $encodings, $skipped, $balance];
    }

    /** Confusion matrix as a plain int[][] with rows = actual, cols = predicted. */
    private function confusionMatrix(array $matrix, array $orderedLabels): array
    {
        $out = [];
        foreach ($orderedLabels as $actual) {
            $row = [];
            foreach ($orderedLabels as $predicted) {
                // Rubix reports [predicted][actual] — transpose to the sklearn layout.
                $row[] = (int) ($matrix[$predicted][$actual] ?? 0);
            }
            $out[] = $row;
        }

        return $out;
    }

    /** [{class,precision,recall,f1,support}] in the canonical label order. */
    private function perClass(array $classes, array $orderedLabels): array
    {
        $out = [];
        foreach ($orderedLabels as $label) {
            $row = $classes[$label] ?? [];
            $out[] = [
                'class' => $label,
                'precision' => round((float) ($row['precision'] ?? 0), 4),
                'recall' => round((float) ($row['recall'] ?? 0), 4),
                'f1' => round((float) ($row['f1 score'] ?? 0), 4),
                'support' => (int) ($row['cardinality'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * [{feature,importance}] sorted desc — RandomForest only; OneVsRest does
     * not implement RanksFeatures so the logistic fallback records [].
     */
    private function featureImportances(Learner $winner): array
    {
        if (! $winner instanceof RanksFeatures) {
            return [];
        }

        $names = array_merge(self::NUMERIC_FEATURES, self::CATEGORICAL_FEATURES);
        $out = [];
        foreach ($winner->featureImportances() as $column => $importance) {
            $out[] = ['feature' => $names[$column] ?? "feature_{$column}", 'importance' => round((float) $importance, 4)];
        }
        usort($out, fn ($a, $b) => $b['importance'] <=> $a['importance']);

        return $out;
    }

    private function nextVersion(string $model): string
    {
        $manifest = $this->readManifest();
        $n = 0;
        foreach ($manifest[$model]['versions'] ?? [] as $existing) {
            if (preg_match('/-v(\d+)$/', (string) $existing, $m)) {
                $n = max($n, (int) $m[1]);
            }
        }

        return "{$model}-v".($n + 1);
    }

    private function updateManifest(string $model, string $version): void
    {
        $manifest = $this->readManifest();
        $manifest[$model]['active'] = $version;
        $manifest[$model]['versions'] = array_values(array_unique(
            array_merge($manifest[$model]['versions'] ?? [], [$version])
        ));

        file_put_contents(
            self::modelsDir().DIRECTORY_SEPARATOR.'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );
    }

    private function readManifest(): array
    {
        $file = self::modelsDir().DIRECTORY_SEPARATOR.'manifest.json';
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private static function modelsDir(): string
    {
        return rtrim((string) config('ai.ml_path', base_path('ml')), DIRECTORY_SEPARATOR.'/')
            .DIRECTORY_SEPARATOR.'models';
    }
}
