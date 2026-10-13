# Model artifacts

This directory holds the committed, trained model artifacts the app serves:

- `m1-v<N>.rbx` / `m2-v<N>.rbx` — serialized Rubix/ML models (Random Forest or
  Logistic Regression wrapped in One-vs-Rest + MinMax normalization)
- `m1-v<N>.metrics.json` / `m2-v<N>.metrics.json` — held-out accuracy, macro
  precision/recall/F1, per-class report, confusion matrix, feature
  importances, class balance and the categorical encodings the predictor
  applies before scoring
- `manifest.json` — the active version per model:
  `{"m1":{"active":"m1-v1","versions":["m1-v1"]},"m2":{...}}`

Artifacts are produced locally with `php artisan pdms:ml-train m1|m2`
(see `docs/MACHINE-LEARNING.md`) and committed so the hosted app can predict
without training. Training is never run on the hosted server.
