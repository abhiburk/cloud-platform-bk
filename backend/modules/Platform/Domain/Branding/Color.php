<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Branding;

/**
 * sRGB hex ↔ OKLCH (Björn Ottosson's OKLab) and WCAG 2.x contrast, for brand colours checked once on save.
 */
final readonly class Color
{
    private function __construct(public float $r, public float $g, public float $b) {}

    public static function hex(string $hex): self
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m) !== 1) {
            throw new \InvalidArgumentException('Expected #rrggbb.');
        }

        return new self(hexdec($m[1]) / 255, hexdec($m[2]) / 255, hexdec($m[3]) / 255);
    }

    public static function oklch(float $l, float $c, float $h): self
    {
        $a = $c * cos(deg2rad($h));
        $bb = $c * sin(deg2rad($h));
        $l_ = ($l + 0.3963377774 * $a + 0.2158037573 * $bb) ** 3;
        $m_ = ($l - 0.1055613458 * $a - 0.0638541728 * $bb) ** 3;
        $s_ = ($l - 0.0894841775 * $a - 1.2914855480 * $bb) ** 3;
        $lin = [
            4.0767416621 * $l_ - 3.3077115913 * $m_ + 0.2309699292 * $s_,
            -1.2684380046 * $l_ + 2.6097574011 * $m_ - 0.3413193965 * $s_,
            -0.0041960863 * $l_ - 0.7034186147 * $m_ + 1.7076147010 * $s_,
        ];
        [$r, $g, $b] = array_map(static fn (float $v): float => max(0.0, min(1.0, $v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055)), $lin);

        return new self($r, $g, $b);
    }

    /** @return array{0: float, 1: float, 2: float} lightness 0–1, chroma, hue degrees */
    public function toOklch(): array
    {
        [$r, $g, $b] = array_map(self::linear(...), [$this->r, $this->g, $this->b]);
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $A = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $B = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
        $h = rad2deg(atan2($B, $A));

        return [$L, sqrt($A ** 2 + $B ** 2), $h < 0 ? $h + 360 : $h];
    }

    public function css(): string
    {
        [$l, $c, $h] = $this->toOklch();

        return sprintf('oklch(%.3f %.3f %.3f)', $l, $c, $h);
    }

    /** WCAG contrast ratio 1–21. */
    public function contrast(self $other): float
    {
        [$a, $b] = [$this->luminance(), $other->luminance()];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private function luminance(): float
    {
        return 0.2126 * self::linear($this->r) + 0.7152 * self::linear($this->g) + 0.0722 * self::linear($this->b);
    }

    private static function linear(float $v): float
    {
        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
}
