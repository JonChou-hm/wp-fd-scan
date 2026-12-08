<?php

/**
 * Pro extension upsell surfaces.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

/**
 * Single source of truth for everything that promotes the Pro extension.
 *
 * Zasady (wytyczne wordpress.org, punkt 11): promocja żyje wyłącznie na
 * własnych ekranach wtyczki, nigdy w globalnych `admin_notices`, nie blokuje
 * żadnej funkcji darmowej i znika w całości, gdy Pro jest aktywne.
 */
final class Upsell
{
    private const URL = 'https://sklep.nestero.pl/integracja-woocommerce-fakturownia-pro/';

    /**
     * Whether the Pro extension is installed and licensed.
     */
    public static function isProActive(): bool
    {
        /**
         * Wersja Pro zwraca tutaj true, gdy jest aktywna i ma ważną licencję.
         *
         * @param bool $active Domyślnie false — Free samo tego nie rozstrzygnie.
         */
        return (bool) apply_filters( 'nestero_fakt_pro_active', false );
    }

    /**
     * Landing page of the Pro extension.
     */
    public static function url( string $context = '' ): string
    {
        $url = self::URL;

        if ( $context !== '' ) {
            $url = add_query_arg( 'utm_source', rawurlencode( 'wp-admin-' . $context ), $url );
        }

        /**
         * Pozwala kierować zakup na własny cennik (np. przy odsprzedaży).
         *
         * @param string $url     Adres oferty Pro.
         * @param string $context Miejsce w adminie, z którego prowadzi link.
         */
        return (string) apply_filters( 'nestero_fakt_pro_url', $url, $context );
    }

    /**
     * URL of the in-plugin Pro overview tab.
     */
    public static function tabUrl(): string
    {
        return admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=pro' );
    }

    /**
     * Features the Pro extension adds, in the order they matter.
     *
     * `benefit` mówi, co użytkownik z tego ma (i to jest nagłówek),
     * `description` dopowiada, jak to działa.
     *
     * `manual` to robota, która znika — i to ona sprzedaje najlepiej.
     *
     * @return array<int, array{icon: string, title: string, benefit: string, manual: string, description: string}>
     */
    public static function features(): array
    {
        return array(
            array(
                'icon'        => 'dashicons-image-rotate-left',
                'title'       => __( 'Correction invoices', 'nestero-integration-for-fakturownia' ),
                'benefit'     => __( 'A refund in the store creates a correction', 'nestero-integration-for-fakturownia' ),
                'manual'      => __( 'you retype the refunded items in Fakturownia', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'Partial refunds and several refunds for one order included. No more keeping track of what has already been corrected.', 'nestero-integration-for-fakturownia' ),
            ),
            array(
                'icon'        => 'dashicons-media-text',
                'title'       => __( 'Receipts and proformas', 'nestero-integration-for-fakturownia' ),
                'benefit'     => __( 'The right document for every order', 'nestero-integration-for-fakturownia' ),
                'manual'      => __( 'you issue receipts and proformas by hand in Fakturownia', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'A receipt or a bill for private buyers, a proforma while the order waits for payment, and a separate numbering series for every document kind.', 'nestero-integration-for-fakturownia' ),
            ),
            array(
                'icon'        => 'dashicons-editor-ol',
                'title'       => __( 'Bulk operations', 'nestero-integration-for-fakturownia' ),
                'benefit'     => __( 'Hundreds of pending invoices at once', 'nestero-integration-for-fakturownia' ),
                'manual'      => __( 'you issue them one at a time, order after order', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'Issue, retry and send documents for the orders you select on the list, export the document list to CSV and catch up from WP-CLI after an outage. Documents are created gradually, so the store keeps working normally.', 'nestero-integration-for-fakturownia' ),
            ),
        );
    }

    /**
     * Render the "what disappears" rows — the heart of every upsell surface.
     *
     * Korzyść przed nazwą funkcji — „Zwrot = gotowa korekta" mówi więcej niż
     * „Faktury korygujące" — a pod nią robota, która przestaje istnieć.
     */
    private static function renderWorkRows(): void
    {
        echo '<ul class="nestero-fakt-upsell__rows">';

        foreach ( self::features() as $feature ) {
            echo '<li class="nestero-fakt-upsell__row">';
            echo '<span class="dashicons ' . esc_attr( $feature['icon'] ) . '" aria-hidden="true"></span>';
            echo '<span class="nestero-fakt-upsell__gain">' . esc_html( $feature['benefit'] ) . '</span>';
            echo '<span class="nestero-fakt-upsell__manual">';
            echo esc_html(
                sprintf(
                    /* translators: %s = manual work the Pro feature removes, e.g. "you retype the refunded items in Fakturownia" */
                    __( 'Today %s.', 'nestero-integration-for-fakturownia' ),
                    $feature['manual']
                )
            );
            echo '</span>';
            echo '</li>';
        }

        echo '</ul>';
    }

    /**
     * Render the quiet Pro card at the bottom of the dashboard.
     *
     * Pulpit odpowiada najpierw na „czy działa". Ciemny baner na samej górze
     * był pierwszym, co widział właściciel sklepu — przed stanem połączenia.
     * Teraz to zwykła karta na końcu ekranu, w kolorach reszty panelu.
     */
    public static function renderCard( string $context ): void
    {
        if ( self::isProActive() ) {
            return;
        }

        echo '<section class="nestero-fakt-card nestero-fakt-upsell" aria-labelledby="nestero-fakt-upsell-title">';
        echo '<h2 id="nestero-fakt-upsell-title"><span class="nestero-fakt-badge-pro">' . esc_html__( 'Pro', 'nestero-integration-for-fakturownia' ) . '</span> ' . esc_html__( 'Corrections, receipts and bulk operations', 'nestero-integration-for-fakturownia' ) . '</h2>';

        self::renderWorkRows();

        echo '<p class="nestero-fakt-upsell__actions">';
        echo '<a href="' . esc_url( self::tabUrl() ) . '">' . esc_html__( 'What Pro adds', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo ' <span aria-hidden="true">·</span> ';
        echo '<a href="' . esc_url( self::url( $context ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pro version in the Nestero shop', 'nestero-integration-for-fakturownia' );
        echo '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nestero-integration-for-fakturownia' ) . '</span></a>';
        echo '</p>';

        echo '</section>';
    }

    /**
     * Render an inline hint at the exact place a Pro feature would appear.
     */
    public static function renderInline( string $message, string $context = '' ): void
    {
        if ( self::isProActive() ) {
            return;
        }

        echo '<p class="nestero-fakt-upsell-inline">';
        echo '<span class="nestero-fakt-badge-pro">' . esc_html__( 'Pro', 'nestero-integration-for-fakturownia' ) . '</span> ';
        echo esc_html( $message ) . ' ';
        echo '<a href="' . esc_url( self::tabUrl() ) . '">' . esc_html__( 'What Pro adds', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo '</p>';
    }

    /**
     * Render the full Pro overview (settings tab).
     */
    public static function renderTab(): void
    {
        echo '<div class="nestero-fakt-pro-page">';

        echo '<h2>' . esc_html__( 'Three things you no longer have to do by hand', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<dl class="nestero-fakt-pro-details">';

        foreach ( self::features() as $feature ) {
            echo '<div class="nestero-fakt-pro-details__item">';
            echo '<dt><span class="dashicons ' . esc_attr( $feature['icon'] ) . '" aria-hidden="true"></span> ' . esc_html( $feature['benefit'] ) . '</dt>';
            echo '<dd>' . esc_html( $feature['description'] ) . '</dd>';
            echo '</div>';
        }

        echo '</dl>';

        echo '<p class="nestero-fakt-pro-page__note">';
        esc_html_e( 'The free version keeps working, with no invoice limit and no expiry date. Pro adds to it — your settings, history and order links all stay where they are.', 'nestero-integration-for-fakturownia' );
        echo '</p>';

        echo '<p><a href="' . esc_url( self::url( 'settings' ) ) . '" class="button button-primary" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See the Pro version', 'nestero-integration-for-fakturownia' );
        echo '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nestero-integration-for-fakturownia' ) . '</span></a></p>';

        echo '</div>';
    }

    /**
     * Add "Ustawienia" and "Pro" links on the Plugins screen.
     *
     * @param array<int|string, string> $links
     * @return array<int|string, string>
     */
    public static function pluginActionLinks( array $links ): array
    {
        array_unshift(
            $links,
            '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings' ) ) . '">' . esc_html__( 'Settings', 'nestero-integration-for-fakturownia' ) . '</a>'
        );

        if ( ! self::isProActive() ) {
            // Wytyczne wordpress.org (#11): link do Pro jest zwykłym linkiem
            // i prowadzi na własny ekran wtyczki, a nie od razu na sprzedaż.
            $links[] = '<a href="' . esc_url( self::tabUrl() ) . '">' . esc_html__( 'Pro', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        return $links;
    }
}
