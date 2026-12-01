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
        Schema::create('agent_knowledge_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installed_agent_id')->constrained('installed_agents')->cascadeOnDelete();
            $table->foreignId('knowledge_source_id')->constrained('knowledge_sources')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['installed_agent_id', 'knowledge_source_id'], 'agent_knowledge_links_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_knowledge_links');
    }
};
