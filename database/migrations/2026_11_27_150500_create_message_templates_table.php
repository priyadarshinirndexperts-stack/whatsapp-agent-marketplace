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
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 40)->index();
            $table->string('industry', 120)->nullable();
            $table->string('language', 20)->default('en_US');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_prebuilt')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'category', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
