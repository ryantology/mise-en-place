<?php

namespace App\Services;

use App\Models\Recipe;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\Printer;

class ReceiptFormatterService
{
    private int $lineWidth = 42; // Font A on 80mm paper, normal pitch

    private const CUT_FEED_LINES = 3;

    private const LINE_WIDTHS = [
        80 => [false => 42, true => 48],
        58 => [false => 30, true => 36],
    ];

    // Printable width in dots at 203 DPI
    private const PAPER_DOTS = [80 => 576, 58 => 384];

    // Font size in points that matches ESC/POS Font A height (~24 dots)
    private const CJK_FONT_SIZE = 22;

    private const CJK_FONT_CANDIDATES = [
        '/System/Library/Fonts/STHeiti Medium.ttc',                     // macOS
        '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',      // Debian/Ubuntu
        '/usr/share/fonts/noto-cjk/NotoSansCJK-Regular.ttc',           // Fedora/RHEL
        '/usr/share/fonts/truetype/noto/NotoSansCJK-Regular.ttc',      // Alt Debian path
    ];

    private ?string $cjkFontPath = null;

    private bool $cjkFontResolved = false;

    public static function lineWidth(int $paperWidthMm, bool $condensed = false): int
    {
        return self::LINE_WIDTHS[$paperWidthMm][$condensed]
            ?? self::LINE_WIDTHS[80][$condensed]
            ?? 42;
    }

    private const SECTION_LABELS = [
        'produce' => 'PRODUCE',
        'meat_seafood' => 'MEAT & SEAFOOD',
        'dairy' => 'DAIRY',
        'pantry' => 'PANTRY',
        'spices' => 'SPICES',
        'other' => 'OTHER',
    ];

    /**
     * Render all three sections, each followed by an auto-cut, to raw ESC/POS bytes.
     */
    public function render(Recipe $recipe, int $lineWidth = 42): string
    {
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);

        try {
            $this->formatAll($printer, $recipe, $lineWidth);

            return $connector->getData();
        } finally {
            $printer->close();
        }
    }

    /**
     * Print all three sections for a recipe, each followed by an auto-cut.
     * Creates and closes a Printer from the given connector.
     */
    public function printAll(Recipe $recipe, PrintConnector $connector, int $lineWidth = 42): void
    {
        $printer = new Printer($connector);

        try {
            $this->formatAll($printer, $recipe, $lineWidth);
        } finally {
            $printer->close();
        }
    }

    /**
     * Print a single section for a recipe.
     * Creates and closes a Printer from the given connector.
     */
    public function printSection(Recipe $recipe, string $section, PrintConnector $connector, int $lineWidth = 42): void
    {
        $printer = new Printer($connector);

        try {
            $this->formatSection($printer, $recipe, $section, $lineWidth);
        } finally {
            $printer->close();
        }
    }

    /**
     * Format all three sections to the given Printer (does not close it).
     */
    public function formatAll(Printer $printer, Recipe $recipe, int $lineWidth = 42): void
    {
        $this->lineWidth = $lineWidth;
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
    public function formatSection(Printer $printer, Recipe $recipe, string $section, int $lineWidth = 42): void
    {
        $this->lineWidth = $lineWidth;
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
            $this->printText($printer, $label."\n");
            $printer->setEmphasis(false);

            foreach ($items as $item) {
                $quantity = $item['quantity'] ?? '';
                $name = $item['item'] ?? '';
                $line = $this->formatIngredientLine($quantity, $name);
                $this->printText($printer, $line."\n");
            }
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
        $this->printQrCode($printer, $recipe->source_url);
    }

    private function renderMiseEnPlace(Printer $printer, Recipe $recipe): void
    {
        $this->printHeader($printer, $recipe->title);
        $this->printSectionTitle($printer, 'MISE EN PLACE');

        $miseEnPlace = $recipe->mise_en_place ?? [];

        foreach ($miseEnPlace as $group) {
            $printer->feed(1);
            $this->printSeparator($printer, '-');

            $stepLabel = 'STEP '.($group['step'] ?? '?');
            if (! empty($group['label'])) {
                $stepLabel .= ' - '.$group['label'];
            }
            $printer->setEmphasis(true);
            $this->printWrapped($printer, $stepLabel);
            $printer->setEmphasis(false);

            // Dry ingredients first
            foreach ($group['dry'] ?? [] as $item) {
                $line = $this->formatMiseLine($item);
                $this->printText($printer, $line."\n");
            }

            // Visual separator between dry and wet if both present
            if (! empty($group['dry']) && ! empty($group['wet'])) {
                $printer->text("  ...\n");
            }

            // Wet ingredients
            foreach ($group['wet'] ?? [] as $item) {
                $line = $this->formatMiseLine($item);
                $this->printText($printer, $line."\n");
            }
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
        $this->printQrCode($printer, $recipe->source_url);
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
            $this->printText($printer, $stepNum.".\n");
            $printer->setEmphasis(false);

            $this->printWrapped($printer, $instruction, 3);
        }

        $printer->feed(1);
        $this->printSeparator($printer, '=');
        $printer->feed(2);
        $this->printQrCode($printer, $recipe->source_url);
    }

    private function printQrCode(Printer $printer, ?string $url): void
    {
        if (empty($url)) {
            return;
        }

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Scan for full recipe\n");
        $printer->qrCode($url, Printer::QR_ECLEVEL_M, 5);
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->feed(1);
    }

    private function printHeader(Printer $printer, string $title, ?string $sourceUrl = null): void
    {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setTextSize(2, 2);
        $printer->setEmphasis(true);

        $this->printWrapped($printer, $title, 0, (int) ($this->lineWidth / 2), 2);

        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);

        if ($sourceUrl) {
            $url = preg_replace('#^https?://#', '', $sourceUrl);
            $url = mb_substr($url, 0, $this->lineWidth);
            $printer->text($url."\n");
        }

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->feed(1);
    }

    private function printSectionTitle(Printer $printer, string $title): void
    {
        $this->printSeparator($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $this->printText($printer, $title."\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $this->printSeparator($printer, '=');
    }

    private function printSeparator(Printer $printer, string $char): void
    {
        $printer->text(str_repeat($char, $this->lineWidth)."\n");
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

    private function printWrapped(Printer $printer, string $text, int $indent = 0, int $maxWidth = 0, int $scale = 1): void
    {
        if ($maxWidth === 0) {
            $maxWidth = $this->lineWidth;
        }

        $available = $maxWidth - $indent;
        $words = explode(' ', $text);
        $current = '';
        $prefix = str_repeat(' ', $indent);

        foreach ($words as $word) {
            if ($current !== '' && mb_strwidth($current.' '.$word) > $available) {
                $this->printText($printer, $prefix.$current."\n", $scale);
                $current = $word;
            } else {
                $current = $current !== '' ? $current.' '.$word : $word;
            }
        }

        if ($current !== '') {
            $this->printText($printer, $prefix.$current."\n", $scale);
        }
    }

    /**
     * Print text, rendering CJK characters as bitmap images via GD.
     */
    private function printText(Printer $printer, string $text, int $scale = 1): void
    {
        if ($this->containsCjk($text) && $this->getCjkFontPath()) {
            $this->printTextAsImage($printer, $text, $scale);
        } else {
            $printer->text($text);
        }
    }

    /**
     * Render text to a bitmap image and print it.
     */
    private function printTextAsImage(Printer $printer, string $text, int $scale = 1): void
    {
        $text = rtrim($text, "\n");
        if ($text === '') {
            $printer->feed(1);

            return;
        }

        $fontSize = self::CJK_FONT_SIZE * $scale;
        $maxWidthPx = $this->paperDotsWidth();
        $font = $this->getCjkFontPath();

        $bbox = imagettfbbox($fontSize, 0, $font, $text);
        $textWidth = abs($bbox[2] - $bbox[0]) + 10;
        $textHeight = abs($bbox[7] - $bbox[1]) + 10;

        $imgWidth = min($textWidth, $maxWidthPx);
        $imgHeight = $textHeight;

        $img = imagecreate($imgWidth, $imgHeight);
        imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);

        $yBaseline = abs($bbox[7]) + 5;
        imagettftext($img, $fontSize, 0, 5, $yBaseline, $black, $font, $text);

        $tmpFile = sys_get_temp_dir().'/cjk_'.bin2hex(random_bytes(8)).'.png';
        imagepng($img, $tmpFile);
        imagedestroy($img);

        try {
            $escposImg = EscposImage::load($tmpFile);
            $printer->bitImage($escposImg);
        } finally {
            @unlink($tmpFile);
        }
    }

    private function containsCjk(string $text): bool
    {
        return (bool) preg_match('/[\x{2E80}-\x{9FFF}\x{F900}-\x{FAFF}\x{AC00}-\x{D7AF}]/u', $text);
    }

    private function getCjkFontPath(): ?string
    {
        if ($this->cjkFontResolved) {
            return $this->cjkFontPath;
        }

        $this->cjkFontResolved = true;

        foreach (self::CJK_FONT_CANDIDATES as $path) {
            if (file_exists($path)) {
                $this->cjkFontPath = $path;

                return $path;
            }
        }

        return null;
    }

    private function paperDotsWidth(): int
    {
        // Derive paper width from line width: >40 chars = 80mm, else 58mm
        $paperMm = $this->lineWidth > 40 ? 80 : 58;

        return self::PAPER_DOTS[$paperMm] ?? 576;
    }
}
