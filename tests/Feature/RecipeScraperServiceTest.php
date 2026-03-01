<?php

namespace Tests\Feature;

use App\Services\RecipeScraperService;
use Tests\TestCase;

class RecipeScraperServiceTest extends TestCase
{
    private RecipeScraperService $scraper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scraper = new RecipeScraperService();
    }

    public function test_extracts_json_ld_recipe_from_html(): void
    {
        // Use reflection to test the private extractJsonLd method via a real HTML fixture
        $html = $this->buildHtmlWithJsonLd([
            '@type' => 'Recipe',
            'name' => 'Test Pasta',
            'description' => 'A simple pasta recipe',
            'recipeYield' => '4 servings',
            'prepTime' => 'PT15M',
            'cookTime' => 'PT30M',
            'recipeIngredient' => [
                '1 pound spaghetti',
                '2 tablespoons olive oil',
                '3 cloves garlic, minced',
            ],
            'recipeInstructions' => [
                ['@type' => 'HowToStep', 'text' => 'Boil water and cook pasta.'],
                ['@type' => 'HowToStep', 'text' => 'Sauté garlic in olive oil.'],
            ],
        ]);

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractJsonLd');
        $result = $method->invoke($scraper, $crawler);

        $this->assertNotNull($result);
        $this->assertEquals('Test Pasta', $result['title']);
        $this->assertCount(3, $result['ingredients']);
        $this->assertCount(2, $result['instructions']);
        $this->assertStringContains('spaghetti', $result['text']);
    }

    public function test_finds_recipe_in_graph_json_ld(): void
    {
        $html = $this->buildHtmlWithJsonLd([
            '@graph' => [
                ['@type' => 'WebPage', 'name' => 'Some Page'],
                [
                    '@type' => 'Recipe',
                    'name' => 'Graph Pasta',
                    'recipeIngredient' => ['1 cup flour'],
                    'recipeInstructions' => [
                        ['@type' => 'HowToStep', 'text' => 'Mix flour.'],
                    ],
                ],
            ],
        ]);

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractJsonLd');
        $result = $method->invoke($scraper, $crawler);

        $this->assertNotNull($result);
        $this->assertEquals('Graph Pasta', $result['title']);
    }

    public function test_returns_null_for_html_without_recipe_json_ld(): void
    {
        $html = '<html><head><script type="application/ld+json">{"@type":"WebPage","name":"Not a recipe"}</script></head><body></body></html>';

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractJsonLd');
        $result = $method->invoke($scraper, $crawler);

        $this->assertNull($result);
    }

    public function test_extracts_title_from_og_tag(): void
    {
        $html = '<html><head><meta property="og:title" content="OG Title" /><title>Page Title</title></head><body><h1>H1 Title</h1></body></html>';

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractTitle');
        $result = $method->invoke($scraper, $crawler);

        $this->assertEquals('OG Title', $result);
    }

    public function test_falls_back_to_page_title(): void
    {
        $html = '<html><head><title>Page Title</title></head><body><h1>H1 Title</h1></body></html>';

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractTitle');
        $result = $method->invoke($scraper, $crawler);

        $this->assertEquals('Page Title', $result);
    }

    public function test_formats_iso_duration(): void
    {
        $scraper = new RecipeScraperService();
        $method = new \ReflectionMethod($scraper, 'formatDuration');

        $this->assertEquals('1h 30m', $method->invoke($scraper, 'PT1H30M'));
        $this->assertEquals('45m', $method->invoke($scraper, 'PT45M'));
        $this->assertEquals('2h', $method->invoke($scraper, 'PT2H'));
        $this->assertEquals('1h 15m 30s', $method->invoke($scraper, 'PT1H15M30S'));
    }

    public function test_handles_array_duration_in_json_ld(): void
    {
        $html = $this->buildHtmlWithJsonLd([
            '@type' => 'Recipe',
            'name' => 'Array Duration Recipe',
            'prepTime' => ['PT15M'],
            'cookTime' => ['PT1H', 'PT30M'],
            'recipeIngredient' => ['1 cup flour'],
            'recipeInstructions' => [
                ['@type' => 'HowToStep', 'text' => 'Mix.'],
            ],
        ]);

        $scraper = new RecipeScraperService();
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);

        $method = new \ReflectionMethod($scraper, 'extractJsonLd');
        $result = $method->invoke($scraper, $crawler);

        $this->assertNotNull($result);
        $this->assertStringContains('Prep Time', $result['text']);
        $this->assertStringContains('Cook Time', $result['text']);
    }

    private function buildHtmlWithJsonLd(array $data): string
    {
        $json = json_encode($data);

        return <<<HTML
        <html>
        <head>
            <title>Test Page</title>
            <script type="application/ld+json">{$json}</script>
        </head>
        <body>
            <article>
                <h1>Test Recipe</h1>
                <p>Some content</p>
            </article>
        </body>
        </html>
        HTML;
    }

    private function assertStringContains(string $needle, string $haystack): void
    {
        $this->assertTrue(
            str_contains($haystack, $needle),
            "Failed asserting that '{$haystack}' contains '{$needle}'"
        );
    }
}
