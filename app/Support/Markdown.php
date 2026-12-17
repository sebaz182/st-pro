<?php

namespace App\Support;

/**
 * Escapes user-provided text that is interpolated into Markdown (mails go through CommonMark),
 * so it cannot become links, images, emphasis or headings. "<", ">" and "&" are left alone:
 * Blade already turns them into entities and escaping them again would show the entity text.
 */
final class Markdown
{
    private const SPECIAL = '/([\\\\`*_\[\]()#!|~])/';

    public static function escape(?string $text): string
    {
        return $text === null ? '' : (string) preg_replace(self::SPECIAL, '\\\\$1', $text);
    }
}
