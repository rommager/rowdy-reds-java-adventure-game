<?php

namespace Engine;

final class English
{
    public static function a(string $word): string
    {
        return (preg_match('/^[aeiou]/i', $word) ? 'an ' : 'a ') . $word;
    }

    /** "a", "a and b", "a, b, and c" */
    public static function join(array $words): string
    {
        $last = array_pop($words);
        return match (count($words)) {
            0 => (string) $last,
            1 => "$words[0] and $last",
            default => implode(', ', $words) . ", and $last",
        };
    }
}
