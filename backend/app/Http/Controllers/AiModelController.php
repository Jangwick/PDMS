<?php

namespace App\Http\Controllers;

use App\Models\MlPrediction;
use App\Services\Ml\MlDriver;
use App\Services\Ml\MlPredictor;
use Illuminate\Http\Request;

/**
 * Phase 6: the Admin "AI Models" page — the accuracy basis the panel asked
 * for. Serves the committed <model>-v<N>.metrics.json plus the prediction log
 * (with the followed/ignored rate). Training is never run here; the page only
 * reads artifacts produced by `php artisan pdms:ml-train`.
 */
class AiModelController extends Controller
{
    private const MODELS = [
        'm1' => 'Readiness classifier',
        'm2' => 'Performance-band predictor',
    ];

    private const USAGE = [
        'm1' => 'Suggests a successor candidate\'s readiness level on the Succession Planning page (Recalculate). Shown with its confidence and held-out accuracy; the readiness level the Admin stores stays the decision, and whether it matched the suggestion is logged below.',
        'm2' => 'Predicts an employee\'s next-cycle performance band in the employee analysis (GET /ai/analyze/{employee}). A needs_attention prediction flags attention risk and moves training/course recommendations to the front of the list.',
    ];

    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $models = [];
        foreach (self::MODELS as $key => $name) {
            $metrics = MlPredictor::metrics($key);
            if ($metrics === null) {
                continue; // only committed artifacts appear
            }

            $models[] = [
                'key' => $key,
                'name' => $name,
                'version' => $metrics['version'] ?? MlPredictor::modelVersion($key),
                'trained_at' => $metrics['trained_at'] ?? null,
                'dataset' => [
                    'name' => $metrics['dataset'] ?? null,
                    'rows' => $metrics['rows'] ?? null,
                ],
                'split' => $metrics['split'] ?? null,
                'cv' => $metrics['cv'] ?? null,
                'seed' => $metrics['seed'] ?? null,
                'algorithm' => $metrics['algorithm'] ?? null,
                'accuracy' => $metrics['accuracy'] ?? null,
                'macro' => $metrics['macro'] ?? null,
                'per_class' => $metrics['per_class'] ?? [],
                'confusion' => $metrics['confusion'] ?? [],
                'labels' => $metrics['labels'] ?? [],
                'feature_importances' => $metrics['feature_importances'] ?? [],
                'usage' => self::USAGE[$key],
                'rubix_version' => $metrics['rubix_version'] ?? null,
            ];
        }

        $response = [
            'driver' => MlDriver::driver(),
            'models' => $models,
        ];
        if (($notice = MlDriver::notice()) !== null) {
            $response['notice'] = $notice;
        }

        return response()->json($response);
    }

    public function predictions(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = MlPrediction::with('employee.user')
            ->latest()
            ->paginate($perPage);

        $paginator->getCollection()->transform(fn (MlPrediction $row) => [
            'id' => $row->id,
            'employee_id' => $row->employee_id,
            'employee' => $row->employee === null ? null : [
                'id' => $row->employee->id,
                'name' => $row->employee->user?->name,
            ],
            'model' => $row->model,
            'model_version' => $row->model_version,
            'predicted_label' => $row->predicted_label,
            'probabilities' => $row->probabilities,
            'top_features' => $row->top_features,
            'followed' => $row->followed,
            'created_at' => $row->created_at,
        ]);

        $decided = MlPrediction::whereNotNull('followed')->count();

        return response()->json([
            ...$paginator->toArray(),
            'followed_rate' => $decided > 0
                ? round(MlPrediction::where('followed', true)->count() / $decided, 2)
                : null,
        ]);
    }
}
