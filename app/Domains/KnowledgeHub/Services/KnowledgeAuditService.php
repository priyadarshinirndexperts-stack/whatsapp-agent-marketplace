<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\KnowledgeHub\Enums\KnowledgeAlertType;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeAlert;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use App\Services\WorkspaceNotificationService;
use Illuminate\Support\Str;

class KnowledgeAuditService
{
    public function __construct(private WorkspaceNotificationService $notifications) {}

    /**
     * Return required knowledge type values missing approved linked entries for an agent.
     *
     * @return array<int, string>
     */
    public function missingRequiredTypesForAgent(InstalledAgent $agent): array
    {
        $agent->loadMissing(['template', 'knowledgeSources.approvedVersion']);

        $required = $agent->template?->required_knowledge ?? [];

        if ($required === []) {
            return [];
        }

        $coveredTypes = $agent->knowledgeSources
            ->filter(fn (KnowledgeSource $source): bool => $source->approvedVersion !== null)
            ->map(fn (KnowledgeSource $source): string => $source->type->value)
            ->unique()
            ->all();

        return array_values(array_diff($required, $coveredTypes));
    }

    /**
     * Recompute missing, outdated, and conflicting knowledge alerts for a business.
     */
    public function auditBusiness(Business $business): void
    {
        $agents = $business->installedAgents()->with(['template', 'knowledgeSources.approvedVersion'])->get();
        $sources = $business->knowledgeSources()->with('approvedVersion')->get();

        $activeKeys = [];

        foreach ($agents as $agent) {
            $missingTypes = $this->missingRequiredTypesForAgent($agent);

            foreach ($missingTypes as $typeValue) {
                $label = KnowledgeSourceType::tryFrom($typeValue)?->label() ?? ucfirst($typeValue);
                $alertKey = "missing:{$agent->getKey()}:{$typeValue}";
                $activeKeys[] = $alertKey;

                $this->upsertOpenAlert(
                    business: $business,
                    installedAgentId: $agent->getKey(),
                    type: KnowledgeAlertType::Missing,
                    severity: 'high',
                    alertKey: $alertKey,
                    message: "{$agent->name} needs at least one approved \"{$label}\" entry in the Knowledge Hub before activation."
                );
            }
        }

        $staleCutoff = now()->subDays(90);

        foreach ($sources as $source) {
            if ($source->last_verified_at === null || $source->last_verified_at->lt($staleCutoff)) {
                $alertKey = "outdated:{$source->getKey()}";
                $activeKeys[] = $alertKey;

                $this->upsertOpenAlert(
                    business: $business,
                    installedAgentId: null,
                    type: KnowledgeAlertType::Outdated,
                    severity: 'medium',
                    alertKey: $alertKey,
                    message: "\"{$source->title}\" has not been verified in the last 90 days. Review and confirm it is still accurate."
                );
            }
        }

        $duplicateTitles = $sources
            ->groupBy(fn (KnowledgeSource $source): string => Str::lower(trim($source->title)))
            ->filter(fn ($group): bool => $group->count() > 1);

        foreach ($duplicateTitles as $normalizedTitle => $group) {
            $alertKey = 'conflict:'.sha1($normalizedTitle);
            $activeKeys[] = $alertKey;

            $firstTitle = $group->first()?->title ?? $normalizedTitle;

            $this->upsertOpenAlert(
                business: $business,
                installedAgentId: null,
                type: KnowledgeAlertType::Conflict,
                severity: 'medium',
                alertKey: $alertKey,
                message: "Multiple Knowledge Hub entries share the title \"{$firstTitle}\". Merge or rename duplicates so agents do not receive conflicting info."
            );
        }

        $resolveQuery = KnowledgeAlert::query()
            ->where('business_id', $business->getKey())
            ->whereNull('resolved_at');

        if ($activeKeys !== []) {
            $resolveQuery->whereNotIn('alert_key', $activeKeys);
        }

        $resolveQuery->update(['resolved_at' => now()]);
    }

    /**
     * Create or update an open alert identified by its deterministic alert key.
     */
    private function upsertOpenAlert(
        Business $business,
        ?int $installedAgentId,
        KnowledgeAlertType $type,
        string $severity,
        string $alertKey,
        string $message,
    ): void {
        $alert = KnowledgeAlert::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'alert_key' => $alertKey,
                'resolved_at' => null,
            ],
            [
                'installed_agent_id' => $installedAgentId,
                'type' => $type,
                'severity' => $severity,
                'message' => $message,
            ]
        );

        if ($alert->wasRecentlyCreated && $type === KnowledgeAlertType::Conflict) {
            $this->notifications->notifyAgentManagers(
                business: $business,
                category: 'knowledge_alert',
                title: 'Knowledge Hub conflict detected',
                body: $message,
                url: route('knowledge.index'),
                severity: 'warning',
            );
        }
    }
}
