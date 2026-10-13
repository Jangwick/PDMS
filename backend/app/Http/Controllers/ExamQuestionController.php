<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Services\ExamGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 4 exam builder. Questions have no archive columns — destroy is a
 * hard delete.
 */
class ExamQuestionController extends Controller
{
    public function store(Request $request, Exam $exam)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only build exams on your own trainings and courses.');

        $validated = $this->validatedQuestion($request);

        $validated['exam_id'] = $exam->id;
        $validated['sort_order'] = (int) $exam->questions()->max('sort_order') + 1;

        $question = ExamQuestion::create($this->normalize($validated));

        return response()->json($question, 201);
    }

    public function update(Request $request, ExamQuestion $examQuestion)
    {
        abort_unless($examQuestion->exam?->isManagedBy($request->user()), 403, 'You can only build exams on your own trainings and courses.');

        $validated = $this->validatedQuestion($request, $examQuestion);

        $examQuestion->update($this->normalize($validated, $examQuestion));

        return response()->json($examQuestion);
    }

    public function destroy(Request $request, ExamQuestion $examQuestion)
    {
        abort_unless($examQuestion->exam?->isManagedBy($request->user()), 403, 'You can only build exams on your own trainings and courses.');

        $examQuestion->delete();

        return response()->json(['message' => 'Question deleted.']);
    }

    // Body: {order: [ids]} — the new sort_order sequence for the exam's questions.
    public function reorder(Request $request, Exam $exam)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only build exams on your own trainings and courses.');

        $validated = $request->validate([
            'order' => 'required|array|min:1',
            'order.*' => 'integer|distinct',
        ]);

        $questionIds = $exam->questions()->pluck('id');
        $order = collect($validated['order']);
        abort_unless(
            $order->diff($questionIds)->isEmpty() && $questionIds->diff($order)->isEmpty(),
            422,
            'Order must list every question of this exam.'
        );

        foreach ($order->values() as $position => $questionId) {
            $exam->questions()->whereKey($questionId)->update(['sort_order' => $position + 1]);
        }

        return response()->json($exam->questions()->get());
    }

    // Draft extra questions with AI and append them to this exam — the same
    // review flow as hand-written ones; nothing here is hidden from the editor.
    public function generate(Request $request, Exam $exam, ExamGeneratorService $generator)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only build exams on your own trainings.');
        $request->validate(['questions' => 'sometimes|integer|min:1|max:15']);

        $count = $generator->questionsFor($exam, (int) $request->input('questions', 5));

        return response()->json(['created' => $count], 201);
    }

    /**
     * Type-aware rules. On update the effective type/options/correct (request
     * value or stored one) are re-checked so a new option list can never
     * strand a `correct` key that is no longer an option.
     */
    private function validatedQuestion(Request $request, ?ExamQuestion $existing = null): array
    {
        $type = $request->input('type', $existing?->type);

        $rules = [
            'type' => [$existing ? 'sometimes' : 'required', Rule::in(ExamQuestion::TYPES)],
            'prompt' => ($existing ? 'sometimes|' : 'required|').'string',
            'options' => 'nullable|array',
            'options.*.key' => 'required_with:options|string|max:50',
            'options.*.text' => 'required_with:options|string',
            'correct' => 'nullable',
            // Optional: the column default is 1.
            'points' => 'sometimes|integer|min:1|max:100',
            'explanation' => 'nullable|string',
        ];

        $options = $request->input('options', $existing?->options ?? []);
        $keys = collect($options)->pluck('key')->filter(fn ($k) => $k !== null && $k !== '')->values();

        switch ($type) {
            case 'multiple_choice':
                $rules['options'] = ($existing ? 'sometimes|' : 'required|').'array|min:2';
                $rules['correct'] = ($existing ? 'sometimes|' : 'required|').'array|size:1';
                $rules['correct.*'] = ['string', Rule::in($keys)];
                break;

            case 'multiple_select':
                $rules['options'] = ($existing ? 'sometimes|' : 'required|').'array|min:2';
                $rules['correct'] = ($existing ? 'sometimes|' : 'required|').'array|min:1';
                $rules['correct.*'] = ['string', Rule::in($keys)];
                break;

            case 'true_false':
                $rules['correct'] = [$existing ? 'sometimes' : 'required', Rule::in(['true', 'false'])];
                break;

            case 'short_answer':
                $rules['correct'] = ($existing ? 'sometimes|' : 'required|').'array|min:1';
                $rules['correct.*'] = 'string|min:1';
                break;
        }

        $validated = $request->validate($rules);

        // Choice types: every effective `correct` key must still be an option
        // (covers updating the options without resending `correct`).
        if (in_array($type, ['multiple_choice', 'multiple_select'], true)) {
            $correct = $request->input('correct', $existing?->correct ?? []);
            abort_unless(
                collect($correct)->diff($keys)->isEmpty(),
                422,
                'Correct answers must be keys from the options.'
            );
        }

        return $validated;
    }

    /**
     * Shape `options`/`correct` for storage: choice types keep [{key,text}]
     * options and a list of keys; true_false gets its two options synthesized;
     * short_answer stores a list of accepted strings and no options.
     */
    private function normalize(array $validated, ?ExamQuestion $existing = null): array
    {
        $type = $validated['type'] ?? $existing?->type;

        switch ($type) {
            case 'multiple_choice':
            case 'multiple_select':
                // correct is always a list of option keys, size 1 for multiple_choice.
                break;

            case 'true_false':
                if (array_key_exists('correct', $validated)) {
                    $validated['correct'] = [$validated['correct']];
                }
                if (! array_key_exists('options', $validated) || $validated['options'] === null) {
                    $validated['options'] = [
                        ['key' => 'true', 'text' => 'True'],
                        ['key' => 'false', 'text' => 'False'],
                    ];
                }
                break;

            case 'short_answer':
                $validated['options'] = null;
                break;
        }

        return $validated;
    }
}
