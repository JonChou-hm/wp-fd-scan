<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/**
 * Adresse für POST /accounts/{uuid}/addresses/v2/addresses. AbaNinja verlangt bei Personen eine
 * Anrede (Mr, Ms, Family); der Shop kennt kein Geschlecht, und es wird nie aus dem Namen
 * abgeleitet. Darum wird jeder Kunde als Adresse vom Typ «company» angelegt, bei Privatkunden
 * mit dem vollen Namen als Name.
 */
final class Adresse
{
    /** @return array<string, mixed> */
    public static function ausBestellung(Bestellung $b, string $tag = 'Webshop', string $sprache = 'de'): array
    {
        $person = trim($b->vorname . ' ' . $b->nachname);
        $name = $b->istFirma() ? trim($b->firma) : ($person !== '' ? $person : $b->email);
        $kontakte = [['type' => 'email', 'value' => $b->email, 'primary' => true]];
        if ($b->telefon !== '') {
            $kontakte[] = ['type' => 'phone', 'value' => $b->telefon, 'primary' => false];
        }
        $postadresse = ['address' => $b->strasse];
        if (preg_match('/^(.*?)\s+(\d+\s*[a-zA-Z]?)$/u', trim($b->strasse), $m)) {
            $postadresse = ['address' => $m[1], 'street_number' => str_replace(' ', '', $m[2])];
        }
        if ($b->zusatz !== '') {
            $postadresse['additional_field'] = $b->zusatz;
        }
        $land = strtoupper($b->land !== '' ? $b->land : 'CH');
        $postadresse += ['city' => $b->ort, 'zip_code' => $b->plz, 'country_code' => $land];
        // AbaNinja verlangt bei CH den Kanton (zwei Buchstaben); WooCommerce fragt ihn meist nicht ab
        $kanton = preg_match('/^[A-Z]{2}$/', strtoupper($b->kanton)) ? strtoupper($b->kanton) : Kanton::ausPlz($b->plz);
        if ($land === 'CH' && $kanton !== null) {
            $postadresse['state'] = $kanton;
        }

        $adresse = [
            'type' => 'company',
            'name' => $name,
            'language' => $sprache,
            'currency_code' => 'CHF',
            'contacts' => $kontakte,
            'addresses' => [$postadresse],
            'tags' => [$tag],
        ];
        if ($b->istFirma() && $person !== '') {
            /* translators: %s: name of the contact person at the customer's company */
            $adresse['private_notes'] = sprintf(__('Contact person: %s', 'strainovic-it-shop-invoices-for-abaninja'), $person);
        }

        return $adresse;
    }

    /**
     * Aus den Dubletten, die AbaNinja beim Anlegen meldet (HTTP 409), die mit derselben E-Mail.
     *
     * @param list<array<string, mixed>> $kandidaten
     * @return array<string, mixed>|null
     */
    public static function mitMail(array $kandidaten, string $mail): ?array
    {
        foreach ($kandidaten as $k) {
            foreach ($k['contacts'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'email' && strcasecmp((string) ($c['value'] ?? ''), $mail) === 0) {
                    return $k;
                }
            }
        }

        return null;
    }

    /**
     * Empfänger einer Rechnung: Postadresse plus Firma oder Person.
     *
     * @param array<string, mixed> $adresse Adresse, wie AbaNinja sie liefert
     * @return array<string, string>
     */
    public static function empfaenger(array $adresse): array
    {
        $post = (string) ($adresse['addresses'][0]['uuid'] ?? '');
        $schluessel = ($adresse['type'] ?? '') === 'person' ? 'personUuid' : 'companyUuid';

        return ['addressUuid' => $post, $schluessel => (string) ($adresse['uuid'] ?? '')];
    }
}
