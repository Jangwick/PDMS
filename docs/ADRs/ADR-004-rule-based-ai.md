# ADR-004: Rule-Based, Deterministic AI Service

## Status

Accepted

## Date

2026-08-18

## Context

PDMS needs AI-driven recommendations: performance analysis, strengths/gaps, training suggestions, and successor matching. The prototype had to be explainable, deterministic, and easy to extend.

## Decision

Implement AI as a **rule-based, deterministic PHP service** in `App\Services\AiEngineService`.

- Scores are calculated from visible, auditable rules rather than opaque model weights.
- The service returns a structured result: score, trend, strengths, gaps, recommendations, and confidence.
- The controller contract is designed so a future Python/ML microservice can be swapped in without changing the API shape.

## Alternatives considered

### External LLM (OpenAI/Claude)
- **Pros:** Natural language explanations, powerful reasoning.
- **Cons:** Non-deterministic, expensive, requires network and API keys, harder to test.
- **Rejected:** A prototype needs deterministic, free, offline behavior.

### Python ML microservice from the start
- **Pros:** Better for real predictive modeling.
- **Cons:** Adds deployment complexity, inter-service communication, and a second runtime.
- **Rejected:** Start with PHP rules, migrate to Python later if the product needs it.

### Random/placeholder scores
- **Pros:** Fast to implement.
- **Cons:** Unreliable for demos and testing.
- **Rejected:** Rule-based scoring provides believable, testable output.

## Consequences

- AI outputs are explainable and consistent.
- The service can be unit-tested with fixed inputs and expected outputs.
- Future ML work can implement a `MLAiDriver` behind the same interface.
- The rule set must be maintained as the domain model grows.
