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
        Schema::table('events', function (Blueprint $table) {
            $table->index(['status', 'created_at', 'event_start_date'], 'idx_events_status_created_start');
        });

        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->index(['event_id', 'is_active', 'price'], 'idx_tc_event_active_price');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['tenant_id', 'updated_at'], 'idx_tx_tenant_updated');
            $table->index(['payment_status', 'created_at'], 'idx_tx_status_created');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->index(['tenant_id', 'status', 'created_at'], 'idx_tickets_tenant_status_created');
        });

        Schema::table('gate_logs', function (Blueprint $table) {
            $table->index(['tenant_id', 'type', 'scanned_at'], 'idx_gate_logs_tenant_type_scanned');
            $table->index(['type', 'scanned_at'], 'idx_gate_logs_type_scanned');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('idx_events_status_created_start');
        });

        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->dropIndex('idx_tc_event_active_price');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('idx_tx_tenant_updated');
            $table->dropIndex('idx_tx_status_created');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('idx_tickets_tenant_status_created');
        });

        Schema::table('gate_logs', function (Blueprint $table) {
            $table->dropIndex('idx_gate_logs_tenant_type_scanned');
            $table->dropIndex('idx_gate_logs_type_scanned');
        });
    }
};
