<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/**
 * Eine Bestellung nach AbaNinja: Adresse anlegen (bei gemeldeter Dublette mit derselben E-Mail
 * diese verwenden, sonst trotzdem neu), Rechnung anlegen, protokollieren.
 */
final class Uebertragung
{
    /** @var callable(): string */
    private $jetzt;

    /** @param string $sprache Sprache neuer AbaNinja-Adressen (de, fr, it, en) */
    public function __construct(private readonly AbaNinjaApi $api, private readonly int $zahlungsfristTage, private readonly Protokoll $protokoll, callable $jetzt, private readonly string $sprache = 'de')
    {
        $this->jetzt = $jetzt;
    }

    /** @return array{rechnung: string, rechnungsnummer: string, kunde: string, neuerKunde: bool, betrag: float, empfaenger: array<string, string>} */
    public function uebertragen(Bestellung $b): array
    {
        try {
            $neu = Adresse::ausBestellung($b, 'Webshop', $this->sprache);
            $r = $this->api->adresseAnlegen($neu);
            $adresse = $r['angelegt'];
            $neuerKunde = $adresse !== null;
            if ($adresse === null) {
                $adresse = Adresse::mitMail($r['dubletten'], $b->email);
                $neuerKunde = $adresse === null;
                $adresse ??= $this->api->adresseAnlegen($neu, true)['angelegt'] ?? [];
            }
            $empfaenger = Adresse::empfaenger($adresse);
            $rechnung = Rechnung::bauen($b, $empfaenger, $this->zahlungsfristTage);
            $dokument = $this->api->rechnungAnlegen($rechnung);
        } catch (\RuntimeException | \DomainException $e) {
            $this->protokoll->eintragen(['zeit' => ($this->jetzt)(), 'bestellung' => $b->nummer, 'ok' => false, 'ergebnis' => $e->getMessage()]);
            throw $e;
        }
        $nummer = (string) ($dokument['invoiceNumber'] ?? $dokument['uuid'] ?? '');
        $kunde = (string) ($adresse['uuid'] ?? '');
        $this->protokoll->eintragen([
            'zeit' => ($this->jetzt)(),
            'bestellung' => $b->nummer,
            'ok' => true,
            'ergebnis' => $neuerKunde
                /* translators: 1: AbaNinja invoice number, 2: AbaNinja address UUID */
                ? sprintf(__('Invoice %1$s to new customer %2$s', 'strainovic-it-shop-invoices-for-abaninja'), $nummer, $kunde)
                /* translators: 1: AbaNinja invoice number, 2: AbaNinja address UUID */
                : sprintf(__('Invoice %1$s to customer %2$s', 'strainovic-it-shop-invoices-for-abaninja'), $nummer, $kunde),
        ]);

        return [
            'rechnung' => (string) ($dokument['uuid'] ?? ''),
            'rechnungsnummer' => $nummer,
            'kunde' => $kunde,
            'neuerKunde' => $neuerKunde,
            'betrag' => isset($dokument['documentTotal']) ? round((float) $dokument['documentTotal'], 2) : Rechnung::total($rechnung),
            'empfaenger' => $empfaenger,
        ];
    }
}
