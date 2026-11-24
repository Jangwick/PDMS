<?php

use App\Http\Controllers\AiEngineController;
use App\Http\Controllers\AiModelController;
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
use App\Http\Controllers\EmployeeSkillController;
use App\Http\Controllers\ExamAttemptController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamQuestionController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\GatewayController;
use App\Http\Controllers\IntegrationHubController;
use App\Http\Controllers\IntegrationIngestController;
use App\Http\Controllers\JobPositionController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PerformanceCycleController;
use App\Http\Controllers\PerformanceReviewController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\PositionQualificationController;
use App\Http\Controllers\RecognitionController;
use App\Http\Controllers\RecognitionCategoryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SuccessionPositionController;
use App\Http\Controllers\SuccessorController;
use App\Http\Controllers\TrainerController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingSessionController;
use App\Http\Controllers\WorkforceRecordController;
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

Route::post('/login', [AuthController::class, 'login']);
Route::post('/login/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/login/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1');

// HR2 ingest (Phase 5): authenticates by integration client bearer token
// (sha256 vs integration_clients.token_hash), not a Sanctum user token — a
// client token would fail Sanctum's lookup, so this route must stay outside
// the auth:sanctum group. audit.log records the rejected calls; accepted
// batches are logged by the controller itself.
Route::post('/integrations/hr2/workforce-records', [IntegrationIngestController::class, 'store'])
    ->middleware(['throttle:120,1', 'audit.log']);

// The general cluster endpoints, same bearer-key scheme: one key shared by every
// subsystem (php artisan pdms:integration-key), `source` in the body names the sender.
Route::middleware(['throttle:120,1', 'audit.log'])->group(function () {
    Route::post('/integrations/receive', [IntegrationHubController::class, 'receive']);
    Route::get('/integrations/send', [IntegrationHubController::class, 'send']);
    // Nightly gateway sync from Vercel Cron (Bearer CRON_SECRET), see vercel.json.
    Route::get('/integrations/gateway/cron', [GatewayController::class, 'cron']);
});

Route::middleware(['auth:sanctum', 'audit.log'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-others', [AuthController::class, 'logoutOthers']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::get('/profile/security', [AuthController::class, 'profileSecurity']);
    Route::post('/profile/email/confirm', [AuthController::class, 'confirmEmailChange'])->middleware('throttle:10,1');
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
    Route::post('/employees/{id}/archive', [EmployeeController::class, 'archive']);
    Route::post('/employees/{id}/restore', [EmployeeController::class, 'restore']);
    Route::apiResource('employees', EmployeeController::class)->except(['index', 'destroy']);

    // Departments
    Route::get('/departments', [DepartmentController::class, 'index'])->middleware('cache.api:120');
    Route::post('/departments/{id}/archive', [DepartmentController::class, 'archive']);
    Route::post('/departments/{id}/restore', [DepartmentController::class, 'restore']);
    Route::apiResource('departments', DepartmentController::class)->except(['index', 'destroy']);

    // Job positions
    Route::get('/job-positions', [JobPositionController::class, 'index'])->middleware('cache.api:120');
    // Literal 'vacant' must register ahead of the apiResource {job_position} show binding below.
    Route::get('/job-positions/vacant', [JobPositionController::class, 'vacant']);
    Route::post('/job-positions/{jobPosition}/post-to-hr1', [GatewayController::class, 'postVacancy']);

    // Central gateway (HRMS/WFM sync). Admin-gated in the controller.
    Route::get('/integrations/gateway', [GatewayController::class, 'status']);
    Route::post('/integrations/gateway/sync', [GatewayController::class, 'sync']);
    // HR1 job openings and internal applicants via the gateway's public endpoints (no account needed).
    Route::get('/integrations/hr1/jobs', [GatewayController::class, 'hr1Jobs']);
    Route::post('/integrations/hr1/jobs/{jobPostingId}/refer', [GatewayController::class, 'referToHr1']);
    Route::post('/job-positions/{id}/archive', [JobPositionController::class, 'archive']);
    Route::post('/job-positions/{id}/restore', [JobPositionController::class, 'restore']);
    Route::apiResource('job-positions', JobPositionController::class)->except(['index', 'destroy']);

    // Competency categories
    Route::get('/competency-categories', [CompetencyCategoryController::class, 'index'])->middleware('cache.api:120');
    Route::post('/competency-categories/{id}/archive', [CompetencyCategoryController::class, 'archive']);
    Route::post('/competency-categories/{id}/restore', [CompetencyCategoryController::class, 'restore']);
    Route::apiResource('competency-categories', CompetencyCategoryController::class)->except(['index', 'destroy']);

    // Competencies
    Route::get('/competencies', [CompetencyController::class, 'index'])->middleware('cache.api:60');
    Route::post('/competencies/{id}/archive', [CompetencyController::class, 'archive']);
    Route::post('/competencies/{id}/restore', [CompetencyController::class, 'restore']);
    Route::apiResource('competencies', CompetencyController::class)->except(['index', 'destroy']);

    // Competency profiles
    Route::get('/competency-profiles/employee/{employee}', [CompetencyProfileController::class, 'forEmployee']);
    Route::get('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'certificate']);
    Route::post('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'grantCertificate']);
    Route::delete('/competency-profiles/{competencyProfile}/certificate', [CompetencyProfileController::class, 'revokeCertificate']);
    Route::get('/competency-profiles', [CompetencyProfileController::class, 'index'])->middleware('cache.api:60');
    Route::post('/competency-profiles/{id}/archive', [CompetencyProfileController::class, 'archive']);
    Route::post('/competency-profiles/{id}/restore', [CompetencyProfileController::class, 'restore']);
    Route::apiResource('competency-profiles', CompetencyProfileController::class)->except(['index', 'destroy']);

    // Skills (under competencies) and per-employee skill assessments
    Route::get('/skills', [SkillController::class, 'index'])->middleware('cache.api:60');
    Route::post('/skills/{id}/archive', [SkillController::class, 'archive']);
    Route::post('/skills/{id}/restore', [SkillController::class, 'restore']);
    Route::apiResource('skills', SkillController::class)->except(['index', 'destroy']);

    Route::get('/employee-skills', [EmployeeSkillController::class, 'index']);
    Route::post('/employee-skills/{id}/archive', [EmployeeSkillController::class, 'archive']);
    Route::post('/employee-skills/{id}/restore', [EmployeeSkillController::class, 'restore']);
    Route::apiResource('employee-skills', EmployeeSkillController::class)->except(['index', 'destroy']);

    // Goals
    Route::post('/goals/{goal}/updates', [GoalController::class, 'addUpdate']);
    Route::put('/goals/{goal}/tasks/{task}', [GoalController::class, 'updateTask']);
    Route::get('/goals', [GoalController::class, 'index'])->middleware('cache.api:60');
    Route::post('/goals/{id}/archive', [GoalController::class, 'archive']);
    Route::post('/goals/{id}/restore', [GoalController::class, 'restore']);
    Route::apiResource('goals', GoalController::class)->except(['index', 'destroy']);

    // KPIs
    Route::post('/kpis/{kpi}/measurements', [KpiController::class, 'addMeasurement']);
    Route::post('/kpis/{kpi}/recalculate', [KpiController::class, 'recalculate']);
    Route::post('/kpis/{kpi}/employees/{employee}/insight', [KpiController::class, 'insight'])->middleware('throttle:10,1');
    Route::post('/kpis/suggestions', [KpiController::class, 'suggest'])->middleware('throttle:10,1');
    Route::post('/kpis/ask', [KpiController::class, 'ask'])->middleware('throttle:10,1');
    Route::get('/kpis', [KpiController::class, 'index'])->middleware('cache.api:60');
    Route::post('/kpis/{id}/archive', [KpiController::class, 'archive']);
    Route::post('/kpis/{id}/restore', [KpiController::class, 'restore']);
    Route::apiResource('kpis', KpiController::class)->except(['index', 'destroy']);

    // Performance cycles & reviews
    Route::get('/performance-cycles', [PerformanceCycleController::class, 'index'])->middleware('cache.api:120');
    Route::post('/performance-cycles/{id}/archive', [PerformanceCycleController::class, 'archive']);
    Route::post('/performance-cycles/{id}/restore', [PerformanceCycleController::class, 'restore']);
    Route::apiResource('performance-cycles', PerformanceCycleController::class)->except(['index', 'destroy']);
    Route::post('/performance-reviews/{performanceReview}/assessors', [PerformanceReviewController::class, 'addAssessor']);
    Route::post('/performance-reviews/{performanceReview}/feedbacks', [PerformanceReviewController::class, 'submitFeedback']);
    Route::get('/performance-reviews', [PerformanceReviewController::class, 'index'])->middleware('cache.api:60');
    Route::post('/performance-reviews/{id}/archive', [PerformanceReviewController::class, 'archive']);
    Route::post('/performance-reviews/{id}/restore', [PerformanceReviewController::class, 'restore']);
    Route::apiResource('performance-reviews', PerformanceReviewController::class)->except(['index', 'destroy']);

    // Development recommendations (generated on review completion)
    Route::get('/recommendations', [RecommendationController::class, 'index']);
    Route::post('/recommendations/{recommendation}/accept', [RecommendationController::class, 'accept']);
    Route::post('/recommendations/{recommendation}/dismiss', [RecommendationController::class, 'dismiss']);

    // Feedback
    Route::post('/feedbacks/{id}/archive', [FeedbackController::class, 'archive']);
    Route::post('/feedbacks/{id}/restore', [FeedbackController::class, 'restore']);
    Route::apiResource('feedbacks', FeedbackController::class)->except(['destroy']);

    // Courses & modules
    Route::get('/courses/{course}/modules', [CourseController::class, 'getModules']);
    Route::post('/courses/{course}/modules', [CourseController::class, 'addModule']);
    Route::post('/courses/{course}/modules/generate', [CourseController::class, 'generateModules']);
    Route::put('/courses/{course}/modules/{module}', [CourseController::class, 'updateModule']);
    Route::post('/courses/{course}/modules/{module}/archive', [CourseController::class, 'archiveModule']);
    Route::post('/courses/{course}/modules/{module}/restore', [CourseController::class, 'restoreModule']);
    Route::post('/courses/{course}/modules/{module}/materials', [CourseController::class, 'addMaterial']);
    Route::post('/courses/{course}/modules/{module}/materials/{material}/archive', [CourseController::class, 'archiveMaterial']);
    Route::post('/courses/{course}/modules/{module}/materials/{material}/restore', [CourseController::class, 'restoreMaterial']);
    Route::get('/learning/materials/{material}/download', [CourseController::class, 'downloadMaterial']);
    Route::get('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'getLessons']);
    Route::post('/courses/{course}/modules/{module}/lessons', [CourseController::class, 'addLesson']);
    Route::put('/courses/{course}/modules/{module}/lessons/{lesson}', [CourseController::class, 'updateLesson']);
    Route::post('/courses/{course}/modules/{module}/lessons/{lesson}/archive', [CourseController::class, 'archiveLesson']);
    Route::post('/courses/{course}/modules/{module}/lessons/{lesson}/restore', [CourseController::class, 'restoreLesson']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::post('/courses/{id}/archive', [CourseController::class, 'archive']);
    Route::post('/courses/{id}/restore', [CourseController::class, 'restore']);
    Route::apiResource('courses', CourseController::class)->except(['index', 'destroy']);

    // Learning
    Route::get('/learning/enrollments', [LearningController::class, 'enrollments'])->middleware('cache.api:60');
    Route::get('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'certificate']);
    Route::post('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'grantCertificate']);
    Route::delete('/learning/enrollments/{enrollment}/certificate', [LearningController::class, 'revokeCertificate']);
    Route::get('/learning/courses/{course}/enrollments', [LearningController::class, 'courseRoster']);
    Route::get('/learning/courses/{course}/attendance', [LearningController::class, 'courseAttendance']);
    Route::post('/learning/courses/{course}/attendance', [LearningController::class, 'recordCourseAttendance']);
    Route::post('/learning/enrollments/{id}/archive', [LearningController::class, 'archiveEnrollment']);
    Route::post('/learning/enrollments/{id}/restore', [LearningController::class, 'restoreEnrollment']);
    Route::get('/learning/courses', [LearningController::class, 'courses'])->middleware('cache.api:120');
    Route::post('/learning/enroll', [LearningController::class, 'enroll']);
    Route::post('/learning/complete-lesson', [LearningController::class, 'completeLesson']);
    Route::get('/learning/progress', [LearningController::class, 'progress'])->middleware('cache.api:60');

    // Trainings & sessions
    Route::get('/trainings/{training}/sessions', [TrainingController::class, 'getSessions']);
    Route::post('/trainings/{training}/sessions', [TrainingController::class, 'addSession']);
    Route::put('/trainings/{training}/sessions/{session}', [TrainingController::class, 'updateSession']);
    Route::post('/trainings/{training}/sessions/{session}/archive', [TrainingController::class, 'archiveSession']);
    Route::post('/trainings/{training}/sessions/{session}/restore', [TrainingController::class, 'restoreSession']);
    Route::get('/trainings', [TrainingController::class, 'index'])->middleware('cache.api:60');
    Route::post('/trainings/{id}/archive', [TrainingController::class, 'archive']);
    Route::post('/trainings/{id}/restore', [TrainingController::class, 'restore']);
    Route::apiResource('trainings', TrainingController::class)->except(['index', 'destroy']);

    // Training sessions
    Route::get('/training-sessions/{trainingSession}/attendees', [TrainingSessionController::class, 'getAttendees']);
    Route::post('/training-sessions/{trainingSession}/attendance', [TrainingSessionController::class, 'markAttendance']);
    Route::post('/training-sessions/{trainingSession}/evaluations', [TrainingSessionController::class, 'submitEvaluation']);
    Route::get('/training-certificates', [TrainingSessionController::class, 'myCertificates']);
    Route::get('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'certificate']);
    Route::post('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'grantCertificate']);
    Route::delete('/training-attendance/{attendance}/certificate', [TrainingSessionController::class, 'revokeCertificate']);
    Route::post('/training-sessions/{id}/archive', [TrainingSessionController::class, 'archive']);
    Route::post('/training-sessions/{id}/restore', [TrainingSessionController::class, 'restore']);
    Route::apiResource('training-sessions', TrainingSessionController::class)->except(['destroy']);

    // Trainers (Phase 4): admin manages trainer accounts; /me/* are the signed-in trainer's views.
    // The literal /trainers/me/* routes must stay above /trainers/{trainer}.
    Route::get('/trainers', [TrainerController::class, 'index']);
    Route::post('/trainers', [TrainerController::class, 'store']);
    Route::get('/trainers/me/schedule', [TrainerController::class, 'mySchedule']);
    Route::get('/trainers/me/dashboard', [TrainerController::class, 'myDashboard']);
    Route::get('/trainers/{trainer}', [TrainerController::class, 'show']);
    Route::put('/trainers/{trainer}', [TrainerController::class, 'update']);
    Route::post('/trainers/{trainer}/archive', [TrainerController::class, 'archive']);
    Route::post('/trainers/{trainer}/restore', [TrainerController::class, 'restore']);

    // Exams (Phase 4): one engine for trainings and courses.
    Route::get('/exams/{exam}/results', [ExamController::class, 'results']);
    Route::get('/exams/{exam}/grading', [ExamController::class, 'grading']);
    Route::post('/exams/{exam}/questions', [ExamQuestionController::class, 'store']);
    Route::post('/exams/{exam}/questions/generate', [ExamQuestionController::class, 'generate']);
    Route::post('/exams/{exam}/questions/reorder', [ExamQuestionController::class, 'reorder']);
    Route::put('/exam-questions/{examQuestion}', [ExamQuestionController::class, 'update']);
    Route::delete('/exam-questions/{examQuestion}', [ExamQuestionController::class, 'destroy']);
    Route::post('/exams/{exam}/attempts', [ExamAttemptController::class, 'store']);
    Route::get('/exam-attempts/{examAttempt}', [ExamAttemptController::class, 'show']);
    Route::put('/exam-attempts/{examAttempt}', [ExamAttemptController::class, 'update']);
    Route::post('/exam-attempts/{examAttempt}/submit', [ExamAttemptController::class, 'submit']);
    Route::post('/exam-attempts/{examAttempt}/grade', [ExamAttemptController::class, 'grade']);
    Route::get('/exams', [ExamController::class, 'index']);
    Route::post('/exams', [ExamController::class, 'store']);
    Route::post('/exams/generate', [ExamController::class, 'generate']);
    Route::get('/exams/{exam}', [ExamController::class, 'show']);
    Route::put('/exams/{exam}', [ExamController::class, 'update']);
    Route::post('/exams/{exam}/archive', [ExamController::class, 'archive']);
    Route::post('/exams/{exam}/restore', [ExamController::class, 'restore']);

    // Recognitions
    Route::post('/recognitions/{recognition}/approve', [RecognitionController::class, 'approve']);
    Route::post('/recognitions/{recognition}/reject', [RecognitionController::class, 'reject']);
    Route::get('/recognitions', [RecognitionController::class, 'index'])->middleware('cache.api:60');
    Route::post('/recognitions/{id}/archive', [RecognitionController::class, 'archive']);
    Route::post('/recognitions/{id}/restore', [RecognitionController::class, 'restore']);
    Route::apiResource('recognitions', RecognitionController::class)->except(['index', 'destroy']);

    // Recognition categories
    Route::get('/recognition-categories', [RecognitionCategoryController::class, 'index'])->middleware('cache.api:120');
    Route::post('/recognition-categories/{id}/archive', [RecognitionCategoryController::class, 'archive']);
    Route::post('/recognition-categories/{id}/restore', [RecognitionCategoryController::class, 'restore']);
    Route::apiResource('recognition-categories', RecognitionCategoryController::class)->except(['index', 'destroy']);

    // Badges
    Route::get('/badges', [BadgeController::class, 'index'])->middleware('cache.api:120');
    Route::post('/badges/{id}/archive', [BadgeController::class, 'archive']);
    Route::post('/badges/{id}/restore', [BadgeController::class, 'restore']);
    Route::apiResource('badges', BadgeController::class)->except(['index', 'destroy']);

    // Succession planning
    Route::get('/succession-positions/{successionPosition}/match', [SuccessionPositionController::class, 'matchCandidates']);
    Route::get('/succession-positions', [SuccessionPositionController::class, 'index'])->middleware('cache.api:60');
    Route::post('/succession-positions/{id}/archive', [SuccessionPositionController::class, 'archive']);
    Route::post('/succession-positions/{id}/restore', [SuccessionPositionController::class, 'restore']);
    Route::apiResource('succession-positions', SuccessionPositionController::class)->except(['index', 'destroy']);

    // Successor pool
    Route::post('/successors/{id}/archive', [SuccessorController::class, 'archive']);
    Route::post('/successors/{id}/restore', [SuccessorController::class, 'restore']);
    Route::apiResource('successors', SuccessorController::class)->except(['destroy']);
    Route::post('/successors/candidate', [SuccessorController::class, 'addCandidate']);
    Route::delete('/successors/candidate/{successor}', [SuccessorController::class, 'removeCandidate']);
    Route::put('/successors/{successor}/readiness', [SuccessorController::class, 'updateReadiness']);
    Route::post('/successors/{successor}/recalculate-readiness', [SuccessorController::class, 'recalculateReadiness']);

    // Vacant positions & qualifications (Phase 5)
    Route::get('/job-positions/{jobPosition}/qualified-employees', [JobPositionController::class, 'qualifiedEmployees']);
    Route::post('/job-positions/{jobPosition}/successor-candidates', [JobPositionController::class, 'addSuccessorCandidate']);
    Route::get('/job-positions/{jobPosition}/qualifications', [PositionQualificationController::class, 'index']);
    Route::post('/job-positions/{jobPosition}/qualifications', [PositionQualificationController::class, 'store']);
    Route::put('/position-qualifications/{positionQualification}', [PositionQualificationController::class, 'update']);
    Route::post('/position-qualifications/{id}/archive', [PositionQualificationController::class, 'archive']);
    Route::post('/position-qualifications/{id}/restore', [PositionQualificationController::class, 'restore']);

    // HR2 workforce data (Phase 5): ingest lives outside auth:sanctum (see above);
    // clients are seeded/managed via artisan — the CSV import is admin-only.
    Route::get('/workforce-records', [WorkforceRecordController::class, 'index']);
    Route::post('/workforce-records/import/preview', [WorkforceRecordController::class, 'previewImport']);
    Route::post('/workforce-records/import', [WorkforceRecordController::class, 'import']);

    // Career development plans
    Route::post('/career-plans/{id}/archive', [CareerPlanController::class, 'archive']);
    Route::post('/career-plans/{id}/restore', [CareerPlanController::class, 'restore']);
    Route::apiResource('career-plans', CareerPlanController::class)->except(['destroy']);

    // AI engine
    Route::get('/ai/analyze/{employee}', [AiEngineController::class, 'analyze']);
    Route::get('/ai/successor/{employee}/{successionPosition}', [AiEngineController::class, 'successor']);

    // AI models (Phase 6): committed model metrics + the prediction log. Admin-gated in the controller.
    Route::get('/ai-models', [AiModelController::class, 'index']);
    Route::get('/ai-models/predictions', [AiModelController::class, 'predictions']);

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
