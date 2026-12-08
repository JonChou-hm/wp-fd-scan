<?php

/**
 * Human-readable names for document states, KSeF statuses and log levels.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Api;

/**
 * One dictionary for everything a document can be, shown the same way everywhere.
 *
 * Wcześniej każdy ekran miał własną kopię etykiet: ten sam stan `creating` był
 * „W trakcie" w tabeli i „W trakcie tworzenia" w filtrze, `cancelled` na liście
 * Dokumentów w ogóle nie miał nazwy, a „Issued" bez kontekstu tłumaczenia
 * dostało skrót z legendy („Wyst.") — i ten skrót wyciekł do każdego badge'a.
 * Konteksty (`_x`) rozdzielają te same angielskie słowa użyte w różnych rolach.
 */
final class DocumentLabels
{
    public const TONE_NEUTRAL = 'neutral';
    public const TONE_INFO    = 'info';
    public const TONE_SUCCESS = 'success';
    public const TONE_WARNING = 'warning';
    public const TONE_ERROR   = 'error';

    /**
     * Document states in the order a document moves through them.
     *
     * @return array<string, string> Slug => etykieta.
     */
    public static function states(): array
    {
        return array(
            'queued'       => _x( 'Queued', 'document state', 'nestero-integration-for-fakturownia' ),
            'creating'     => _x( 'Being issued', 'document state', 'nestero-integration-for-fakturownia' ),
            'created'      => _x( 'Issued', 'document state', 'nestero-integration-for-fakturownia' ),
            'sent'         => _x( 'Sent', 'document state', 'nestero-integration-for-fakturownia' ),
            'paid'         => _x( 'Paid', 'document state', 'nestero-integration-for-fakturownia' ),
            'failed'       => _x( 'Error', 'document state', 'nestero-integration-for-fakturownia' ),
            'needs_review' => _x( 'Needs your decision', 'document state', 'nestero-integration-for-fakturownia' ),
            'cancelled'    => _x( 'Cancelled', 'document state', 'nestero-integration-for-fakturownia' ),
        );
    }

    /**
     * Label of one document state; an unknown slug stays readable.
     */
    public static function state( string $state ): string
    {
        return self::states()[ $state ] ?? self::readable( $state );
    }

    /**
     * Colour meaning of a document state.
     */
    public static function stateTone( string $state ): string
    {
        return match ( $state ) {
            'created', 'sent', 'paid' => self::TONE_SUCCESS,
            'creating'                => self::TONE_INFO,
            'failed'                  => self::TONE_ERROR,
            'needs_review'            => self::TONE_WARNING,
            default                   => self::TONE_NEUTRAL,
        };
    }

    /**
     * KSeF statuses Fakturownia returns, plus the `pending` filter value.
     *
     * @return array<string, string>
     */
    public static function ksefStatuses(): array
    {
        return array(
            'pending'    => _x( 'Waiting for KSeF', 'KSeF status', 'nestero-integration-for-fakturownia' ),
            'processing' => _x( 'Processing in KSeF', 'KSeF status', 'nestero-integration-for-fakturownia' ),
            'ok'         => _x( 'Accepted by KSeF', 'KSeF status', 'nestero-integration-for-fakturownia' ),
            'send_error' => _x( 'Not accepted by KSeF', 'KSeF status', 'nestero-integration-for-fakturownia' ),
            'offline'    => _x( 'KSeF offline mode', 'KSeF status', 'nestero-integration-for-fakturownia' ),
        );
    }

    /**
     * Label of a KSeF status, or an empty string when the document has none.
     */
    public static function ksef( ?string $status ): string
    {
        $status = (string) $status;

        if ( $status === '' ) {
            return '';
        }

        return self::ksefStatuses()[ $status ] ?? self::readable( $status );
    }

    /**
     * Colour meaning of a KSeF status.
     */
    public static function ksefTone( ?string $status ): string
    {
        return match ( (string) $status ) {
            'ok'                    => self::TONE_SUCCESS,
            'send_error'            => self::TONE_ERROR,
            'offline', 'processing' => self::TONE_WARNING,
            default                 => self::TONE_NEUTRAL,
        };
    }

    /**
     * Log levels, most important first.
     *
     * @return array<string, string>
     */
    public static function levels(): array
    {
        return array(
            'error'   => _x( 'Error', 'log level', 'nestero-integration-for-fakturownia' ),
            'warning' => _x( 'Warning', 'log level', 'nestero-integration-for-fakturownia' ),
            'info'    => _x( 'Info', 'log level', 'nestero-integration-for-fakturownia' ),
        );
    }

    /**
     * Label of one log level.
     */
    public static function level( string $level ): string
    {
        return self::levels()[ $level ] ?? self::readable( $level );
    }

    /**
     * Colour meaning of a log level.
     */
    public static function levelTone( string $level ): string
    {
        return match ( $level ) {
            'error'   => self::TONE_ERROR,
            'warning' => self::TONE_WARNING,
            default   => self::TONE_NEUTRAL,
        };
    }

    /**
     * Document kind, including the kinds an extension registers.
     */
    public static function kind( string $kind ): string
    {
        return Api::documentKinds()[ $kind ] ?? self::readable( $kind );
    }

    /**
     * What a failed document's error code means for the shop owner.
     *
     * Kod błędu to nazwa dla supportu. Na pulpicie właściciel sklepu ma zobaczyć,
     * co się stało — kod zostaje w logach, gdzie ktoś go szuka.
     */
    public static function errorCode( string $code ): string
    {
        $labels = array(
            'auth_failed'       => __( 'Fakturownia rejected the API token', 'nestero-integration-for-fakturownia' ),
            'validation_failed' => __( 'Order data to fix', 'nestero-integration-for-fakturownia' ),
            'config_error'      => __( 'Settings prevent issuing', 'nestero-integration-for-fakturownia' ),
            'rate_limited'      => __( 'Fakturownia asked to slow down', 'nestero-integration-for-fakturownia' ),
            'create_failed'     => __( 'Fakturownia did not issue the document', 'nestero-integration-for-fakturownia' ),
            'api_rejected'      => __( 'Fakturownia rejected the document data', 'nestero-integration-for-fakturownia' ),
            'oid_conflict'      => __( 'A document with this order number already exists', 'nestero-integration-for-fakturownia' ),
            'oid_exists'        => __( 'Fakturownia has the document, but it could not be found', 'nestero-integration-for-fakturownia' ),
            'deferred'          => __( 'Waiting to be issued', 'nestero-integration-for-fakturownia' ),
            'deferred_too_long' => __( 'Waited too long to be issued', 'nestero-integration-for-fakturownia' ),
            'site_moved'        => __( 'Paused: the store runs under a new address', 'nestero-integration-for-fakturownia' ),
            'non_production'    => __( 'Paused: not a production site', 'nestero-integration-for-fakturownia' ),
        );

        return $labels[ $code ] ?? __( 'Issuing failed', 'nestero-integration-for-fakturownia' );
    }

    /**
     * Status badge markup, already escaped.
     */
    public static function badge( string $label, string $tone ): string
    {
        $tones = array( self::TONE_NEUTRAL, self::TONE_INFO, self::TONE_SUCCESS, self::TONE_WARNING, self::TONE_ERROR );
        $tone  = in_array( $tone, $tones, true ) ? $tone : self::TONE_NEUTRAL;

        return '<span class="nestero-fakt-badge nestero-fakt-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
    }

    /**
     * Badge for a document state.
     */
    public static function stateBadge( string $state ): string
    {
        return self::badge( self::state( $state ), self::stateTone( $state ) );
    }

    /**
     * An unknown slug, turned into words instead of shown as code.
     */
    private static function readable( string $slug ): string
    {
        return ucfirst( str_replace( '_', ' ', $slug ) );
    }
}
