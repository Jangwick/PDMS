<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamQuestion;

/**
 * All exam scoring in one place so the controllers stay thin.
 *
 * Answers live on `exam_attempts.answers` keyed by question id, plus two
 * meta keys that scoring ignores: `_order` (the shuffled display order,
 * set when the attempt starts) and `_marks` (human marks from the Grading
 * view — employees can never write it, autosave filters it out).
 *
 * multiple_select is ALL-OR-NOTHING: the full points only when the
 * submitted key set equals the correct key set exactly — a half-right
 * selection earns 0. That is the documented default (spec §6); revisit
 * here if partial credit is ever wanted.
 */
class ExamScorer
{
    /**
     * Automatic per-question results:
     * [question_id => {earned, max, correct: bool|null, pending: bool}]
     * `correct` is null and `pending` true only for short answers that need
     * a human. This is the pure auto pass — `_marks` overrides are applied
     * by markedResults().
     */
    public function score(ExamAttempt $attempt): array
    {
        $attempt->loadMissing('exam.questions');
        $answers = collect($attempt->answers ?? [])->except(['_order', '_marks']);

        $results = [];
        foreach ($attempt->exam->questions as $question) {
            $results[$question->id] = $this->scoreQuestion($question, $answers->get($question->id));
        }

        return $results;
    }

    /**
     * The results after applying the grader's `_marks` overrides on top of
     * the auto score — what feedback and the final totals use.
     */
    public function markedResults(ExamAttempt $attempt): array
    {
        $results = $this->score($attempt);
        $marks = $attempt->answers['_marks'] ?? [];

        foreach ($marks as $questionId => $points) {
            if (isset($results[$questionId])) {
                $earned = min(max((float) $points, 0), $results[$questionId]['max']);
                $results[$questionId]['earned'] = $earned;
                $results[$questionId]['pending'] = false;
                $results[$questionId]['correct'] = $earned >= $results[$questionId]['max'];
            }
        }

        return $results;
    }

    /**
     * Recompute and store score_points/max_points/percent/passed/status.
     * Anything pending (unmatched short answers, no mark) leaves the attempt
     * 'submitted' with null percent/passed; otherwise it is 'graded'. The
     * graded_by/graded_at stamps stay a human-only affair — auto-grading
     * never sets them.
     */
    public function finalize(ExamAttempt $attempt): ExamAttempt
    {
        $attempt->loadMissing('exam');
        $results = $this->markedResults($attempt);

        $score = collect($results)->sum('earned');
        $max = collect($results)->sum('max');
        $pending = collect($results)->contains('pending', true);

        $attempt->forceFill([
            'score_points' => $score,
            'max_points' => $max,
            'percent' => $pending || $max <= 0 ? null : round($score / $max * 100, 2),
            'passed' => $pending || $max <= 0 ? null : round($score / $max * 100, 2) >= $attempt->exam->passing_percent,
            'status' => $pending ? 'submitted' : 'graded',
        ])->save();

        return $attempt;
    }

    private function scoreQuestion(ExamQuestion $question, mixed $given): array
    {
        $result = ['earned' => 0, 'max' => $question->points, 'correct' => false, 'pending' => false];

        switch ($question->type) {
            case 'multiple_choice':
            case 'true_false':
                if (is_string($given) && $given === ($question->correct[0] ?? null)) {
                    $result['earned'] = $question->points;
                    $result['correct'] = true;
                }
                break;

            case 'multiple_select':
                if (is_array($given) && $this->sameSet($given, $question->correct ?? [])) {
                    $result['earned'] = $question->points;
                    $result['correct'] = true;
                }
                break;

            case 'short_answer':
                $given = is_string($given) ? $this->normalize($given) : '';
                if ($given === '') {
                    // Empty answers score 0 and are NOT pending — nothing to grade.
                    break;
                }
                if (in_array($given, array_map($this->normalize(...), $question->correct ?? []), true)) {
                    $result['earned'] = $question->points;
                    $result['correct'] = true;
                } else {
                    // Non-empty but unmatched: a human decides.
                    $result['correct'] = null;
                    $result['pending'] = true;
                }
                break;
        }

        return $result;
    }

    /** Same elements, order ignored. */
    private function sameSet(array $a, array $b): bool
    {
        sort($a);
        sort($b);

        return $a === $b;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
