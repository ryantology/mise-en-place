<?php

namespace App\Services;

use App\Exceptions\PrintShimException;
use App\Models\Printer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Sends raw ESC/POS receipts to a printer's home print shim over HTTPS,
 * through its Cloudflare Tunnel and optional Cloudflare Access service token.
 */
class PrintShimClient
{
    private const MISSING_SETTINGS_MESSAGE = 'This printer is missing its print shim settings. Edit it on the Printers page.';

    private const UNREACHABLE_MESSAGE = 'Could not reach the print shim. Is the Pi online?';

    private const UNEXPECTED_RESPONSE_MESSAGE = 'Unexpected response from the print shim';

    private const REJECTED_CREDENTIALS_MESSAGE = 'Print shim rejected the credentials';

    /**
     * Send a rendered receipt to the printer's shim.
     *
     * @throws PrintShimException with a user-facing message
     */
    public function print(Printer $printer, string $receipt): void
    {
        try {
            $response = $this->request($printer)
                ->withBody($receipt, 'application/octet-stream')
                ->post($printer->endpoint_url.'/print');
        } catch (ConnectionException) {
            throw new PrintShimException(self::UNREACHABLE_MESSAGE);
        }

        if ($response->successful()) {
            return;
        }

        throw new PrintShimException($this->failureMessage($response));
    }

    /**
     * Check whether the shim and its printer are reachable. Never throws.
     *
     * @return array{online: bool, printer_reachable: bool, message: ?string}
     */
    public function status(Printer $printer): array
    {
        try {
            $response = $this->request($printer)->get($printer->endpoint_url.'/status');
        } catch (PrintShimException $exception) {
            return $this->offline($exception->getMessage());
        } catch (ConnectionException) {
            return $this->offline(self::UNREACHABLE_MESSAGE);
        }

        if (! $response->successful()) {
            return $this->offline($this->failureMessage($response));
        }

        if (! is_array($response->json()) || ! array_key_exists('ok', $response->json())) {
            return $this->offline(self::UNEXPECTED_RESPONSE_MESSAGE);
        }

        return [
            'online' => $response->json('ok') === true,
            'printer_reachable' => $response->json('printer_reachable') === true,
            'message' => null,
        ];
    }

    /**
     * Build an authenticated request to the shim. Redirects are not followed,
     * so a Cloudflare Access login redirect surfaces as a credentials failure.
     *
     * @throws PrintShimException when the printer has no shim settings (legacy rows)
     */
    private function request(Printer $printer): PendingRequest
    {
        if (blank($printer->endpoint_url) || blank($printer->shim_token)) {
            throw new PrintShimException(self::MISSING_SETTINGS_MESSAGE);
        }

        $accessHeaders = filled($printer->cf_access_client_id)
            ? [
                'CF-Access-Client-Id' => $printer->cf_access_client_id,
                'CF-Access-Client-Secret' => (string) $printer->cf_access_client_secret,
            ]
            : [];

        return Http::withToken($printer->shim_token)
            ->withHeaders($accessHeaders)
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * Map an unsuccessful shim or Cloudflare Access response to a user-facing message.
     */
    private function failureMessage(Response $response): string
    {
        $status = $response->status();

        return match (true) {
            $response->redirect(), $status === 401, $status === 403 => self::REJECTED_CREDENTIALS_MESSAGE,
            $status === 413 => 'Receipt is too large for the print shim',
            $status === 502 => 'Printer is offline',
            $status === 504 => 'Printer did not respond',
            default => "Print failed (HTTP {$status})",
        };
    }

    /**
     * @return array{online: bool, printer_reachable: bool, message: string}
     */
    private function offline(string $message): array
    {
        return ['online' => false, 'printer_reachable' => false, 'message' => $message];
    }
}
