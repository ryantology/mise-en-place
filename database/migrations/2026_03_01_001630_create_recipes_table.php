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
        // Renamed to run before print_jobs (Postgres enforces FK targets at creation).
        // Databases migrated under the old name already have this table.
        if (Schema::hasTable('recipes')) {
            return;
        }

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
