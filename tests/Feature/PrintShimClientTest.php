<?php

namespace Tests\Feature;

use App\Exceptions\PrintShimException;
use App\Models\Printer;
use App\Services\PrintShimClient;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrintShimClientTest extends TestCase
{
    private const SHIM_URL = 'https://receipt-printer.example.com';

    private const SHIM_TOKEN = 'shim-token-value';

    private const ACCESS_SECRET = 'access-secret-value';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makePrinter(array $overrides = []): Printer
    {
        return new Printer(array_merge([
            'name' => 'Kitchen Printer',
            'endpoint_url' => self::SHIM_URL,
            'shim_token' => self::SHIM_TOKEN,
            'cf_access_client_id' => 'access-client-id.access',
            'cf_access_client_secret' => self::ACCESS_SECRET,
        ], $overrides));
    }

    public function test_print_posts_bytes_with_bearer_and_access_headers(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response(['ok' => true])]);
        $receipt = "\x1b@Hello\x1dV\x00";

        (new PrintShimClient)->print($this->makePrinter(), $receipt);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::SHIM_URL.'/print'
            && $request->body() === $receipt
            && $request->hasHeader('Content-Type', 'application/octet-stream')
            && $request->hasHeader('Authorization', 'Bearer '.self::SHIM_TOKEN)
            && $request->hasHeader('CF-Access-Client-Id', 'access-client-id.access')
            && $request->hasHeader('CF-Access-Client-Secret', self::ACCESS_SECRET));
    }

    public function test_access_headers_are_omitted_when_not_configured(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response(['ok' => true])]);

        (new PrintShimClient)->print($this->makePrinter([
            'cf_access_client_id' => null,
            'cf_access_client_secret' => null,
        ]), 'receipt');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.self::SHIM_TOKEN)
            && ! $request->hasHeader('CF-Access-Client-Id')
            && ! $request->hasHeader('CF-Access-Client-Secret'));
    }

    /**
     * @return array<string, array{Closure|PromiseInterface, string}>
     */
    public static function failures(): array
    {
        return [
            'shim rejects token' => [Factory::response(['error' => 'unauthorized'], 401), 'Print shim rejected the credentials'],
            'cloudflare access forbids' => [Factory::response('<html>Forbidden</html>', 403), 'Print shim rejected the credentials'],
            'cloudflare access login redirect' => [
                Factory::response('', 302, ['Location' => 'https://example.cloudflareaccess.com/cdn-cgi/access/login']),
                'Print shim rejected the credentials',
            ],
            'printer unreachable' => [Factory::response(['error' => 'printer unreachable'], 502), 'Printer is offline'],
            'printer write timed out' => [Factory::response(['error' => 'timeout'], 504), 'Printer did not respond'],
            'receipt too large' => [Factory::response(['error' => 'too large'], 413), 'Receipt is too large for the print shim'],
            'unexpected status' => [Factory::response(['error' => 'boom'], 500), 'Print failed (HTTP 500)'],
            'shim unreachable' => [Factory::failedConnection(), 'Could not reach the print shim. Is the Pi online?'],
        ];
    }

    #[DataProvider('failures')]
    public function test_print_failures_become_clear_messages(Closure|PromiseInterface $response, string $expectedMessage): void
    {
        Http::fake(['receipt-printer.example.com/*' => $response]);

        try {
            (new PrintShimClient)->print($this->makePrinter(), 'receipt');
            $this->fail('Expected PrintShimException was not thrown');
        } catch (PrintShimException $exception) {
            $this->assertSame($expectedMessage, $exception->getMessage());
            $this->assertStringNotContainsString(self::SHIM_TOKEN, $exception->getMessage());
            $this->assertStringNotContainsString(self::ACCESS_SECRET, $exception->getMessage());
        }
    }

    public function test_print_fails_without_http_call_when_shim_settings_are_missing(): void
    {
        Http::fake();

        foreach (['endpoint_url', 'shim_token'] as $missingField) {
            try {
                (new PrintShimClient)->print($this->makePrinter([$missingField => null]), 'receipt');
                $this->fail("Expected PrintShimException when {$missingField} is missing");
            } catch (PrintShimException $exception) {
                $this->assertStringContainsString('missing its print shim settings', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_status_reports_online_and_reachable(): void
    {
        Http::fake(['receipt-printer.example.com/status' => Http::response([
            'ok' => true,
            'printer_reachable' => true,
            'version' => '1.0.0',
        ])]);

        $status = (new PrintShimClient)->status($this->makePrinter());

        $this->assertSame(['online' => true, 'printer_reachable' => true, 'message' => null], $status);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === self::SHIM_URL.'/status'
            && $request->hasHeader('Authorization', 'Bearer '.self::SHIM_TOKEN)
            && $request->hasHeader('CF-Access-Client-Secret', self::ACCESS_SECRET));
    }

    public function test_status_reports_printer_unreachable_while_shim_is_online(): void
    {
        Http::fake(['receipt-printer.example.com/status' => Http::response([
            'ok' => true,
            'printer_reachable' => false,
            'version' => '1.0.0',
        ])]);

        $status = (new PrintShimClient)->status($this->makePrinter());

        $this->assertTrue($status['online']);
        $this->assertFalse($status['printer_reachable']);
    }

    public function test_status_reports_offline_on_connection_failure(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::failedConnection()]);

        $status = (new PrintShimClient)->status($this->makePrinter());

        $this->assertFalse($status['online']);
        $this->assertFalse($status['printer_reachable']);
        $this->assertSame('Could not reach the print shim. Is the Pi online?', $status['message']);
    }

    public function test_status_reports_rejected_credentials(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response('<html>Forbidden</html>', 403)]);

        $status = (new PrintShimClient)->status($this->makePrinter());

        $this->assertFalse($status['online']);
        $this->assertSame('Print shim rejected the credentials', $status['message']);
    }

    public function test_status_reports_unexpected_response_for_non_shim_page(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response('<html>Sign in</html>', 200)]);

        $status = (new PrintShimClient)->status($this->makePrinter());

        $this->assertFalse($status['online']);
        $this->assertFalse($status['printer_reachable']);
        $this->assertSame('Unexpected response from the print shim', $status['message']);
    }

    public function test_status_reports_offline_without_http_call_when_shim_settings_are_missing(): void
    {
        Http::fake();

        $status = (new PrintShimClient)->status($this->makePrinter(['shim_token' => null]));

        $this->assertFalse($status['online']);
        $this->assertStringContainsString('missing its print shim settings', $status['message']);
        Http::assertNothingSent();
    }
}
