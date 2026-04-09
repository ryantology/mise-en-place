<?php

namespace App\Models;

use App\Enums\PrintJobSection;
use App\Enums\PrintJobStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    protected $fillable = [
        'recipe_id',
        'printer_id',
        'status',
        'section',
        'requested_at',
        'completed_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'status' => PrintJobStatus::class,
            'section' => PrintJobSection::class,
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
