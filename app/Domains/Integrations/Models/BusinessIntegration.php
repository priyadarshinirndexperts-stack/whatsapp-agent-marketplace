<?php

namespace App\Domains\Integrations\Models;

use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'provider',
    'name',
    'credentials',
    'settings',
    'status',
    'last_checked_at',
])]
#[Hidden(['credentials'])]
class BusinessIntegration extends Model
{
    protected $table = 'business_integrations';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'status' => IntegrationStatus::class,
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this integration.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
