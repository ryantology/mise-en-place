<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $fillable = [
        'title',
        'source_url',
        'servings',
        'prep_time',
        'cook_time',
        'original_html',
        'raw_text',
        'parsed_data',
        'shopping_list',
        'mise_en_place',
        'cooking_steps',
    ];

    protected $hidden = [
        'parsed_data',
        'original_html',
        'raw_text',
    ];

    protected function casts(): array
    {
        return [
            'parsed_data' => 'array',
            'shopping_list' => 'array',
            'mise_en_place' => 'array',
            'cooking_steps' => 'array',
        ];
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
