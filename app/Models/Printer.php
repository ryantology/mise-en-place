<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'endpoint_url',
        'shim_token',
        'cf_access_client_id',
        'cf_access_client_secret',
        'paper_width',
        'condensed',
        'is_default',
    ];

    protected $hidden = [
        'shim_token',
        'cf_access_client_secret',
    ];

    protected function casts(): array
    {
        return [
            'shim_token' => 'encrypted',
            'cf_access_client_secret' => 'encrypted',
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
