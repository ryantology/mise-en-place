<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\Recipe;
use App\Models\User;
use App\Services\ReceiptFormatterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrinterControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withPasskey()->create());
    }

    public function test_printers_page_loads(): void
    {
        $response = $this->get('/printers');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Printers/Index'));
    }

    public function test_printers_page_shows_printers(): void
    {
        Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
            'is_default' => true,
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->component('Printers/Index')
            ->has('printers', 1)
            ->where('printers.0.name', 'Kitchen Printer')
            ->where('printers.0.ip_address', '192.168.1.50')
            ->where('printers.0.port', 9100)
            ->where('printers.0.is_default', true)
        );
    }

    public function test_printers_page_includes_recent_jobs(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $printer->printJobs()->create([
            'recipe_id' => $recipe->id,
            'status' => 'completed',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->has('printers.0.recent_jobs', 1)
            ->where('printers.0.recent_jobs.0.recipe_title', 'Test Recipe')
        );
    }

    public function test_create_printer(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
        ]);

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
        ]);
    }

    public function test_first_printer_is_default(): void
    {
        $this->post('/printers', [
            'name' => 'First',
            'ip_address' => '192.168.1.50',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'First',
            'is_default' => true,
        ]);
    }

    public function test_second_printer_is_not_default(): void
    {
        Printer::create([
            'name' => 'First',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $this->post('/printers', [
            'name' => 'Second',
            'ip_address' => '192.168.1.51',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'Second',
            'is_default' => false,
        ]);
    }

    public function test_create_printer_requires_name(): void
    {
        $response = $this->post('/printers', [
            'name' => '',
            'ip_address' => '192.168.1.50',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_create_printer_requires_ip_address(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '',
        ]);

        $response->assertSessionHasErrors('ip_address');
    }

    public function test_create_printer_validates_ip_address_format(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => 'not-an-ip',
        ]);

        $response->assertSessionHasErrors('ip_address');
    }

    public function test_create_printer_validates_port_is_numeric(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 'abc',
        ]);

        $response->assertSessionHasErrors('port');
    }

    public function test_create_printer_defaults_port_to_9100(): void
    {
        $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
        ]);

        $this->assertDatabaseHas('printers', [
            'name' => 'Kitchen Printer',
            'port' => 9100,
        ]);
    }

    public function test_create_printer_validates_paper_width(): void
    {
        $response = $this->post('/printers', [
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'paper_width' => 60,
        ]);

        $response->assertSessionHasErrors('paper_width');
    }

    public function test_update_printer(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'port' => 9100,
            'is_default' => true,
        ]);

        $response = $this->put("/printers/{$printer->id}", [
            'name' => 'Office Printer',
            'ip_address' => '192.168.1.100',
            'port' => 9200,
            'paper_width' => 58,
            'condensed' => true,
        ]);

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', [
            'id' => $printer->id,
            'name' => 'Office Printer',
            'ip_address' => '192.168.1.100',
            'port' => 9200,
            'paper_width' => 58,
            'condensed' => true,
        ]);
    }

    public function test_update_printer_validates_ip_address(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'ip_address' => 'not-an-ip',
        ]);

        $response->assertSessionHasErrors('ip_address');
    }

    public function test_update_printer_does_not_change_default_status(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Updated Name',
            'ip_address' => '192.168.1.100',
        ]);

        $this->assertDatabaseHas('printers', [
            'id' => $printer->id,
            'is_default' => true,
        ]);
    }

    public function test_delete_printer(): void
    {
        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
        ]);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_can_delete_default_printer_even_if_only_one(): void
    {
        $printer = Printer::create([
            'name' => 'Only Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_set_default_printer(): void
    {
        $first = Printer::create(['name' => 'First', 'ip_address' => '192.168.1.50', 'is_default' => true]);
        $second = Printer::create(['name' => 'Second', 'ip_address' => '192.168.1.51', 'is_default' => false]);

        $response = $this->patch("/printers/{$second->id}/default");

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', ['id' => $second->id, 'is_default' => true]);
        $this->assertDatabaseHas('printers', ['id' => $first->id, 'is_default' => false]);
    }

    public function test_test_print_creates_job_and_prints(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printToNetwork')->once();
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('success');
        // Test recipe and its print job are cleaned up via cascade delete,
        // so we verify the mock was called (above) and the response was successful.
    }

    public function test_test_print_cleans_up_recipe_on_success(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printToNetwork')->once();
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $this->post("/printers/{$printer->id}/test-print");

        $this->assertDatabaseMissing('recipes', [
            'source_url' => 'mise-en-place://test-print',
        ]);
    }

    public function test_test_print_records_failure(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printToNetwork')
                ->once()
                ->andThrow(new \Exception('Connection refused'));
        });

        $printer = Printer::create([
            'name' => 'Kitchen Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('error');
        // Test recipe and its print job are cleaned up via cascade delete,
        // so we verify the mock threw (above) and the error response was returned.
    }
}
