<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Die letzten 50 Übertragungen, neueste zuerst (im Plugin als Option gespeichert). */
final class Protokoll
{
    private const MAX = 50;
    /** @var callable(): array */
    private $lesen;
    /** @var callable(array): void */
    private $schreiben;

    public function __construct(callable $lesen, callable $schreiben)
    {
        $this->lesen = $lesen;
        $this->schreiben = $schreiben;
    }

    /** @param array<string, mixed> $eintrag */
    public function eintragen(array $eintrag): void
    {
        $alle = ($this->lesen)();
        array_unshift($alle, $eintrag);
        ($this->schreiben)(array_slice($alle, 0, self::MAX));
    }

    /** @return list<array<string, mixed>> */
    public function eintraege(): array
    {
        return ($this->lesen)();
    }
}
