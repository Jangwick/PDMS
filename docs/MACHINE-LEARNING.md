# Machine learning workflow

Phase 6 adds two pure-PHP models (rubix/ml 2.6.1 — no Tensor extension needed, so it runs on the `dunglas/frankenphp:1-php8.4-alpine` image and local PHP 8.2):

- **m1 — Readiness classifier.** Predicts a successor candidate's `readiness_level` (`not_ready`, `high_potential`, `ready`) on the Succession Planning page. The rule-engine score stays visible as `basis.rule_level`; the prediction becomes the suggested `level` and is shown with its probabilities, top features, model version and held-out accuracy.
- **m2 — Performance-band predictor.** Predicts `next_performance_band` (`needs_attention`, `on_track`, `strong`) inside `GET /api/ai/analyze/{employee}`. A `needs_attention` prediction sets `attention_risk` and moves training/course recommendations to the front.

## Local workflow

Training is **local only** — the hosted server never trains; it predicts from the committed artifacts. Everything lives under `backend/ml/`:

```
backend/ml/
  datasets/   labelled CSVs (+ DATA-DICTIONARY.md written by pdms:ml-dataset)
  models/     <model>-v<N>.rbx, <model>-v<N>.metrics.json, manifest.json
```

1. **Get a labelled dataset.** One of:
   - `php artisan pdms:ml-dataset` — builds `ml/datasets/employee-features.csv` from live records (one row per employee per completed performance cycle);
   - `php artisan pdms:ml-synthesize --rows=3000 --seed=42` — a clearly labelled synthetic set (`ml/datasets/synthetic-v1.csv`) generated from the rules documented in `DATA-DICTIONARY.md`;
   - `php artisan pdms:ml-import <file>` — import an external labelled CSV with the same columns when the company provides real history.
2. **Train both models:**
   ```powershell
   cd backend
   php artisan pdms:ml-train m1
   php artisan pdms:ml-train m2
   ```
   `--dataset=<path>` overrides the default `ml/datasets/synthetic-v1.csv`.
3. **Commit `backend/ml/`** — the `.rbx` files, `*.metrics.json` and `manifest.json` are the artifacts the deployed app serves.
4. **Deploy.** No server-side training step exists; `php artisan` is unavailable on Vercel anyway.

## What the trainer does

`pdms:ml-train` parses the CSV (rows whose label for the chosen model is empty are skipped), ordinal-encodes the two categorical features (`department`, `position_level` → ints, mapping recorded in `metrics.json` and applied identically at predict time), reports class balance, shuffles with seed 42, takes a **stratified 80/20 split**, and picks the algorithm by **5-fold CV macro F1 on the train portion only**:

- `RandomForest` (default 100 trees) on the raw rows;
- `LogisticRegression` — binary- and continuous-only, so it runs wrapped as `Pipeline(MinMaxNormalizer → OneVsRest(LogisticRegression))`.

The winner retrains on all of train, is evaluated once on the untouched 20 %, and the command writes `<model>-v<N>.rbx` + `<model>-v<N>.metrics.json` (accuracy, macro P/R/F1, per-class report, confusion matrix, feature importances when the forest wins, class balance, encodings, dataset name, rows, split, CV, seed, `trained_at`, `rubix_version`) and updates `manifest.json` (`active` version per model; older versions stay in `versions[]`).

## Serving

`App\Services\Ml\MlPredictor` reads `config('ai.ml_path')` → `models/manifest.json` → `PersistentModel::load(Filesystem)` once per process. `predict('m1'|'m2', $features)` validates the 15 numeric + 2 categorical keys (`InvalidArgumentException` on a missing/non-numeric feature), applies the recorded ordinal encoding (unseen categories score as −1) and returns `label`, `probabilities` (desc), the model's `top_features`, `model_version` and the committed `accuracy`.

## Driver and the fallback contract

| `PDMS_AI_DRIVER` | Behaviour |
|---|---|
| `ml` | Always the models; call sites still no-op when that model's artifact is missing. |
| `rules` | Always the rule engine. |
| unset (default) | `ml` when at least one artifact is committed, else `rules` — announced once per process in the log and shown as a `notice` on the AI Models page. |

`PDMS_ML_PATH` overrides `base_path('ml')` (tests point it at fixtures; production leaves the default).

An ML failure can never break a page: every prediction call is wrapped — a bad model or feature vector logs a warning and the endpoint continues on the rule result. Predictions are **suggestions, not decisions**: the readiness level and recommendations an Admin stores remain the record of truth.

## Prediction log

Every surfaced suggestion is written to `ml_predictions` (`employee_id`, `model`, `model_version`, `predicted_label`, `probabilities`, `top_features`, `followed`). When an Admin sets a successor's readiness level, the latest m1 row's `followed` flag records whether the stored level matched the suggestion — `GET /api/ai-models/predictions` reports the follow rate.

## Accuracy basis

**Admin → AI Models** (`GET /api/ai-models`, `GET /api/ai-models/predictions`) shows per model: active version, trained-at, dataset (name, rows), split/CV/seed, algorithm, held-out accuracy, macro precision/recall/F1, per-class scores, the confusion matrix, feature importances and the prediction log — the committed-metrics view the panel asked for.
