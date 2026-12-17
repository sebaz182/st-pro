<?php

namespace App\Support;

/**
 * Company theme (docs/proyecto.md 4.2.1): turns the six colors the business
 * chooses (plus a light or dark base) into the full set of CSS variables of
 * app.css, so the text over each background always reads well. Pure class:
 * no request, no session, no database.
 *
 * Everything is computed on HSL values rounded to the precision of the
 * output ("H S% L%", one decimal), so the contrast that is checked is the one
 * the browser renders.
 */
final class ThemePalette
{
    public const BASES = ['light', 'dark'];

    public const COLOR_KEYS = ['primary', 'secondary', 'background', 'card', 'sidebar', 'sidebar_active'];

    /** WCAG contrast for text. */
    public const TEXT_CONTRAST = 4.5;

    /** WCAG contrast for controls and graphics (buttons, error color). */
    public const UI_CONTRAST = 3.0;

    /** Below this a selected menu item cannot be told from the menu. */
    private const MIN_ACTIVE_CONTRAST = 1.15;

    private const WHITE = [0.0, 0.0, 100.0];

    private const DARK_TEXT = [0.0, 0.0, 1.0];

    /**
     * Neutral colors used for the keys that are not given.
     */
    private const DEFAULTS = [
        'light' => [
            'primary' => '#1d4ed8',
            'secondary' => '#e5e7eb',
            'background' => '#f8fafc',
            'card' => '#ffffff',
            'sidebar' => '#f1f5f9',
            'sidebar_active' => '#bfdbfe',
        ],
        'dark' => [
            'primary' => '#60a5fa',
            'secondary' => '#27272a',
            'background' => '#0a0a0a',
            'card' => '#171717',
            'sidebar' => '#111111',
            'sidebar_active' => '#262626',
        ],
    ];

    /**
     * Suggested starting points (key => base and colors; label in lang/es/business.php "palettes").
     */
    public const PRESETS = [
        'technical_blue' => [
            'base' => 'light',
            'primary' => '#1d4ed8', 'secondary' => '#e0e7ff', 'background' => '#f8fafc',
            'card' => '#ffffff', 'sidebar' => '#0f172a', 'sidebar_active' => '#1e3a8a',
        ],
        'green' => [
            'base' => 'light',
            'primary' => '#15803d', 'secondary' => '#dcfce7', 'background' => '#f7fdf9',
            'card' => '#ffffff', 'sidebar' => '#052e16', 'sidebar_active' => '#166534',
        ],
        'orange' => [
            'base' => 'light',
            'primary' => '#c2410c', 'secondary' => '#ffedd5', 'background' => '#fffaf5',
            'card' => '#ffffff', 'sidebar' => '#431407', 'sidebar_active' => '#9a3412',
        ],
        'graphite' => [
            'base' => 'dark',
            'primary' => '#38bdf8', 'secondary' => '#374151', 'background' => '#111827',
            'card' => '#1f2937', 'sidebar' => '#0b1220', 'sidebar_active' => '#1f2937',
        ],
        'burgundy' => [
            'base' => 'light',
            'primary' => '#9f1239', 'secondary' => '#ffe4e6', 'background' => '#fff8f9',
            'card' => '#ffffff', 'sidebar' => '#4c0519', 'sidebar_active' => '#881337',
        ],
    ];

    /**
     * Suggested brand colors.
     */
    public const BRAND_COLORS = ['#1d4ed8', '#0f766e', '#15803d', '#c2410c', '#9f1239', '#7e22ce', '#334155', '#b45309'];

    /**
     * @return list<array{key: string, label: string, theme: array<string, string>}>
     */
    public static function presets(): array
    {
        return array_map(
            fn (string $key, array $preset) => ['key' => $key, 'label' => __("business.palettes.{$key}"), 'theme' => $preset],
            array_keys(self::PRESETS),
            self::PRESETS,
        );
    }

    /**
     * @return list<string>
     */
    public static function suggestedBrandColors(): array
    {
        return self::BRAND_COLORS;
    }

    /**
     * Clean theme: base and the six colors in lowercase "#rrggbb". Missing or
     * invalid values take the neutral default of the base, so the result is
     * always complete.
     *
     * @param  array<string, mixed>  $input
     * @return array{base: string, primary: string, secondary: string, background: string, card: string, sidebar: string, sidebar_active: string}
     */
    public static function normalize(array $input): array
    {
        $base = in_array($input['base'] ?? null, self::BASES, true) ? $input['base'] : 'light';
        $theme = ['base' => $base];

        foreach (self::COLOR_KEYS as $key) {
            $value = $input[$key] ?? null;
            $value = is_string($value) ? strtolower(trim($value)) : '';
            $theme[$key] = preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : self::DEFAULTS[$base][$key];
        }

        return $theme;
    }

    /**
     * Variables (as "H S% L%", with the "--" name) and contrast warnings.
     *
     * @param  array<string, mixed>  $theme
     * @return array{variables: array<string, string>, warnings: list<array{code: string, color: string, ratio: float, required: float, message: string}>}
     */
    public static function build(array $theme): array
    {
        $theme = self::normalize($theme);
        $warnings = [];

        $background = self::fromHex($theme['background']);
        $card = self::fromHex($theme['card']);
        $secondary = self::fromHex($theme['secondary']);
        $sidebar = self::fromHex($theme['sidebar']);
        $sidebarActive = self::fromHex($theme['sidebar_active']);

        $foreground = self::textOver($background);
        $cardForeground = self::textOver($card);
        $secondaryForeground = self::textOver($secondary);
        $sidebarForeground = self::textOver($sidebar);
        $sidebarActiveForeground = self::textOver($sidebarActive);

        // Buttons and links: the chosen color, moved away from the page
        // background only as far as needed to be 3:1 against it.
        $primary = self::separate(self::fromHex($theme['primary']), $background, self::UI_CONTRAST);
        $primaryForeground = self::textOver($primary);
        $sidebarPrimary = self::separate($primary, $sidebar, self::UI_CONTRAST);
        $sidebarPrimaryForeground = self::textOver($sidebarPrimary);

        // Slightly toward the text color, as long as the text still reads over it.
        $muted = $background;

        foreach ([0.05, 0.04, 0.03, 0.02, 0.01] as $weight) {
            $candidate = self::mix($background, $foreground, $weight);

            if (self::contrast($foreground, $candidate) >= self::TEXT_CONTRAST + 0.05) {
                $muted = $candidate;

                break;
            }
        }

        $mutedForeground = self::softText($foreground, $muted);

        $destructive = self::separate([0.0, 84.2, 50.0], $background, self::UI_CONTRAST, [0.0, 84.2]);
        $destructiveForeground = self::textOver($destructive);

        $variables = [
            '--background' => self::format($background),
            '--foreground' => self::format($foreground),
            '--card' => self::format($card),
            '--card-foreground' => self::format($cardForeground),
            '--popover' => self::format($card),
            '--popover-foreground' => self::format($cardForeground),
            '--primary' => self::format($primary),
            '--primary-foreground' => self::format($primaryForeground),
            '--secondary' => self::format($secondary),
            '--secondary-foreground' => self::format($secondaryForeground),
            '--muted' => self::format($muted),
            '--muted-foreground' => self::format($mutedForeground),
            '--accent' => self::format($secondary),
            '--accent-foreground' => self::format($secondaryForeground),
            '--destructive' => self::format($destructive),
            '--destructive-foreground' => self::format($destructiveForeground),
            '--border' => self::format(self::mix($background, $foreground, 0.14)),
            '--input' => self::format(self::mix($background, $foreground, 0.18)),
            '--ring' => self::format($primary),
            '--sidebar-background' => self::format($sidebar),
            '--sidebar-foreground' => self::format($sidebarForeground),
            '--sidebar-primary' => self::format($sidebarPrimary),
            '--sidebar-primary-foreground' => self::format($sidebarPrimaryForeground),
            '--sidebar-accent' => self::format($sidebarActive),
            '--sidebar-accent-foreground' => self::format($sidebarActiveForeground),
            '--sidebar-border' => self::format(self::mix($sidebar, $sidebarForeground, 0.14)),
            '--sidebar-ring' => self::format($sidebarPrimary),
        ];

        // Warnings: what could not reach the minimum even after the automatic adjustment.
        $checks = [
            ['text', 'background', $foreground, $background, self::TEXT_CONTRAST],
            ['text', 'card', $cardForeground, $card, self::TEXT_CONTRAST],
            ['text', 'primary', $primaryForeground, $primary, self::TEXT_CONTRAST],
            ['text', 'secondary', $secondaryForeground, $secondary, self::TEXT_CONTRAST],
            ['text', 'sidebar', $sidebarForeground, $sidebar, self::TEXT_CONTRAST],
            ['text', 'sidebar_active', $sidebarActiveForeground, $sidebarActive, self::TEXT_CONTRAST],
            ['text', 'muted', $mutedForeground, $muted, self::TEXT_CONTRAST],
            ['primary', 'primary', $primary, $background, self::UI_CONTRAST],
            ['destructive', 'destructive', $destructive, $background, self::UI_CONTRAST],
            ['sidebar_active', 'sidebar_active', $sidebarActive, $sidebar, self::MIN_ACTIVE_CONTRAST],
        ];

        foreach ($checks as [$code, $color, $a, $b, $required]) {
            $ratio = round(self::contrast($a, $b), 2);

            if ($ratio < $required) {
                $warnings[] = [
                    'code' => $code,
                    'color' => $color,
                    'ratio' => $ratio,
                    'required' => $required,
                    'message' => __("business.theme_warnings.{$code}", [
                        'color' => mb_strtolower(__("business.theme_colors.{$color}")),
                        'ratio' => number_format($ratio, 1, ',', ''),
                        'required' => number_format($required, 1, ',', ''),
                    ]),
                ];
            }
        }

        return ['variables' => $variables, 'warnings' => $warnings];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array<string, string>
     */
    public static function variables(array $theme): array
    {
        return self::build($theme)['variables'];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return list<array{code: string, color: string, ratio: float, required: float, message: string}>
     */
    public static function warnings(array $theme): array
    {
        return self::build($theme)['warnings'];
    }

    /**
     * Contrast ratio (1 to 21) between two "H S L" colors.
     *
     * @param  array{0: float, 1: float, 2: float}  $a
     * @param  array{0: float, 1: float, 2: float}  $b
     */
    public static function contrast(array $a, array $b): float
    {
        return BrandColor::contrast(self::toRgb($a), self::toRgb($b));
    }

    /**
     * White or near-black, whichever reads better over the color.
     *
     * @param  array{0: float, 1: float, 2: float}  $color
     * @return array{0: float, 1: float, 2: float}
     */
    private static function textOver(array $color): array
    {
        return self::contrast(self::WHITE, $color) >= self::contrast(self::DARK_TEXT, $color)
            ? self::WHITE
            : self::DARK_TEXT;
    }

    /**
     * Moves the lightness of the color away from the background (darker over
     * a light one, lighter over a dark one) until it reaches the contrast.
     * With $fixed, hue and saturation are replaced (used for the error color).
     *
     * @param  array{0: float, 1: float, 2: float}  $color
     * @param  array{0: float, 1: float, 2: float}  $background
     * @param  array{0: float, 1: float}|null  $fixed
     * @return array{0: float, 1: float, 2: float}
     */
    private static function separate(array $color, array $background, float $minimum, ?array $fixed = null): array
    {
        [$h, $s, $l] = $color;

        if ($fixed !== null) {
            [$h, $s] = $fixed;
        }

        $direction = self::luminance($background) > 0.18 ? -1 : 1;

        while (self::contrast([$h, $s, $l], $background) < $minimum) {
            $next = round($l + $direction * 0.5, 1);

            if ($next < 0 || $next > 100) {
                break;
            }

            $l = $next;
        }

        return [$h, $s, $l];
    }

    /**
     * Secondary text: the text color moved toward the background while it
     * still keeps 4.5:1 over $over.
     *
     * @param  array{0: float, 1: float, 2: float}  $text
     * @param  array{0: float, 1: float, 2: float}  $over
     * @return array{0: float, 1: float, 2: float}
     */
    private static function softText(array $text, array $over): array
    {
        $best = $text;

        for ($step = 1; $step <= 20; $step++) {
            $candidate = self::mix($text, $over, $step * 0.02);

            if (self::contrast($candidate, $over) < self::TEXT_CONTRAST + 0.1) {
                break;
            }

            $best = $candidate;
        }

        return $best;
    }

    /**
     * Mix of two colors in RGB; $weight is the share of $b.
     *
     * @param  array{0: float, 1: float, 2: float}  $a
     * @param  array{0: float, 1: float, 2: float}  $b
     * @return array{0: float, 1: float, 2: float}
     */
    private static function mix(array $a, array $b, float $weight): array
    {
        $ra = self::toRgb($a);
        $rb = self::toRgb($b);

        return self::fromRgb(
            (int) round($ra[0] + ($rb[0] - $ra[0]) * $weight),
            (int) round($ra[1] + ($rb[1] - $ra[1]) * $weight),
            (int) round($ra[2] + ($rb[2] - $ra[2]) * $weight),
        );
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private static function format(array $color): string
    {
        return self::trim($color[0]).' '.self::trim($color[1]).'% '.self::trim($color[2]).'%';
    }

    private static function trim(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private static function fromHex(string $hex): array
    {
        return self::fromRgb(
            (int) hexdec(substr($hex, 1, 2)),
            (int) hexdec(substr($hex, 3, 2)),
            (int) hexdec(substr($hex, 5, 2)),
        );
    }

    /**
     * @return array{0: float, 1: float, 2: float} HSL rounded to one decimal
     */
    private static function fromRgb(int $r, int $g, int $b): array
    {
        $r /= 255;
        $g /= 255;
        $b /= 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, round($l * 100, 1)];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [round($h * 60, 1), round($s * 100, 1), round($l * 100, 1)];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     * @return array{0: int, 1: int, 2: int}
     */
    private static function toRgb(array $color): array
    {
        [$h, $s, $l] = $color;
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
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private static function luminance(array $color): float
    {
        [$r, $g, $b] = array_map(function (int $channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::toRgb($color));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
