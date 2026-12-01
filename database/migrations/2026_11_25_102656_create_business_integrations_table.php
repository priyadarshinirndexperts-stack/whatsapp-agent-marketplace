<?php

use App\Domains\Integrations\Enums\IntegrationStatus;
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
        Schema::create('business_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('name');
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 32)->default(IntegrationStatus::Connected->value)->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'provider'], 'biz_integrations_provider_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_integrations');
    }
};
