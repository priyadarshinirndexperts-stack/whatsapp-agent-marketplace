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
        Schema::create('agent_tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mcp_connection_id')->constrained('mcp_connections')->cascadeOnDelete();
            $table->string('name', 128);
            $table->text('description')->nullable();
            $table->json('input_schema');
            $table->string('schema_hash', 64);
            $table->boolean('is_enabled')->default(false);
            $table->string('kind', 16);
            $table->string('date_argument', 128)->nullable();
            $table->string('time_argument', 128)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->timestamps();

            $table->unique(['mcp_connection_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_tools');
    }
};
