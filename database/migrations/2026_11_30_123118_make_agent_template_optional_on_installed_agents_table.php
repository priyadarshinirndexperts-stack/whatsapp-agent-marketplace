<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Custom agents are built by the client and have no marketplace template.
        Schema::table('installed_agents', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_template_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('installed_agents', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_template_id')->nullable(false)->change();
        });
    }
};
