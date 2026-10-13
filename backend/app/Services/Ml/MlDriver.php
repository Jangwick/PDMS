<?php

namespace App\Services\Ml;

use Illuminate\Support\Facades\Log;

/**
 * Phase 6: picks the suggestion engine — trained models ('ml') or the
 * deterministic rule engine ('rules'). It is the MLAiDriver promised by
 * ADR-004, resolved through config('ai.driver') / PDMS_AI_DRIVER:
 *
 *   'ml' / 'rules'  — explicit, always wins
 *   null            — 'ml' when at least one committed artifact is servable,
 *                     otherwise 'rules' and the fallback is announced once per
 *                     process (Log::info) plus exposed via notice() for the UI.
 */
class MlDriver
{
    /** Once-per-process flag for the fallback log line. */
    private static bool $fallbackLogged = false;

    public static function driver(): string
    {
        $configured = config('ai.driver');
        if (in_array($configured, ['ml', 'rules'], true)) {
            return $configured;
        }

        if (MlPredictor::isAvailable('m1') || MlPredictor::isAvailable('m2')) {
            return 'ml';
        }

        if (! self::$fallbackLogged) {
            self::$fallbackLogged = true;
            Log::info('PDMS_AI_DRIVER unset and no committed ML artifacts found — falling back to the rules engine.');
        }

        return 'rules';
    }

    /** True when the ml driver is active AND this model's artifact is servable. */
    public static function usesMl(string $model): bool
    {
        return self::driver() === 'ml' && MlPredictor::isAvailable($model);
    }

    /** Shown on the AI Models page when the app auto-fell back to rules. */
    public static function notice(): ?string
    {
        if (config('ai.driver') === 'rules' || self::driver() !== 'rules') {
            return null; // explicit choice or ml active — nothing to explain
        }

        return 'No trained ML models are committed under ml/models — suggestions '
            .'are coming from the deterministic rules engine. Train locally with '
            .'php artisan pdms:ml-train m1|m2, commit the artifacts and deploy to switch.';
    }
}
