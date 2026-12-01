<?php

namespace App\Domains\AgentRuntime\Services\Llm;

use App\Domains\AgentRuntime\DTOs\ChatReply;
use App\Domains\AgentRuntime\DTOs\LlmDecision;
use Illuminate\Support\Str;
use RuntimeException;

class MockClinicLlmDriver implements LlmDriverInterface
{
    /**
     * Generate a deterministic, knowledge-grounded clinic response for local testing.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function decide(string $systemPrompt, array $messages, array $context = []): LlmDecision
    {
        $lastUserMessage = '';

        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') === 'user') {
                $lastUserMessage = trim((string) ($message['content'] ?? ''));

                break;
            }
        }

        $lower = Str::lower($lastUserMessage);
        $collected = is_array($context['collected_data'] ?? null) ? $context['collected_data'] : [];
        $knowledge = is_array($context['knowledge'] ?? null) ? $context['knowledge'] : [];
        $allowBooking = (bool) ($context['allow_booking'] ?? true);

        if ($this->isAvailabilityQuery($lower) && $allowBooking) {
            $date = $this->extractDate($lastUserMessage) ?? now()->addDay()->toDateString();

            return new LlmDecision(
                replyText: "Let me check open appointment slots for {$date}.",
                intent: 'booking',
                toolCall: [
                    'name' => 'check_availability',
                    'arguments' => ['scheduled_date' => $date],
                ],
            );
        }

        if ($allowBooking && ($this->isBookingIntent($lower) || ($collected['booking_in_progress'] ?? false) === true)) {
            $updated = $this->mergeBookingDetails($collected, $lastUserMessage, $messages);
            $missing = $this->missingBookingFields($updated);

            if ($missing === []) {
                return new LlmDecision(
                    replyText: 'Checking slot availability and registering your appointment request...',
                    intent: 'booking',
                    toolCall: [
                        'name' => 'create_booking',
                        'arguments' => [
                            'patient_name' => $updated['patient_name'],
                            'patient_phone' => $updated['patient_phone'] ?? ($context['contact_phone'] ?? '+15550000000'),
                            'service_name' => $updated['service_name'],
                            'scheduled_date' => $updated['scheduled_date'],
                            'scheduled_time' => $updated['scheduled_time'],
                        ],
                    ],
                    raw: ['collected_data' => $updated],
                );
            }

            $promptList = implode(', ', $missing);

            return new LlmDecision(
                replyText: "I would be glad to help schedule that. Could you please provide: {$promptList}?",
                intent: 'booking',
                raw: ['collected_data' => array_merge($updated, ['booking_in_progress' => true])],
            );
        }

        $matchedKnowledge = $this->findBestKnowledgeMatch($lower, $knowledge);

        if ($matchedKnowledge !== null) {
            return new LlmDecision(
                replyText: $matchedKnowledge['content'],
                intent: 'faq',
            );
        }

        return new LlmDecision(
            replyText: 'Hello! I can share approved clinic hours, services, and pricing, or help coordinate an appointment request. How can I assist you today?',
            intent: 'general',
        );
    }

    /**
     * The mock driver cannot choose tools; custom agents need a real model.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function chat(string $systemPrompt, array $messages, array $tools): ChatReply
    {
        throw new RuntimeException('Custom agents need an AI model. Set AI_DRIVER and its API key.');
    }

    /**
     * The mock driver has no model behind it, so callers fall back to their own heuristics.
     *
     * @return array<string, mixed>
     */
    public function completeJson(string $systemPrompt, string $userContent): array
    {
        return [];
    }

    /**
     * Detect if the patient is asking for available dates or slots.
     */
    private function isAvailabilityQuery(string $lower): bool
    {
        return Str::contains($lower, ['available', 'availability', 'slots', 'openings', 'free time']);
    }

    /**
     * Detect if the patient wants to schedule or book an appointment.
     */
    private function isBookingIntent(string $lower): bool
    {
        return Str::contains($lower, ['book', 'appointment', 'schedule', 'reserve', 'visit']);
    }

    /**
     * Extract booking fields incrementally from the user's message.
     *
     * @param  array<string, mixed>  $collected
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    private function mergeBookingDetails(array $collected, string $text, array $messages): array
    {
        $lower = Str::lower($text);

        if ($date = $this->extractDate($text)) {
            $collected['scheduled_date'] = $date;
        }

        if ($time = $this->extractTime($text)) {
            $collected['scheduled_time'] = $time;
        }

        if ($service = $this->extractService($lower)) {
            $collected['service_name'] = $service;
        }

        if ($name = $this->extractName($text)) {
            $collected['patient_name'] = $name;
        } elseif (! isset($collected['patient_name']) && count($messages) >= 3 && ! $this->isBookingIntent($lower)) {
            $clean = trim(preg_replace('/\b(tomorrow|today|at|\d{1,2}(:\d{2})?\s?(am|pm)?|\d{4}-\d{2}-\d{2})\b/i', '', $text) ?? '');
            $words = array_values(array_filter(explode(' ', preg_replace('/[^a-zA-Z\s]/', '', $clean) ?? '')));

            if (count($words) >= 1 && count($words) <= 3 && $service === null) {
                $collected['patient_name'] = implode(' ', array_map('ucfirst', $words));
            }
        }

        return $collected;
    }

    /**
     * Determine which required appointment details are still missing.
     *
     * @param  array<string, mixed>  $collected
     * @return array<int, string>
     */
    private function missingBookingFields(array $collected): array
    {
        $missing = [];

        if (empty($collected['patient_name'])) {
            $missing[] = 'your full name';
        }

        if (empty($collected['service_name'])) {
            $missing[] = 'the service or doctor (e.g. Dental Checkup or General Consultation)';
        }

        if (empty($collected['scheduled_date'])) {
            $missing[] = 'your preferred date (e.g. tomorrow or YYYY-MM-DD)';
        }

        if (empty($collected['scheduled_time'])) {
            $missing[] = 'your preferred time (e.g. 10:30 AM)';
        }

        return $missing;
    }

    /**
     * Parse ISO dates or relative keywords like today/tomorrow.
     */
    private function extractDate(string $text): ?string
    {
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $text, $matches) === 1) {
            return $matches[1];
        }

        $lower = Str::lower($text);

        if (str_contains($lower, 'tomorrow')) {
            return now()->addDay()->toDateString();
        }

        if (str_contains($lower, 'today')) {
            return now()->toDateString();
        }

        return null;
    }

    /**
     * Parse 12h or 24h time expressions into HH:MM format.
     */
    private function extractTime(string $text): ?string
    {
        if (preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b/i', $text, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) ($matches[2] ?? '0');
            $meridiem = Str::lower($matches[3]);

            if ($meridiem === 'pm' && $hour < 12) {
                $hour += 12;
            } elseif ($meridiem === 'am' && $hour === 12) {
                $hour = 0;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }

        if (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $text, $matches) === 1) {
            return sprintf('%02d:%02d', (int) $matches[1], (int) $matches[2]);
        }

        return null;
    }

    /**
     * Match common clinic service keywords.
     */
    private function extractService(string $lower): ?string
    {
        $map = [
            'dental' => 'Dental Checkup & Cleaning',
            'teeth' => 'Dental Checkup & Cleaning',
            'pediatric' => 'Pediatric Consultation',
            'child' => 'Pediatric Consultation',
            'general' => 'General Physician Consultation',
            'checkup' => 'General Physician Consultation',
            'consultation' => 'General Physician Consultation',
        ];

        foreach ($map as $keyword => $serviceName) {
            if (str_contains($lower, $keyword)) {
                return $serviceName;
            }
        }

        return null;
    }

    /**
     * Extract an explicit patient name phrase such as "my name is ...".
     */
    private function extractName(string $text): ?string
    {
        if (preg_match('/(?:my name is|i am|i\'m|name[:\s]+)\s*([A-Z][a-z]+(?:\s+[A-Z][a-z]+){0,2})/i', $text, $matches) === 1) {
            return Str::title(trim($matches[1]));
        }

        return null;
    }

    /**
     * Find the highest-scoring approved Knowledge Hub entry matching the user query.
     *
     * @param  array<int, array<string, mixed>>  $knowledge
     * @return array<string, mixed>|null
     */
    private function findBestKnowledgeMatch(string $lower, array $knowledge): ?array
    {
        $tokens = collect(preg_split('/[^a-z0-9]+/', $lower) ?: [])
            ->filter(fn (string $word): bool => strlen($word) >= 3)
            ->values();

        if ($tokens->isEmpty()) {
            return null;
        }

        $bestScore = 0;
        $bestEntry = null;

        foreach ($knowledge as $entry) {
            $haystack = Str::lower(($entry['title'] ?? '').' '.($entry['content'] ?? ''));
            $score = 0;

            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestEntry = $entry;
            }
        }

        return $bestScore > 0 ? $bestEntry : null;
    }
}
