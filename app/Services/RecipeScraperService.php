<?php

namespace App\Services;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\HttpClient;

class RecipeScraperService
{
    public function scrape(string $url): array
    {
        $client = HttpClient::create([
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.8',
                'Cache-Control' => 'no-cache',
                'Pragma' => 'no-cache',
                'Sec-CH-UA' => '"Not:A-Brand";v="99", "Brave";v="145", "Chromium";v="145"',
                'Sec-CH-UA-Mobile' => '?0',
                'Sec-CH-UA-Platform' => '"macOS"',
                'Sec-Fetch-Dest' => 'document',
                'Sec-Fetch-Mode' => 'navigate',
                'Sec-Fetch-Site' => 'none',
                'Sec-Fetch-User' => '?1',
                'Sec-GPC' => '1',
                'Upgrade-Insecure-Requests' => '1',
            ],
            'timeout' => 30,
        ]);

        $response = $client->request('GET', $url);
        $html = $response->getContent();

        $crawler = new Crawler($html);

        // Try JSON-LD structured data first
        $structured = $this->extractJsonLd($crawler);

        // Fall back to page text extraction
        $rawText = $structured['text'] ?? $this->extractPageText($crawler);
        $title = $structured['title'] ?? $this->extractTitle($crawler);

        return [
            'title' => $title,
            'raw_text' => $rawText,
            'original_html' => $html,
            'structured_data' => $structured,
        ];
    }

    private function extractJsonLd(Crawler $crawler): ?array
    {
        $scripts = $crawler->filter('script[type="application/ld+json"]');

        foreach ($scripts as $script) {
            $json = json_decode($script->textContent, true);
            if (! $json) {
                continue;
            }

            $recipe = $this->findRecipeInJsonLd($json);
            if ($recipe) {
                return [
                    'title' => $recipe['name'] ?? null,
                    'text' => $this->formatJsonLdRecipe($recipe),
                    'ingredients' => $recipe['recipeIngredient'] ?? [],
                    'instructions' => $this->extractInstructions($recipe),
                ];
            }
        }

        return null;
    }

    private function findRecipeInJsonLd(array $data): ?array
    {
        // Direct recipe object
        if (($data['@type'] ?? null) === 'Recipe') {
            return $data;
        }

        // Handle array type like ["Recipe"]
        if (is_array($data['@type'] ?? null) && in_array('Recipe', $data['@type'])) {
            return $data;
        }

        // Search in @graph
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            foreach ($data['@graph'] as $item) {
                $found = $this->findRecipeInJsonLd($item);
                if ($found) {
                    return $found;
                }
            }
        }

        // Search in array of objects
        if (isset($data[0]) && is_array($data[0])) {
            foreach ($data as $item) {
                $found = $this->findRecipeInJsonLd($item);
                if ($found) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function formatJsonLdRecipe(array $recipe): string
    {
        $parts = [];

        if ($name = $recipe['name'] ?? null) {
            $parts[] = "Recipe: {$name}";
        }

        if ($description = $recipe['description'] ?? null) {
            $parts[] = "\nDescription: {$description}";
        }

        if ($yield = $recipe['recipeYield'] ?? null) {
            $yield = is_array($yield) ? implode(', ', $yield) : $yield;
            $parts[] = "\nYield: {$yield}";
        }

        if ($prepTime = $recipe['prepTime'] ?? null) {
            $parts[] = "Prep Time: {$this->formatDuration($prepTime)}";
        }

        if ($cookTime = $recipe['cookTime'] ?? null) {
            $parts[] = "Cook Time: {$this->formatDuration($cookTime)}";
        }

        if ($ingredients = $recipe['recipeIngredient'] ?? null) {
            $parts[] = "\nIngredients:";
            foreach ($ingredients as $ingredient) {
                $parts[] = "- {$ingredient}";
            }
        }

        $instructions = $this->extractInstructions($recipe);
        if (! empty($instructions)) {
            $parts[] = "\nInstructions:";
            foreach ($instructions as $i => $step) {
                $parts[] = ($i + 1).". {$step}";
            }
        }

        return implode("\n", $parts);
    }

    private function extractInstructions(array $recipe): array
    {
        $instructions = $recipe['recipeInstructions'] ?? [];
        $steps = [];

        foreach ($instructions as $instruction) {
            if (is_string($instruction)) {
                $steps[] = $instruction;
            } elseif (is_array($instruction)) {
                if (($instruction['@type'] ?? null) === 'HowToStep') {
                    $steps[] = $instruction['text'] ?? '';
                } elseif (($instruction['@type'] ?? null) === 'HowToSection') {
                    foreach ($instruction['itemListElement'] ?? [] as $item) {
                        $steps[] = $item['text'] ?? (is_string($item) ? $item : '');
                    }
                }
            }
        }

        return array_filter($steps);
    }

    private function extractTitle(Crawler $crawler): string
    {
        // Try og:title first, then <title>, then h1
        try {
            $ogTitle = $crawler->filter('meta[property="og:title"]')->attr('content');
            if ($ogTitle) {
                return $ogTitle;
            }
        } catch (\Exception) {
        }

        try {
            $title = $crawler->filter('title')->text();
            if ($title) {
                return $title;
            }
        } catch (\Exception) {
        }

        try {
            return $crawler->filter('h1')->first()->text();
        } catch (\Exception) {
            return 'Untitled Recipe';
        }
    }

    private function extractPageText(Crawler $crawler): string
    {
        // Work on a clone to avoid mutating the shared DOM
        $clonedNode = $crawler->getNode(0)->cloneNode(true);
        $crawler = new Crawler($clonedNode);

        // Remove scripts, styles, nav, footer
        $crawler->filter('script, style, nav, footer, header, aside')->each(function (Crawler $node) {
            $domNode = $node->getNode(0);
            $domNode->parentNode->removeChild($domNode);
        });

        // Try to find the main content area
        $selectors = [
            'article',
            '[class*="recipe"]',
            'main',
            '.post-content',
            '.entry-content',
        ];

        foreach ($selectors as $selector) {
            try {
                $content = $crawler->filter($selector);
                if ($content->count() > 0) {
                    return trim($content->first()->text());
                }
            } catch (\Exception) {
            }
        }

        // Last resort: body text
        try {
            return trim($crawler->filter('body')->text());
        } catch (\Exception) {
            return '';
        }
    }

    private function formatDuration(string|array $duration): string
    {
        if (is_array($duration)) {
            return implode(' + ', array_map($this->formatDuration(...), $duration));
        }

        // Convert ISO 8601 duration (PT1H30M) to readable format
        if (! str_starts_with($duration, 'PT')) {
            return $duration;
        }

        $duration = substr($duration, 2);
        $parts = [];

        if (preg_match('/(\d+)H/', $duration, $m)) {
            $parts[] = "{$m[1]}h";
        }
        if (preg_match('/(\d+)M/', $duration, $m)) {
            $parts[] = "{$m[1]}m";
        }
        if (preg_match('/(\d+)S/', $duration, $m)) {
            $parts[] = "{$m[1]}s";
        }

        return implode(' ', $parts) ?: $duration;
    }
}
