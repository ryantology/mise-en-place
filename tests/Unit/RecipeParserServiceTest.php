<?php

namespace Tests\Unit;

use App\Services\RecipeParserService;
use Tests\TestCase;

class RecipeParserServiceTest extends TestCase
{
    public function test_parses_valid_json_response(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $result = $method->invoke($service, json_encode($this->sampleParsedRecipe()));

        $this->assertEquals('Test Recipe', $result['title']);
        $this->assertEquals('4 servings', $result['servings']);
        $this->assertEquals('10 min', $result['prep_time']);
        $this->assertEquals('20 min', $result['cook_time']);
        $this->assertIsArray($result['shopping_list']);
        $this->assertIsArray($result['mise_en_place']);
        $this->assertIsArray($result['cooking_steps']);
    }

    public function test_strips_markdown_code_fences_from_response(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $wrappedJson = "```json\n".json_encode($this->sampleParsedRecipe())."\n```";
        $result = $method->invoke($service, $wrappedJson);

        $this->assertEquals('Test Recipe', $result['title']);
    }

    public function test_strips_plain_code_fences_from_response(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $wrappedJson = "```\n".json_encode($this->sampleParsedRecipe())."\n```";
        $result = $method->invoke($service, $wrappedJson);

        $this->assertEquals('Test Recipe', $result['title']);
    }

    public function test_throws_on_invalid_json_response(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to parse Claude response as JSON');

        $method->invoke($service, 'this is not json');
    }

    public function test_handles_missing_fields_gracefully(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $result = $method->invoke($service, json_encode(['title' => 'Minimal']));

        $this->assertEquals('Minimal', $result['title']);
        $this->assertNull($result['servings']);
        $this->assertNull($result['prep_time']);
        $this->assertNull($result['cook_time']);
        $this->assertEquals([], $result['shopping_list']);
        $this->assertEquals([], $result['mise_en_place']);
        $this->assertEquals([], $result['cooking_steps']);
    }

    public function test_defaults_title_when_missing(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'parseResponse');

        $result = $method->invoke($service, json_encode(['shopping_list' => []]));

        $this->assertEquals('Untitled Recipe', $result['title']);
    }

    public function test_system_prompt_contains_key_instructions(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'buildSystemPrompt');

        $prompt = $method->invoke($service);

        // Prompt must instruct on all three sections
        $this->assertStringContainsString('shopping_list', $prompt);
        $this->assertStringContainsString('mise_en_place', $prompt);
        $this->assertStringContainsString('cooking_steps', $prompt);

        // Prompt must instruct on dry/wet classification
        $this->assertStringContainsString('DRY', $prompt);
        $this->assertStringContainsString('WET', $prompt);

        // Prompt must instruct on weight measurements
        $this->assertStringContainsString('weight', $prompt);

        // Prompt must instruct on largest-to-smallest sorting
        $this->assertStringContainsString('LARGEST to SMALLEST', $prompt);

        // Prompt must output JSON
        $this->assertStringContainsString('JSON', $prompt);
    }

    public function test_user_prompt_includes_recipe_text(): void
    {
        $service = new RecipeParserService;
        $method = new \ReflectionMethod($service, 'buildUserPrompt');

        $result = $method->invoke($service, 'My special recipe content');

        $this->assertStringContainsString('My special recipe content', $result);
    }

    private function sampleParsedRecipe(): array
    {
        return [
            'title' => 'Test Recipe',
            'servings' => '4 servings',
            'prep_time' => '10 min',
            'cook_time' => '20 min',
            'shopping_list' => [
                'pantry' => [
                    ['item' => 'all-purpose flour', 'quantity' => '1 cup'],
                ],
                'dairy' => [
                    ['item' => 'eggs', 'quantity' => '2 large'],
                ],
            ],
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Dry mix',
                    'dry' => [
                        ['ingredient' => 'all-purpose flour', 'quantity' => '1 cup / 120g', 'prep' => 'sifted'],
                    ],
                    'wet' => [
                        ['ingredient' => 'eggs', 'quantity' => '2 large', 'prep' => 'beaten'],
                    ],
                ],
            ],
            'cooking_steps' => [
                ['step' => 1, 'instruction' => 'Mix dry ingredients, then add wet ingredients.'],
            ],
        ];
    }
}
