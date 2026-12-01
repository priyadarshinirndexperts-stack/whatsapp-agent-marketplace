<?php

namespace App\Domains\Integrations\Models;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'installed_agent_id',
    'reference_code',
    'patient_name',
    'patient_phone',
    'service_name',
    'scheduled_date',
    'scheduled_time',
    'duration_minutes',
    'status',
    'source',
    'external_event_id',
    'notes',
])]
class Appointment extends Model
{
    /** @var array<int, string> */
    public const WHATSAPP_SOURCES = [
        'whatsapp_agent',
        'website_mcp',
    ];

    protected $table = 'appointments';

    /**
     * Scope appointments booked via a WhatsApp AI agent (built-in or website MCP tool).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBookedViaWhatsApp(Builder $query): Builder
    {
        return $query->whereIn('source', self::WHATSAPP_SOURCES);
    }

    /**
     * Determine whether this appointment was booked through a WhatsApp AI conversation.
     */
    public function isBookedViaWhatsApp(): bool
    {
        return in_array($this->source, self::WHATSAPP_SOURCES, true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'duration_minutes' => 'integer',
            'status' => AppointmentStatus::class,
        ];
    }

    /**
     * Business workspace for this appointment.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Agent that coordinated this appointment.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }
}
