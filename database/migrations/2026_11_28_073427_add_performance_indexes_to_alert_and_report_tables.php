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
        Schema::table('alerts', function (Blueprint $table) {
            $table->index(['status', 'sent_at'], 'alerts_status_sent_at_index');
            $table->index(['operator_id', 'sent_at'], 'alerts_operator_id_sent_at_index');
        });

        Schema::table('alert_recipient_reads', function (Blueprint $table) {
            $table->index(['recipient_id', 'alert_id'], 'arr_recipient_id_alert_id_index');
            $table->index(['alert_id', 'read_at'], 'arr_alert_id_read_at_index');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->index(['alert_id', 'channel', 'status'], 'notification_logs_alert_channel_status_index');
            $table->index(['recipient_id', 'channel'], 'notification_logs_recipient_channel_index');
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'reports_status_created_at_index');
            $table->index(['recipient_id', 'created_at'], 'reports_recipient_id_created_at_index');
        });

        Schema::table('access_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'access_requests_status_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_requests', function (Blueprint $table) {
            $table->dropIndex('access_requests_status_created_at_index');
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex('reports_status_created_at_index');
            $table->dropIndex('reports_recipient_id_created_at_index');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex('notification_logs_alert_channel_status_index');
            $table->dropIndex('notification_logs_recipient_channel_index');
        });

        Schema::table('alert_recipient_reads', function (Blueprint $table) {
            $table->dropIndex('arr_recipient_id_alert_id_index');
            $table->dropIndex('arr_alert_id_read_at_index');
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropIndex('alerts_status_sent_at_index');
            $table->dropIndex('alerts_operator_id_sent_at_index');
        });
    }
};
