<?php

namespace Database\Seeders;

use App\Models\CaseTimeline;
use App\Models\CaseModel;
use App\Models\User;
use App\Models\CaseTeamMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CaseTimelineSeeder extends Seeder
{
    public function run(): void
    {
        $companyUsers = User::where('type', 'company')->get();
        
        foreach ($companyUsers as $companyUser) {
            $lindaDavis = User::where('email', 'linda.davis_' . $companyUser->id . '@example.com')->first();
            $cases = CaseModel::where('created_by', $companyUser->id)->get();
            
            foreach ($cases as $case) {
                $isLindaCase = $lindaDavis && CaseTeamMember::where('case_id', $case->id)
                    ->where('user_id', $lindaDavis->id)->exists();
                
                $timelines = $isLindaCase ? [
                    ['event_type' => 'milestone', 'title' => 'Case Initiated', 'description' => 'Case officially opened and assigned to team', 'event_date' => now()->subDays(45), 'is_completed' => true],
                    ['event_type' => 'hearing', 'title' => 'Preliminary Hearing', 'description' => 'Initial court appearance for case overview', 'event_date' => now()->subDays(30), 'is_completed' => true],
                    ['event_type' => 'deadline', 'title' => 'Discovery Phase', 'description' => 'Exchange of evidence with opposing party', 'event_date' => now()->subDays(15), 'is_completed' => true],
                    ['event_type' => 'hearing', 'title' => 'Trial Hearing', 'description' => 'Main trial proceedings scheduled', 'event_date' => now()->addDays(15), 'is_completed' => false],
                    ['event_type' => 'milestone', 'title' => 'Verdict Expected', 'description' => 'Court decision anticipated', 'event_date' => now()->addDays(30), 'is_completed' => false],
                ] : [
                    ['event_type' => 'milestone', 'title' => 'Case Filed', 'description' => 'Initial case filing completed', 'event_date' => now()->subDays(30), 'is_completed' => true],
                    ['event_type' => 'hearing', 'title' => 'First Hearing', 'description' => 'Initial court hearing scheduled', 'event_date' => now()->subDays(15), 'is_completed' => true],
                    ['event_type' => 'deadline', 'title' => 'Document Submission', 'description' => 'Submit required documents to court', 'event_date' => now()->addDays(7), 'is_completed' => false],
                    ['event_type' => 'hearing', 'title' => 'Final Hearing', 'description' => 'Final court hearing scheduled', 'event_date' => now()->addDays(30), 'is_completed' => false],
                ];
                
                foreach ($timelines as $timelineData) {
                    CaseTimeline::create([
                        ...$timelineData,
                        'case_id' => $case->id,
                        'created_by' => $isLindaCase && $lindaDavis ? $lindaDavis->id : $companyUser->id,
                    ]);
                }
            }
        }
    }
}