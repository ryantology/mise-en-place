<?php

namespace App\Console\Commands;

use App\Models\PrintAgent;
use Illuminate\Console\Command;

class MakePrintAgent extends Command
{
    protected $signature = 'make:print-agent {name : The name for the print agent}';

    protected $description = 'Create a new print agent and generate its API token';

    public function handle(): int
    {
        $name = $this->argument('name');

        // First agent is automatically the default
        $isDefault = PrintAgent::count() === 0;

        $agent = PrintAgent::create([
            'name' => $name,
            'is_default' => $isDefault,
        ]);

        $this->info("Print agent created successfully.");
        $this->newLine();
        $this->table(
            ['Field', 'Value'],
            [
                ['Name', $agent->name],
                ['ID', $agent->id],
                ['Default', $isDefault ? 'Yes' : 'No'],
                ['API Token', $agent->api_token],
            ]
        );
        $this->newLine();
        $this->warn("Save this API token — it will not be shown again.");

        return Command::SUCCESS;
    }
}
