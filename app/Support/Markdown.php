<?php

namespace App\Support;

/**
 * Escapes user-provided text that is interpolated into Markdown (mails go through CommonMark),
 * so it cannot become links, images, emphasis, headings, lists or quotes. Line breaks become
 * spaces, so the text cannot open a new block. "<" and "&" are left alone: Blade already turns
 * them into entities and escaping them again would show the entity text.
 */
final class Markdown
{
    private const SPECIAL = '/([\\\\`*_\[\]()#!|~])/';

    public static function escape(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = (string) preg_replace('/\s*[\r\n\x{2028}\x{2029}]+\s*/u', ' ', $text);
        $text = (string) preg_replace(self::SPECIAL, '\\\\$1', $text);

        // Block syntax at the start of the line: "> quote", "- item", "+ item", "=" and "1. item".
        return (string) preg_replace_callback(
            '/^(\s*)(?:([>\-+=])|(\d+)([.)]))/',
            fn (array $m) => $m[1].($m[2] !== '' ? '\\'.$m[2] : $m[3].'\\'.$m[4]),
            $text,
        );
    }
}
