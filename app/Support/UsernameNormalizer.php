<?php

namespace App\Support;

/**
 * Canonicalizes a username for reserved-word lookups and case-insensitive
 * uniqueness so it cannot be bypassed via casing, spacing, or Persian/Arabic
 * character variants. Used by App\Rules\NotReservedUsername and
 * database\seeders\ReservedUsernameSeeder — keep both in sync with this
 * single normalization definition rather than duplicating the logic.
 */
final class UsernameNormalizer
{
    /**
     * Arabic-script variants normalized to their Persian canonical form
     * (Arabic Yeh/Kaf are visually near-identical to Persian Yeh/Kaf and are
     * commonly substituted by keyboards/IMEs).
     */
    private const CHAR_MAP = [
        "\u{064A}" => "\u{06CC}", // ي (Arabic Yeh) -> ی (Persian Yeh)
        "\u{0643}" => "\u{06A9}", // ك (Arabic Kaf) -> ک (Persian Kaf)
    ];

    /**
     * Stripped entirely before comparison: regular whitespace, zero-width
     * space/joiner/non-joiner (the zero-width non-joiner is the Persian
     * "half-space"), non-breaking space, hyphen, underscore.
     */
    private const STRIP_PATTERN = "/[\s\x{200B}\x{200C}\x{200D}\x{00A0}_-]+/u";

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = strtr($value, self::CHAR_MAP);
        $value = preg_replace(self::STRIP_PATTERN, '', $value) ?? $value;

        return $value;
    }
}
