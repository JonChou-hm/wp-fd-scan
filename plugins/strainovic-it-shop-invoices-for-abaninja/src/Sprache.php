<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Bildet die Sprache der WordPress-Seite auf die mitgelieferten Übersetzungen und auf AbaNinja ab. */
final class Sprache
{
    /** Mitgelieferte Übersetzung unter languages/ für die Seitensprache, null = englischer Quelltext. */
    public static function datei(string $locale): ?string
    {
        if ($locale === 'de_CH' || str_starts_with($locale, 'de_CH_')) {
            return 'de_CH';
        }

        return match (substr($locale, 0, 3)) {
            'de_' => 'de_DE',
            'fr_' => 'fr_FR',
            'it_' => 'it_IT',
            default => null,
        };
    }

    /** Sprache einer neuen AbaNinja-Adresse (de, fr, it, sonst en). */
    public static function abaninja(string $locale): string
    {
        $sprache = substr($locale, 0, 2);

        return in_array($sprache, ['de', 'fr', 'it'], true) ? $sprache : 'en';
    }
}
