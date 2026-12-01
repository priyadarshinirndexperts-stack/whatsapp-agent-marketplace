<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $extraSlugs = [
            'ecommerce-order-support-agent',
            'education-admissions-agent',
            'hospitality-concierge-agent',
            'local-service-booking-agent',
        ];

        DB::table('agent_templates')
            ->whereIn('slug', $extraSlugs)
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('installed_agents')
                    ->whereColumn('installed_agents.agent_template_id', 'agent_templates.id');
            })
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
