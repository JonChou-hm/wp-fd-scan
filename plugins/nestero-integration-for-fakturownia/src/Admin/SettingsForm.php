<?php

/**
 * Which submitted fields each settings tab saves.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Domain\Validation\ConnectionInput;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Integrations\Fakturownia\InvoicePayloadMapper;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;

/**
 * Applies one submitted settings tab to the settings array.
 *
 * Każda zakładka zapisuje wyłącznie swoje pola. Checkbox, którego nie ma
 * w POST-cie, znaczy „odznaczony" — dlatego zakładka nie może dotykać pól
 * z innej zakładki, bo wyzerowałaby je przy każdym zapisie. Logika jest bez
 * WordPressa i bez `$_POST`, żeby dało się to sprawdzić testem, zanim
 * przeniesienie pola między zakładkami skasuje komuś mapowanie stawek VAT.
 */
final class SettingsForm
{
    public const TAB_CONNECTION = 'connection';
    public const TAB_INVOICING  = 'invoicing';
    public const TAB_TAXES      = 'taxes';
    public const TAB_CUSTOMERS  = 'customers';
    public const TAB_EMAILS     = 'emails';
    public const TAB_ADVANCED   = 'advanced';

    /**
     * Seller fields on the taxes tab, in form order.
     */
    public const SELLER_FIELDS = array( 'seller_name', 'seller_tax_no', 'seller_street', 'seller_post_code', 'seller_city' );

    /**
     * WooCommerce e-mails the invoice PDF can be attached to.
     */
    public const WC_EMAILS = array( 'customer_completed_order', 'customer_processing_order', 'customer_invoice' );

    /**
     * Apply the submitted tab to the settings.
     *
     * @param array<string, mixed>  $settings         Obecne ustawienia.
     * @param array<string, mixed>  $post             Dane formularza po `wp_unslash()`.
     * @param array<int, string>    $allowed_statuses Statusy zamówień WooCommerce (bez `wc-`).
     * @return array<string, mixed>
     */
    public static function apply( string $tab, array $settings, array $post, array $allowed_statuses ): array
    {
        switch ( $tab ) {
            case self::TAB_CONNECTION:
                $settings['connection']['subdomain']     = ConnectionInput::sanitizeSubdomain( self::text( $post, 'nestero_fakt_subdomain' ) );
                $department                              = (int) self::text( $post, 'nestero_fakt_department_id' );
                $settings['connection']['department_id'] = $department > 0 ? $department : null;
                break;

            case self::TAB_INVOICING:
                $settings['automation']['mode']             = self::choice( $post, 'nestero_fakt_mode', array( 'auto_always', 'auto_when_requested', 'manual' ), 'auto_always' );
                $settings['automation']['b2b_filter']       = self::choice( $post, 'nestero_fakt_b2b_filter', array( 'all', 'b2b_only', 'b2c_only' ), 'all' );
                $settings['automation']['skip_zero']        = self::checked( $post, 'nestero_fakt_skip_zero' );
                $settings['automation']['trigger_statuses'] = array_values( array_intersect( self::list( $post, 'nestero_fakt_trigger_statuses' ), $allowed_statuses ) );
                $settings['invoices']['sell_date_source']   = self::choice( $post, 'nestero_fakt_sell_date_source', array( 'order_date', 'paid_date' ), 'order_date' );
                $settings['invoices']['internal_note']      = self::checked( $post, 'nestero_fakt_internal_note' );
                $settings['invoices']['customer_note']      = self::checked( $post, 'nestero_fakt_customer_note' );
                $settings['payments']['mark_paid_on_issue'] = self::checked( $post, 'nestero_fakt_mark_paid_on_issue' );
                $settings['payments']['mark_paid']          = self::checked( $post, 'nestero_fakt_mark_paid' );
                break;

            case self::TAB_TAXES:
                $settings['vat']['price_kind']      = self::choice( $post, 'nestero_fakt_price_kind', array( 'gross', 'net' ), 'gross' );
                $settings['vat']['rate_mapping']    = self::rateMapping( isset( $post['nestero_fakt_rate_mapping'] ) && is_array( $post['nestero_fakt_rate_mapping'] ) ? $post['nestero_fakt_rate_mapping'] : array() );
                $settings['vat']['exempt_tax_kind'] = self::text( $post, 'nestero_fakt_exempt_tax_kind' );
                $settings['vat']['np_tax_kind']     = self::choice( $post, 'nestero_fakt_np_tax_kind', array_merge( array( '' ), InvoicePayloadMapper::NP_TAX_KINDS ), '' );
                $settings['vat']['untaxed_code']    = self::choice( $post, 'nestero_fakt_untaxed_code', InvoicePayloadMapper::UNTAXED_CHOICES, 'auto' );

                foreach ( self::SELLER_FIELDS as $key ) {
                    $settings['invoices'][ $key ] = self::text( $post, 'nestero_fakt_' . $key );
                }
                break;

            case self::TAB_CUSTOMERS:
                $settings['customers']['add_nip_field']    = self::checked( $post, 'nestero_fakt_add_nip_field' );
                $settings['customers']['validate_nip']     = self::checked( $post, 'nestero_fakt_validate_nip' );
                $settings['customers']['nip_hard_block']   = self::checked( $post, 'nestero_fakt_nip_hard_block' );
                $settings['customers']['nip_required_b2b'] = self::checked( $post, 'nestero_fakt_nip_required_b2b' );

                $settings['customers']['company_name_means_b2b'] = self::checked( $post, 'nestero_fakt_company_name_means_b2b' );
                $settings['customers']['nip_meta_key']           = OrderFields::sanitizeMetaKey( self::text( $post, 'nestero_fakt_nip_meta_key' ) );
                $settings['customers']['company_meta_key']       = OrderFields::sanitizeMetaKey( self::text( $post, 'nestero_fakt_company_meta_key' ) );
                break;

            case self::TAB_EMAILS:
                $delivery = EmailDelivery::toSettings(
                    self::choice( $post, 'nestero_fakt_email_when', array( EmailDelivery::WHEN_AUTO, EmailDelivery::WHEN_MANUAL, EmailDelivery::WHEN_NEVER ), EmailDelivery::WHEN_AUTO ),
                    self::text( $post, 'nestero_fakt_email_channel' )
                );

                $settings['emails']['auto_send']           = $delivery['auto_send'];
                $settings['emails']['channel']             = $delivery['channel'];
                $settings['emails']['attach_pdf']          = self::checked( $post, 'nestero_fakt_attach_pdf' );
                $settings['emails']['from_name']           = self::text( $post, 'nestero_fakt_from_name' );
                $settings['emails']['from_email']          = sanitize_email( self::text( $post, 'nestero_fakt_from_email' ) );
                $settings['emails']['reply_to']            = sanitize_email( self::text( $post, 'nestero_fakt_reply_to' ) );
                $settings['emails']['subject']             = self::text( $post, 'nestero_fakt_email_subject' );
                $settings['emails']['message']             = isset( $post['nestero_fakt_email_message'] ) ? sanitize_textarea_field( (string) $post['nestero_fakt_email_message'] ) : '';
                $settings['emails']['attach_to_wc_emails'] = array_values( array_intersect( self::list( $post, 'nestero_fakt_attach_to_wc_emails' ), self::WC_EMAILS ) );
                $settings['emails']['additional_to']       = self::emails( isset( $post['nestero_fakt_additional_to'] ) ? (string) $post['nestero_fakt_additional_to'] : '' );
                break;

            case self::TAB_ADVANCED:
                $settings['logs']['retention_days']               = isset( $post['nestero_fakt_log_retention'] ) ? max( 1, (int) $post['nestero_fakt_log_retention'] ) : Logger::DEFAULT_RETENTION_DAYS;
                $settings['advanced']['timeout']                  = isset( $post['nestero_fakt_timeout'] ) ? max( 1, min( 120, (int) $post['nestero_fakt_timeout'] ) ) : 15;
                $was_debug                                        = (bool) ( $settings['advanced']['debug'] ?? false );
                $settings['advanced']['debug']                    = self::checked( $post, 'nestero_fakt_debug' );
                $settings['advanced']['delete_data_on_uninstall'] = self::checked( $post, 'nestero_fakt_delete_data' );
                $settings['advanced']['allow_non_production']     = self::checked( $post, 'nestero_fakt_allow_non_production' );

                // Licznik trzech dób biegnie od włączenia, nie od każdego zapisu.
                if ( $settings['advanced']['debug'] && ( ! $was_debug || empty( $settings['advanced']['debug_enabled_at'] ) ) ) {
                    $settings['advanced']['debug_enabled_at'] = time();
                }

                $settings['notifications']['daily_digest'] = self::checked( $post, 'nestero_fakt_daily_digest' );
                $settings['notifications']['digest_email'] = sanitize_email( self::text( $post, 'nestero_fakt_digest_email' ) );
                break;
        }

        return $settings;
    }

    /**
     * Seller details as WooCommerce stores them, for the "fill in" helper.
     *
     * WooCommerce nie przechowuje NIP-u sprzedawcy — tego pola nie ruszamy.
     *
     * @param array<string, string> $store Surowe wartości: name, address, address_2, postcode, city.
     * @return array<string, string>
     */
    public static function sellerFromStore( array $store ): array
    {
        $street = trim( ( $store['address'] ?? '' ) . ' ' . ( $store['address_2'] ?? '' ) );

        return array(
            'seller_name'      => sanitize_text_field( $store['name'] ?? '' ),
            'seller_street'    => sanitize_text_field( $street ),
            'seller_post_code' => sanitize_text_field( $store['postcode'] ?? '' ),
            'seller_city'      => sanitize_text_field( $store['city'] ?? '' ),
        );
    }

    /**
     * Clean VAT rate mapping.
     *
     * Dwa rodzaje kluczy: `class:{slug}` (rozróżnia 0% od „zw") oraz sam
     * procent (stare wpisy, nadal używane jako dopasowanie awaryjne).
     *
     * @param array<int|string, mixed> $raw
     * @return array<string, string>
     */
    public static function rateMapping( array $raw ): array
    {
        $result = array();

        foreach ( $raw as $raw_key => $code ) {
            $raw_key = (string) $raw_key;
            $code    = strtolower( sanitize_text_field( is_scalar( $code ) ? (string) $code : '' ) );

            if ( strpos( $raw_key, 'class:' ) === 0 ) {
                $key = 'class:' . sanitize_key( substr( $raw_key, 6 ) );

                if ( $key === 'class:' ) {
                    continue;
                }
            } else {
                // Procent z częścią ułamkową („5.5") zostaje sobą — wcześniej znikała
                // kropka i stawka 5,5% zapisywała się jako 55%.
                $key = str_replace( ',', '.', preg_replace( '/[^0-9.,]/', '', $raw_key ) ?? '' );
                $key = preg_match( '/^[0-9]{1,2}(\.[0-9]{1,2})?$/', $key ) === 1 ? $key : '';
            }

            $code = str_replace( ',', '.', $code );

            if ( $key === '' || $code === '' || ! preg_match( '/^([0-9]{1,2}(\.[0-9]{1,2})?|zw|np|oo)$/', $code ) ) {
                continue;
            }

            $result[ $key ] = $code;
        }

        return $result;
    }

    /**
     * Extra recipients: one per line or comma separated, valid addresses only.
     *
     * @return array<int, string>
     */
    public static function emails( string $value ): array
    {
        $result = array();
        $parts  = preg_split( '/[\r\n,]+/', $value );

        foreach ( is_array( $parts ) ? $parts : array() as $email ) {
            $email = sanitize_email( trim( $email ) );

            if ( $email !== '' && is_email( $email ) ) {
                $result[] = $email;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function text( array $post, string $key ): string
    {
        return isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ? sanitize_text_field( (string) $post[ $key ] ) : '';
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function checked( array $post, string $key ): bool
    {
        return isset( $post[ $key ] );
    }

    /**
     * @param array<string, mixed> $post
     * @param array<int, string>   $allowed
     */
    private static function choice( array $post, string $key, array $allowed, string $fallback ): string
    {
        $value = self::text( $post, $key );

        return in_array( $value, $allowed, true ) ? $value : $fallback;
    }

    /**
     * @param array<string, mixed> $post
     * @return array<int, string>
     */
    private static function list( array $post, string $key ): array
    {
        if ( ! isset( $post[ $key ] ) || ! is_array( $post[ $key ] ) ) {
            return array();
        }

        return array_values( array_map( static fn ( $value ): string => sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), $post[ $key ] ) );
    }
}
