#requires -Version 5.1
<#
.SYNOPSIS
  Reorder PDMS migrations to satisfy PostgreSQL foreign-key dependencies.
.DESCRIPTION
  Neon/PostgreSQL enforces foreign key references at creation time, so tables
  must be created before they are referenced. This script renames the generated
  PDMS migration files so they run in topological order.
#>

$ErrorActionPreference = 'Stop'

$base = 'C:\xampp\htdocs\PDMS\backend\database\migrations'

# Topological order: parent tables first, child tables later.
$order = @(
    'create_departments_table.php',
    'create_job_positions_table.php',
    'create_employees_table.php',
    'create_competency_categories_table.php',
    'create_competencies_table.php',
    'create_courses_table.php',
    'create_performance_cycles_table.php',
    'create_goals_table.php',
    'create_kpis_table.php',
    'create_trainings_table.php',
    'create_training_sessions_table.php',
    'create_succession_positions_table.php',
    'create_recognition_categories_table.php',
    'create_badges_table.php',
    'create_points_table.php',
    'create_employee_competencies_table.php',
    'create_goal_assignees_table.php',
    'create_goal_updates_table.php',
    'create_kpi_measurements_table.php',
    'create_performance_reviews_table.php',
    'create_review_assessors_table.php',
    'create_feedbacks_table.php',
    'create_performance_improvement_plans_table.php',
    'create_course_modules_table.php',
    'create_lessons_table.php',
    'create_quizzes_table.php',
    'create_enrollments_table.php',
    'create_progress_table.php',
    'create_attendance_table.php',
    'create_evaluations_table.php',
    'create_successor_pools_table.php',
    'create_career_development_plans_table.php',
    'create_recognitions_table.php',
    'create_notifications_table.php',
    'create_audit_logs_table.php',
    'create_ai_scores_table.php',
    'create_recommendations_table.php'
)

$date = '2026_08_18'
$counter = 500

foreach ($name in $order) {
    $ts = $date + '_' + $counter.ToString().PadLeft(6, '0')
    $old = Get-ChildItem -Path $base -Filter "*_$name"
    if (-not $old) {
        Write-Warning "Migration not found: $name"
        continue
    }
    $newName = "$ts`_$name"
    Rename-Item -Path $old.FullName -NewName $newName
    Write-Host "Renamed: $($old.Name) -> $newName"
    $counter++
}

Write-Host "Migration reordering complete. Run: php artisan migrate:fresh --seed" -ForegroundColor Green
