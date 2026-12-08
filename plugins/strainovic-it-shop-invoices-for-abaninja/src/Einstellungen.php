<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** Gespeicherte Einstellungen (WordPress-Optionen). */
final class Einstellungen
{
    public const SEITE = 'strainovic-it-shop-invoices-for-abaninja';
    public const OPTIONEN = ['sraf_token', 'sraf_konto', 'sraf_frist', 'sraf_protokoll'];

    public function token(): string
    {
        return (string) get_option('sraf_token', '');
    }

    public function konto(): string
    {
        return (string) get_option('sraf_konto', '');
    }

    public function zahlungsfrist(): int
    {
        return (int) get_option('sraf_frist', 30);
    }

    /** @param array<string, mixed> $eingabe Formularfelder der Einstellungsseite */
    public function speichern(array $eingabe): void
    {
        $text = static fn (string $feld): string => sanitize_text_field(wp_unslash((string) ($eingabe[$feld] ?? '')));
        if ($text('token') !== '') {
            update_option('sraf_token', $text('token'), false);
        }
        update_option('sraf_konto', $text('konto'), false);
        update_option('sraf_frist', max(0, min(120, (int) $text('frist'))), false);
    }
}
