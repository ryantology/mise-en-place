<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add new printer connection columns to print_agents
        Schema::table('print_agents', function (Blueprint $table) {
            $table->string('ip_address')->default('')->after('name');
            $table->unsignedInteger('port')->default(9100)->after('ip_address');
            $table->unsignedInteger('paper_width')->default(80)->after('port');
        });

        // 2. Drop agent-specific columns from print_agents
        Schema::table('print_agents', function (Blueprint $table) {
            $table->dropUnique(['api_token']);
            $table->dropColumn(['api_token', 'status', 'last_seen_at']);
        });

        // 3. Drop the composite index and foreign key on print_jobs before renaming
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropIndex(['print_agent_id', 'status']);
            $table->dropForeign(['print_agent_id']);
        });

        // 4. Rename print_agents table to printers
        Schema::rename('print_agents', 'printers');

        // 5. Rename print_agent_id to printer_id and re-add constraints
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->renameColumn('print_agent_id', 'printer_id');
        });

        Schema::table('print_jobs', function (Blueprint $table) {
            $table->foreign('printer_id')->references('id')->on('printers')->nullOnDelete();
            $table->index(['printer_id', 'status']);
        });
    }

    public function down(): void
    {
        // 1. Drop constraints on print_jobs
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropIndex(['printer_id', 'status']);
            $table->dropForeign(['printer_id']);
        });

        // 2. Rename printer_id back to print_agent_id
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->renameColumn('printer_id', 'print_agent_id');
        });

        // 3. Rename printers table back to print_agents
        Schema::rename('printers', 'print_agents');

        // 4. Re-add foreign key and composite index on print_jobs
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->foreign('print_agent_id')->references('id')->on('print_agents')->nullOnDelete();
            $table->index(['print_agent_id', 'status']);
        });

        // 5. Re-add agent-specific columns to print_agents
        Schema::table('print_agents', function (Blueprint $table) {
            $table->string('api_token', 64)->default('')->after('name');
            $table->string('status')->default('offline')->after('api_token');
            $table->timestamp('last_seen_at')->nullable()->after('status');
        });

        // 6. Restore unique index on api_token (separate call for SQLite compatibility)
        Schema::table('print_agents', function (Blueprint $table) {
            $table->unique('api_token');
        });

        // 7. Drop printer connection columns from print_agents
        Schema::table('print_agents', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'port', 'paper_width']);
        });
    }
};
