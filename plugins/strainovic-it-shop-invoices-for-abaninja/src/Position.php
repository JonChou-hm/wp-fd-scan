<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Eine Rechnungsposition aus dem Shop: Artikel, Versand oder Gebühr, Betrag inklusive MWST. */
final class Position
{
    public function __construct(
        public readonly string $bezeichnung,
        public readonly string $artikelnummer,
        public readonly float $menge,
        public readonly float $brutto,
        public readonly float $mwstSatz,
    ) {
    }
}
