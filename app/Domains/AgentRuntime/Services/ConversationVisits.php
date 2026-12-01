<?php

namespace App\Domains\AgentRuntime\Services;

use App\Domains\Inbox\Models\Message;

/**
 * Tells an agent when a customer has come back after a break, so details from an earlier visit are confirmed
 * instead of being reused. Shared by custom and marketplace agents.
 */
class ConversationVisits
{
    /** A gap this long between messages means the customer has come back for a new visit. */
    public const NEW_VISIT_AFTER_HOURS = 6;

    /**
     * A warning for the agent's instructions, or an empty string when the conversation has had no long break.
     */
    public function earlierVisitNote(?int $conversationId, string $timezone): string
    {
        if ($conversationId === null) {
            return '';
        }

        $times = Message::query()
            ->where('conversation_id', $conversationId)
            ->reorder('id', 'desc')
            ->limit(max(1, (int) config('ai.memory_messages', 50)) + 1)
            ->pluck('created_at')
            ->filter()
            ->values();

        foreach ($times as $index => $time) {
            $earlier = $times->get($index + 1);

            if ($earlier !== null && $earlier->diffInHours($time) >= self::NEW_VISIT_AFTER_HOURS) {
                $since = $time->copy()->setTimezone($timezone)->format('l, Y-m-d H:i');

                return "\nThe customer came back on {$since} after a break. Messages before that are from an earlier visit: "
                    ."do not reuse dates, times, services or other request details from them unless the customer repeats or confirms them now. Ask instead.\n";
            }
        }

        return '';
    }
}
