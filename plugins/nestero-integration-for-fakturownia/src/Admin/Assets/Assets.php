<?php

/**
 * Admin asset registration.
 *
 * @package Nestero\Fakturownia\Admin\Assets
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Assets;

/**
 * Enqueues admin styles and scripts.
 */
final class Assets
{
    /**
     * Register asset hooks.
     */
    public function register(): void
    {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueueAdminAssets' ) );
    }

    /**
     * Enqueue admin assets on plugin pages.
     */
    public function enqueueAdminAssets( string $hook ): void
    {
        if ( ! $this->shouldEnqueue( $hook ) ) {
            return;
        }

        wp_enqueue_style(
            'nestero-fakturownia-admin',
            NESTERO_FAKT_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            NESTERO_FAKT_VERSION
        );

        wp_enqueue_script(
            'nestero-fakturownia-admin',
            NESTERO_FAKT_PLUGIN_URL . 'assets/js/admin.js',
            array(),
            NESTERO_FAKT_VERSION,
            true
        );

        wp_localize_script(
            'nestero-fakturownia-admin',
            'nesteroFakturownia',
            array(
                'restUrl'   => rest_url( 'nestero-fakt/v1/' ),
                'restNonce' => wp_create_nonce( 'wp_rest' ),
                // Tekst trafia do `textContent`, a `wp_localize_script()` koduje go jako JSON —
                // escapowanie HTML zamieniałoby apostrofy w widoczne encje.
                'strings'   => array(
                    'connectionOk'      => __( 'The connection works.', 'nestero-integration-for-fakturownia' ),
                    'connectionError'   => __( 'The connection failed.', 'nestero-integration-for-fakturownia' ),
                    'testing'           => __( 'Testing the connection…', 'nestero-integration-for-fakturownia' ),
                    'copied'            => __( 'Copied to the clipboard.', 'nestero-integration-for-fakturownia' ),
                    'copyFailed'        => __( 'Could not copy — the text is selected, press Ctrl+C.', 'nestero-integration-for-fakturownia' ),
                    'showContext'       => __( 'Details', 'nestero-integration-for-fakturownia' ),
                    'hideContext'       => __( 'Hide details', 'nestero-integration-for-fakturownia' ),
                    'subdomainRequired' => __( 'Enter your Fakturownia subdomain.', 'nestero-integration-for-fakturownia' ),
                    'subdomainTooShort' => __( 'The subdomain must be at least 3 characters long.', 'nestero-integration-for-fakturownia' ),
                    'subdomainInvalid'  => __( 'The subdomain may contain only lowercase letters, digits and hyphens.', 'nestero-integration-for-fakturownia' ),
                    'tokenRequired'     => __( 'Enter the API token.', 'nestero-integration-for-fakturownia' ),
                    'tokenTooShort'     => __( 'The API token is too short — check whether you copied all of it.', 'nestero-integration-for-fakturownia' ),
                    'confirmTitle'      => __( 'Are you sure?', 'nestero-integration-for-fakturownia' ),
                    'confirmAction'     => __( 'Continue', 'nestero-integration-for-fakturownia' ),
                    'confirmDismiss'    => __( 'Go back', 'nestero-integration-for-fakturownia' ),
                    'sellerFilled'      => __( 'Filled in from WooCommerce. Save the settings to keep these details.', 'nestero-integration-for-fakturownia' ),
                    'departmentDefault' => __( 'Default department', 'nestero-integration-for-fakturownia' ),
                    /* translators: %s = department ID that is not on the list from Fakturownia */
                    'departmentUnknown' => __( 'ID %s (not found in Fakturownia)', 'nestero-integration-for-fakturownia' ),
                ),
            )
        );
    }

    /**
     * Determine whether assets should be enqueued for the current screen.
     */
    private function shouldEnqueue( string $hook ): bool
    {
        $allowed = array(
            'toplevel_page_nestero-fakturownia-dashboard',
            'fakturownia_page_nestero-fakturownia-documents',
            'fakturownia_page_nestero-fakturownia-logs',
            'fakturownia_page_nestero-fakturownia-sync',
            'fakturownia_page_nestero-fakturownia-settings',
            'fakturownia_page_nestero-fakturownia-wizard',
            'woocommerce_page_wc-orders',
            'shop_order',
            'edit-shop_order',
        );

        /**
         * Ekrany, na których ładuje się arkusz wtyczki.
         *
         * Rozszerzenie dokładające własną podstronę pod tym samym menu ma prawo
         * wyglądać jak reszta wtyczki. Bez tego jego ekran wchodzi bez żadnego
         * stylu obok sześciu, które go mają — i to widać od razu.
         *
         * @param array<int, string> $allowed Identyfikatory ekranów (page hooks).
         */
        $allowed = (array) apply_filters( 'nestero_fakt_admin_screens', $allowed );

        if ( in_array( $hook, $allowed, true ) ) {
            return true;
        }

        // Nazwa hooka zależy od przetłumaczonej nazwy menu. Gdyby tłumaczenie
        // zmieniło „Fakturownia", ekrany wtyczki straciłyby style — sam slug
        // strony jest pewniejszy.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- odczyt nazwy ekranu.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        if ( $hook !== '' && str_starts_with( $page, 'nestero-fakturownia-' ) && str_ends_with( $hook, '_page_' . $page ) ) {
            return true;
        }

        $screen = get_current_screen();

        if ( $screen instanceof \WP_Screen && $screen->id === 'woocommerce_page_wc-orders' ) {
            return true;
        }

        if ( $hook === 'post.php' || $hook === 'post-new.php' ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_type = isset( $_GET['post_type'] ) ? sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;

            if ( $post_type === 'shop_order' || $post_id > 0 ) {
                $post = get_post( $post_id );

                if ( $post instanceof \WP_Post && $post->post_type === 'shop_order' ) {
                    return true;
                }
            }
        }

        return false;
    }
}
