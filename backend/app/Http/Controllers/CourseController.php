<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Course;
use App\Services\CourseModuleGeneratorService;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\ModuleMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class CourseController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Course::class;

    public function index(Request $request)
    {
        $listQuery = $this->applyArchivedFilter(Course::query(), $request);

        // A Trainer only ever sees the courses they are assigned to.
        if ($this->isTrainer($request)) {
            $listQuery->where('trainer_id', $request->user()->id);
        }

        if ($request->filled('category')) {
            $listQuery->where('category', $request->input('category'));
        }

        if ($request->filled('is_published')) {
            $isPublished = filter_var($request->input('is_published'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isPublished !== null) {
                $listQuery->where('is_published', $isPublished);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(category) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $courses = $listQuery->with(['modules.lessons', 'creator'])
            ->withCount('enrollments')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$courses->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'thumbnail' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|min:0',
            'is_published' => 'nullable|boolean',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date|required_with:start_date',
            // A session at the same time every day between the two dates.
            'session_start_time' => 'nullable|date_format:H:i',
            'session_end_time' => 'nullable|date_format:H:i|after:session_start_time|required_with:session_start_time',
            'trainer_id' => 'nullable|exists:users,id',
            'competency_id' => 'nullable|exists:competencies,id',
        ]);

        $validated['created_by'] = Auth::id();
        $validated['is_published'] = $validated['is_published'] ?? false;

        $course = Course::create($validated);

        return response()->json($course->load('creator'), 201);
    }

    public function show(Request $request, Course $course)
    {
        abort_if($this->isTrainer($request) && (int) $course->trainer_id !== (int) $request->user()->id, 404);

        return response()->json($course->load(['modules.lessons', 'creator', 'enrollments' => $this->ownRows($request), 'enrollments.employee']));
    }

    public function update(Request $request, Course $course)
    {
        $this->requireAdminOrAssignedTrainer($request, $course->trainer_id);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'thumbnail' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|min:0',
            'is_published' => 'sometimes|boolean',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date|required_with:start_date',
            // A session at the same time every day between the two dates.
            'session_start_time' => 'nullable|date_format:H:i',
            'session_end_time' => 'nullable|date_format:H:i|after:session_start_time|required_with:session_start_time',
            'trainer_id' => 'nullable|exists:users,id',
            'competency_id' => 'nullable|exists:competencies,id',
        ]);

        // Assigning the trainer account is an Admin call; anyone else who
        // sends trainer_id simply has it ignored.
        if (! $this->isAdmin($request)) {
            unset($validated['trainer_id']);
        }

        $course->update($validated);

        return response()->json($course->load(['modules.lessons', 'creator']));
    }

    public function addModule(Request $request, $course)
    {
        // An archived course is a 422, not a 404: it cannot take new modules until restored.
        $course = $this->editableCourse($request, $course);
        abort_if($course->isArchived(), 422, 'This course is archived.');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
        ]);

        $validated['course_id'] = $course->id;
        // Nobody types the position: a new module goes to the end.
        $validated['order_index'] ??= (int) $course->modules()->max('order_index') + 1;

        $module = CourseModule::create($validated);

        return response()->json($module->load('lessons'), 201);
    }

    /**
     * Draft the module outline with AI: modules + lessons (each optionally
     * carrying a related video link). New modules append after existing ones.
     */
    public function generateModules(Request $request, $course, CourseModuleGeneratorService $generator)
    {
        $course = $this->editableCourse($request, $course);
        abort_if($course->isArchived(), 422, 'This course is archived.');
        $request->validate(['modules' => 'sometimes|integer|min:1|max:8']);

        $created = $generator->generate($course, (int) $request->input('modules', 3));

        return response()->json(['modules' => $created], 201);
    }

    public function getModules(Request $request, Course $course)
    {
        abort_if($this->isTrainer($request) && (int) $course->trainer_id !== (int) $request->user()->id, 404);

        return response()->json($course->modules()->with('lessons')->orderBy('order_index')->get());
    }

    public function updateModule(Request $request, Course $course, CourseModule $module)
    {
        $this->editableCourse($request, $course);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'order_index' => 'sometimes|integer|min:0',
        ]);

        $module->update($validated);

        return response()->json($module->load('lessons'));
    }

    public function archiveModule(Request $request, $course, $module)
    {
        $this->editableCourse($request, $course);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $module = CourseModule::findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);

        $reason = $request->string('reason')->trim()->value() ?: null;
        $module->archive($request->user(), $reason);

        return response()->json(['message' => class_basename($module).' archived.', 'data' => $module]);
    }

    public function restoreModule(Request $request, $course, $module)
    {
        $this->editableCourse($request, $course);

        $module = CourseModule::withArchived()->findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);

        $module->restore();

        return response()->json(['message' => class_basename($module).' restored.', 'data' => $module]);
    }

    /**
     * Add a learning material to a module: an uploaded file, or a link to a video.
     */
    public function addMaterial(Request $request, $course, $module)
    {
        // Archived parents answer 422: they cannot take new materials until restored.
        $course = $this->editableCourse($request, $course);
        abort_if($course->isArchived(), 422, 'This course is archived.');
        $module = CourseModule::withArchived()->findOrFail($module);
        abort_if($module->isArchived(), 422, 'This module is archived.');
        abort_unless($module->course_id === $course->id, 404);

        $validated = $request->validate([
            // Documents, sheets, slides and pictures. Nothing a browser would run (no HTML, no SVG).
            'file' => 'required_without:url|file|max:'.ModuleMaterial::MAX_KILOBYTES.'|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,csv,txt,png,jpg,jpeg,gif,zip',
            'url' => 'required_without:file|nullable|url:http,https|max:2000',
            'title' => 'nullable|string|max:255',
        ]);

        $file = $request->file('file');
        $material = $module->materials()->create($file ? [
            'type' => 'file',
            'title' => $validated['title'] ?? $file->getClientOriginalName(),
            'file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'content' => base64_encode($file->getContent()),
            'created_by' => $request->user()->id,
        ] : [
            'type' => 'link',
            'title' => $validated['title'] ?? parse_url($validated['url'], PHP_URL_HOST),
            'url' => $validated['url'],
            'created_by' => $request->user()->id,
        ]);

        return response()->json($material, 201);
    }

    public function archiveMaterial(Request $request, $course, $module, $material)
    {
        $this->editableCourse($request, $course);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $module = CourseModule::findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);
        $material = ModuleMaterial::findOrFail($material);
        abort_unless($material->course_module_id === $module->id, 404);

        $reason = $request->string('reason')->trim()->value() ?: null;
        $material->archive($request->user(), $reason);

        return response()->json(['message' => class_basename($material).' archived.', 'data' => $material]);
    }

    public function restoreMaterial(Request $request, $course, $module, $material)
    {
        $this->editableCourse($request, $course);

        $module = CourseModule::withArchived()->findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);
        $material = ModuleMaterial::withArchived()->findOrFail($material);
        abort_unless($material->course_module_id === $module->id, 404);

        $material->restore();

        return response()->json(['message' => class_basename($material).' restored.', 'data' => $material]);
    }

    /**
     * The uploaded file itself. Course content is open to every signed-in user, like lessons are.
     */
    public function downloadMaterial(ModuleMaterial $material)
    {
        $content = ModuleMaterial::whereKey($material->id)->value('content');
        abort_unless($material->type === 'file' && $content, 404);

        // Always a download, never shown in the page: an uploaded file must not run in the app's origin.
        return response(base64_decode($content), 200, [
            'Content-Type' => $material->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $material->file_name,
                preg_replace('/[^A-Za-z0-9._-]+/', '_', Str::ascii($material->file_name)) ?: 'material'
            ),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function getLessons(Request $request, Course $course, CourseModule $module)
    {
        abort_if($this->isTrainer($request) && (int) $course->trainer_id !== (int) $request->user()->id, 404);

        return response()->json($module->lessons()->orderBy('order_index')->get());
    }

    public function addLesson(Request $request, $course, $module)
    {
        // Archived parents answer 422: they cannot take new lessons until restored.
        $course = $this->editableCourse($request, $course);
        abort_if($course->isArchived(), 422, 'This course is archived.');
        $module = CourseModule::withArchived()->findOrFail($module);
        abort_if($module->isArchived(), 422, 'This module is archived.');
        abort_unless($module->course_id === $course->id, 404);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'duration_minutes' => 'nullable|integer|min:0',
        ]);

        $validated['course_module_id'] = $module->id;
        $validated['order_index'] = $validated['order_index'] ?? 0;
        $validated['duration_minutes'] = $validated['duration_minutes'] ?? 0;

        $lesson = Lesson::create($validated);

        return response()->json($lesson, 201);
    }

    public function updateLesson(Request $request, Course $course, CourseModule $module, Lesson $lesson)
    {
        $this->editableCourse($request, $course);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string|max:255',
            'order_index' => 'sometimes|integer|min:0',
            'duration_minutes' => 'sometimes|integer|min:0',
        ]);

        $lesson->update($validated);

        return response()->json($lesson);
    }

    public function archiveLesson(Request $request, $course, $module, $lesson)
    {
        $this->editableCourse($request, $course);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $module = CourseModule::findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);
        $lesson = Lesson::findOrFail($lesson);
        abort_unless($lesson->course_module_id === $module->id, 404);

        $reason = $request->string('reason')->trim()->value() ?: null;
        $lesson->archive($request->user(), $reason);

        return response()->json(['message' => class_basename($lesson).' archived.', 'data' => $lesson]);
    }

    public function restoreLesson(Request $request, $course, $module, $lesson)
    {
        $this->editableCourse($request, $course);

        $module = CourseModule::withArchived()->findOrFail($module);
        abort_unless($module->course_id === (int) $course, 404);
        $lesson = Lesson::withArchived()->findOrFail($lesson);
        abort_unless($lesson->course_module_id === $module->id, 404);

        $lesson->restore();

        return response()->json(['message' => class_basename($lesson).' restored.', 'data' => $lesson]);
    }

    /**
     * The course a module/lesson/material write targets: Admin may touch any,
     * a Trainer only the one assigned to them. Comes back so callers keep
     * their archived-parent checks.
     */
    private function editableCourse(Request $request, Course|int|string $course): Course
    {
        $course = $course instanceof Course ? $course : Course::withArchived()->findOrFail($course);
        $this->requireAdminOrAssignedTrainer($request, $course->trainer_id);

        return $course;
    }

    private function summary(Builder $query): array
    {
        return [
            'total' => (int) (clone $query)->count(),
            'published' => (int) (clone $query)->where('is_published', true)->count(),
            'drafts' => (int) (clone $query)->where('is_published', false)->count(),
            'modules' => (int) CourseModule::whereIn('course_id', (clone $query)->select('id'))->count(),
        ];
    }
}
