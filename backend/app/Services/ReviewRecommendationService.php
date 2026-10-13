<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\Recommendation;
use App\Models\Training;
use Illuminate\Support\Collection;

/**
 * Turns a completed review into development recommendations: every competency
 * the employee was assessed below Proficient gets courses (published, not
 * archived) and trainings matched to it — explicitly tagged first, keyword
 * match on title/description as fallback — written as open recommendations.
 */
class ReviewRecommendationService
{
    /** Level an employee must reach to stop being recommended for a competency. */
    private const TARGET_LEVEL = 3; // Proficient on the 1–5 scale

    /** Resources suggested per weak competency. */
    private const LIMIT_PER_COMPETENCY = 3;

    /**
     * Generate recommendations for the review's employee. Idempotent: rerunning
     * adds nothing while an open recommendation for that employee + resource
     * already exists. Returns the created rows.
     *
     * @return \Illuminate\Support\Collection<int, Recommendation>
     */
    public function generateFor(PerformanceReview $review): Collection
    {
        $employee = $review->employee;
        if (! $employee) {
            return collect();
        }

        $weak = $employee->competencies()
            ->with('competency')
            ->whereNotNull('proficiency_level')
            ->where('proficiency_level', '<', self::TARGET_LEVEL)
            ->get()
            // An archived competency stops feeding recommendations.
            ->filter(fn ($profile) => $profile->competency);

        return $weak->flatMap(
            fn ($profile) => $this->suggest($employee, $profile->competency, $profile->proficiency_level)
        );
    }

    private function suggest(Employee $employee, $competency, int $level): Collection
    {
        $courses = $this->matched(Course::query()->where('is_published', true), $competency);
        $trainings = $this->matched(Training::query(), $competency);

        return $courses->map(fn (Course $course) => $this->recommend($employee, $competency, $level, 'course', $course))
            ->concat($trainings->map(fn (Training $training) => $this->recommend($employee, $competency, $level, 'training', $training)))
            ->filter();
    }

    /** Tagged resources first; keyword match on title/description as fallback. */
    private function matched($query, $competency): Collection
    {
        $tagged = (clone $query)->where('competency_id', $competency->id)
            ->take(self::LIMIT_PER_COMPETENCY)->get();

        if ($tagged->isNotEmpty()) {
            return $tagged;
        }

        $needle = '%'.strtolower($competency->name).'%';

        return $query->where(function ($q) use ($needle) {
            $q->whereRaw('LOWER(title) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(description) LIKE ?', [$needle]);
        })->take(self::LIMIT_PER_COMPETENCY)->get();
    }

    private function recommend(Employee $employee, $competency, int $level, string $type, $resource): ?Recommendation
    {
        $resourceKey = $type === 'course' ? 'course_id' : 'training_id';
        $archived = $resource->archived_at ?? null;

        $duplicate = Recommendation::where('employee_id', $employee->id)
            ->open()
            ->where('competency_id', $competency->id)
            ->where($resourceKey, $resource->id)
            ->exists();

        if ($archived || $duplicate) {
            return null;
        }

        return Recommendation::create([
            'employee_id' => $employee->id,
            'competency_id' => $competency->id,
            'course_id' => $type === 'course' ? $resource->id : null,
            'training_id' => $type === 'training' ? $resource->id : null,
            'type' => 'training',
            'title' => $resource->title,
            'description' => $resource->description,
            'confidence' => 1,
            'reason' => "Assessed level {$level}/5 on {$competency->name} in the latest review.",
        ]);
    }
}
