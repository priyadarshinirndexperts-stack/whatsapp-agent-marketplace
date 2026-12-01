<?php

namespace App\Livewire\Analytics;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Integrations\Enums\AppointmentStatus;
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
        $profile = IndustryDashboardProfile::forIndustry($business?->industry);

        $since = now()->subDays(max(1, $this->days));

        $summary = [
            'conversations_total' => 0,
            'conversations_ai' => 0,
            'conversations_human' => 0,
            'conversations_resolved' => 0,
            'ai_containment_rate' => 0,
            'appointments_total' => 0,
            'appointments_whatsapp' => 0,
            'appointments_confirmed' => 0,
            'appointments_pending' => 0,
            'appointments_cancelled' => 0,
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

            $aptQuery = $business->appointments()->where('created_at', '>=', $since);
            $runsQuery = $business->installedAgents()->withCount([
                'taskRuns as recent_runs_count' => fn ($q) => $q->where('created_at', '>=', $since),
                'taskRuns as completed_runs_count' => fn ($q) => $q
                    ->where('created_at', '>=', $since)
                    ->where('status', TaskRunStatus::Completed->value),
                'taskRuns as escalated_runs_count' => fn ($q) => $q
                    ->where('created_at', '>=', $since)
                    ->where('status', TaskRunStatus::Escalated->value),
                'appointments as recent_appointments_count' => fn ($q) => $q->where('created_at', '>=', $since),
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
                'appointments_total' => (clone $aptQuery)->count(),
                'appointments_whatsapp' => (clone $aptQuery)->bookedViaWhatsApp()->count(),
                'appointments_confirmed' => (clone $aptQuery)->where('status', AppointmentStatus::Confirmed->value)->count(),
                'appointments_pending' => (clone $aptQuery)->where('status', AppointmentStatus::PendingApproval->value)->count(),
                'appointments_cancelled' => (clone $aptQuery)->where('status', AppointmentStatus::Cancelled->value)->count(),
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
