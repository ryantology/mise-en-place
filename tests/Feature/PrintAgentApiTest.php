<?php

namespace Tests\Feature;

use App\Events\PrintJobCreated;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PrintAgentApiTest extends TestCase
{
    use RefreshDatabase;

    private PrintAgent $agent;

    private Recipe $recipe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = PrintAgent::create(['name' => 'Test Agent', 'is_default' => true]);
        $this->recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => ['pantry' => [['item' => 'flour', 'quantity' => '1 cup']]],
            'mise_en_place' => [['step' => 1, 'label' => 'Mix', 'dry' => [], 'wet' => []]],
            'cooking_steps' => [['step' => 1, 'instruction' => 'Mix it.']],
        ]);
    }

    // --- Auth tests ---

    public function test_request_without_token_returns_401(): void
    {
        $job = $this->createJobForAgent();

        $response = $this->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Missing API token']);
    }

    public function test_request_with_invalid_token_returns_401(): void
    {
        $job = $this->createJobForAgent();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer invalid-token',
        ])->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Invalid API token']);
    }

    public function test_request_with_valid_token_succeeds(): void
    {
        $job = $this->createJobForAgent('sent');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        $response->assertOk();
    }

    // --- Job update tests ---

    public function test_update_job_to_completed(): void
    {
        $job = $this->createJobForAgent('sent');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        $response->assertOk();
        $this->assertDatabaseHas('print_jobs', [
            'id' => $job->id,
            'status' => 'completed',
        ]);

        $job->refresh();
        $this->assertNotNull($job->completed_at);
        $this->assertNull($job->error_message);
    }

    public function test_update_job_to_failed_with_error(): void
    {
        $job = $this->createJobForAgent('sent');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", [
                'status' => 'failed',
                'error_message' => 'Printer offline',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('print_jobs', [
            'id' => $job->id,
            'status' => 'failed',
            'error_message' => 'Printer offline',
        ]);

        $job->refresh();
        $this->assertNotNull($job->completed_at);
    }

    public function test_update_job_to_sent(): void
    {
        $job = $this->createJobForAgent();

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        $response->assertOk();
        $this->assertDatabaseHas('print_jobs', [
            'id' => $job->id,
            'status' => 'sent',
        ]);

        $job->refresh();
        $this->assertNull($job->completed_at);
    }

    public function test_cannot_update_another_agents_job(): void
    {
        $otherAgent = PrintAgent::create(['name' => 'Other Agent']);
        $job = $this->recipe->printJobs()->create([
            'print_agent_id' => $otherAgent->id,
            'status' => 'pending',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        $response->assertStatus(403);
        $response->assertJson(['error' => 'Not your job']);
    }

    public function test_invalid_status_rejected(): void
    {
        $job = $this->createJobForAgent();

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'pending']);

        $response->assertStatus(422);
    }

    // --- State transition tests ---

    public function test_cannot_transition_from_completed_to_sent(): void
    {
        $job = $this->createJobForAgent('completed');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        $response->assertStatus(409);
    }

    public function test_cannot_transition_from_failed_to_sent(): void
    {
        $job = $this->createJobForAgent('failed');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        $response->assertStatus(409);
    }

    public function test_cannot_transition_from_pending_to_completed(): void
    {
        $job = $this->createJobForAgent();

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        $response->assertStatus(409);
    }

    public function test_cannot_transition_from_sent_to_sent(): void
    {
        $job = $this->createJobForAgent('sent');

        $response = $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        $response->assertStatus(409);
    }

    // --- Auth middleware tests ---

    public function test_middleware_sets_user_resolver(): void
    {
        $job = $this->createJobForAgent();

        $this->agentRequest()
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        // Verify the agent is accessible as the authenticated user
        // by checking the job was updated (which requires middleware to run)
        $this->assertDatabaseHas('print_jobs', [
            'id' => $job->id,
            'status' => 'sent',
        ]);
    }

    // --- Event dispatch tests ---

    public function test_print_dispatches_event_for_default_agent(): void
    {
        Event::fake([PrintJobCreated::class]);

        $this->post("/recipes/{$this->recipe->id}/print");

        Event::assertDispatched(PrintJobCreated::class, function ($event) {
            return $event->printJob->print_agent_id === $this->agent->id
                && $event->printJob->recipe_id === $this->recipe->id;
        });
    }

    public function test_event_broadcasts_on_agent_channel(): void
    {
        $job = $this->createJobForAgent();

        $event = new PrintJobCreated($job);

        $channel = $event->broadcastOn();
        $this->assertEquals('private-agent.'.$this->agent->id, $channel->name);
    }

    public function test_event_includes_recipe_data(): void
    {
        $job = $this->createJobForAgent();

        $event = new PrintJobCreated($job);
        $data = $event->broadcastWith();

        $this->assertEquals($job->id, $data['job']['id']);
        $this->assertEquals('all', $data['job']['section']);
        $this->assertEquals('Test Recipe', $data['job']['recipe']['title']);
        $this->assertArrayHasKey('shopping_list', $data['job']['recipe']);
        $this->assertArrayHasKey('mise_en_place', $data['job']['recipe']);
        $this->assertArrayHasKey('cooking_steps', $data['job']['recipe']);
    }

    // --- Helpers ---

    private function agentRequest(): self
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.$this->agent->api_token,
        ]);
    }

    private function createJobForAgent(string $status = 'pending'): PrintJob
    {
        return $this->recipe->printJobs()->create([
            'print_agent_id' => $this->agent->id,
            'status' => $status,
            'section' => 'all',
            'requested_at' => now(),
        ]);
    }
}
