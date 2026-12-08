<?php

/**
 * Onboarding wizard page.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Exception;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Domain\Validation\ConnectionInput;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use Nestero\Fakturownia\Security\Capabilities;
use Nestero\Fakturownia\Security\Nonce;

/**
 * Guides the user through initial plugin configuration.
 */
final class Wizard
{
    /**
     * Handle wizard form submissions before any output is sent.
     */
    public function handleRequest(): void
    {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) !== 'POST' ) {
            return;
        }

        if ( ! isset( $_POST[ Nonce::FIELD_WIZARD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ Nonce::FIELD_WIZARD ] ) ), Nonce::ACTION_WIZARD ) ) {
            add_settings_error(
                'nestero_fakturownia',
                'nonce_error',
                __( 'The form has expired. Enter the details again.', 'nestero-integration-for-fakturownia' ),
                'error'
            );

            return;
        }

        if ( ! Capabilities::canManageSettings() ) {
            add_settings_error(
                'nestero_fakturownia',
                'capability_error',
                __( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ),
                'error'
            );

            return;
        }

        // Nonce verified above; step is only used to dispatch.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $step = isset( $_POST['nestero_fakt_step'] ) ? (int) $_POST['nestero_fakt_step'] : 1;

        switch ( $step ) {
            case 1:
                $this->handleStep1( $_POST );
                break;
            case 2:
                $this->handleStep2( $_POST );
                break;
            case 3:
                $this->handleStep3( $_POST );
                break;
        }
    }

    /**
     * Process the connection step.
     *
     * @param array<string, mixed> $post_data
     */
    private function handleStep1( array $post_data ): void
    {
        $settings = get_option( 'nestero_fakt_settings', array() );

        $subdomain = isset( $post_data['nestero_fakt_subdomain'] ) ? sanitize_text_field( wp_unslash( $post_data['nestero_fakt_subdomain'] ) ) : '';
        $subdomain = ConnectionInput::sanitizeSubdomain( $subdomain );
        $token     = isset( $post_data['nestero_fakt_token'] ) ? sanitize_text_field( wp_unslash( $post_data['nestero_fakt_token'] ) ) : '';

        if ( $subdomain === '' || $token === '' ) {
            add_settings_error(
                'nestero_fakturownia',
                'missing_credentials',
                __( 'Enter the subdomain and the API token.', 'nestero-integration-for-fakturownia' ),
                'error'
            );

            return;
        }

        if ( ! isset( $post_data['nestero_fakt_native_integration_ack'] ) ) {
            add_settings_error(
                'nestero_fakturownia',
                'native_integration',
                __( 'Confirm that the native Fakturownia integration for WooCommerce is switched off — otherwise you will get duplicate invoices.', 'nestero-integration-for-fakturownia' ),
                'error'
            );

            return;
        }

        update_option( 'nestero_fakt_native_integration_ack', time(), false );

        $container         = Container::getInstance();
        $previous_settings = $container->settings()->all();
        $previous_token    = $container->credentials()->getToken();

        try {
            $container->credentials()->saveToken( $token );
        } catch ( \RuntimeException $e ) {
            add_settings_error( 'nestero_fakturownia', 'token_not_saved', esc_html( $e->getMessage() ), 'error' );

            return;
        }

        $settings['connection']['subdomain'] = $subdomain;
        $container->settings()->save( $settings );
        $container->connectionStatus()->clear();
        $container->departments()->clear();

        try {
            $container->testConnection()->execute();
        } catch ( Exception $e ) {
            // Jak w ustawieniach: dane, które nie działają, nie zostają w bazie.
            $container->settings()->save( $previous_settings );

            if ( $previous_token !== '' ) {
                $container->credentials()->saveToken( $previous_token );
            } else {
                $container->credentials()->clear();
            }

            // `settings_errors()` nie escapuje treści — robimy to tutaj.
            add_settings_error(
                'nestero_fakturownia',
                'connection_error',
                esc_html(
                    sprintf(
                        /* translators: %s = error message from Fakturownia */
                        __( 'Fakturownia did not accept these details: %s', 'nestero-integration-for-fakturownia' ),
                        $e->getMessage()
                    )
                ),
                'error'
            );

            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=nestero-fakturownia-wizard&step=2' ) );
        exit;
    }

    /**
     * Process the automation mode step.
     *
     * @param array<string, mixed> $post_data
     */
    private function handleStep2( array $post_data ): void
    {
        $settings = get_option( 'nestero_fakt_settings', array() );

        $mode                                       = isset( $post_data['nestero_fakt_mode'] ) ? sanitize_text_field( wp_unslash( $post_data['nestero_fakt_mode'] ) ) : 'auto_always';
        $settings['automation']['mode']             = in_array( $mode, array( 'auto_always', 'auto_when_requested', 'manual' ), true ) ? $mode : 'auto_always';
        $trigger_statuses                           = isset( $post_data['nestero_fakt_trigger_statuses'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $post_data['nestero_fakt_trigger_statuses'] ) ) : array();
        $settings['automation']['trigger_statuses'] = $this->sanitizeTriggerStatuses( $trigger_statuses );
        $settings['emails']['auto_send']            = isset( $post_data['nestero_fakt_auto_send'] );
        $price_kind                                 = isset( $post_data['nestero_fakt_price_kind'] ) ? sanitize_key( wp_unslash( $post_data['nestero_fakt_price_kind'] ) ) : 'gross';
        $settings['vat']['price_kind']              = in_array( $price_kind, array( 'gross', 'net' ), true ) ? $price_kind : 'gross';

        Container::getInstance()->settings()->save( $settings );

        wp_safe_redirect( admin_url( 'admin.php?page=nestero-fakturownia-wizard&step=3' ) );
        exit;
    }

    /**
     * Process the NIP/customer step.
     *
     * @param array<string, mixed> $post_data
     */
    private function handleStep3( array $post_data ): void
    {
        $settings = get_option( 'nestero_fakt_settings', array() );

        $settings['customers']['add_nip_field']    = isset( $post_data['nestero_fakt_add_nip_field'] );
        $settings['customers']['validate_nip']     = isset( $post_data['nestero_fakt_validate_nip'] );
        $settings['customers']['nip_required_b2b'] = isset( $post_data['nestero_fakt_nip_required_b2b'] );

        Container::getInstance()->settings()->save( $settings );
        update_option( 'nestero_fakt_wizard_completed', true, true );

        wp_safe_redirect( admin_url( 'admin.php?page=nestero-fakturownia-wizard&step=4' ) );
        exit;
    }

    /**
     * Render the wizard page.
     */
    public function render(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $step = isset( $_GET['step'] ) ? (int) $_GET['step'] : 1;

        if ( $step < 1 || $step > 4 ) {
            $step = 1;
        }

        $settings = get_option( 'nestero_fakt_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();

        echo '<div class="wrap nestero-fakt nestero-fakt-wizard">';

        echo '<h1>' . esc_html__( 'Set up the Fakturownia integration', 'nestero-integration-for-fakturownia' ) . '</h1>';
        echo '<hr class="wp-header-end" />';
        echo '<p class="nestero-fakt-lede">' . esc_html__( 'Three short steps. Every choice can be changed later in the settings.', 'nestero-integration-for-fakturownia' ) . '</p>';

        $this->renderStepper( $step );

        settings_errors( 'nestero_fakturownia' );

        if ( $step === 4 ) {
            $this->renderSuccess( $settings );
            echo '</div>';
            return;
        }

        echo '<form method="post" action="" id="nestero-fakt-wizard-form" class="nestero-fakt-card nestero-fakt-wizard__form" data-nf-busy novalidate>';
        wp_nonce_field( Nonce::ACTION_WIZARD, Nonce::FIELD_WIZARD );
        echo '<input type="hidden" name="nestero_fakt_step" value="' . esc_attr( (string) $step ) . '" />';

        if ( $step === 1 ) {
            $this->renderConnectionStep( sanitize_text_field( (string) ( $settings['connection']['subdomain'] ?? '' ) ) );
        } elseif ( $step === 2 ) {
            $this->renderAutomationStep( $settings );
        } else {
            $this->renderCustomerStep( $settings );
        }

        echo '</form>';
        echo '</div>';
    }

    /**
     * Render the stepper.
     */
    private function renderStepper( int $active_step ): void
    {
        $steps = array(
            __( 'Connection', 'nestero-integration-for-fakturownia' ),
            __( 'Invoicing', 'nestero-integration-for-fakturownia' ),
            __( 'Checkout', 'nestero-integration-for-fakturownia' ),
            __( 'Done', 'nestero-integration-for-fakturownia' ),
        );

        echo '<ol class="nestero-fakt-stepper" aria-label="' . esc_attr__( 'Setup steps', 'nestero-integration-for-fakturownia' ) . '">';

        foreach ( $steps as $index => $label ) {
            $number = $index + 1;
            $state  = $number === $active_step ? 'is-active' : ( $number < $active_step ? 'is-complete' : '' );

            echo '<li class="nestero-fakt-stepper__item ' . esc_attr( $state ) . '"' . ( $number === $active_step ? ' aria-current="step"' : '' ) . '>';
            echo '<span class="nestero-fakt-stepper__bullet" aria-hidden="true">';
            echo $number < $active_step ? '<span class="dashicons dashicons-yes"></span>' : esc_html( (string) $number );
            echo '</span>';
            echo '<span class="nestero-fakt-stepper__label">' . esc_html( $label );

            if ( $number < $active_step ) {
                echo '<span class="screen-reader-text"> (' . esc_html__( 'done', 'nestero-integration-for-fakturownia' ) . ')</span>';
            }

            echo '</span>';
            echo '</li>';
        }

        echo '</ol>';
    }

    /**
     * Render the connection step.
     */
    private function renderConnectionStep( string $subdomain ): void
    {
        echo '<h2>' . esc_html__( 'Connect your Fakturownia account', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p>' . esc_html__( 'The token is encrypted before it is stored, and the details are saved only after Fakturownia accepts them.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_subdomain">' . esc_html__( 'Fakturownia subdomain', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" id="nestero_fakt_subdomain" name="nestero_fakt_subdomain" value="' . esc_attr( $subdomain ) . '" class="regular-text" placeholder="twoja-firma" required autocomplete="off" spellcheck="false" aria-describedby="nestero-fakt-wizard-subdomain-desc" />';
        echo '<p class="description" id="nestero-fakt-wizard-subdomain-desc">' . esc_html__( 'For your-company.fakturownia.pl enter "your-company".', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_token">' . esc_html__( 'API token', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="password" id="nestero_fakt_token" name="nestero_fakt_token" value="" class="regular-text" autocomplete="new-password" required spellcheck="false" aria-describedby="nestero-fakt-wizard-token-desc" />';
        echo '<p class="description" id="nestero-fakt-wizard-token-desc">' . esc_html__( 'In Fakturownia: Settings → Account settings → Integration → API authorisation code.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        // FR-A-06: natywna integracja Fakturowni wystawia faktury równolegle —
        // dwa dokumenty do jednego zamówienia trafiają wtedy także do KSeF.
        // Pytamy o to wprost, zanim wtyczka zacznie cokolwiek wystawiać.
        echo '<div class="nestero-fakt-note nestero-fakt-note--warning nestero-fakt-note--block">';
        echo '<p class="nestero-fakt-note__title">' . esc_html__( 'Switch off the WooCommerce integration inside Fakturownia', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '<p>' . esc_html__( 'Fakturownia → Settings → Integrations → WooCommerce. Two integrations at once issue two invoices for the same order, and with KSeF both go to the tax office.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '<p><label><input type="checkbox" name="nestero_fakt_native_integration_ack" value="1" required /> ';
        echo esc_html__( 'The native Fakturownia integration for WooCommerce is switched off', 'nestero-integration-for-fakturownia' );
        echo '</label></p>';
        echo '</div>';

        echo '<div class="nestero-fakt-wizard__actions">';
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Check the connection and continue', 'nestero-integration-for-fakturownia' ) . '</button>';
        echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-dashboard' ) ) . '">' . esc_html__( 'Skip for now', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo '</div>';
    }

    /**
     * Render the automation step.
     *
     * @param array<string, mixed> $settings
     */
    private function renderAutomationStep( array $settings ): void
    {
        $mode             = sanitize_key( (string) ( $settings['automation']['mode'] ?? 'auto_always' ) );
        $trigger_statuses = (array) ( $settings['automation']['trigger_statuses'] ?? array( 'processing', 'completed' ) );
        $auto_send        = (bool) ( $settings['emails']['auto_send'] ?? true );
        $price_kind       = $this->suggestedPriceKind( $settings );

        echo '<h2>' . esc_html__( 'Decide when invoices are issued', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Automatic invoices', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset class="nestero-fakt-radio-list"><legend class="screen-reader-text">' . esc_html__( 'Automatic invoices', 'nestero-integration-for-fakturownia' ) . '</legend>';

        $modes = array(
            'auto_always'         => array( __( 'For every order', 'nestero-integration-for-fakturownia' ), __( 'Best when every customer needs an invoice.', 'nestero-integration-for-fakturownia' ) ),
            'auto_when_requested' => array( __( 'Only when the customer asks', 'nestero-integration-for-fakturownia' ), __( 'Checkout shows an "I want a VAT invoice" box. Company orders always get an invoice.', 'nestero-integration-for-fakturownia' ) ),
            'manual'              => array( __( 'Never — I issue them by hand', 'nestero-integration-for-fakturownia' ), __( 'Use the button on the order screen.', 'nestero-integration-for-fakturownia' ) ),
        );

        foreach ( $modes as $key => $item ) {
            echo '<label>';
            echo '<input type="radio" name="nestero_fakt_mode" value="' . esc_attr( $key ) . '" ' . checked( $mode, $key, false ) . ' />';
            echo '<span class="nestero-fakt-radio-label">' . esc_html( $item[0] ) . '</span>';
            echo '<span class="nestero-fakt-radio-desc">' . esc_html( $item[1] ) . '</span>';
            echo '</label>';
        }

        echo '</fieldset>';
        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="nestero_fakt_mode!=manual">';
        echo '<th scope="row">' . esc_html__( 'Issue when the order is', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Issue when the order is', 'nestero-integration-for-fakturownia' ) . '</legend>';
        echo '<div class="nestero-fakt-checkbox-list">';

        foreach ( OrderStatusHelper::getStatuses() as $key => $label ) {
            echo '<label><input type="checkbox" name="nestero_fakt_trigger_statuses[]" value="' . esc_attr( (string) $key ) . '" ' . checked( in_array( (string) $key, $trigger_statuses, true ), true, false ) . ' /> ' . esc_html( (string) $label ) . '</label>';
        }

        echo '</div>';
        echo '</fieldset>';
        echo '</td>';
        echo '</tr>';

        // Brutto czy netto to najczęstsze źródło rozjazdu kwot o grosze. Kreator
        // podpowiada odpowiedź z ustawień podatków WooCommerce, zamiast zostawiać
        // „brutto" i liczyć, że ktoś zajrzy do zakładki Podatki.
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Prices in the store', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset class="nestero-fakt-radio-list" aria-describedby="nestero-fakt-wizard-price-desc"><legend class="screen-reader-text">' . esc_html__( 'Prices in the store', 'nestero-integration-for-fakturownia' ) . '</legend>';

        foreach ( array(
            'gross' => __( 'Include VAT (gross)', 'nestero-integration-for-fakturownia' ),
            'net'   => __( 'Exclude VAT (net)', 'nestero-integration-for-fakturownia' ),
        ) as $key => $label ) {
            echo '<label><input type="radio" name="nestero_fakt_price_kind" value="' . esc_attr( $key ) . '" ' . checked( $price_kind, $key, false ) . ' /><span class="nestero-fakt-radio-label">' . esc_html( $label ) . '</span></label>';
        }

        echo '</fieldset>';
        echo '<p class="description" id="nestero-fakt-wizard-price-desc">' . esc_html__( 'Preselected from your WooCommerce tax settings. It has to match them, or invoice totals differ from orders by a few cents.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Invoice e-mail', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_auto_send" value="1" ' . checked( $auto_send, true, false ) . ' /> ' . esc_html__( 'E-mail the invoice to the customer once it is issued', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        echo '<div class="nestero-fakt-wizard__actions">';
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save and continue', 'nestero-integration-for-fakturownia' ) . '</button>';
        echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-wizard&step=1' ) ) . '">' . esc_html__( 'Back', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo '</div>';
    }

    /**
     * Render the customer / NIP step.
     *
     * @param array<string, mixed> $settings
     */
    private function renderCustomerStep( array $settings ): void
    {
        $add_nip_field    = (bool) ( $settings['customers']['add_nip_field'] ?? true );
        $validate_nip     = (bool) ( $settings['customers']['validate_nip'] ?? true );
        $nip_required_b2b = (bool) ( $settings['customers']['nip_required_b2b'] ?? false );

        echo '<h2>' . esc_html__( 'Tax number at checkout', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p>' . esc_html__( 'Company invoices need a correct tax number — without it KSeF rejects them.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Tax number field', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_add_nip_field" value="1" ' . checked( $add_nip_field, true, false ) . ' /> ' . esc_html__( 'Show a tax number (NIP) field at checkout', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '</td>';
        echo '</tr>';
        echo '<tr data-nf-show-when="nestero_fakt_add_nip_field">';
        echo '<th scope="row">' . esc_html__( 'Tax number check', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_validate_nip" value="1" ' . checked( $validate_nip, true, false ) . ' /> ' . esc_html__( 'Check that the tax number is valid', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '</td>';
        echo '</tr>';
        echo '<tr data-nf-show-when="nestero_fakt_add_nip_field">';
        echo '<th scope="row">' . esc_html__( 'Company orders', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_nip_required_b2b" value="1" ' . checked( $nip_required_b2b, true, false ) . ' /> ' . esc_html__( 'Require a tax number when the customer enters a company name', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        echo '<div class="nestero-fakt-wizard__actions">';
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Finish the setup', 'nestero-integration-for-fakturownia' ) . '</button>';
        echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-wizard&step=2' ) ) . '">' . esc_html__( 'Back', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo '</div>';
    }

    /**
     * Render the success screen, true to the chosen mode.
     *
     * Wcześniej ekran mówił „od teraz faktury wystawiają się same" także temu,
     * kto właśnie wybrał tryb ręczny.
     *
     * @param array<string, mixed> $settings
     */
    private function renderSuccess( array $settings ): void
    {
        $mode      = sanitize_key( (string) ( $settings['automation']['mode'] ?? 'auto_always' ) );
        $auto_send = (bool) ( $settings['emails']['auto_send'] ?? true );

        $summary = array(
            'auto_always'         => __( 'Every order in a selected status gets an invoice automatically.', 'nestero-integration-for-fakturownia' ),
            'auto_when_requested' => __( 'Orders get an invoice when the customer asks for one or enters company details.', 'nestero-integration-for-fakturownia' ),
            'manual'              => __( 'Invoices are issued only when you click the button on the order screen.', 'nestero-integration-for-fakturownia' ),
        );

        echo '<section class="nestero-fakt-card nestero-fakt-wizard__success" aria-labelledby="nestero-fakt-wizard-done">';
        echo '<h2 id="nestero-fakt-wizard-done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'The integration is ready', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<ul class="nestero-fakt-wizard__checklist">';
        echo '<li>' . esc_html__( 'Fakturownia is connected.', 'nestero-integration-for-fakturownia' ) . '</li>';
        echo '<li>' . esc_html( $summary[ $mode ] ?? $summary['auto_always'] ) . '</li>';
        echo '<li>' . esc_html(
            $auto_send
                ? __( 'The invoice is e-mailed to the customer once it is issued.', 'nestero-integration-for-fakturownia' )
                : __( 'Invoice e-mails go out only when you send them from the order.', 'nestero-integration-for-fakturownia' )
        ) . '</li>';
        echo '</ul>';

        // Klasa 0% bez kodu (0 / zw / np) albo rozjazd brutto/netto zatrzymuje
        // pierwszą fakturę dopiero przy zamówieniu — mówimy o tym od razu.
        $warnings  = Settings::taxSetupWarnings( $settings );
        $rates_url = admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=taxes' );

        if ( count( $warnings ) > 0 ) {
            echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Before the first invoice, check the VAT settings:', 'nestero-integration-for-fakturownia' ) . '</strong></p><ul class="ul-disc">';

            foreach ( $warnings as $warning ) {
                echo '<li>' . esc_html( $warning ) . '</li>';
            }

            echo '</ul></div>';
        }

        echo '<p class="nestero-fakt-wizard__actions">';

        if ( count( $warnings ) > 0 ) {
            echo '<a href="' . esc_url( $rates_url ) . '" class="button button-primary">' . esc_html__( 'Check the VAT rates', 'nestero-integration-for-fakturownia' ) . '</a>';
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-dashboard' ) ) . '">' . esc_html__( 'Go to the dashboard', 'nestero-integration-for-fakturownia' ) . '</a>';
        } else {
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-dashboard' ) ) . '" class="button button-primary">' . esc_html__( 'Go to the dashboard', 'nestero-integration-for-fakturownia' ) . '</a>';
            echo '<a href="' . esc_url( $rates_url ) . '">' . esc_html__( 'Check the VAT rates', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        echo '</p>';
        echo '</section>';
    }

    /**
     * Gross or net, as WooCommerce is set up — until the shop owner has chosen.
     *
     * @param array<string, mixed> $settings
     */
    private function suggestedPriceKind( array $settings ): string
    {
        if ( (bool) get_option( 'nestero_fakt_wizard_completed', false ) ) {
            return ( $settings['vat']['price_kind'] ?? 'gross' ) === 'net' ? 'net' : 'gross';
        }

        $taxes_on     = get_option( 'woocommerce_calc_taxes', 'no' ) === 'yes';
        $prices_gross = get_option( 'woocommerce_prices_include_tax', 'no' ) === 'yes';

        return $taxes_on && ! $prices_gross ? 'net' : 'gross';
    }

    /**
     * Sanitize trigger statuses against available WooCommerce order statuses.
     *
     * @param array<int, string> $statuses
     * @return array<int, string>
     */
    private function sanitizeTriggerStatuses( array $statuses ): array
    {
        $allowed = array_keys( OrderStatusHelper::getStatuses() );
        $result  = array();

        foreach ( $statuses as $status ) {
            $status = sanitize_text_field( $status );

            if ( in_array( $status, $allowed, true ) ) {
                $result[] = $status;
            }
        }

        return $result;
    }
}
