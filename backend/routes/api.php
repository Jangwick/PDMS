<?php

use App\Http\Controllers\AiEngineController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CareerPlanController;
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
    Route::apiResource('employees', EmployeeController::class);

    // Departments
    Route::apiResource('departments', DepartmentController::class);

    // Job positions
    Route::apiResource('job-positions', JobPositionController::class);

    // Competency categories
    Route::apiResource('competency-categories', CompetencyCategoryController::class);

    // Competencies
    Route::apiResource('competencies', CompetencyController::class);

    // Competency profiles
    Route::get('/competency-profiles/employee/{employee}', [CompetencyProfileController::class, 'forEmployee']);
    Route::apiResource('competency-profiles', CompetencyProfileController::class);

    // Goals
    Route::post('/goals/{goal}/updates', [GoalController::class, 'addUpdate']);
    Route::apiResource('goals', GoalController::class);

    // KPIs
    Route::post('/kpis/{kpi}/measurements', [KpiController::class, 'addMeasurement']);
    Route::apiResource('kpis', KpiController::class);

    // Performance cycles & reviews
    Route::apiResource('performance-cycles', PerformanceCycleController::class);
    Route::post('/performance-reviews/{performanceReview}/assessors', [PerformanceReviewController::class, 'addAssessor']);
    Route::post('/performance-reviews/{performanceReview}/feedbacks', [PerformanceReviewController::class, 'submitFeedback']);
    Route::apiResource('performance-reviews', PerformanceReviewController::class);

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
    Route::apiResource('courses', CourseController::class);

    // Learning
    Route::get('/learning/enrollments', [LearningController::class, 'enrollments']);
    Route::delete('/learning/enrollments/{enrollment}', [LearningController::class, 'destroyEnrollment']);
    Route::get('/learning/courses', [LearningController::class, 'courses']);
    Route::post('/learning/enroll', [LearningController::class, 'enroll']);
    Route::post('/learning/complete-lesson', [LearningController::class, 'completeLesson']);
    Route::get('/learning/progress', [LearningController::class, 'progress']);

    // Trainings & sessions
    Route::get('/trainings/{training}/sessions', [TrainingController::class, 'getSessions']);
    Route::post('/trainings/{training}/sessions', [TrainingController::class, 'addSession']);
    Route::put('/trainings/{training}/sessions/{session}', [TrainingController::class, 'updateSession']);
    Route::delete('/trainings/{training}/sessions/{session}', [TrainingController::class, 'destroySession']);
    Route::apiResource('trainings', TrainingController::class);

    // Training sessions
    Route::get('/training-sessions/{trainingSession}/attendees', [TrainingSessionController::class, 'getAttendees']);
    Route::post('/training-sessions/{trainingSession}/attendance', [TrainingSessionController::class, 'markAttendance']);
    Route::post('/training-sessions/{trainingSession}/evaluations', [TrainingSessionController::class, 'submitEvaluation']);
    Route::apiResource('training-sessions', TrainingSessionController::class);

    // Recognitions
    Route::post('/recognitions/{recognition}/approve', [RecognitionController::class, 'approve']);
    Route::post('/recognitions/{recognition}/reject', [RecognitionController::class, 'reject']);
    Route::apiResource('recognitions', RecognitionController::class);

    // Recognition categories
    Route::apiResource('recognition-categories', RecognitionCategoryController::class);

    // Badges
    Route::apiResource('badges', BadgeController::class);

    // Succession planning
    Route::get('/succession-positions/{successionPosition}/match', [SuccessionPositionController::class, 'matchCandidates']);
    Route::apiResource('succession-positions', SuccessionPositionController::class);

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
    Route::get('/reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('/reports/charts', [ReportController::class, 'charts']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
});
