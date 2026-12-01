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
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_version_id')->constrained('knowledge_versions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            $table->json('embedding');
            $table->string('embedding_model', 80);
            $table->timestamps();

            $table->unique(['knowledge_version_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
    }
};
