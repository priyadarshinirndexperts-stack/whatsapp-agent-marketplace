<?php

namespace App\Domains\Inbox\Services;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

class MetaTemplateSubmissionService
{
    /**
     * Sample values Meta requires for {{1}}, {{2}}, ... placeholders when reviewing a template.
     *
     * @var array<int, string>
     */
    private const SAMPLE_VALUES = ['Alex', '12 December', '10:30 AM', 'Main Branch', 'ORD-1042', 'Dr. Sharma', '500', 'Room 2'];

    public function __construct(
        private WhatsAppCloudClient $client,
        private MessageTemplateLibraryService $library,
    ) {}

    /**
     * Send every WhatsApp template the business has not yet submitted to Meta through the given account.
     *
     * @return array{submitted: int, failed: int}
     */
    public function submitPendingForAccount(WhatsAppAccount $account): array
    {
        $business = $account->business;
        $this->library->ensureStarterTemplatesForBusiness($business);

        $templates = $business->messageTemplates()
            ->where('category', MessageTemplateCategory::WhatsAppTemplate->value)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('meta_status')
                    ->orWhere('meta_status', MetaTemplateStatus::Failed->value);
            })
            ->get();

        $summary = ['submitted' => 0, 'failed' => 0];

        foreach ($templates as $template) {
            $status = $this->submit($template, $account);
            $status === MetaTemplateStatus::Failed ? $summary['failed']++ : $summary['submitted']++;
        }

        return $summary;
    }

    /**
     * Submit (or resubmit after a rejection) one template to Meta and record the outcome on the template.
     */
    public function submit(MessageTemplate $template, ?WhatsAppAccount $account = null): MetaTemplateStatus
    {
        $account ??= $this->resolveAccount($template);

        if (! $account instanceof WhatsAppAccount) {
            return $this->markFailed($template, 'Connect a WhatsApp number before sending templates to Meta.');
        }

        if (preg_match('/^[a-z0-9_]{1,512}$/', $template->name) !== 1) {
            return $this->markFailed($template, 'Meta template names may only use lowercase letters, numbers and underscores, for example "appointment_reminder".');
        }

        $examples = $this->sampleValuesFor($template->body);
        $isEditingExisting = $template->meta_template_id !== null
            && $template->whatsapp_account_id === $account->getKey()
            && $template->meta_status?->canResubmit() === true;

        try {
            if ($isEditingExisting) {
                $this->client->updateMessageTemplate($account, (string) $template->meta_template_id, $template->body, $examples);
                $response = ['id' => $template->meta_template_id, 'status' => 'PENDING'];
            } else {
                $response = $this->client->createMessageTemplate(
                    account: $account,
                    name: $template->name,
                    languageCode: $template->language,
                    category: $template->meta_category ?: 'UTILITY',
                    bodyText: $template->body,
                    bodyExamples: $examples,
                );
            }
        } catch (Throwable $exception) {
            $existing = $exception instanceof RequestException
                ? $this->findExistingQuietly($account, $template)
                : null;

            if ($existing !== null) {
                return $this->recordMetaState($template, $account, $existing);
            }

            return $this->markFailed($template, $this->metaErrorMessage($exception), $account);
        }

        return $this->recordMetaState($template, $account, $response);
    }

    /**
     * Ask Meta for the latest review status of a submitted template.
     */
    public function refreshStatus(MessageTemplate $template): ?MetaTemplateStatus
    {
        $account = $template->whatsappAccount;

        if (! $account instanceof WhatsAppAccount) {
            return $template->meta_status;
        }

        $existing = $this->findExistingQuietly($account, $template);

        return $existing !== null ? $this->recordMetaState($template, $account, $existing) : $template->meta_status;
    }

    /**
     * Pull existing templates (including Meta-verified ones) from Meta into the workspace library.
     */
    public function syncFromAccount(WhatsAppAccount $account): int
    {
        $remoteTemplates = $this->client->listMessageTemplates($account);
        $synced = 0;

        foreach ($remoteTemplates as $remote) {
            $name = trim((string) ($remote['name'] ?? ''));
            $language = trim((string) ($remote['language'] ?? 'en_US')) ?: 'en_US';

            if ($name === '') {
                continue;
            }

            $body = $this->extractBodyText($remote['components'] ?? null);
            $status = MetaTemplateStatus::fromMeta((string) ($remote['status'] ?? '')) ?? MetaTemplateStatus::Pending;
            $reason = trim((string) ($remote['rejected_reason'] ?? ''));

            $template = MessageTemplate::query()->firstOrNew([
                'business_id' => $account->business_id,
                'name' => $name,
                'language' => $language,
            ]);

            $template->fill([
                'whatsapp_account_id' => $account->getKey(),
                'category' => MessageTemplateCategory::WhatsAppTemplate,
                'industry' => $template->industry ?? $account->business?->industry,
                'body' => $body !== '' ? $body : ($template->body ?: "Template {$name}"),
                'is_active' => $status === MetaTemplateStatus::Approved || ($template->exists ? $template->is_active : true),
                'meta_category' => strtoupper((string) ($remote['category'] ?? ($template->meta_category ?: 'UTILITY'))),
                'meta_template_id' => isset($remote['id']) ? (string) $remote['id'] : $template->meta_template_id,
                'meta_status' => $status,
                'meta_rejection_reason' => $status === MetaTemplateStatus::Rejected && $reason !== '' && strtoupper($reason) !== 'NONE'
                    ? $this->humanizeReason($reason)
                    : null,
                'meta_submitted_at' => $template->meta_submitted_at ?? now(),
                'meta_status_updated_at' => now(),
            ]);
            $template->save();

            $synced++;
        }

        return $synced;
    }

    /**
     * Apply a "message_template_status_update" webhook change sent by Meta for a WhatsApp Business Account.
     *
     * @param  array<string, mixed>  $value
     */
    public function applyStatusUpdate(string $wabaId, array $value): int
    {
        $status = MetaTemplateStatus::fromMeta((string) ($value['event'] ?? ''));

        if ($status === null || $wabaId === '') {
            return 0;
        }

        $accountIds = WhatsAppAccount::query()->where('waba_id', $wabaId)->pluck('id');
        $metaTemplateId = (string) ($value['message_template_id'] ?? '');
        $name = (string) ($value['message_template_name'] ?? '');
        $language = (string) ($value['message_template_language'] ?? '');
        $reason = trim((string) ($value['reason'] ?? ''));

        if ($metaTemplateId === '' && $name === '') {
            return 0;
        }

        $templates = MessageTemplate::query()
            ->whereIn('whatsapp_account_id', $accountIds)
            ->where(function ($query) use ($metaTemplateId, $name, $language): void {
                $query->when($metaTemplateId !== '', fn ($inner) => $inner->orWhere('meta_template_id', $metaTemplateId))
                    ->when($name !== '', fn ($inner) => $inner->orWhere(fn ($pair) => $pair->where('name', $name)->where('language', $language)));
            })
            ->get();

        foreach ($templates as $template) {
            $template->update([
                'meta_template_id' => $metaTemplateId !== '' ? $metaTemplateId : $template->meta_template_id,
                'meta_status' => $status,
                'meta_rejection_reason' => $status === MetaTemplateStatus::Rejected && $reason !== '' && strtoupper($reason) !== 'NONE'
                    ? $this->humanizeReason($reason)
                    : null,
                'meta_status_updated_at' => now(),
            ]);
        }

        return $templates->count();
    }

    /**
     * Save the template ID and status returned by Meta.
     *
     * @param  array<string, mixed>  $metaTemplate
     */
    private function recordMetaState(MessageTemplate $template, WhatsAppAccount $account, array $metaTemplate): MetaTemplateStatus
    {
        $status = MetaTemplateStatus::fromMeta((string) ($metaTemplate['status'] ?? 'PENDING')) ?? MetaTemplateStatus::Pending;
        $reason = trim((string) ($metaTemplate['rejected_reason'] ?? ''));

        $template->update([
            'whatsapp_account_id' => $account->getKey(),
            'meta_template_id' => isset($metaTemplate['id']) ? (string) $metaTemplate['id'] : $template->meta_template_id,
            'meta_status' => $status,
            'meta_rejection_reason' => $status === MetaTemplateStatus::Rejected && $reason !== '' && strtoupper($reason) !== 'NONE'
                ? $this->humanizeReason($reason)
                : null,
            'meta_submitted_at' => $template->meta_submitted_at ?? now(),
            'meta_status_updated_at' => now(),
        ]);

        return $status;
    }

    private function markFailed(MessageTemplate $template, string $reason, ?WhatsAppAccount $account = null): MetaTemplateStatus
    {
        $template->update([
            'whatsapp_account_id' => $account?->getKey() ?? $template->whatsapp_account_id,
            'meta_status' => MetaTemplateStatus::Failed,
            'meta_rejection_reason' => $reason,
            'meta_status_updated_at' => now(),
        ]);

        return MetaTemplateStatus::Failed;
    }

    /**
     * Use the account the template was sent through before, otherwise the workspace's newest connected line.
     */
    private function resolveAccount(MessageTemplate $template): ?WhatsAppAccount
    {
        $previous = $template->whatsappAccount;

        if ($previous instanceof WhatsAppAccount && $previous->status === WhatsAppAccountStatus::Connected) {
            return $previous;
        }

        return $template->business->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findExistingQuietly(WhatsAppAccount $account, MessageTemplate $template): ?array
    {
        try {
            return $this->client->findMessageTemplate($account, $template->name, $template->language);
        } catch (Throwable $exception) {
            Log::warning('Could not look up WhatsApp template on Meta', [
                'template_id' => $template->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Build one sample value for each distinct {{n}} placeholder in the body.
     *
     * @return array<int, string>
     */
    private function sampleValuesFor(string $body): array
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $matches);

        $highest = $matches[1] === [] ? 0 : max(array_map('intval', $matches[1]));
        $samples = [];

        for ($index = 0; $index < $highest; $index++) {
            $samples[] = self::SAMPLE_VALUES[$index] ?? 'Sample '.($index + 1);
        }

        return $samples;
    }

    private function metaErrorMessage(Throwable $exception): string
    {
        if (! $exception instanceof RequestException) {
            Log::warning('WhatsApp template submission failed', ['error' => $exception->getMessage()]);

            return 'We could not reach Meta. The template will be sent again the next time you connect, or you can send it now.';
        }

        $error = $exception->response?->json('error');

        $message = is_array($error)
            ? (string) ($error['error_user_msg'] ?? $error['message'] ?? '')
            : '';

        return $message !== '' ? $message : 'Meta did not accept the template. Please try again later.';
    }

    /**
     * Turn Meta reason codes such as "INVALID_FORMAT" into readable text.
     */
    private function humanizeReason(string $reason): string
    {
        return match (strtoupper($reason)) {
            'INVALID_FORMAT' => 'The template format is invalid. Check placeholders such as {{1}} and avoid starting or ending with one.',
            'ABUSIVE_CONTENT' => 'Meta flagged the wording as abusive or against its policies.',
            'INCORRECT_CATEGORY' => 'The template category does not match its content.',
            'PROMOTIONAL' => 'Meta considers this message promotional. Submit it as a marketing template instead.',
            'TAG_CONTENT_MISMATCH' => 'The content does not match the template type.',
            'SCAM' => 'Meta flagged the content as a possible scam.',
            default => ucfirst(strtolower(str_replace('_', ' ', $reason))).'.',
        };
    }

    private function extractBodyText(mixed $components): string
    {
        if (! is_array($components)) {
            return '';
        }

        foreach ($components as $component) {
            if (is_array($component) && strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
                return trim((string) ($component['text'] ?? ''));
            }
        }

        return '';
    }
}
