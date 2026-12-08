<?php

/**
 * Typed access to plugin settings.
 *
 * @package Nestero\Fakturownia\Infrastructure\Settings
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Settings;

use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use WC_Order;

/**
 * Wraps the `nestero_fakt_settings` option.
 */
final class Settings
{
    private const OPTION_NAME = 'nestero_fakt_settings';

    /**
     * How long detailed logging stays on, in seconds.
     */
    public const DEBUG_TTL = 259200;

    /**
     * @var array<string, mixed>
     */
    private array $cache = array();

    /**
     * Get a setting value by section and key.
     *
     * @param mixed $default_value Default value.
     * @return mixed
     */
    public function get( string $section, string $key, mixed $default_value = null ): mixed
    {
        $all = $this->all();

        return $all[ $section ][ $key ] ?? $default_value;
    }

    /**
     * Set a setting value.
     *
     * @param mixed $value Value to store.
     */
    public function set( string $section, string $key, mixed $value ): void
    {
        $all                     = $this->all();
        $all[ $section ]         = $all[ $section ] ?? array();
        $all[ $section ][ $key ] = $value;

        $this->save( $all );
    }

    /**
     * Return all settings.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ( empty( $this->cache ) ) {
            $this->cache = get_option( self::OPTION_NAME, array() );
        }

        return $this->cache;
    }

    /**
     * Replace all settings.
     *
     * @param array<string, mixed> $settings New settings array.
     */
    public function save( array $settings ): void
    {
        $this->cache = $settings;
        update_option( self::OPTION_NAME, $settings, true );
    }

    /**
     * Get the configured Fakturownia subdomain (without protocol).
     */
    public function subdomain(): string
    {
        return sanitize_text_field( $this->get( 'connection', 'subdomain', '' ) );
    }

    /**
     * Build the API base URL for the configured account.
     */
    public function apiBaseUrl(): string
    {
        $subdomain = $this->subdomain();

        if ( $subdomain === '' ) {
            return '';
        }

        return 'https://' . $subdomain . '.fakturownia.pl';
    }

    /**
     * Get the configured department ID.
     */
    public function departmentId(): ?int
    {
        $value = $this->get( 'connection', 'department_id' );

        return is_numeric( $value ) ? (int) $value : null;
    }

    /**
     * Whether automatic invoicing is enabled.
     */
    public function isAutomationEnabled(): bool
    {
        return (bool) $this->get( 'automation', 'enabled', false );
    }

    /**
     * Statuses that trigger automatic invoice creation.
     *
     * @return array<int, string>
     */
    public function triggerStatuses(): array
    {
        $statuses = $this->get( 'automation', 'trigger_statuses', array() );

        if ( ! is_array( $statuses ) ) {
            return array();
        }

        // Starsze wersje pozwalały wybrać „Anulowane" czy „Zwrócone" — taki
        // wybór wystawiał fakturę dla sprzedaży, która się nie odbyła.
        return array_values( array_diff( array_map( 'sanitize_text_field', $statuses ), OrderStatusHelper::NOT_TRIGGERS ) );
    }

    /**
     * Whether detailed (request/response) logging is on.
     *
     * Szczegółowe logi trzymają komplet danych rozliczeniowych klientów. Ktoś
     * włącza je na czas diagnozy i zapomina — po trzech dobach wyłączają się same.
     */
    public function debugEnabled(): bool
    {
        if ( ! (bool) $this->get( 'advanced', 'debug', false ) ) {
            return false;
        }

        $since = (int) $this->get( 'advanced', 'debug_enabled_at', 0 );

        if ( $since > 0 && time() - $since > self::DEBUG_TTL ) {
            $this->set( 'advanced', 'debug', false );

            return false;
        }

        return true;
    }

    /**
     * Whether documents may be sent from a non-production environment.
     */
    public function allowsNonProduction(): bool
    {
        return (bool) $this->get( 'advanced', SiteIdentity::ALLOW_NON_PROD_KEY, false );
    }

    /**
     * Payment methods whose orders are still unpaid when they reach "Processing".
     *
     * Płatność przy odbiorze przechodzi w „W realizacji" bez pieniędzy — faktura
     * nie może wtedy mówić „zapłacono".
     *
     * @return array<int, string>
     */
    public function unpaidOnProcessingMethods(): array
    {
        /**
         * Metody płatności, przy których zamówienie „W realizacji" nie jest opłacone.
         *
         * @param array<int, string> $methods Domyślnie `cod`.
         */
        return array_values( array_map( 'strval', (array) apply_filters( 'nestero_fakt_unpaid_on_processing_methods', array( 'cod' ) ) ) );
    }

    /**
     * Automation mode for invoice creation.
     *
     * @return string One of 'auto_always', 'auto_when_requested', 'manual'.
     */
    public function automationMode(): string
    {
        $mode = $this->get( 'automation', 'mode', 'auto_always' );

        // Legacy value from 0.2.x — behaved identically to auto_when_requested.
        if ( $mode === 'ask_then_auto_b2b' ) {
            return 'auto_when_requested';
        }

        if ( in_array( $mode, array( 'auto_always', 'auto_when_requested', 'manual' ), true ) ) {
            return $mode;
        }

        return 'auto_always';
    }

    /**
     * Email delivery channel.
     *
     * @return string One of 'woocommerce', 'fakturownia', 'disabled'.
     */
    public function emailChannel(): string
    {
        $channel = $this->get( 'emails', 'channel', 'woocommerce' );

        return in_array( $channel, array( 'woocommerce', 'fakturownia', 'disabled' ), true ) ? $channel : 'woocommerce';
    }

    /**
     * Whether an invalid NIP blocks checkout (FR-B-03).
     *
     * Domyślnie NIE — błędny NIP daje ostrzeżenie, ale nie zatrzymuje sprzedaży.
     */
    public function blocksNipOnInvalid(): bool
    {
        return (bool) $this->get( 'customers', 'nip_hard_block', false );
    }

    /**
     * B2B/B2C automation rule.
     *
     * @return string One of 'all', 'b2b_only', 'b2c_only'.
     */
    public function b2bFilter(): string
    {
        $filter = $this->get( 'automation', 'b2b_filter', 'all' );

        return in_array( $filter, array( 'all', 'b2b_only', 'b2c_only' ), true ) ? $filter : 'all';
    }

    /**
     * Tax exempt kind used when a position is mapped to "zw" rate.
     */
    public function exemptTaxKind(): string
    {
        return sanitize_text_field( (string) $this->get( 'vat', 'exempt_tax_kind', 'goods' ) );
    }

    /**
     * Decide whether an order should be invoiced automatically.
     */
    public function shouldCreateInvoiceForOrder( WC_Order $order ): bool
    {
        return $this->invoiceDecision( $order )['allowed'];
    }

    /**
     * Decide whether an order should be invoiced automatically, with a reason.
     *
     * Every "no" carries a machine-readable reason — support musi umieć
     * odpowiedzieć na pytanie „czemu faktura się nie wystawiła?".
     *
     * @return array{allowed: bool, reason: string}
     */
    public function invoiceDecision( WC_Order $order ): array
    {
        $mode   = $this->automationMode();
        $is_b2b = $this->isB2bOrder( $order );

        if ( $mode === 'manual' ) {
            return array(
                'allowed' => false,
                'reason'  => 'mode_manual',
            );
        }

        // Zamówienia 0 zł (kupon 100%, ręczne bez płatności) domyślnie pomijamy.
        if ( (bool) $this->get( 'automation', 'skip_zero', true ) && (float) $order->get_total() <= 0.0 ) {
            return array(
                'allowed' => false,
                'reason'  => 'zero_total',
            );
        }

        $b2b_filter = $this->b2bFilter();

        if ( $b2b_filter === 'b2b_only' && ! $is_b2b ) {
            return array(
                'allowed' => false,
                'reason'  => 'rule_b2b_only',
            );
        }

        if ( $b2b_filter === 'b2c_only' && $is_b2b ) {
            return array(
                'allowed' => false,
                'reason'  => 'rule_b2c_only',
            );
        }

        if ( $mode === 'auto_when_requested' ) {
            $requested = OrderFields::invoiceRequested( $order );

            if ( ! $requested && ! $is_b2b ) {
                return array(
                    'allowed' => false,
                    'reason'  => 'not_requested',
                );
            }
        }

        return array(
            'allowed' => true,
            'reason'  => '',
        );
    }

    /**
     * Whether an order is B2B.
     *
     * Domyślnie o firmie decyduje NIP. Sama nazwa w polu „Firma" robiła z
     * konsumenta firmę („Jan Kowalski", „brak", „-") — z fakturą firmową bez
     * NIP-u, która przy automatycznej wysyłce szła do KSeF.
     */
    public function isB2bOrder( WC_Order $order ): bool
    {
        return OrderFields::isBusiness( $order, (bool) $this->get( 'customers', 'company_name_means_b2b', false ) );
    }
}
