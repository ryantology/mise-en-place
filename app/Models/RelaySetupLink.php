<?php

namespace App\Models;

use Database\Factories\RelaySetupLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RelaySetupLink extends Model
{
    /** @use HasFactory<RelaySetupLinkFactory> */
    use HasFactory;

    /**
     * How long a setup link stays valid after it is issued.
     */
    public const int LIFETIME_MINUTES = 15;

    /**
     * The attributes that are mass assignable. Note that used_at also marks links
     * voided when a newer command or token change replaced them.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code_hash',
        'expires_at',
        'used_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * Hash a plain setup code for storage and lookup.
     */
    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }

    /**
     * Whether the link has not been used and has not expired.
     */
    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
