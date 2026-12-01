<?php

namespace App\Livewire\Analytics;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Models\Business;
use App\Services\IndustryDashboardProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Outcomes Analytics')]
class OutcomesAnalytics extends Component
{
    public int $days = 30;

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if ($business instanceof Business && ! ($user?->canViewAnalyticsFor($business) ?? false)) {
            abort(403, 'You do not have permission to view outcomes analytics.');
        }

        $profile = IndustryDashboardProfile::forIndustry($business?->industry);

        $since = now()->subDays(max(1, $this->days));

        $summary = [
            'conversations_total' => 0,
            'conversations_ai' => 0,
            'conversations_human' => 0,
            'conversations_resolved' => 0,
            'ai_containment_rate' => 0,
            'task_runs_total' => 0,
            'task_runs_completed' => 0,
            'task_runs_escalated' => 0,
        ];

        $agents = collect();

        if ($business instanceof Business) {
            $convQuery = $business->conversations()->where('created_at', '>=', $since);
            $totalConvs = (clone $convQuery)->count();
            $aiConvs = (clone $convQuery)->where('handling_mode', ConversationHandlingMode::Ai->value)->count();
            $humanConvs = (clone $convQuery)->where('handling_mode', ConversationHandlingMode::Human->value)->count();
            $resolvedConvs = (clone $convQuery)->where('status', ConversationStatus::Resolved->value)->count();

            $runsQuery = $business->installedAgents()->withCount([
                'taskRuns as recent_runs_count' => fn ($q) => $q->where('created_at', '>=', $since),
                'taskRuns as completed_runs_count' => fn ($q) => $q
                    ->where('created_at', '>=', $since)
                    ->where('status', TaskRunStatus::Completed->value),
                'taskRuns as escalated_runs_count' => fn ($q) => $q
                    ->where('created_at', '>=', $since)
                    ->where('status', TaskRunStatus::Escalated->value),
            ])->with('template');

            $agents = $runsQuery->get();

            $totalRuns = (int) $agents->sum('recent_runs_count');
            $completedRuns = (int) $agents->sum('completed_runs_count');
            $escalatedRuns = (int) $agents->sum('escalated_runs_count');

            $summary = [
                'conversations_total' => $totalConvs,
                'conversations_ai' => $aiConvs,
                'conversations_human' => $humanConvs,
                'conversations_resolved' => $resolvedConvs,
                'ai_containment_rate' => $totalConvs > 0 ? (int) round(($aiConvs / $totalConvs) * 100) : 0,
                'task_runs_total' => $totalRuns,
                'task_runs_completed' => $completedRuns,
                'task_runs_escalated' => $escalatedRuns,
            ];
        }

        return view('livewire.analytics.outcomes-analytics', [
            'business' => $business,
            'profile' => $profile,
            'summary' => $summary,
            'agents' => $agents,
        ]);
    }
}
