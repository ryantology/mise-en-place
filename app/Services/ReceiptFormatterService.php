<?php

namespace App\Services;

use App\Models\Recipe;
use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\PrintConnector;

class ReceiptFormatterService
{
    private const LINE_WIDTH = 48; // Font A on 80mm paper
    private const CUT_FEED_LINES = 3;

    private const SECTION_LABELS = [
        'produce' => 'PRODUCE',
        'meat_seafood' => 'MEAT & SEAFOOD',
        'dairy' => 'DAIRY',
        'pantry' => 'PANTRY',
        'spices' => 'SPICES',
        'other' => 'OTHER',
    ];

    /**
     * Print all three sections for a recipe, each followed by an auto-cut.
     * Creates and closes a Printer from the given connector.
     */
    public function printAll(Recipe $recipe, PrintConnector $connector): void
    {
        $printer = new Printer($connector);

        try {
            $this->formatAll($printer, $recipe);
        } finally {
            $printer->close();
        }
    }

    /**
     * Print a single section for a recipe.
     * Creates and closes a Printer from the given connector.
     */
    public function printSection(Recipe $recipe, string $section, PrintConnector $connector): void
    {
        $printer = new Printer($connector);

        try {
            $this->formatSection($printer, $recipe, $section);
        } finally {
            $printer->close();
        }
    }

    /**
     * Format all three sections to the given Printer (does not close it).
     */
    public function formatAll(Printer $printer, Recipe $recipe): void
    {
        $this->renderShoppingList($printer, $recipe);
        $printer->cut(Printer::CUT_FULL, self::CUT_FEED_LINES);

        $this->renderMiseEnPlace($printer, $recipe);
        $printer->cut(Printer::CUT_FULL, self::CUT_FEED_LINES);

        $this->renderCookingSteps($printer, $recipe);
        $printer->cut(Printer::CUT_FULL, self::CUT_FEED_LINES);
    }

    /**
     * Format a single section to the given Printer (does not close it).
     */
    public function formatSection(Printer $printer, Recipe $recipe, string $section): void
    {
        match ($section) {
            'shopping_list' => $this->renderShoppingList($printer, $recipe),
            'mise_en_place' => $this->renderMiseEnPlace($printer, $recipe),
            'cooking_steps' => $this->renderCookingSteps($printer, $recipe),
            default => throw new \InvalidArgumentException("Unknown section: {$section}"),
        };

        $printer->cut(Printer::CUT_FULL, self::CUT_FEED_LINES);
    }

    private function renderShoppingList(Printer $printer, Recipe $recipe): void
    {
        $this->printHeader($printer, $recipe->title, $recipe->source_url);
        $this->printSectionTitle($printer, 'SHOPPING LIST');

        $shoppingList = $recipe->shopping_list ?? [];

        foreach ($shoppingList as $category => $items) {
            if (empty($items)) {
                continue;
            }

            $printer->feed(1);
            $this->printSeparator($printer, '-');

            $label = self::SECTION_LABELS[$category] ?? strtoupper($category);
            $printer->setEmphasis(true);
            $printer->text($label . "\n");
            $printer->setEmphasis(false);

            foreach ($items as $item) {
                $quantity = $item['quantity'] ?? '';
                $name = $item['item'] ?? '';
                $line = $this->formatIngredientLine($quantity, $name);
                $printer->text($line . "\n");
            }
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
    }

    private function renderMiseEnPlace(Printer $printer, Recipe $recipe): void
    {
        $this->printHeader($printer, $recipe->title);
        $this->printSectionTitle($printer, 'MISE EN PLACE');

        $miseEnPlace = $recipe->mise_en_place ?? [];

        foreach ($miseEnPlace as $group) {
            $printer->feed(1);
            $this->printSeparator($printer, '-');

            $stepLabel = 'STEP ' . ($group['step'] ?? '?');
            if (! empty($group['label'])) {
                $stepLabel .= ' - ' . $group['label'];
            }
            $printer->setEmphasis(true);
            $this->printWrapped($printer, $stepLabel);
            $printer->setEmphasis(false);

            // Dry ingredients first
            foreach ($group['dry'] ?? [] as $item) {
                $line = $this->formatMiseLine($item);
                $printer->text($line . "\n");
            }

            // Visual separator between dry and wet if both present
            if (! empty($group['dry']) && ! empty($group['wet'])) {
                $printer->text("  ...\n");
            }

            // Wet ingredients
            foreach ($group['wet'] ?? [] as $item) {
                $line = $this->formatMiseLine($item);
                $printer->text($line . "\n");
            }
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
    }

    private function renderCookingSteps(Printer $printer, Recipe $recipe): void
    {
        $this->printHeader($printer, $recipe->title);
        $this->printSectionTitle($printer, 'COOKING STEPS');

        $steps = $recipe->cooking_steps ?? [];

        foreach ($steps as $step) {
            $printer->feed(1);

            $stepNum = $step['step'] ?? '?';
            $instruction = $step['instruction'] ?? '';

            $printer->setEmphasis(true);
            $printer->text($stepNum . ".\n");
            $printer->setEmphasis(false);

            $this->printWrapped($printer, $instruction, 3);
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
    }

    private function printHeader(Printer $printer, string $title, ?string $sourceUrl = null): void
    {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setTextSize(2, 2);
        $printer->setEmphasis(true);

        $this->printWrapped($printer, $title, 0, (int) (self::LINE_WIDTH / 2));

        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);

        if ($sourceUrl) {
            $url = preg_replace('#^https?://#', '', $sourceUrl);
            $url = mb_substr($url, 0, self::LINE_WIDTH);
            $printer->text($url . "\n");
        }

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->feed(1);
    }

    private function printSectionTitle(Printer $printer, string $title): void
    {
        $this->printSeparator($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text($title . "\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $this->printSeparator($printer, '=');
    }

    private function printSeparator(Printer $printer, string $char): void
    {
        $printer->text(str_repeat($char, self::LINE_WIDTH) . "\n");
    }

    private function formatIngredientLine(string $quantity, string $name): string
    {
        if ($quantity === '') {
            return "  {$name}";
        }

        return "  {$quantity}  {$name}";
    }

    private function formatMiseLine(array $item): string
    {
        $quantity = $item['quantity'] ?? '';
        $ingredient = $item['ingredient'] ?? '';
        $prep = $item['prep'] ?? '';

        $line = "  {$quantity}  {$ingredient}";

        if ($prep !== '') {
            $line .= " ({$prep})";
        }

        return $line;
    }

    private function printWrapped(Printer $printer, string $text, int $indent = 0, int $maxWidth = self::LINE_WIDTH): void
    {
        $available = $maxWidth - $indent;
        $words = explode(' ', $text);
        $current = '';
        $prefix = str_repeat(' ', $indent);

        foreach ($words as $word) {
            if ($current !== '' && mb_strlen($current . ' ' . $word) > $available) {
                $printer->text($prefix . $current . "\n");
                $current = $word;
            } else {
                $current = $current !== '' ? $current . ' ' . $word : $word;
            }
        }

        if ($current !== '') {
            $printer->text($prefix . $current . "\n");
        }
    }
}
