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
        Schema::table('message_templates', function (Blueprint $table) {
            $table->foreignId('whatsapp_account_id')->nullable()->after('business_id')->constrained('whatsapp_accounts')->nullOnDelete();
            $table->string('meta_category', 20)->default('UTILITY')->after('body');
            $table->string('meta_template_id', 64)->nullable()->after('meta_category')->index();
            $table->string('meta_status', 20)->nullable()->after('meta_template_id')->index();
            $table->text('meta_rejection_reason')->nullable()->after('meta_status');
            $table->timestamp('meta_submitted_at')->nullable()->after('meta_rejection_reason');
            $table->timestamp('meta_status_updated_at')->nullable()->after('meta_submitted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_account_id');
            $table->dropIndex(['meta_template_id']);
            $table->dropIndex(['meta_status']);
            $table->dropColumn([
                'meta_category',
                'meta_template_id',
                'meta_status',
                'meta_rejection_reason',
                'meta_submitted_at',
                'meta_status_updated_at',
            ]);
        });
    }
};
