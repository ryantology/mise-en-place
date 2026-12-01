<?php

namespace App\Services;

use Anthropic\Client as AnthropicClient;
use Anthropic\Messages\MessageParam;
use Anthropic\Messages\MessageParam\Role;
use Anthropic\Messages\StopReason;
use App\Exceptions\RecipeRefusedException;

class RecipeParserService
{
    private AnthropicClient $client;

    public function __construct()
    {
        $this->client = new AnthropicClient(
            apiKey: config('services.anthropic.api_key'),
        );
    }

    public function parse(string $recipeText): array
    {
        $message = $this->client->messages->create(
            maxTokens: 16000,
            messages: [
                MessageParam::with(
                    content: $this->buildUserPrompt($recipeText),
                    role: Role::USER,
                ),
            ],
            model: config('services.anthropic.model', 'claude-sonnet-5-5'),
            outputConfig: ['effort' => 'medium'],
            system: $this->buildSystemPrompt(),
        );

        if ($message->stopReason === StopReason::REFUSAL->value) {
            throw new RecipeRefusedException;
        }

        $responseText = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $responseText .= $block->text;
            }
        }

        return $this->parseResponse($responseText);
    }

    private function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
You are a culinary assistant that reformats recipes for efficient cooking using the mise en place method. You output structured JSON only — no markdown, no explanation, no wrapping.

Your job is to take a recipe and produce three sections:

1. **shopping_list** — Raw, unprepped ingredients organized by grocery store section. This is what someone needs to BUY. Do not include prep instructions here (no "chopped", "minced", etc.). Combine duplicate ingredients across all steps into a single total quantity.

2. **mise_en_place** — Prepared ingredients grouped by cooking step. Each group corresponds to a numbered cooking step — these are the ingredients that get added together during that step. Within each group:
   - List DRY ingredients first, then WET ingredients.
   - Sort within each category (dry/wet) by measurement size, LARGEST to SMALLEST (e.g., 1 cup before 1 tsp).
   - Include BOTH volume and weight measurements where appropriate (e.g., "1 cup / 120g all-purpose flour"). Use standard cooking conversions.
   - Show the prep instruction (chopped, minced, sliced, etc.) for each ingredient.
   - IMPORTANT: If the same ingredient appears in multiple steps with different amounts, show the specific amount for each step separately. Do NOT combine them. For example, if a recipe uses 1/4 cup onions in step 2 and 1/2 cup onions in step 4, show each separately in their respective step groups.

3. **cooking_steps** — Numbered cooking instructions. Each step number corresponds to a mise en place group. Keep instructions concise but complete.

Classify ingredients as dry or wet:
- DRY: flour, sugar, salt, pepper, spices, baking powder, baking soda, cornstarch, breadcrumbs, nuts, dried herbs, rice, pasta, oats, cocoa powder, etc.
- WET: oil, butter, milk, cream, eggs, vinegar, soy sauce, wine, stock/broth, water, honey, maple syrup, mustard, fresh herbs, citrus juice, vanilla extract, worcestershire sauce, hot sauce, etc.
- PRODUCE (treat as wet for sorting): onions, garlic, tomatoes, peppers, fresh vegetables, fresh fruits, etc.

Respond with valid JSON matching this exact structure:
{
  "title": "Recipe Title",
  "servings": "4 servings",
  "prep_time": "15 min",
  "cook_time": "30 min",
  "shopping_list": {
    "produce": [
      {"item": "yellow onion", "quantity": "2 medium"}
    ],
    "meat_seafood": [],
    "dairy": [],
    "pantry": [],
    "spices": [],
    "other": []
  },
  "mise_en_place": [
    {
      "step": 1,
      "label": "Brief description of what this group is for",
      "dry": [
        {"ingredient": "kosher salt", "quantity": "1 tsp / 6g", "prep": ""}
      ],
      "wet": [
        {"ingredient": "yellow onion", "quantity": "1 cup / 150g", "prep": "diced"}
      ]
    }
  ],
  "cooking_steps": [
    {
      "step": 1,
      "instruction": "Heat oil in a large skillet over medium-high heat. Add the Step 1 ingredients..."
    }
  ]
}
PROMPT;
    }

    private function buildUserPrompt(string $recipeText): string
    {
        return "Parse the following recipe into the structured JSON format:\n\n{$recipeText}";
    }

    private function parseResponse(string $response): array
    {
        // Strip any markdown code fences if present
        $response = preg_replace('/^```(?:json)?\s*\n?/m', '', $response);
        $response = preg_replace('/\n?```\s*$/m', '', $response);
        $response = trim($response);

        $parsed = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException(
                'Failed to parse Claude response as JSON: '.json_last_error_msg()
            );
        }

        return [
            'title' => $parsed['title'] ?? 'Untitled Recipe',
            'servings' => $parsed['servings'] ?? null,
            'prep_time' => $parsed['prep_time'] ?? null,
            'cook_time' => $parsed['cook_time'] ?? null,
            'shopping_list' => $parsed['shopping_list'] ?? [],
            'mise_en_place' => $parsed['mise_en_place'] ?? [],
            'cooking_steps' => $parsed['cooking_steps'] ?? [],
        ];
    }
}
