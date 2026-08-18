<?php

use App\Http\Controllers\AiEngineController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CareerPlanController;
use App\Http\Controllers\CombinedController;
use App\Http\Controllers\CompetencyCategoryController;
use App\Http\Controllers\CompetencyController;
use App\Http\Controllers\CompetencyProfileController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\JobPositionController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PerformanceCycleController;
use App\Http\Controllers\PerformanceReviewController;
use App\Http\Controllers\RecognitionController;
use App\Http\Controllers\RecognitionCategoryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SuccessionPositionController;
use App\Http\Controllers\SuccessorController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingSessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

// Temporary debug endpoint - remove after fixing
Route::get('/debug', function () {
    try {
        $info = [
            'php' => PHP_VERSION,
            'app_key_set' => config('app.key') ? true : false,
            'app_key_prefix' => substr(config('app.key'), 0, 8),
            'db_connection' => config('database.default'),
            'db_host' => config('database.connections.pgsql.host'),
            'storage_writable' => is_writable(storage_path()) ? true : false,
            'storage_path' => storage_path(),
            'view_compiled' => config('view.compiled'),
            'view_compiled_writable' => is_writable(config('view.compiled')) ? true : false,
        ];
        try {
            \DB::connection()->getPdo();
            $info['db_connected'] = true;
            $info['db_driver'] = \DB::connection()->getDriverName();
        } catch (\Exception $e) {
            $info['db_connected'] = false;
            $info['db_error'] = $e->getMessage();
        }
        return response()->json($info, 200, [], JSON_PRETTY_PRINT);
    } catch (\Exception $e) {
        return response()->json([
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ], 500, [], JSON_PRETTY_PRINT);
    }
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Employees
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('employees', EmployeeController::class)->except(['index']);

    // Departments
    Route::get('/departments', [DepartmentController::class, 'index'])->middleware('cache.api:120');
    Route::apiResource('departments', DepartmentController::class)->except(['index']);

    // Job positions
    Route::get('/job-positions', [JobPositionController::class, 'index'])->middleware('cache.api:120');
    Route::apiResource('job-positions', JobPositionController::class)->except(['index']);

    // Competency categories
    Route::get('/competency-categories', [CompetencyCategoryController::class, 'index'])->middleware('cache.api:120');
    Route::apiResource('competency-categories', CompetencyCategoryController::class)->except(['index']);

    // Competencies
    Route::get('/competencies', [CompetencyController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('competencies', CompetencyController::class)->except(['index']);

    // Competency profiles
    Route::get('/competency-profiles/employee/{employee}', [CompetencyProfileController::class, 'forEmployee']);
    Route::get('/competency-profiles', [CompetencyProfileController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('competency-profiles', CompetencyProfileController::class)->except(['index']);

    // Goals
    Route::post('/goals/{goal}/updates', [GoalController::class, 'addUpdate']);
    Route::get('/goals', [GoalController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('goals', GoalController::class)->except(['index']);

    // KPIs
    Route::post('/kpis/{kpi}/measurements', [KpiController::class, 'addMeasurement']);
    Route::get('/kpis', [KpiController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('kpis', KpiController::class)->except(['index']);

    // Performance cycles & reviews
    Route::get('/performance-cycles', [PerformanceCycleController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('performance-cycles', PerformanceCycleController::class)->except(['index']);
    Route::post('/performance-reviews/{performanceReview}/assessors', [PerformanceReviewController::class, 'addAssessor']);
    Route::post('/performance-reviews/{performanceReview}/feedbacks', [PerformanceReviewController::class, 'submitFeedback']);
    Route::get('/performance-reviews', [PerformanceReviewController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('performance-reviews', PerformanceReviewController::class)->except(['index']);

    // Feedback
    Route::apiResource('feedbacks', FeedbackController::class);

    // Courses & modules
    Route::get('/courses/{course}/modules', [CourseController::class, 'getModules']);
    Route::post('/courses/{course}/modules', [CourseController::class, 'addModule']);
    Route::put('/courses/{course}/modules/{module}', [CourseController::class, 'updateModule']);
    Route::delete('/courses/{course}/modules/{module}', [CourseController::class, 'destroyModule']);
    Route::get('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'getLessons']);
    Route::post('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'addLesson']);
    Route::put('/courses/{course}/modules/{module}/lessons/{lesson}', [CourseController::class, 'updateLesson']);
    Route::delete('/courses/{course}/modules/{module}/lessons/{lesson}', [CourseController::class, 'destroyLesson']);
    Route::get('/courses', [CourseController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('courses', CourseController::class)->except(['index']);

    // Learning
    Route::get('/learning/enrollments', [LearningController::class, 'enrollments'])->middleware('cache.api:60');
    Route::delete('/learning/enrollments/{enrollment}', [LearningController::class, 'destroyEnrollment']);
    Route::get('/learning/courses', [LearningController::class, 'courses'])->middleware('cache.api:60');
    Route::post('/learning/enroll', [LearningController::class, 'enroll']);
    Route::post('/learning/complete-lesson', [LearningController::class, 'completeLesson']);
    Route::get('/learning/progress', [LearningController::class, 'progress']);

    // Trainings & sessions
    Route::get('/trainings/{training}/sessions', [TrainingController::class, 'getSessions']);
    Route::post('/trainings/{training}/sessions', [TrainingController::class, 'addSession']);
    Route::put('/trainings/{training}/sessions/{session}', [TrainingController::class, 'updateSession']);
    Route::delete('/trainings/{training}/sessions/{session}', [TrainingController::class, 'destroySession']);
    Route::get('/trainings', [TrainingController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('trainings', TrainingController::class)->except(['index']);

    // Training sessions
    Route::get('/training-sessions/{trainingSession}/attendees', [TrainingSessionController::class, 'getAttendees']);
    Route::post('/training-sessions/{trainingSession}/attendance', [TrainingSessionController::class, 'markAttendance']);
    Route::post('/training-sessions/{trainingSession}/evaluations', [TrainingSessionController::class, 'submitEvaluation']);
    Route::apiResource('training-sessions', TrainingSessionController::class);

    // Recognitions
    Route::post('/recognitions/{recognition}/approve', [RecognitionController::class, 'approve']);
    Route::post('/recognitions/{recognition}/reject', [RecognitionController::class, 'reject']);
    Route::get('/recognitions', [RecognitionController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('recognitions', RecognitionController::class)->except(['index']);

    // Recognition categories
    Route::get('/recognition-categories', [RecognitionCategoryController::class, 'index'])->middleware('cache.api:120');
    Route::apiResource('recognition-categories', RecognitionCategoryController::class)->except(['index']);

    // Badges
    Route::get('/badges', [BadgeController::class, 'index'])->middleware('cache.api:120');
    Route::apiResource('badges', BadgeController::class)->except(['index']);

    // Succession planning
    Route::get('/succession-positions/{successionPosition}/match', [SuccessionPositionController::class, 'matchCandidates']);
    Route::get('/succession-positions', [SuccessionPositionController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('succession-positions', SuccessionPositionController::class)->except(['index']);

    // Successor pool
    Route::apiResource('successors', SuccessorController::class);
    Route::post('/successors/candidate', [SuccessorController::class, 'addCandidate']);
    Route::delete('/successors/candidate/{successor}', [SuccessorController::class, 'removeCandidate']);
    Route::put('/successors/{successor}/readiness', [SuccessorController::class, 'updateReadiness']);

    // Career development plans
    Route::apiResource('career-plans', CareerPlanController::class);

    // AI engine
    Route::get('/ai/analyze/{employee}', [AiEngineController::class, 'analyze']);
    Route::get('/ai/successor/{employee}/{successionPosition}', [AiEngineController::class, 'successor']);

    // Reports
    Route::get('/reports/dashboard', [ReportController::class, 'dashboard'])->middleware('cache.api:60');
    Route::get('/reports/charts', [ReportController::class, 'charts'])->middleware('cache.api:60');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);

    // Combined endpoints (reduce concurrent API calls for pages with multiple queries)
    Route::get('/combined/recognition-data', [CombinedController::class, 'recognitionData'])->middleware('cache.api:60');
    Route::get('/combined/competency-data', [CombinedController::class, 'competencyData'])->middleware('cache.api:60');
    Route::get('/combined/learning-data', [CombinedController::class, 'learningData'])->middleware('cache.api:60');
    Route::get('/combined/performance-data', [CombinedController::class, 'performanceData'])->middleware('cache.api:60');
});
