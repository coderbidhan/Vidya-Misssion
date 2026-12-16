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
        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'is_active'], 'idx_users_role_active');
            $table->index(['role', 'trial_ends_at'], 'idx_users_role_trial_ends');
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->index(['user_id', 'payment_status', 'ends_at'], 'idx_usub_user_status_ends');
            $table->index(['payment_status', 'starts_at', 'ends_at'], 'idx_usub_status_window');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->index(['is_active', 'sort_order'], 'idx_subjects_active_sort');
        });

        Schema::table('chapters', function (Blueprint $table) {
            $table->index(['subject_id', 'is_active', 'class_level', 'sort_order'], 'idx_chapters_sub_active_lvl_sort');
            $table->index(['class_level', 'is_active'], 'idx_chapters_lvl_active');
        });

        Schema::table('recorded_classes', function (Blueprint $table) {
            $table->index(['chapter_id', 'is_active'], 'idx_rec_chapter_active');
        });

        Schema::table('notes', function (Blueprint $table) {
            $table->index(['chapter_id', 'is_active'], 'idx_notes_chapter_active');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->index(['chapter_id', 'is_active'], 'idx_tests_chapter_active');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->index(['test_id', 'sort_order'], 'idx_questions_test_sort');
        });

        Schema::table('live_classes', function (Blueprint $table) {
            $table->index(['is_published', 'status', 'scheduled_at'], 'idx_lc_pub_status_sched');
            $table->index(['chapter_id', 'is_published', 'scheduled_at'], 'idx_lc_chap_pub_sched');
            $table->index(['class_level', 'is_published', 'status'], 'idx_lc_lvl_pub_status');
            $table->index(['teacher_id', 'status', 'scheduled_at'], 'idx_lc_teacher_status_sched');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['is_active', 'price'], 'idx_subs_active_price');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['user_id', 'read_at', 'created_at'], 'idx_notif_user_read_created');
        });

        Schema::table('test_attempts', function (Blueprint $table) {
            $table->index(['test_id', 'is_passed'], 'idx_attempts_test_passed');
            $table->index(['user_id', 'test_id'], 'idx_attempts_user_test');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_role_active');
            $table->dropIndex('idx_users_role_trial_ends');
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropIndex('idx_usub_user_status_ends');
            $table->dropIndex('idx_usub_status_window');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropIndex('idx_subjects_active_sort');
        });

        Schema::table('chapters', function (Blueprint $table) {
            $table->dropIndex('idx_chapters_sub_active_lvl_sort');
            $table->dropIndex('idx_chapters_lvl_active');
        });

        Schema::table('recorded_classes', function (Blueprint $table) {
            $table->dropIndex('idx_rec_chapter_active');
        });

        Schema::table('notes', function (Blueprint $table) {
            $table->dropIndex('idx_notes_chapter_active');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropIndex('idx_tests_chapter_active');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex('idx_questions_test_sort');
        });

        Schema::table('live_classes', function (Blueprint $table) {
            $table->dropIndex('idx_lc_pub_status_sched');
            $table->dropIndex('idx_lc_chap_pub_sched');
            $table->dropIndex('idx_lc_lvl_pub_status');
            $table->dropIndex('idx_lc_teacher_status_sched');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex('idx_subs_active_price');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('idx_notif_user_read_created');
        });

        Schema::table('test_attempts', function (Blueprint $table) {
            $table->dropIndex('idx_attempts_test_passed');
            $table->dropIndex('idx_attempts_user_test');
        });
    }
};
