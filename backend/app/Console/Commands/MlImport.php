<?php

namespace App\Console\Commands;

use App\Services\Ml\FeatureBuilder;
use Illuminate\Console\Command;

/**
 * Phase 6: import an external labelled CSV that already follows the dataset
 * contract (e.g. real historical data the company provides). The header must
 * match FeatureBuilder::HEADER exactly and both label columns must stay
 * inside their class sets (empty = unlabelled, allowed). The file is copied
 * into ml/datasets/ under its basename — never rewritten here.
 *
 * Output directory: PDMS_ML_DATASETS_DIR, default base_path('ml/datasets').
 */
class MlImport extends Command
{
    protected $signature = 'pdms:ml-import {file : Path to a labelled CSV following the dataset contract}';

    protected $description = 'Validate an external dataset CSV and copy it into ml/datasets/';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file) || ! is_readable($file)) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        $handle = fopen($file, 'r');
        $header = fgetcsv($handle);
        if ($header !== FeatureBuilder::HEADER) {
            fclose($handle);
            $this->error('Bad header — expected exactly:');
            $this->line(implode(',', FeatureBuilder::HEADER));
            $this->line('got: '.implode(',', $header ?: []));

            return self::FAILURE;
        }

        $readinessCol = array_search('readiness_level', $header);
        $bandCol = array_search('next_performance_band', $header);
        $rows = 0;
        $errors = [];
        $balance = ['readiness_level' => [], 'next_performance_band' => []];

        while (($row = fgetcsv($handle)) !== false) {
            $rows++;
            if (count($row) !== count(FeatureBuilder::HEADER)) {
                $errors[] = "row {$rows}: expected ".count(FeatureBuilder::HEADER).' columns, got '.count($row);

                continue;
            }
            foreach ([$readinessCol => FeatureBuilder::READINESS_LEVELS, $bandCol => FeatureBuilder::PERFORMANCE_BANDS] as $col => $allowed) {
                $value = trim((string) $row[$col]);
                if ($value !== '' && ! in_array($value, $allowed, true)) {
                    $errors[] = "row {$rows}: {$header[$col]} '{$value}' not in ".implode('|', $allowed);
                }
            }
            $balance['readiness_level'][$row[$readinessCol] ?: '(empty)'] = ($balance['readiness_level'][$row[$readinessCol] ?: '(empty)'] ?? 0) + 1;
            $balance['next_performance_band'][$row[$bandCol] ?: '(empty)'] = ($balance['next_performance_band'][$row[$bandCol] ?: '(empty)'] ?? 0) + 1;
        }
        fclose($handle);

        if ($rows === 0) {
            $this->error('No data rows.');

            return self::FAILURE;
        }

        if ($errors) {
            $this->error(count($errors).' invalid row(s):');
            array_map(fn ($e) => $this->line('  '.$e), array_slice($errors, 0, 10));
            count($errors) > 10 && $this->line('  ...');

            return self::FAILURE;
        }

        $dir = env('PDMS_ML_DATASETS_DIR') ?: base_path('ml/datasets');
        is_dir($dir) || mkdir($dir, 0755, true);
        $target = $dir.DIRECTORY_SEPARATOR.basename($file);
        copy($file, $target);

        $this->info("Imported {$rows} rows to {$target}");
        foreach ($balance as $label => $counts) {
            arsort($counts);
            $this->line('  '.$label.': '.collect($counts)->map(fn ($n, $c) => "{$c}={$n}")->implode(', '));
        }

        return self::SUCCESS;
    }
}
