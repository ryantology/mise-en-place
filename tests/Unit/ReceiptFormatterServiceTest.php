<?php

namespace Tests\Unit;

use App\Models\Recipe;
use App\Services\ReceiptFormatterService;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\Printer;
use Tests\TestCase;

class ReceiptFormatterServiceTest extends TestCase
{
    private ReceiptFormatterService $formatter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->formatter = new ReceiptFormatterService;
    }

    public function test_format_all_generates_three_sections_with_cuts(): void
    {
        $recipe = $this->makeRecipe();

        $output = $this->renderAll($recipe);

        $this->assertStringContainsString('SHOPPING LIST', $output);
        $this->assertStringContainsString('MISE EN PLACE', $output);
        $this->assertStringContainsString('COOKING STEPS', $output);

        // Should contain three cut commands (ESC/POS cut = GS V)
        $cutCount = substr_count($output, "\x1d\x56");
        $this->assertEquals(3, $cutCount, 'Expected 3 auto-cuts for 3 sections');
    }

    public function test_format_section_shopping_list(): void
    {
        $recipe = $this->makeRecipe();

        $output = $this->renderSection($recipe, 'shopping_list');

        $this->assertStringContainsString('SHOPPING LIST', $output);
        $this->assertStringContainsString('PANTRY', $output);
        $this->assertStringContainsString('all-purpose flour', $output);
        $this->assertStringContainsString('1 cup', $output);
        $this->assertStringNotContainsString('MISE EN PLACE', $output);
        $this->assertStringNotContainsString('COOKING STEPS', $output);

        // Single cut
        $cutCount = substr_count($output, "\x1d\x56");
        $this->assertEquals(1, $cutCount);
    }

    public function test_format_section_mise_en_place(): void
    {
        $recipe = $this->makeRecipe();

        $output = $this->renderSection($recipe, 'mise_en_place');

        $this->assertStringContainsString('MISE EN PLACE', $output);
        $this->assertStringContainsString('STEP 1', $output);
        $this->assertStringContainsString('Dry mix', $output);
        $this->assertStringContainsString('all-purpose flour', $output);
        $this->assertStringContainsString('sifted', $output);
        $this->assertStringContainsString('eggs', $output);
        $this->assertStringContainsString('beaten', $output);
    }

    public function test_format_section_cooking_steps(): void
    {
        $recipe = $this->makeRecipe();

        $output = $this->renderSection($recipe, 'cooking_steps');

        $this->assertStringContainsString('COOKING STEPS', $output);
        $this->assertStringContainsString('Mix dry ingredients', $output);
    }

    public function test_shopping_list_skips_empty_categories(): void
    {
        $recipe = $this->makeRecipe([
            'shopping_list' => [
                'pantry' => [
                    ['item' => 'flour', 'quantity' => '1 cup'],
                ],
                'dairy' => [],
                'produce' => [],
            ],
        ]);

        $output = $this->renderSection($recipe, 'shopping_list');

        $this->assertStringContainsString('PANTRY', $output);
        $this->assertStringNotContainsString('DAIRY', $output);
        $this->assertStringNotContainsString('PRODUCE', $output);
    }

    public function test_mise_en_place_shows_dry_wet_separator(): void
    {
        $recipe = $this->makeRecipe();

        $output = $this->renderSection($recipe, 'mise_en_place');

        $this->assertStringContainsString('...', $output);
    }

    public function test_mise_en_place_no_separator_when_only_dry(): void
    {
        $recipe = $this->makeRecipe([
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Dry only',
                    'dry' => [
                        ['ingredient' => 'flour', 'quantity' => '1 cup', 'prep' => ''],
                    ],
                    'wet' => [],
                ],
            ],
        ]);

        $output = $this->renderSection($recipe, 'mise_en_place');

        $this->assertStringNotContainsString('...', $output);
    }

    public function test_recipe_title_appears_in_header(): void
    {
        $recipe = $this->makeRecipe(['title' => 'Kenji\'s Best Pasta']);

        $output = $this->renderSection($recipe, 'shopping_list');

        $this->assertStringContainsString('Kenji\'s Best Pasta', $output);
    }

    public function test_source_url_appears_in_shopping_list_header(): void
    {
        $recipe = $this->makeRecipe([
            'source_url' => 'https://www.seriouseats.com/best-pasta-recipe',
        ]);

        $output = $this->renderSection($recipe, 'shopping_list');

        $this->assertStringContainsString('www.seriouseats.com/best-pasta-recipe', $output);
    }

    public function test_cooking_steps_wraps_long_instructions(): void
    {
        $longInstruction = 'Heat a large cast-iron skillet over medium-high heat until very hot, about five minutes. Add two tablespoons of olive oil and swirl to coat the pan evenly.';

        $recipe = $this->makeRecipe([
            'cooking_steps' => [
                ['step' => 1, 'instruction' => $longInstruction],
            ],
        ]);

        $output = $this->renderSection($recipe, 'cooking_steps');

        $this->assertStringContainsString('Heat a large', $output);
        $this->assertStringContainsString('olive oil', $output);
    }

    public function test_handles_empty_recipe_data(): void
    {
        $recipe = $this->makeRecipe([
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);

        $output = $this->renderAll($recipe);

        $this->assertStringContainsString('SHOPPING LIST', $output);
        $this->assertStringContainsString('MISE EN PLACE', $output);
        $this->assertStringContainsString('COOKING STEPS', $output);

        $cutCount = substr_count($output, "\x1d\x56");
        $this->assertEquals(3, $cutCount);
    }

    public function test_invalid_section_throws_exception(): void
    {
        $recipe = $this->makeRecipe();
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);

        try {
            $this->formatter->formatSection($printer, $recipe, 'invalid');
            $this->fail('Expected InvalidArgumentException was not thrown');
        } catch (\InvalidArgumentException $e) {
            $this->assertEquals('Unknown section: invalid', $e->getMessage());
        } finally {
            $printer->close();
        }
    }

    public function test_mise_en_place_ingredient_without_prep(): void
    {
        $recipe = $this->makeRecipe([
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Spice mix',
                    'dry' => [
                        ['ingredient' => 'kosher salt', 'quantity' => '1 tsp', 'prep' => ''],
                    ],
                    'wet' => [],
                ],
            ],
        ]);

        $output = $this->renderSection($recipe, 'mise_en_place');

        $this->assertStringContainsString('kosher salt', $output);
        $this->assertStringNotContainsString('()', $output);
    }

    public function test_multiple_steps_in_mise_en_place(): void
    {
        $recipe = $this->makeRecipe([
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Sauce base',
                    'dry' => [],
                    'wet' => [
                        ['ingredient' => 'olive oil', 'quantity' => '2 tbsp', 'prep' => ''],
                    ],
                ],
                [
                    'step' => 2,
                    'label' => 'Main ingredients',
                    'dry' => [
                        ['ingredient' => 'breadcrumbs', 'quantity' => '1/2 cup', 'prep' => ''],
                    ],
                    'wet' => [],
                ],
            ],
        ]);

        $output = $this->renderSection($recipe, 'mise_en_place');

        $this->assertStringContainsString('STEP 1', $output);
        $this->assertStringContainsString('Sauce base', $output);
        $this->assertStringContainsString('STEP 2', $output);
        $this->assertStringContainsString('Main ingredients', $output);
    }

    public function test_line_width_returns_42_for_80mm_normal(): void
    {
        $this->assertEquals(42, ReceiptFormatterService::lineWidth(80, false));
    }

    public function test_line_width_returns_48_for_80mm_condensed(): void
    {
        $this->assertEquals(48, ReceiptFormatterService::lineWidth(80, true));
    }

    public function test_line_width_returns_30_for_58mm_normal(): void
    {
        $this->assertEquals(30, ReceiptFormatterService::lineWidth(58, false));
    }

    public function test_line_width_returns_36_for_58mm_condensed(): void
    {
        $this->assertEquals(36, ReceiptFormatterService::lineWidth(58, true));
    }

    public function test_qr_code_printed_when_source_url_present(): void
    {
        $recipe = $this->makeRecipe(['source_url' => 'https://example.com/recipe']);
        $output = $this->renderSection($recipe, 'shopping_list');

        // ESC/POS QR code command starts with GS ( k (1D 28 6B)
        $this->assertStringContainsString("\x1d\x28\x6b", $output);
    }

    public function test_no_qr_code_when_source_url_missing(): void
    {
        $recipe = $this->makeRecipe(['source_url' => null]);
        $output = $this->renderSection($recipe, 'shopping_list');

        $this->assertStringNotContainsString("\x1d\x28\x6b", $output);
    }

    public function test_format_uses_correct_default_line_width(): void
    {
        $recipe = $this->makeRecipe();
        $output = $this->renderSection($recipe, 'shopping_list');

        // Default is 42 (80mm, normal/non-condensed)
        $this->assertStringContainsString(str_repeat('=', 42), $output);
        $this->assertStringNotContainsString(str_repeat('=', 48), $output);
    }

    public function test_format_supports_custom_line_width(): void
    {
        $recipe = $this->makeRecipe();
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);

        $this->formatter->formatSection($printer, $recipe, 'shopping_list', 30);

        $output = $connector->getData();
        $printer->close();

        $this->assertStringContainsString(str_repeat('=', 30), $output);
        $this->assertStringNotContainsString(str_repeat('=', 42), $output);
    }

    public function test_render_applies_line_width_to_every_section(): void
    {
        $output = $this->formatter->render($this->makeRecipe(), 30);

        $this->assertSame(3, substr_count($output, "\x1d\x56"));
        $this->assertStringContainsString(str_repeat('=', 30), $output);
        $this->assertStringNotContainsString(str_repeat('=', 42), $output);
    }

    public function test_cjk_title_prints_as_an_image_with_the_bundled_font(): void
    {
        config(['services.receipt.cjk_font' => resource_path('fonts/NotoSansCJKsc-Regular.otf')]);
        $recipe = $this->makeRecipe(['title' => 'Taiwanese Braised Minced Pork Over Rice (肉燥饭)']);

        $output = $this->formatter->render($recipe);

        $this->assertStringContainsString("\x1dv0", $output);
        $this->assertStringNotContainsString('肉燥饭', $output);
    }

    public function test_japanese_kana_prints_as_an_image(): void
    {
        config(['services.receipt.cjk_font' => resource_path('fonts/NotoSansCJKsc-Regular.otf')]);
        $recipe = $this->makeRecipe([
            'cooking_steps' => [['step' => 1, 'instruction' => 'みりん を 加える']],
        ]);

        $output = $this->formatter->render($recipe);

        $this->assertStringContainsString("\x1dv0", $output);
        $this->assertStringNotContainsString('みりん', $output);
    }

    public function test_missing_cjk_font_throws_instead_of_printing_garbage(): void
    {
        config(['services.receipt.cjk_font' => '/nonexistent/font.otf']);
        $recipe = $this->makeRecipe(['title' => '肉燥饭']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('CJK font not found');

        $this->formatter->render($recipe);
    }

    public function test_non_cjk_recipe_does_not_need_the_font(): void
    {
        config(['services.receipt.cjk_font' => '/nonexistent/font.otf']);

        $output = $this->formatter->render($this->makeRecipe());

        $this->assertStringNotContainsString("\x1dv0", $output);
        $this->assertStringContainsString('Test Recipe', $output);
    }

    /**
     * Render all sections and return the raw ESC/POS output.
     */
    private function renderAll(Recipe $recipe): string
    {
        return $this->formatter->render($recipe);
    }

    /**
     * Render a single section and return the raw ESC/POS output.
     */
    private function renderSection(Recipe $recipe, string $section): string
    {
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);

        $this->formatter->formatSection($printer, $recipe, $section);

        $output = $connector->getData();
        $printer->close();

        return $output;
    }

    private function makeRecipe(array $overrides = []): Recipe
    {
        $defaults = [
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com/recipe',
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

        $attributes = array_merge($defaults, $overrides);

        $recipe = new Recipe;
        $recipe->forceFill($attributes);

        return $recipe;
    }
}
