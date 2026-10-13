# ADR-006: Machine-learned suggestion models behind the ADR-004 driver contract

## Status

Accepted. Partially supersedes ADR-004: the "future `MLAiDriver`" it promised is now implemented. The rule engine remains — it is the fallback driver and its scores stay visible next to every ML suggestion.

## Date

2026-10-13

## Context

The thesis panel asked for two demonstrable learning objectives the rule engine could not meet: a model trained on labelled historical data, and an **accuracy basis** — a measured, visible claim of how right the suggestions are. A Python microservice was ruled out by the hosting shape (single Laravel app on Vercel/FrankenPHP, no second runtime, no `php artisan` on the server).

## Decision

1. **Library: rubix/ml 2.6.1, pure PHP.** No Tensor extension, so it runs on `dunglas/frankenphp:1-php8.4-alpine` (PHP 8.4) and on local PHP 8.2. No external service, no API keys, fully deterministic and testable offline.
2. **Committed-artifact serving.** Training runs locally (`php artisan pdms:ml-train`); the serialized models (`ml/models/<model>-v<N>.rbx`), their `*.metrics.json` and `manifest.json` are committed and deployed with the code. `App\Services\Ml\MlPredictor` loads the active version once per process — the server predicts without ever training.
3. **Algorithm by cross-validated macro F1.** Each training tries `RandomForest` and `LogisticRegression` — the latter is binary- and continuous-only, so it runs as `Pipeline(MinMaxNormalizer → OneVsRest(LogisticRegression))`. The 5-fold CV macro-F1 winner on the train portion is retrained and evaluated once on the stratified (seed 42) 80/20 holdout; the holdout numbers are the published accuracy.
4. **One feature contract.** The same 15 numeric + 2 categorical columns feed both models. Categoricals are ordinal-encoded before the dataset is built and the mapping is stored in `metrics.json`, so training and serving encode identically (unseen categories score as −1 rather than failing).
5. **A driver switch, not a rewrite.** `config('ai.driver')` (`PDMS_AI_DRIVER`) picks `ml`, `rules`, or auto (ml when an artifact exists, else rules with a logged, UI-visible notice). `ReadinessService` and `AiEngineService` keep their rule logic and gain an `ml` block; any prediction failure falls back to the rule result with a warning.
6. **Suggestions, never decisions.** Predictions carry `model_version` + held-out `accuracy`, and every surfaced suggestion is logged to `ml_predictions`; an Admin decision that differs simply records `followed = false` and the follow rate becomes part of the accuracy basis on the AI Models page.

## Alternatives considered

### Python ML microservice
- **Pros:** Richer ecosystem.
- **Cons:** A second runtime, network hop, and deployment the panel explicitly told us to avoid.
- **Rejected.**

### `SoftmaxClassifier` instead of `OneVsRest(LogisticRegression)`
- **Pros:** Natively multiclass, one network.
- **Cons:** The spec asks for logistic regression as the forest's fallback; OneVsRest gives the multiclass form of exactly that learner.
- **Rejected.**

### Train on the server
- **Pros:** Always-fresh models.
- **Cons:** No `php artisan` on Vercel, unbounded per-request cost, and no committed accuracy basis to review.
- **Rejected.**

### Per-prediction feature contributions (SHAP-style)
- **Pros:** Explains each individual score.
- **Cons:** Rubix has no per-sample contribution API; the trees' global `featureImportances()` is what ships as `top_features`.
- **Rejected for now.**

## Consequences

- `backend/ml/` must be committed for `ml` mode; without artifacts the app still works — on rules, with a notice.
- Retraining bumps `<model>-v<N>` and keeps history in `manifest.json`; rollback is a manifest edit.
- `ml_predictions` grows one row per surfaced suggestion — small, append-only, and the basis for the follow-rate metric.
- The LogReg fallback exposes no importances (`feature_importances: []` with a note) — a known, documented ceiling of the OneVsRest wrapper.
- ADR-004's rule engine is unchanged and still covers every path when `PDMS_AI_DRIVER=rules` or a model is missing.
