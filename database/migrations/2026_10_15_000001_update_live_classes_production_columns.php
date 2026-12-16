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
        Schema::table('live_classes', function (Blueprint $table) {
            // Support 'youtube_live' and future meeting providers without MySQL ENUM truncation
            $table->string('platform', 32)->default('google_meet')->change();
            // Widen URL & reason columns to match request validation limits (Teams links frequently exceed 255 chars)
            $table->string('meeting_url', 1000)->nullable()->change();
            $table->string('recording_url', 1000)->nullable()->change();
            $table->string('cancellation_reason', 500)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->string('platform', 32)->default('google_meet')->change();
            $table->string('meeting_url', 255)->nullable()->change();
            $table->string('recording_url', 255)->nullable()->change();
            $table->string('cancellation_reason', 255)->nullable()->change();
        });
    }
};
