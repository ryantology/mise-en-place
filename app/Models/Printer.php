<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'ip_address',
        'port',
        'paper_width',
        'condensed',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'paper_width' => 'integer',
            'condensed' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
