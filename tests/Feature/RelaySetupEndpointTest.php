<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Services\RelaySetupService;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RelaySetupEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const string NOT_FOUND_MESSAGE = 'Setup link is invalid, expired, or already used.';

    private Printer $printer;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('relay-setup|127.0.0.1');

        $this->printer = Printer::create([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'relay-token-value',
            'paper_width' => 80,
        ]);
    }

    private function issueCode(): string
    {
        $command = app(RelaySetupService::class)->issue($this->printer)['command'];
        $this->assertSame(1, preg_match('#/relay-setup/([A-Za-z0-9]{40})$#', $command, $matches));

        return $matches[1];
    }

    public function test_valid_code_returns_token_without_caching(): void
    {
        $code = $this->issueCode();

        $response = $this->postJson(route('relay-setup.redeem', $code));

        $response->assertOk()->assertExactJson(['token' => 'relay-token-value']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_used_expired_and_unknown_codes_are_not_found(): void
    {
        $usedCode = $this->issueCode();
        $this->postJson(route('relay-setup.redeem', $usedCode))->assertOk();

        $expiredCode = $this->issueCode();
        $this->travel(16)->minutes();

        foreach ([$usedCode, $expiredCode, str_repeat('a', 40)] as $code) {
            $this->postJson(route('relay-setup.redeem', $code))
                ->assertNotFound()
                ->assertExactJson(['error' => self::NOT_FOUND_MESSAGE]);
        }
    }

    public function test_link_for_deleted_printer_is_not_found(): void
    {
        $code = $this->issueCode();
        $this->printer->delete();

        $this->postJson(route('relay-setup.redeem', $code))
            ->assertNotFound()
            ->assertExactJson(['error' => self::NOT_FOUND_MESSAGE]);
    }

    public function test_get_is_not_allowed(): void
    {
        $code = $this->issueCode();

        $this->get('/relay-setup/'.$code)->assertStatus(405);

        $this->postJson(route('relay-setup.redeem', $code))->assertOk();
    }

    public function test_setup_endpoint_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson(route('relay-setup.redeem', str_repeat('a', 40)))->assertNotFound();
        }

        $this->postJson(route('relay-setup.redeem', str_repeat('a', 40)))->assertStatus(429);
    }

    public function test_setup_endpoint_is_exempt_from_csrf_but_other_posts_are_not(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->post('/relay-setup/'.$this->issueCode())->assertOk();
        $this->post('/logout')->assertStatus(419);
    }
}
