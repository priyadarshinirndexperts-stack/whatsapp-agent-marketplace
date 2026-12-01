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
        Schema::table('website_knowledge_imports', function (Blueprint $table) {
            $table->json('failed_pages')->nullable()->after('entries_created');
            $table->json('retry_urls')->nullable()->after('failed_pages');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('website_knowledge_imports', function (Blueprint $table) {
            $table->dropColumn(['failed_pages', 'retry_urls']);
        });
    }
};
