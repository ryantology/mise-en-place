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
        'shim_token_generated',
        'relay_set_up_at',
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
            'shim_token_generated' => 'boolean',
            'relay_set_up_at' => 'datetime',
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

    /**
     * @return HasMany<RelaySetupLink, $this>
     */
    public function setupLinks(): HasMany
    {
        return $this->hasMany(RelaySetupLink::class);
    }
}
