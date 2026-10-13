<?php

namespace Database\Seeders;

use App\Models\Competency;
use App\Models\Skill;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SkillSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Keyed by competency name; covers every seeded competency plus the
        // Work Ethics set. Unknown or absent competencies are skipped.
        $skills = [
            'PHP & Laravel' => ['Eloquent ORM', 'Testing with PHPUnit', 'REST API Design', 'Blade Templating'],
            'JavaScript & React' => ['React Hooks and State', 'Component Design', 'Frontend Routing', 'API Integration'],
            'Database Design' => ['Schema Modeling', 'Query Optimization', 'Indexing Strategy', 'Data Migration'],
            'Team Leadership' => ['Delegation', 'Performance Coaching', 'Team Goal Setting', 'Decision Making'],
            'Active Listening' => ['Paraphrasing and Summarizing', 'Asking Clarifying Questions', 'Reading Nonverbal Cues', 'Receiving Feedback'],
            'Critical Thinking' => ['Root Cause Analysis', 'Evaluating Evidence', 'Logical Reasoning', 'Decision Analysis'],
            'Product Knowledge' => ['Product Features and Use Cases', 'Competitive Positioning', 'Release and Version Awareness'],
            'Agile Methodology' => ['Sprint Planning', 'Backlog Grooming', 'Facilitating Stand-ups and Retrospectives', 'Writing User Stories'],
            'Cross-functional Collaboration' => ['Stakeholder Communication', 'Dependency Coordination', 'Shared Documentation'],
            'Change Management' => ['Change Impact Assessment', 'Stakeholder Alignment', 'Transition Communication', 'Adoption Support'],
            'Client Relationship Management' => ['Discovery and Needs Analysis', 'Expectation Setting', 'Account Communication', 'Handling Escalations'],
            'Creative Problem Solving' => ['Brainstorming and Ideation', 'Prototyping Solutions', 'Reframing Problems', 'Evaluating Alternatives'],
            'Business Acumen' => ['Financial Literacy', 'Market Awareness', 'Metrics and Reporting', 'Strategic Prioritization'],
            'Conflict Resolution' => ['Mediating Disagreements', 'De-escalation', 'Negotiating Win-Win Outcomes', 'Difficult Conversations'],
            'Risk Management' => ['Risk Identification', 'Mitigation Planning', 'Risk Monitoring and Reporting', 'Contingency Planning'],
            'Integrity and Honesty' => ['Honest Reporting', 'Ethical Decision Making', 'Keeping Commitments', 'Transparent Communication'],
            'Accountability and Ownership' => ['Owning Outcomes', 'Admitting Mistakes', 'Follow-through on Commitments', 'Escalating Issues Early'],
            'Punctuality and Attendance' => ['On-time Arrival', 'Meeting Preparedness', 'Leave Notification', 'Reliable Availability'],
            'Professionalism and Conduct' => ['Workplace Etiquette', 'Professional Communication', 'Composure Under Pressure', 'Respectful Disagreement'],
            'Safety and Compliance Discipline' => ['Safety Procedures', 'Policy Compliance', 'Incident Reporting', 'Data Handling Rules'],
            'Teamwork and Respect' => ['Helping Teammates', 'Respecting Differences', 'Constructive Feedback', 'Sharing Credit'],
        ];

        foreach ($skills as $competencyName => $names) {
            $competency = Competency::where('name', $competencyName)->first();
            if (! $competency) {
                continue;
            }

            foreach ($names as $name) {
                Skill::firstOrCreate(
                    ['competency_id' => $competency->id, 'name' => $name],
                    ['is_active' => true]
                );
            }
        }
    }
}
