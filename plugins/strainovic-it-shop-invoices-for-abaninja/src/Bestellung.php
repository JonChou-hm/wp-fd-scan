<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Eine Shop-Bestellung, unabhängig von der Shop-Plattform. */
final class Bestellung
{
    /** @param list<Position> $positionen */
    public function __construct(
        public readonly string $nummer,
        public readonly string $datum,
        public readonly string $email,
        public readonly string $firma,
        public readonly string $vorname,
        public readonly string $nachname,
        public readonly string $strasse,
        public readonly string $zusatz,
        public readonly string $plz,
        public readonly string $ort,
        public readonly string $land,
        public readonly string $telefon,
        public readonly array $positionen,
        public readonly string $kanton = '',
    ) {
    }

    public function istFirma(): bool
    {
        return trim($this->firma) !== '';
    }
}
