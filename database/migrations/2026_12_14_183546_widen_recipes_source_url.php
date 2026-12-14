<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recipe URLs can exceed 255 characters. SQLite never enforced the limit,
     * but Postgres does, so long URLs would fail to save or import.
     */
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->text('source_url')->nullable()->change();
        });
    }

    /**
     * One-way in practice: narrowing back fails on Postgres once a longer URL is stored.
     */
    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('source_url')->nullable()->change();
        });
    }
};
