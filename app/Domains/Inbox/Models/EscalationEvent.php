<?php

namespace App\Domains\Inbox\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_id',
    'triggered_by',
    'user_id',
    'from_mode',
    'to_mode',
    'reason',
])]
class EscalationEvent extends Model
{
    protected $table = 'escalation_events';

    /**
     * Conversation whose handling mode changed.
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * Staff member involved in the handover, if triggered by human action.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
