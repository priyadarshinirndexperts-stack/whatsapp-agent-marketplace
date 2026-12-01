<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Agents outside the launch focus (clinics and real estate) stay listed as "Coming soon" but cannot be installed.
     *
     * @var array<int, string>
     */
    private array $comingSoonSlugs = [
        'ecommerce-order-support-agent',
        'education-admissions-agent',
        'hospitality-concierge-agent',
        'local-service-booking-agent',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('agent_templates')
            ->whereIn('slug', $this->comingSoonSlugs)
            ->update(['is_active' => false, 'updated_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('agent_templates')
            ->whereIn('slug', $this->comingSoonSlugs)
            ->update(['is_active' => true, 'updated_at' => now()]);
    }
};
