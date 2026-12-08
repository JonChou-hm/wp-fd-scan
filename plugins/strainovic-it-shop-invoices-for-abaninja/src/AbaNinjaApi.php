<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Die AbaNinja-Endpunkte, die das Plugin braucht (Bearer-Token aus den AbaNinja-Einstellungen). */
final class AbaNinjaApi
{
    public const BASIS = 'https://api.abaninja.ch';

    /** @var callable */
    private $http;

    public function __construct(callable $http, private readonly string $token, private string $konto = '', private readonly string $basis = self::BASIS)
    {
        $this->http = $http;
    }

    /** Konto-UUID aus der Einstellung, sonst das erste Konto des Tokens. */
    public function konto(): string
    {
        if (trim($this->konto) === '') {
            $konten = $this->anfrage('GET', '/users/v2/me/accounts')[1]['data'] ?? [];
            $this->konto = (string) ($konten[0]['uuid'] ?? '');
            if ($this->konto === '') {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Meldung, Ausgabe erfolgt maskiert
                throw new AbaNinjaFehler(__('The AbaNinja token does not belong to any account.', 'strainovic-it-shop-invoices-for-abaninja'));
            }
        }

        return trim($this->konto);
    }

    /**
     * @param array<string, mixed> $adresse
     * @return array{angelegt: ?array<string, mixed>, dubletten: list<array<string, mixed>>}
     */
    public function adresseAnlegen(array $adresse, bool $trotzdem = false): array
    {
        [$status, $daten] = $this->anfrage('POST', '/accounts/' . $this->konto() . '/addresses/v2/addresses' . ($trotzdem ? '?force=true' : ''), $adresse, [409]);
        if ($status === 409) {
            $liste = is_array($daten) ? ($daten['data'] ?? []) : [];

            return ['angelegt' => null, 'dubletten' => array_values(is_array($liste) ? $liste : [])];
        }

        return ['angelegt' => (array) ($daten['data'] ?? []), 'dubletten' => []];
    }

    /**
     * @param array<string, mixed> $rechnung
     * @return array<string, mixed> das angelegte Dokument
     */
    public function rechnungAnlegen(array $rechnung): array
    {
        return $this->dokumentAnlegen('invoices', $rechnung);
    }

    /**
     * @param array<string, mixed> $gutschrift Body für POST …/documents/v2/credit-notes
     * @return array<string, mixed> das angelegte Dokument
     */
    public function gutschriftAnlegen(array $gutschrift): array
    {
        return $this->dokumentAnlegen('credit-notes', $gutschrift);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function dokumentAnlegen(string $art, array $body): array
    {
        [, $daten] = $this->anfrage('POST', '/accounts/' . $this->konto() . '/documents/v2/' . $art, $body);

        return (array) ($daten['data']['documents'][0] ?? []);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param list<int> $erlaubt Fehlerstatus, die kein Fehler sind (etwa 409 Dubletten)
     * @return array{0: int, 1: mixed}
     */
    private function anfrage(string $method, string $pfad, ?array $body = null, array $erlaubt = []): array
    {
        if (trim($this->token) === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Meldung, Ausgabe erfolgt maskiert
            throw new AbaNinjaFehler(__('No AbaNinja API token is set.', 'strainovic-it-shop-invoices-for-abaninja'));
        }
        $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . trim($this->token)];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $antwort = ($this->http)($method, $this->basis . $pfad, $headers, $body === null ? '' : (string) json_encode($body));
        if ($antwort['status'] === 0) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Meldung, Ausgabe erfolgt maskiert
            throw new AbaNinjaFehler(__('AbaNinja cannot be reached.', 'strainovic-it-shop-invoices-for-abaninja'));
        }
        $daten = json_decode($antwort['body'], true);
        if (($antwort['status'] < 200 || $antwort['status'] >= 300) && !in_array($antwort['status'], $erlaubt, true)) {
            $meldung = is_array($daten) ? (string) ($daten['message'] ?? $daten['error_description'] ?? $daten['error'] ?? '') : '';
            $detail = is_array($daten) && isset($daten['detail']) ? (is_string($daten['detail']) ? $daten['detail'] : (string) json_encode($daten['detail'], JSON_UNESCAPED_UNICODE)) : '';
            $text = trim($meldung . ($detail !== '' && $detail !== $meldung ? ' ' . $detail : ''));
            $fehler = $text === ''
                /* translators: %d: HTTP status code */
                ? sprintf(__('AbaNinja responds with HTTP %d', 'strainovic-it-shop-invoices-for-abaninja'), $antwort['status'])
                /* translators: 1: HTTP status code, 2: error message from AbaNinja */
                : sprintf(__('AbaNinja responds with HTTP %1$d: %2$s', 'strainovic-it-shop-invoices-for-abaninja'), $antwort['status'], $text);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Meldung, Ausgabe erfolgt maskiert
            throw new AbaNinjaFehler($fehler);
        }

        return [$antwort['status'], $daten];
    }
}
