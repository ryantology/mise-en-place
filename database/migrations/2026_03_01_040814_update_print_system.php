<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_agents', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('status');
        });

        Schema::table('print_jobs', function (Blueprint $table) {
            $table->index(['print_agent_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('print_agents', function (Blueprint $table) {
            $table->dropColumn('is_default');
        });

        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropIndex(['print_agent_id', 'status']);
        });
    }
};
