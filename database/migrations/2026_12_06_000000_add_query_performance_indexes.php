<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // user_logs: filters on logged_at, activity, actor_role
        Schema::table('user_logs', function (Blueprint $table) {
            $table->index('logged_at', 'user_logs_logged_at_index');
            $table->index('activity', 'user_logs_activity_index');
            $table->index('actor_role', 'user_logs_actor_role_index');
        });

        // masterlists: role filter used on every list + count query
        Schema::table('masterlists', function (Blueprint $table) {
            $table->index('role', 'masterlists_role_index');
        });

        // recipients: role and status filters used on every list + count query
        Schema::table('recipients', function (Blueprint $table) {
            $table->index('role', 'recipients_role_index');
            $table->index('status', 'recipients_status_index');
        });

        // notification_logs: year-scoped analytics filters on channel + created_at
        // (channel,created_at) composite already exists; add (channel,status,created_at)
        // so the year-filtered delivery-metrics clones only need this one index.
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->index(['channel', 'status', 'created_at'], 'notification_logs_channel_status_created_at_index');
        });

        // alert_recipient_reads: acknowledged_via groupBy used in acknowledgeVia()
        Schema::table('alert_recipient_reads', function (Blueprint $table) {
            $table->index('acknowledged_via', 'arr_acknowledged_via_index');
        });

        // alerts: year-scoped sent_at used in alertChannel()
        Schema::table('alerts', function (Blueprint $table) {
            $table->index('sent_at', 'alerts_sent_at_index');
        });

        // reports: handled_by_operator_id groupBy used in operatorPerformance()
        Schema::table('reports', function (Blueprint $table) {
            $table->index('handled_by_operator_id', 'reports_handled_by_operator_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex('reports_handled_by_operator_id_index');
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropIndex('alerts_sent_at_index');
        });

        Schema::table('alert_recipient_reads', function (Blueprint $table) {
            $table->dropIndex('arr_acknowledged_via_index');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex('notification_logs_channel_status_created_at_index');
        });

        Schema::table('recipients', function (Blueprint $table) {
            $table->dropIndex('recipients_role_index');
            $table->dropIndex('recipients_status_index');
        });

        Schema::table('masterlists', function (Blueprint $table) {
            $table->dropIndex('masterlists_role_index');
        });

        Schema::table('user_logs', function (Blueprint $table) {
            $table->dropIndex('user_logs_logged_at_index');
            $table->dropIndex('user_logs_activity_index');
            $table->dropIndex('user_logs_actor_role_index');
        });
    }
};
