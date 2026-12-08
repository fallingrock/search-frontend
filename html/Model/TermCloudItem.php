<?php

namespace Model;
/**
 * Data transfer object representing a rendered term in the cloud,
 * maintaining global term boundaries statically to dynamically scale styles.
 */
class TermCloudItem {
    private static int $minCount = PHP_INT_MAX;
    private static int $maxCount = PHP_INT_MIN;
    private static int $range = 0;
    private readonly string $term;
    private readonly int $count;

    public function __construct(string $term, int $count) {
        $this->count = $count;
        $this->term = $term;

        self::$minCount = min(self::$minCount, $this->count);
        self::$maxCount = max(self::$maxCount, $this->count);
        self::$range = self::$maxCount - self::$minCount;
    }

    public function getTerm(): string {
        return htmlspecialchars($this->term);
    }

    private function getFontSize(): float {
        return round(self::scaleFontSize($this->count - 1), 1);
    }

    private function getFontWeight(): int {
        return self::scaleFontWeight($this->count - 1);
    }

    private function getColor(): string {
        return self::scaleColor($this->count - 1);
    }

    public function getStyle(): string {
        return "font-size:{$this->getFontSize()}px; font-weight:{$this->getFontWeight()}; color: {$this->getColor()};";
    }

    public function getLink(): string {
        $query = http_build_query([
                                      PARM_LISTNAME => LISTNAME_ALL,
                                      PARM_QUERY => $this->term,
                                      PARM_SOURCE => ClickSource::CLOUD->value,
                                  ]);

        return "results.php?$query";
    }

    public function getTooltip(): string {
        $searchTerm = ngettext('search', 'searches', $this->count);

        return "$this->count $searchTerm";
    }

    /**
     * Square-root scaling so high-frequency terms don't dwarf others.
     */
    private static function scaleFontSize(int $count): float {
        if (self::$range <= 0) {
            return (MIN_FONT_PX + MAX_FONT_PX) / 2;
        }

        $weight = log($count) / log(self::$maxCount);
//        $weight = sqrt($count) / sqrt(self::$maxCount);
        $size = MIN_FONT_PX + ((MAX_FONT_PX - MIN_FONT_PX) * $weight);

        return round($size, 1);
    }

    private static function scaleFontWeight(int $count): int {
        if (self::$range <= 0) {
            return 500;
        }
        $t = ($count - self::$minCount) / self::$range;
        return 400 + (int)round($t * 300); // 400 (normal) .. 700 (bold)
    }

    /**
     * Lighter blue for low search counts, darker navy for popular terms.
     */
    private static function scaleColor(int $count): string {
        $t = self::$range > 0 ? ($count - self::$minCount) / self::$range : 0.5;
        $lightness = 58 - $t * 38; // 58% (light) down to 20% (dark)
        return "hsl(210, 70%, $lightness%)";
    }
}
