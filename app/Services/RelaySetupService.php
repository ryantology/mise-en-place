<?php

namespace App\Services;

use App\Models\Printer;
use App\Models\RelaySetupLink;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RelaySetupService
{
    /**
     * Generate a new relay token.
     */
    public function generateToken(): string
    {
        return Str::random(48);
    }

    /**
     * Issue a single-use setup link for the printer and return the install command.
     *
     * Earlier unused links for the printer stop working. The plain code exists
     * only in the returned command.
     *
     * @return array{command: string, expires_at: CarbonInterface}
     */
    public function issue(Printer $printer): array
    {
        $code = Str::random(40);
        $expiresAt = now()->addMinutes(RelaySetupLink::LIFETIME_MINUTES);

        DB::transaction(function () use ($printer, $code, $expiresAt) {
            // Serialize with other issues and redemptions for this printer.
            // SQLite ignores row locks; Postgres in production honors them.
            Printer::query()->whereKey($printer->getKey())->lockForUpdate()->first();

            $printer->setupLinks()
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            $printer->setupLinks()->create([
                'code_hash' => RelaySetupLink::hashCode($code),
                'expires_at' => $expiresAt,
            ]);
        });

        $setupUrl = rtrim((string) config('app.url'), '/').'/relay-setup/'.$code;

        return [
            'command' => 'curl -fsSL '.config('services.receipt_relay.install_url').' | sudo sh -s -- --setup '.$setupUrl,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Redeem a setup code and return the printer's relay token.
     *
     * Returns null when the code is unknown, used, expired, or its printer is gone.
     */
    public function redeem(string $code): ?string
    {
        return DB::transaction(function () use ($code) {
            $link = RelaySetupLink::query()
                ->where('code_hash', RelaySetupLink::hashCode($code))
                ->lockForUpdate()
                ->first();

            if ($link === null || ! $link->isUsable()) {
                return null;
            }

            $printer = $link->printer;

            if ($printer === null) {
                return null;
            }

            $link->forceFill(['used_at' => now()])->save();
            $printer->forceFill(['relay_set_up_at' => now()])->save();

            return $printer->shim_token;
        });
    }
}
