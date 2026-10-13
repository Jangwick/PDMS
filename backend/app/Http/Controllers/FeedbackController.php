<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Feedback;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Feedback::class;

    public function index(Request $request)
    {
        $query = Feedback::with(['review', 'fromUser', 'toUser']);
        $query = $this->applyArchivedFilter($query, $request);
        // Feedback hides while its review or either user is archived.
        $query->whereHas('review')->whereHas('fromUser')->whereHas('toUser');

        // Feedback is between two people: anyone else needs to be an Admin to read it.
        if (! $this->isAdmin($request)) {
            $userId = $request->user()->id;
            $query->where(fn ($own) => $own->where('to_user_id', $userId)->orWhere('from_user_id', $userId));
        }

        if ($request->has('performance_review_id')) {
            $query->where('performance_review_id', $request->input('performance_review_id'));
        }

        if ($request->has('to_user_id')) {
            $query->where('to_user_id', $request->input('to_user_id'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'performance_review_id' => 'required|exists:performance_reviews,id',
            'from_user_id' => 'required|exists:users,id',
            'to_user_id' => 'required|exists:users,id',
            'feedback_type' => 'required|string|in:positive,constructive,general',
            'content' => 'required|string',
            'is_anonymous' => 'nullable|boolean',
        ]);

        $feedback = Feedback::create($validated);

        return response()->json($feedback->load(['review', 'fromUser', 'toUser']), 201);
    }

    public function show(Request $request, Feedback $feedback)
    {
        abort_unless(
            $this->isAdmin($request) || in_array($request->user()->id, [$feedback->to_user_id, $feedback->from_user_id], true),
            403,
            'You can only access your own records.'
        );

        return response()->json($feedback->load(['review', 'fromUser', 'toUser']));
    }

    public function update(Request $request, Feedback $feedback)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'from_user_id' => 'sometimes|exists:users,id',
            'to_user_id' => 'sometimes|exists:users,id',
            'feedback_type' => 'sometimes|string|in:positive,constructive,general',
            'content' => 'sometimes|string',
            'is_anonymous' => 'nullable|boolean',
        ]);

        $feedback->update($validated);

        return response()->json($feedback->load(['review', 'fromUser', 'toUser']));
    }
}
