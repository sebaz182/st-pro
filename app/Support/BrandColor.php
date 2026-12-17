<?php

namespace App\Support;

/**
 * Theme variables (HSL, "H S% L%" as in app.css) for the business brand
 * color, adjusted for WCAG contrast in light and dark mode. Pure class.
 */
final class BrandColor
{
    private const LIGHT_BACKGROUND = [255, 255, 255];

    private const DARK_BACKGROUND = [10, 10, 10]; // hsl(0 0% 3.9%)

    private const MIN_CONTRAST = 3.0;

    private const TEXT_CONTRAST = 4.5;

    private const WHITE = '0 0% 100%';

    private const DARK_TEXT = '0 0% 9%';

    /**
     * @return array{light: array<string, string>, dark: array<string, string>}|null
     */
    public static function fromHex(?string $hex): ?array
    {
        if ($hex === null || ! preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return null;
        }

        // Rounded to the precision of the output, so the contrast that is
        // checked is the one the browser will render.
        [$h, $s, $l] = array_map(fn (float $v) => round($v, 1), self::rgbToHsl(...self::hexToRgb($hex)));

        return [
            'light' => self::variables($h, $s, self::adjust($h, $s, $l, self::LIGHT_BACKGROUND, -1)),
            'dark' => self::variables($h, $s, self::adjust($h, $s, $l, self::DARK_BACKGROUND, 1)),
        ];
    }

    /**
     * Button colors for mails (light variant, hex): background and text.
     *
     * @return array{background: string, text: string}|null
     */
    public static function mailButton(?string $hex): ?array
    {
        if ($hex === null || ! preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return null;
        }

        [$h, $s, $l] = array_map(fn (float $v) => round($v, 1), self::rgbToHsl(...self::hexToRgb($hex)));
        $l = self::adjust($h, $s, $l, self::LIGHT_BACKGROUND, -1);

        return [
            'background' => sprintf('#%02x%02x%02x', ...self::hslToRgb($h, $s, $l)),
            'text' => self::foreground($h, $s, $l) === self::WHITE ? '#ffffff' : '#171717',
        ];
    }

    /**
     * Foreground (text) color, as "H S% L%", with the best contrast over the
     * given color. Used by the mail buttons as well.
     */
    public static function foregroundFor(string $hex): string
    {
        [$h, $s, $l] = self::rgbToHsl(...self::hexToRgb($hex));

        return self::foreground($h, $s, $l);
    }

    /**
     * Contrast ratio (1 to 21) between two RGB colors.
     *
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    public static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @return array<string, string>
     */
    private static function variables(float $h, float $s, float $l): array
    {
        $primary = self::format($h, $s, $l);
        $foreground = self::foreground($h, $s, $l);

        return [
            '--primary' => $primary,
            '--primary-foreground' => $foreground,
            '--ring' => $primary,
            '--sidebar-primary' => $primary,
            '--sidebar-primary-foreground' => $foreground,
            '--sidebar-ring' => $primary,
        ];
    }

    /**
     * Moves the lightness (direction -1 darkens, 1 lightens) until the color
     * reaches the minimum contrast against the background.
     *
     * @param  array{0: int, 1: int, 2: int}  $background
     */
    private static function adjust(float $h, float $s, float $l, array $background, int $direction): float
    {
        while (self::contrast(self::hslToRgb($h, $s, $l), $background) < self::MIN_CONTRAST) {
            $next = $l + $direction * 0.5;

            if ($next < 0 || $next > 100) {
                break;
            }

            $l = $next;
        }

        return $l;
    }

    private static function foreground(float $h, float $s, float $l): string
    {
        $rgb = self::hslToRgb($h, $s, $l);
        $white = self::contrast($rgb, [255, 255, 255]);
        $dark = self::contrast($rgb, self::hslToRgb(0, 0, 9));

        if ($white >= self::TEXT_CONTRAST || $white >= $dark) {
            return self::WHITE;
        }

        return self::DARK_TEXT;
    }

    private static function format(float $h, float $s, float $l): string
    {
        return round($h, 1).' '.round($s, 1).'% '.round($l, 1).'%';
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hexToRgb(string $hex): array
    {
        return [
            (int) hexdec(substr($hex, 1, 2)),
            (int) hexdec(substr($hex, 3, 2)),
            (int) hexdec(substr($hex, 5, 2)),
        ];
    }

    /**
     * @return array{0: float, 1: float, 2: float} hue 0-360, saturation and lightness 0-100
     */
    private static function rgbToHsl(int $r, int $g, int $b): array
    {
        $r /= 255;
        $g /= 255;
        $b /= 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, $l * 100];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s * 100, $l * 100];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hslToRgb(float $h, float $s, float $l): array
    {
        $s /= 100;
        $l /= 100;
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;

        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [
            (int) round(($r + $m) * 255),
            (int) round(($g + $m) * 255),
            (int) round(($b + $m) * 255),
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private static function luminance(array $rgb): float
    {
        [$r, $g, $b] = array_map(function (int $channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
