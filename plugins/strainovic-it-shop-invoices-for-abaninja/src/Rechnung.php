<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/**
 * Body für POST /accounts/{uuid}/documents/v2/invoices. AbaNinja rechnet das Total selbst aus
 * Menge × Stückpreis; ein Stückpreis, der nicht auf den Rappen aufgeht, wird darum zu einer
 * Position «Menge × Artikel» mit dem Gesamtpreis, damit das Total genau dem Shop entspricht.
 */
final class Rechnung
{
    /**
     * @param array<string, string> $empfaenger Adresse::empfaenger()
     * @return array{documents: list<array<string, mixed>>}
     */
    public static function bauen(Bestellung $b, array $empfaenger, int $zahlungsfristTage): array
    {
        $positionen = [];
        foreach ($b->positionen as $i => $p) {
            $stueck = $p->menge > 0 ? $p->brutto / $p->menge : $p->brutto;
            $geht = abs(round($stueck, 2) * $p->menge - $p->brutto) < 0.0001;
            $zeile = [
                'kind' => 'product',
                'positionNumber' => $i + 1,
                'productDescription' => $geht ? $p->bezeichnung : self::menge($p->menge) . ' × ' . $p->bezeichnung,
            ];
            if ($p->artikelnummer !== '') {
                $zeile['productNumber'] = $p->artikelnummer;
            }
            $zeile['quantity'] = $geht ? (float) $p->menge : 1.0;
            $zeile['singlePrice'] = $geht ? round($stueck, 2) : round($p->brutto, 2);
            $zeile['vat'] = ['percentage' => $p->mwstSatz];
            $positionen[] = $zeile;
        }
        $datum = new \DateTimeImmutable($b->datum);
        /* translators: %s: shop order number */
        $titel = sprintf(__('Order %s', 'strainovic-it-shop-invoices-for-abaninja'), $b->nummer);

        return ['documents' => [[
            'currencyCode' => 'CHF',
            'title' => $titel,
            'reference' => $titel,
            'invoiceDate' => $datum->format('Y-m-d'),
            'dueDate' => $datum->modify('+' . $zahlungsfristTage . ' days')->format('Y-m-d'),
            'pricesIncludeVat' => true,
            'positions' => $positionen,
            'receiver' => $empfaenger,
        ]]];
    }

    /** Total, wie AbaNinja es aus den Positionen bildet. @param array{documents: list<array<string, mixed>>} $rechnung */
    public static function total(array $rechnung): float
    {
        $summe = 0.0;
        foreach ($rechnung['documents'][0]['positions'] as $p) {
            $summe += $p['quantity'] * $p['singlePrice'];
        }

        return round($summe, 2);
    }

    private static function menge(float $menge): string
    {
        return rtrim(rtrim(number_format($menge, 3, '.', ''), '0'), '.');
    }
}
