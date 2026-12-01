<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renamed to run before print_jobs (Postgres enforces FK targets at creation).
     * Databases migrated under the old name already have this table, so the
     * migration is skipped there. A skipped migration is not recorded, so a
     * rollback can never drop a recipes table this migration did not create.
     */
    public function shouldRun(): bool
    {
        return ! Schema::hasTable('recipes');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('source_url')->nullable();
            $table->longText('original_html')->nullable();
            $table->longText('raw_text')->nullable();
            $table->json('parsed_data')->nullable();
            $table->json('shopping_list')->nullable();
            $table->json('mise_en_place')->nullable();
            $table->json('cooking_steps')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recipes');
    }
};
