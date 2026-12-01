<?php

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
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
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->string('waba_id', 64)->index();
            $table->string('phone_number_id', 64)->unique();
            $table->string('display_phone_number', 64)->nullable();
            $table->string('verified_name')->nullable();
            $table->text('access_token');
            $table->string('status', 32)->default(WhatsAppAccountStatus::Pending->value);
            $table->timestamp('last_verified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_accounts');
    }
};
