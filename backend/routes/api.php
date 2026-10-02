<?php

use App\Http\Controllers\AiEngineController;
use App\Http\Controllers\AuditLogController;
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
    $dbConnected = false;
    $dbError = null;
    try {
        DB::select('SELECT 1');
        $dbConnected = true;
    } catch (\Throwable $e) {
        $dbError = $e->getMessage();
    }

    return response()->json([
        'status' => $dbConnected ? 'ok' : 'degraded',
        'commit' => env('VERCEL_GIT_COMMIT_SHA'),
        'database' => $dbConnected ? 'connected' : 'error',
        'database_error' => $dbConnected ? null : $dbError,
    ]);
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/login/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/login/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'audit.log'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::get('/user', function (Request $request) {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ]);
    })->middleware('cache.api:300');

    // Employees
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('cache.api:60');
    Route::get('/employees/export', [EmployeeController::class, 'export']);
    Route::patch('/employees/bulk-status', [EmployeeController::class, 'bulkStatus']);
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
    Route::get('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'certificate']);
    Route::post('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'grantCertificate']);
    Route::delete('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'revokeCertificate']);
    Route::get('/competency-profiles', [CompetencyProfileController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('competency-profiles', CompetencyProfileController::class)->except(['index']);

    // Goals
    Route::post('/goals/{goal}/updates', [GoalController::class, 'addUpdate']);
    Route::put('/goals/{goal}/tasks/{task}', [GoalController::class, 'updateTask']);
    Route::get('/goals', [GoalController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('goals', GoalController::class)->except(['index']);

    // KPIs
    Route::post('/kpis/{kpi}/measurements', [KpiController::class, 'addMeasurement']);
    Route::post('/kpis/{kpi}/recalculate', [KpiController::class, 'recalculate']);
    Route::post('/kpis/{kpi}/employees/{employee}/insight', [KpiController::class, 'insight'])->middleware('throttle:10,1');
    Route::post('/kpis/suggestions', [KpiController::class, 'suggest'])->middleware('throttle:10,1');
    Route::post('/kpis/ask', [KpiController::class, 'ask'])->middleware('throttle:10,1');
    Route::get('/kpis', [KpiController::class, 'index'])->middleware('cache.api:60');
    Route::apiResource('kpis', KpiController::class)->except(['index']);

    // Performance cycles & reviews
    Route::get('/performance-cycles', [PerformanceCycleController::class, 'index'])->middleware('cache.api:120');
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
    Route::post('/courses/{course}/modules/{module}/materials', [CourseController::class, 'addMaterial']);
    Route::delete('/courses/{course}/modules/{module}/materials/{material}', [CourseController::class, 'destroyMaterial']);
    Route::get('/learning/materials/{material}/download', [CourseController::class, 'downloadMaterial']);
    Route::get('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'getLessons']);
    Route::post('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'addLesson']);
    Route::put('/courses/{course}/modules/{module}/lessons/{lesson}', [CourseController::class, 'updateLesson']);
    Route::delete('/courses/{course}/modules/{module}/lessons/{lesson}', [CourseController::class, 'destroyLesson']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::apiResource('courses', CourseController::class)->except(['index']);

    // Learning
    Route::get('/learning/enrollments', [LearningController::class, 'enrollments'])->middleware('cache.api:60');
    Route::get('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'certificate']);
    Route::post('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'grantCertificate']);
    Route::delete('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'revokeCertificate']);
    Route::get('/learning/courses/{course}/enrollments', [LearningController::class, 'courseRoster']);
    Route::get('/learning/courses/{course}/attendance', [LearningController::class, 'courseAttendance']);
    Route::post('/learning/courses/{course}/attendance', [LearningController::class, 'recordCourseAttendance']);
    Route::delete('/learning/enrollments/{enrollment}', [LearningController::class, 'destroyEnrollment']);
    Route::get('/learning/courses', [LearningController::class, 'courses'])->middleware('cache.api:120');
    Route::post('/learning/enroll', [LearningController::class, 'enroll']);
    Route::post('/learning/complete-lesson', [LearningController::class, 'completeLesson']);
    Route::get('/learning/progress', [LearningController::class, 'progress'])->middleware('cache.api:60');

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
    Route::get('/training-certificates', [TrainingSessionController::class, 'myCertificates']);
    Route::get('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'certificate']);
    Route::post('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'grantCertificate']);
    Route::delete('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'revokeCertificate']);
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
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/mark-all-as-read', [NotificationController::class, 'markAllAsRead']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    // Combined endpoints (reduce concurrent API calls for pages with multiple queries)
    Route::get('/combined/recognition-data', [CombinedController::class, 'recognitionData']);
    Route::get('/combined/competency-data', [CombinedController::class, 'competencyData']);
    Route::get('/combined/learning-data', [CombinedController::class, 'learningData']);
    Route::get('/combined/performance-data', [CombinedController::class, 'performanceData']);

    // Audit logs
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});
