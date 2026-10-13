<?php

namespace App\Services\Ml;

use InvalidArgumentException;
use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\PersistentModel;
use Rubix\ML\Persisters\Filesystem;

/**
 * Phase 6: serves the committed Rubix/ML artifacts.
 *
 * Reads <config('ai.ml_path')>/models/manifest.json, loads the active
 * <model>-v<N>.rbx once per process (static cache — Artisan commands,
 * FrankenPHP workers and tests each get their own process cache), applies
 * the same ordinal encoding the trainer recorded in <version>.metrics.json,
 * and returns label + probabilities + the model's top features.
 *
 * Every prediction carries the model version and its held-out accuracy so the
 * UI can always show the accuracy basis the panel asked for.
 */
class MlPredictor
{
    /**
     * Ordered feature vector the models were trained on. The first 15 are
     * numeric; the last two are categorical and are ordinal-encoded with the
     * mapping stored in metrics.json before scoring.
     */
    private const FEATURES = [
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
        'department',
        'position_level',
    ];

    private const CATEGORICAL = ['department', 'position_level'];

    private const TOP_FEATURES = 5;

    /** @var string|null The ml root the caches below belong to. */
    private static ?string $path = null;

    /** @var array<string,array{active:string,versions:list<string>}> */
    private static array $manifest = [];

    /** @var array<string,PersistentModel> model key => loaded estimator */
    private static array $models = [];

    /** @var array<string,array> model key => decoded metrics.json */
    private static array $metrics = [];

    /** The ordered feature-name list (for the UI/docs). */
    public static function features(): array
    {
        return self::FEATURES;
    }

    /** Directory that holds <model>-v<N>.rbx, *.metrics.json and manifest.json. */
    public static function modelsPath(): string
    {
        return rtrim((string) config('ai.ml_path', base_path('ml')), DIRECTORY_SEPARATOR.'/')
            .DIRECTORY_SEPARATOR.'models';
    }

    /**
     * Reset the process cache (tests, or after training in the same process).
     */
    public static function flushCache(): void
    {
        self::$path = null;
        self::$manifest = [];
        self::$models = [];
        self::$metrics = [];
    }

    /** Decoded manifest.json, or [] when absent/unreadable. */
    public static function manifest(): array
    {
        self::prepare();

        return self::$manifest;
    }

    /**
     * A model is servable when the manifest points at an active version whose
     * .rbx and .metrics.json are both committed.
     */
    public static function isAvailable(string $model): bool
    {
        self::prepare();

        $version = self::$manifest[$model]['active'] ?? null;
        if (! is_string($version) || $version === '') {
            return false;
        }

        return is_file(self::modelsPath().DIRECTORY_SEPARATOR.$version.'.rbx')
            && is_file(self::modelsPath().DIRECTORY_SEPARATOR.$version.'.metrics.json');
    }

    /** Active version id ('m1-v2') or null. */
    public static function modelVersion(string $model): ?string
    {
        self::prepare();

        return self::isAvailable($model) ? self::$manifest[$model]['active'] : null;
    }

    /** Decoded <active>.metrics.json for the model, or null when unavailable. */
    public static function metrics(string $model): ?array
    {
        self::prepare();

        return self::isAvailable($model) ? self::$metrics[$model] ??= self::readMetrics($model) : null;
    }

    /**
     * Score a feature vector against the active model.
     *
     * @param  array  $features  the 15 numeric + 2 categorical keys produced
     *                           by FeatureBuilder (extra keys are ignored)
     * @return array{label:string,probabilities:array<string,float>,top_features:list<array{feature:string,importance:float}>,model_version:string,accuracy:float|null}
     *
     * @throws InvalidArgumentException on a malformed vector or no servable model
     */
    public static function predict(string $model, array $features): array
    {
        self::prepare();

        if (! self::isAvailable($model)) {
            throw new InvalidArgumentException("Model '{$model}' has no committed active artifact.");
        }

        $metrics = self::metrics($model) ?? [];
        $estimator = self::$models[$model] ??= self::loadModel($model);

        $sample = self::sample($features, $metrics['categorical_encodings'] ?? []);

        $joint = $estimator->proba(new Unlabeled([$sample]))[0] ?? [];
        arsort($joint);

        return [
            'label' => (string) array_key_first($joint),
            'probabilities' => $joint,
            'top_features' => array_slice($metrics['feature_importances'] ?? [], 0, self::TOP_FEATURES),
            'model_version' => self::$manifest[$model]['active'],
            'accuracy' => $metrics['accuracy'] ?? null,
        ];
    }

    /**
     * Build the ordered sample row: numeric features coerced to float,
     * categoricals ordinal-encoded with the training-time mapping. An unseen
     * category encodes as -1 (below every known code) so new departments or
     * position levels still score instead of breaking serving.
     */
    private static function sample(array $features, array $encodings): array
    {
        $sample = [];

        foreach (self::FEATURES as $name) {
            if (in_array($name, self::CATEGORICAL, true)) {
                if (! isset($features[$name]) || ! is_string($features[$name])) {
                    throw new InvalidArgumentException("Feature '{$name}' must be a string.");
                }
                $map = $encodings[$name] ?? [];
                $sample[] = array_key_exists($features[$name], $map) ? (int) $map[$features[$name]] : -1;

                continue;
            }

            if (! array_key_exists($name, $features) || ! is_numeric($features[$name])) {
                throw new InvalidArgumentException("Feature '{$name}' is missing or not numeric.");
            }

            $value = (float) $features[$name];
            if (is_nan($value)) {
                throw new InvalidArgumentException("Feature '{$name}' is NaN.");
            }

            $sample[] = $value;
        }

        return $sample;
    }

    /**
     * Prime the caches once per process per ml_path. When config('ai.ml_path')
     * changes mid-process (tests point it at fixtures) everything is rebuilt.
     */
    private static function prepare(): void
    {
        $path = self::modelsPath();
        if (self::$path === $path) {
            return;
        }

        self::$path = $path;
        self::$models = [];
        self::$metrics = [];

        $manifestFile = $path.DIRECTORY_SEPARATOR.'manifest.json';
        $decoded = is_file($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;
        self::$manifest = is_array($decoded) ? $decoded : [];
    }

    private static function loadModel(string $model): PersistentModel
    {
        $file = self::modelsPath().DIRECTORY_SEPARATOR.self::$manifest[$model]['active'].'.rbx';

        return PersistentModel::load(new Filesystem($file));
    }

    private static function readMetrics(string $model): array
    {
        $file = self::modelsPath().DIRECTORY_SEPARATOR.self::$manifest[$model]['active'].'.metrics.json';
        $decoded = json_decode((string) file_get_contents($file), true);

        return is_array($decoded) ? $decoded : [];
    }
}
