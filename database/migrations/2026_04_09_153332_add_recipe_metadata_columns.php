<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('servings')->nullable()->after('source_url');
            $table->string('prep_time')->nullable()->after('servings');
            $table->string('cook_time')->nullable()->after('prep_time');
        });

        DB::table('recipes')->whereNotNull('parsed_data')->orderBy('id')->each(function ($recipe) {
            $parsed = json_decode($recipe->parsed_data, true);

            if ($parsed) {
                DB::table('recipes')->where('id', $recipe->id)->update([
                    'servings' => $parsed['servings'] ?? null,
                    'prep_time' => $parsed['prep_time'] ?? null,
                    'cook_time' => $parsed['cook_time'] ?? null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['servings', 'prep_time', 'cook_time']);
        });
    }
};
