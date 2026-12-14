<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\RelaySetupLink;
use App\Services\RelaySetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelaySetupServiceTest extends TestCase
{
    use RefreshDatabase;

    private const string INSTALL_URL = 'https://raw.githubusercontent.com/ryantology/receipt-relay/main/install.sh';

    private RelaySetupService $service;

    private Printer $printer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RelaySetupService;
        $this->printer = Printer::create([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'relay-token-value',
            'paper_width' => 80,
        ]);
    }

    private function codeFromCommand(string $command): string
    {
        $this->assertSame(1, preg_match('#/relay-setup/([A-Za-z0-9]{40})$#', $command, $matches));

        return $matches[1];
    }

    public function test_issue_returns_command_and_stores_only_a_hash(): void
    {
        config(['app.url' => 'https://mise-en-place.example.com']);

        $result = $this->service->issue($this->printer);

        $code = $this->codeFromCommand($result['command']);
        $this->assertSame(
            'curl -fsSL '.self::INSTALL_URL.' | sudo sh -s -- --setup https://mise-en-place.example.com/relay-setup/'.$code,
            $result['command'],
        );

        $link = $this->printer->setupLinks()->sole();
        $this->assertSame(hash('sha256', $code), $link->code_hash);
        $this->assertStringNotContainsString($code, json_encode($link->getAttributes()));
        $this->assertSame($result['expires_at']->getTimestamp(), $link->expires_at->getTimestamp());
    }

    public function test_command_uses_app_url(): void
    {
        config(['app.url' => 'https://mise-en-place.example.com/']);

        $result = $this->service->issue($this->printer);

        $this->assertStringContainsString('https://mise-en-place.example.com/relay-setup/', $result['command']);
    }

    public function test_redeem_returns_token_once(): void
    {
        $code = $this->codeFromCommand($this->service->issue($this->printer)['command']);

        $this->assertSame('relay-token-value', $this->service->redeem($code));
        $this->assertNotNull($this->printer->fresh()->relay_set_up_at);
        $this->assertNull($this->service->redeem($code));
    }

    public function test_expired_link_is_not_redeemable(): void
    {
        $code = $this->codeFromCommand($this->service->issue($this->printer)['command']);

        $this->travel(15)->minutes();
        $this->travel(1)->seconds();

        $this->assertNull($this->service->redeem($code));
        $this->assertNull($this->printer->fresh()->relay_set_up_at);
    }

    public function test_new_link_voids_earlier_unused_links(): void
    {
        $firstCode = $this->codeFromCommand($this->service->issue($this->printer)['command']);
        $secondCode = $this->codeFromCommand($this->service->issue($this->printer)['command']);

        $this->assertNull($this->service->redeem($firstCode));
        $this->assertSame('relay-token-value', $this->service->redeem($secondCode));
        $this->assertSame(2, RelaySetupLink::count());
    }

    public function test_printer_without_token_leaves_link_unused(): void
    {
        $this->printer->update(['shim_token' => null]);
        $code = $this->codeFromCommand($this->service->issue($this->printer)['command']);

        $this->assertNull($this->service->redeem($code));
        $this->assertNull($this->printer->setupLinks()->sole()->used_at);
        $this->assertNull($this->printer->fresh()->relay_set_up_at);
    }

    public function test_unknown_code_returns_null(): void
    {
        $this->assertNull($this->service->redeem('not-a-real-code'));
    }

    public function test_generated_token_is_48_url_safe_characters(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $this->service->generateToken());
    }
}
