<?php

/**
 * Settings admin page.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Nestero\Fakturownia\Admin\EmailDelivery;
use Nestero\Fakturownia\Admin\SettingsForm;
use Nestero\Fakturownia\Admin\Upsell;
use Nestero\Fakturownia\Api;
use Nestero\Fakturownia\Application\SendInvoiceEmail;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Domain\Validation\ConnectionInput;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Integrations\Fakturownia\InvoicePayloadMapper;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use Nestero\Fakturownia\Security\Capabilities;
use Nestero\Fakturownia\Security\Nonce;

/**
 * Renders the multi-tab settings page.
 *
 * Zapis odbywa się przed wyrenderowaniem strony i kończy przekierowaniem.
 * Wcześniej formularz zapisywał się w trakcie rysowania ekranu, więc odświeżenie
 * wysyłało go ponownie (a przy połączeniu — ponownie testowało token).
 */
final class Settings
{
    private const PAGE    = 'nestero-fakturownia-settings';
    private const TAB_PRO = 'pro';

    /**
     * Query flag: the last connection save failed its test.
     */
    private const FLAG_TEST_FAILED = 'nestero_fakt_test_failed';

    /**
     * Whether this request carried a valid settings form.
     */
    private bool $handled = false;

    /**
     * Whether the connection test rejected the submitted details.
     */
    private bool $test_failed = false;

    /**
     * Hook the form handling into the page's load action.
     */
    public function registerHandlers( string $hook ): void
    {
        add_action( 'load-' . $hook, array( $this, 'handleRequest' ) );

        // Ostatni w kolejce: zakładka Pro zapisuje swoje pola na tym samym
        // hooku. Przekierowanie musi poczekać, aż skończy i doda komunikat.
        add_action( 'load-' . $hook, array( $this, 'finishRequest' ), PHP_INT_MAX );
    }

    /**
     * Save the submitted tab, or disconnect the account.
     */
    public function handleRequest(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            return;
        }

        $this->maybeHandleDisconnect();

        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) !== 'POST' ) {
            return;
        }

        if ( ! isset( $_POST[ Nonce::FIELD_SAVE_CONNECTION ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ Nonce::FIELD_SAVE_CONNECTION ] ) ), Nonce::ACTION_SAVE_CONNECTION ) ) {
            add_settings_error( Api::NOTICES_GROUP, 'nonce_error', esc_html__( 'The form has expired. Nothing was saved — enter the changes again.', 'nestero-integration-for-fakturownia' ), 'error' );
            return;
        }

        $this->handled = true;

        $tab = isset( $_POST['nestero_fakt_tab'] ) ? sanitize_key( wp_unslash( $_POST['nestero_fakt_tab'] ) ) : '';

        if ( ! in_array( $tab, $this->ownTabs(), true ) ) {
            // Zakładka rozszerzenia zapisuje się sama; tu zostaje tylko przekierowanie.
            return;
        }

        $container = Container::getInstance();
        $post      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce sprawdzony wyżej; każde pole sanityzuje SettingsForm.
        $post      = is_array( $post ) ? $post : array();
        $settings  = SettingsForm::apply( $tab, $container->settings()->all(), $post, array_keys( OrderStatusHelper::triggerChoices() ) );

        if ( $tab === SettingsForm::TAB_CONNECTION ) {
            $this->saveConnection( $settings, $post );
            return;
        }

        // Jednorazowe przepisanie adresu sklepu, gdy przeglądarka nie wykonała
        // skryptu. Kopiujemy wartości zamiast czytać je przy każdym wystawieniu:
        // sprzedawca na fakturze nie może zmienić się sam, bo ktoś poprawił adres.
        if ( $tab === SettingsForm::TAB_TAXES && isset( $post['nestero_fakt_fill_seller_from_wc'] ) ) {
            $settings['invoices'] = array_merge( (array) ( $settings['invoices'] ?? array() ), SettingsForm::sellerFromStore( $this->storeAddress() ) );
        }

        $container->settings()->save( $settings );

        // Zgoda na wysyłkę spoza produkcji wznawia to, co na nią czekało.
        if ( $tab === SettingsForm::TAB_ADVANCED && ! empty( $settings['advanced']['allow_non_production'] ) ) {
            $container->invoiceRepository()->requeueByErrorCode( array( 'non_production' ) );
        }

        add_settings_error( Api::NOTICES_GROUP, 'saved', esc_html__( 'Settings saved.', 'nestero-integration-for-fakturownia' ), 'success' );
    }

    /**
     * Redirect after a handled form, so a refresh does not submit it again.
     */
    public function finishRequest(): void
    {
        if ( ! $this->handled ) {
            return;
        }

        // Ta sama droga co `options.php`: komunikaty czekają w transiencie,
        // a `settings_errors()` odbiera je po przekierowaniu.
        set_transient( 'settings_errors', get_settings_errors(), 30 );

        $args = array(
            'page'             => self::PAGE,
            'tab'              => $this->currentTab(),
            'settings-updated' => 'true',
        );

        if ( $this->test_failed ) {
            $args[ self::FLAG_TEST_FAILED ] = '1';
        }

        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Render the settings page.
     */
    public function render(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $tab = $this->currentTab();

        echo '<div class="wrap nestero-fakt nestero-fakt-settings">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
        echo '<hr class="wp-header-end" />';

        settings_errors( Api::NOTICES_GROUP );

        $this->renderTabs( $tab );

        $action_url = add_query_arg(
            array(
                'page' => self::PAGE,
                'tab'  => $tab,
            ),
            admin_url( 'admin.php' )
        );

        echo '<form method="post" action="' . esc_url( $action_url ) . '" class="nestero-fakt-settings-form" data-nf-dirty-guard data-nf-busy>';
        wp_nonce_field( Nonce::ACTION_SAVE_CONNECTION, Nonce::FIELD_SAVE_CONNECTION );
        echo '<input type="hidden" name="nestero_fakt_tab" value="' . esc_attr( $tab ) . '" />';

        $this->renderTabContent( $tab );

        $submit = $tab === SettingsForm::TAB_CONNECTION ? __( 'Save and check the connection', 'nestero-integration-for-fakturownia' ) : __( 'Save settings', 'nestero-integration-for-fakturownia' );

        // Zakładka Pro we wtyczce bezpłatnej nic nie zapisuje — przycisk zapisu
        // byłby tam kłamstwem.
        if ( $tab === self::TAB_PRO ) {
            $submit = '';
        } elseif ( ! in_array( $tab, $this->ownTabs(), true ) ) {
            /**
             * Etykieta przycisku zapisu na zakładce dodanej przez rozszerzenie.
             *
             * Pusty ciąg ukrywa przycisk — np. gdy zakładka ma własną akcję główną
             * („Aktywuj licencję") i ogólne „Zapisz ustawienia" tylko by myliło.
             *
             * @param string $submit Etykieta przycisku.
             * @param string $tab    Slug aktywnej zakładki.
             */
            $submit = (string) apply_filters( 'nestero_fakt_settings_submit', $submit, $tab );
        }

        if ( $submit !== '' ) {
            submit_button( $submit );
        }

        echo '</form>';

        if ( $tab === SettingsForm::TAB_CONNECTION ) {
            $this->renderDisconnect();
        }

        echo '</div>';
    }

    /**
     * Tabs handled by this class (the rest belong to extensions).
     *
     * @return array<int, string>
     */
    private function ownTabs(): array
    {
        return array(
            SettingsForm::TAB_CONNECTION,
            SettingsForm::TAB_INVOICING,
            SettingsForm::TAB_TAXES,
            SettingsForm::TAB_CUSTOMERS,
            SettingsForm::TAB_EMAILS,
            SettingsForm::TAB_ADVANCED,
        );
    }

    /**
     * Determine the current active tab.
     */
    private function currentTab(): string
    {
        $tabs = $this->tabs();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wybór zakładki, bez akcji.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : SettingsForm::TAB_CONNECTION;

        return isset( $tabs[ $tab ] ) ? $tab : SettingsForm::TAB_CONNECTION;
    }

    /**
     * Return tab definitions.
     *
     * @return array<string, string>
     */
    private function tabs(): array
    {
        $tabs = array(
            SettingsForm::TAB_CONNECTION => __( 'Connection', 'nestero-integration-for-fakturownia' ),
            SettingsForm::TAB_INVOICING  => __( 'Invoicing', 'nestero-integration-for-fakturownia' ),
            SettingsForm::TAB_TAXES      => __( 'Taxes and seller', 'nestero-integration-for-fakturownia' ),
            SettingsForm::TAB_CUSTOMERS  => __( 'Customers and tax numbers', 'nestero-integration-for-fakturownia' ),
            SettingsForm::TAB_EMAILS     => __( 'E-mails', 'nestero-integration-for-fakturownia' ),
            SettingsForm::TAB_ADVANCED   => __( 'Advanced', 'nestero-integration-for-fakturownia' ),
        );

        // Zakładka Pro istnieje tylko dopóki Pro nie jest aktywne — po zakupie
        // jej miejsce zajmują realne ustawienia dokładane przez rozszerzenie.
        if ( ! Upsell::isProActive() ) {
            $tabs[ self::TAB_PRO ] = __( 'Pro', 'nestero-integration-for-fakturownia' );
        }

        /**
         * Wersja Pro dokłada tu swoje zakładki: slug => etykieta.
         *
         * @param array<string, string> $tabs
         */
        return (array) apply_filters( 'nestero_fakt_settings_tabs', $tabs );
    }

    /**
     * Render tab navigation.
     */
    private function renderTabs( string $active ): void
    {
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Settings sections', 'nestero-integration-for-fakturownia' ) . '">';

        foreach ( $this->tabs() as $key => $label ) {
            $url       = admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $key );
            $is_active = $key === $active;

            echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . ( $is_active ? ' nav-tab-active' : '' ) . '"' . ( $is_active ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
        }

        echo '</nav>';
    }

    /**
     * Render content for the active tab.
     */
    private function renderTabContent( string $tab ): void
    {
        switch ( $tab ) {
            case SettingsForm::TAB_CONNECTION:
                $this->renderConnectionTab();
                break;
            case SettingsForm::TAB_INVOICING:
                $this->renderInvoicingTab();
                break;
            case SettingsForm::TAB_TAXES:
                $this->renderTaxesTab();
                break;
            case SettingsForm::TAB_CUSTOMERS:
                $this->renderCustomersTab();
                break;
            case SettingsForm::TAB_EMAILS:
                $this->renderEmailsTab();
                break;
            case SettingsForm::TAB_ADVANCED:
                $this->renderAdvancedTab();
                break;
            case self::TAB_PRO:
                Upsell::renderTab();
                break;
            default:
                /**
                 * Zawartość zakładki dodanej filtrem `nestero_fakt_settings_tabs`.
                 *
                 * @param string $tab Slug aktywnej zakładki.
                 */
                do_action( 'nestero_fakt_settings_tab_content', $tab );
                break;
        }
    }

    /* ---------------------------------------------------------------------
     * Połączenie
     * ------------------------------------------------------------------ */

    /**
     * Render the connection tab.
     */
    private function renderConnectionTab(): void
    {
        $container  = Container::getInstance();
        $settings   = $container->settings()->all();
        $typed      = get_transient( $this->typedSubdomainKey() );
        $subdomain  = is_string( $typed ) && $typed !== '' ? $typed : sanitize_text_field( (string) ( $settings['connection']['subdomain'] ?? '' ) );
        $token      = $container->credentials()->getToken();
        $has_token  = $token !== '';
        $department = (int) ( $settings['connection']['department_id'] ?? 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- flaga po przekierowaniu, bez akcji.
        $test_failed = isset( $_GET[ self::FLAG_TEST_FAILED ] );

        delete_transient( $this->typedSubdomainKey() );

        echo '<p class="nestero-fakt-lede">' . esc_html__( 'Connect the store to your Fakturownia account. The details are checked before they are saved.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_subdomain">' . esc_html__( 'Fakturownia subdomain', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" id="nestero_fakt_subdomain" name="nestero_fakt_subdomain" value="' . esc_attr( $subdomain ) . '" class="regular-text" placeholder="twoja-firma" autocomplete="off" spellcheck="false" aria-describedby="nestero-fakt-subdomain-desc" />';
        echo '<p class="description" id="nestero-fakt-subdomain-desc">' . esc_html__( 'The first part of your Fakturownia address: for your-company.fakturownia.pl enter "your-company". Pasting the whole address works too.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_token">' . esc_html__( 'API token', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="password" id="nestero_fakt_token" name="nestero_fakt_token" value="" class="regular-text" autocomplete="new-password" spellcheck="false" aria-describedby="nestero-fakt-token-desc" />';
        echo '<p class="description" id="nestero-fakt-token-desc">';

        if ( $has_token ) {
            // Zmaskowany podgląd (ostatnie 4 znaki) — token nigdy nie wraca do HTML w całości.
            echo esc_html(
                sprintf(
                    /* translators: %s = last 4 characters of the saved token */
                    __( 'A token ending in %s is saved. Leave the field empty to keep it.', 'nestero-integration-for-fakturownia' ),
                    substr( $token, -4 )
                )
            ) . ' ';
        }

        echo esc_html__( 'In Fakturownia: Settings → Account settings → Integration → API authorisation code.', 'nestero-integration-for-fakturownia' );
        echo '</p>';
        echo '</td>';
        echo '</tr>';

        // Test ma sens dopiero z kompletem danych: subdomena i token (wpisany albo
        // zapisany wcześniej). JS pokazuje przycisk, gdy pola się uzupełnią, i
        // sprawdza wartości z formularza, zanim zostaną zapisane.
        $can_test = $subdomain !== '' && $has_token;

        echo '<tr class="nestero-fakt-test-connection-row"' . ( $can_test ? '' : ' hidden' ) . '>';
        echo '<th scope="row"><span class="screen-reader-text">' . esc_html__( 'Connection test', 'nestero-integration-for-fakturownia' ) . '</span></th>';
        echo '<td>';
        echo '<button type="button" id="nestero-fakt-test-connection" class="button" data-rest-url="' . esc_url( rest_url( 'nestero-fakt/v1/connection/test' ) ) . '" data-rest-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '" data-has-saved-token="' . ( $has_token ? '1' : '0' ) . '">' . esc_html__( 'Test without saving', 'nestero-integration-for-fakturownia' ) . '</button>';
        echo '<span class="spinner" aria-hidden="true"></span>';
        echo '<p id="nestero-fakt-connection-result" class="nestero-fakt-note" role="status" aria-live="polite" hidden></p>';
        echo '</td>';
        echo '</tr>';

        // „Zapisz mimo błędu" to wyjście awaryjne na czas awarii Fakturowni.
        // Pokazane zawsze wyglądało jak zwykła opcja zapisu.
        echo '<tr class="nestero-fakt-force-save-row"' . ( $test_failed ? '' : ' hidden' ) . '>';
        echo '<th scope="row"><span class="screen-reader-text">' . esc_html__( 'Save anyway', 'nestero-integration-for-fakturownia' ) . '</span></th>';
        echo '<td><label><input type="checkbox" name="nestero_fakt_force_save" value="1" /> ' . esc_html__( 'Save anyway, even though the test failed — for example when Fakturownia is down right now.', 'nestero-integration-for-fakturownia' ) . '</label></td>';
        echo '</tr>';
        echo '</table>';

        echo '<details class="nestero-fakt-disclosure"' . ( $department > 0 ? ' open' : '' ) . '>';
        echo '<summary>' . esc_html__( 'Department (optional)', 'nestero-integration-for-fakturownia' ) . '</summary>';
        echo '<table class="form-table" role="presentation"><tr>';
        echo '<th scope="row"><label for="nestero_fakt_department_id">' . esc_html__( 'Department', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="number" min="0" id="nestero_fakt_department_id" name="nestero_fakt_department_id" value="' . esc_attr( $department > 0 ? (string) $department : '' ) . '" class="small-text" aria-describedby="nestero-fakt-department-desc" data-nf-departments="' . esc_attr__( 'Main department of the account', 'nestero-integration-for-fakturownia' ) . '" />';
        echo '<p class="description" id="nestero-fakt-department-desc">' . esc_html__( 'Only for accounts with several departments in Fakturownia. Invoices get the seller details and the numbering of the chosen department.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr></table>';
        echo '</details>';
    }

    /**
     * Disconnect action, away from the save button.
     */
    private function renderDisconnect(): void
    {
        $container = Container::getInstance();

        if ( $container->credentials()->getToken() === '' && $container->settings()->subdomain() === '' ) {
            return;
        }

        $url = wp_nonce_url(
            admin_url( 'admin.php?page=' . self::PAGE . '&tab=connection&nestero_fakt_disconnect=1' ),
            Nonce::ACTION_DISCONNECT,
            Nonce::FIELD_DISCONNECT
        );

        $message = __( 'The token and the subdomain are removed and no new invoice is issued until you connect again. Order links, logs and the other settings stay.', 'nestero-integration-for-fakturownia' );

        echo '<section class="nestero-fakt-danger-zone" aria-labelledby="nestero-fakt-disconnect-title">';
        echo '<h2 id="nestero-fakt-disconnect-title">' . esc_html__( 'Disconnect the account', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p>' . esc_html( $message ) . '</p>';
        echo '<p><a href="' . esc_url( $url ) . '" class="button nestero-fakt-button-danger" data-nf-confirm="' . esc_attr( $message ) . '" data-nf-confirm-title="' . esc_attr__( 'Disconnect the Fakturownia account?', 'nestero-integration-for-fakturownia' ) . '" data-nf-confirm-label="' . esc_attr__( 'Disconnect', 'nestero-integration-for-fakturownia' ) . '" data-nf-confirm-tone="danger" onclick="return confirm(\'' . esc_js( $message ) . '\');">' . esc_html__( 'Disconnect the account', 'nestero-integration-for-fakturownia' ) . '</a></p>';
        echo '</section>';
    }

    /**
     * Save connection data gated by a live test (FR-C-03).
     *
     * Zapisujemy kandydatów, wykonujemy test; porażka bez „zapisz mimo błędu"
     * cofa poprzednie wartości. Po udanym teście wznawiamy zadania wstrzymane
     * błędem autoryzacji (FR-C-07) i zerujemy licznik awarii połączenia.
     *
     * @param array<string, mixed> $settings Settings with the new connection applied.
     * @param array<string, mixed> $post     Dane formularza po `wp_unslash()`.
     */
    private function saveConnection( array $settings, array $post ): void
    {
        $container = Container::getInstance();

        $previous_settings = $container->settings()->all();
        $previous_token    = $container->credentials()->getToken();
        $token             = isset( $post['nestero_fakt_token'] ) && is_scalar( $post['nestero_fakt_token'] ) ? sanitize_text_field( (string) $post['nestero_fakt_token'] ) : '';
        $force             = isset( $post['nestero_fakt_force_save'] );
        $subdomain         = (string) ( $settings['connection']['subdomain'] ?? '' );

        // Walidacja wejścia PRZED jakimkolwiek wywołaniem API (FR-C-08).
        $input_error = ConnectionInput::problem( $subdomain, $token, $previous_token, (string) ( $previous_settings['connection']['subdomain'] ?? '' ) );

        if ( $input_error !== null ) {
            $this->rememberTypedSubdomain( $subdomain );
            add_settings_error( Api::NOTICES_GROUP, 'invalid_credentials', esc_html( $input_error ), 'error' );
            return;
        }

        if ( $token !== '' ) {
            try {
                $container->credentials()->saveToken( $token );
            } catch ( \RuntimeException $e ) {
                add_settings_error( Api::NOTICES_GROUP, 'token_not_saved', esc_html( $e->getMessage() ), 'error' );

                return;
            }
        }

        $container->settings()->save( $settings );
        $container->departments()->clear();

        try {
            $container->provider()->testConnection();
        } catch ( \Exception $e ) {
            // „Zapisz mimo błędu" jest na awarię Fakturowni. Token, który Fakturownia
            // odrzuciła (401/403), nie zacznie działać sam — zapis go niczego nie da.
            if ( ! $force || $e instanceof \Nestero\Fakturownia\Integrations\Fakturownia\AuthException ) {
                // Rollback — nie zapisujemy danych, które nie działają.
                $container->settings()->save( $previous_settings );

                if ( $token !== '' ) {
                    if ( $previous_token !== '' ) {
                        $container->credentials()->saveToken( $previous_token );
                    } else {
                        $container->credentials()->clear();
                    }
                }

                $this->test_failed = true;
                $this->rememberTypedSubdomain( $subdomain );

                add_settings_error(
                    Api::NOTICES_GROUP,
                    'connection_failed',
                    esc_html(
                        sprintf(
                            /* translators: %s = error message */
                            __( 'Nothing was saved: Fakturownia did not accept these details (%s). Check them and save again, or tick "Save anyway" if Fakturownia is down.', 'nestero-integration-for-fakturownia' ),
                            $e->getMessage()
                        )
                    ),
                    'error'
                );

                return;
            }

            $container->connectionStatus()->clear();
            add_settings_error( Api::NOTICES_GROUP, 'saved_forced', esc_html__( 'Saved, but the connection test failed. No invoice is issued until Fakturownia accepts these details.', 'nestero-integration-for-fakturownia' ), 'warning' );
            return;
        }

        // Test OK: wyczyść cache statusu, licznik awarii i wznów wstrzymane zadania.
        // Działające połączenie kończy też wdrożenie — kreator znika z menu.
        $container->connectionStatus()->clear();
        delete_option( 'nestero_fakt_connection_failures' );
        update_option( 'nestero_fakt_wizard_completed', true, true );
        $this->requeueAuthFailed();

        add_settings_error( Api::NOTICES_GROUP, 'saved', esc_html__( 'Saved. The connection to Fakturownia works.', 'nestero-integration-for-fakturownia' ), 'success' );
    }

    /**
     * Keep the rejected subdomain in the field after the redirect.
     *
     * Token nie wraca do formularza nigdy — tylko subdomena, żeby literówkę dało
     * się poprawić, a nie wpisywać wszystko od nowa.
     */
    private function rememberTypedSubdomain( string $subdomain ): void
    {
        if ( $subdomain !== '' ) {
            set_transient( $this->typedSubdomainKey(), $subdomain, 60 );
        }
    }

    /**
     * Per-user key for the rejected subdomain.
     */
    private function typedSubdomainKey(): string
    {
        return 'nestero_fakt_typed_subdomain_' . get_current_user_id();
    }

    /**
     * Re-queue documents stuck on auth errors after credentials were fixed (FR-C-07).
     */
    private function requeueAuthFailed(): void
    {
        global $wpdb;

        $repository = Container::getInstance()->invoiceRepository();
        $queue      = Container::getInstance()->queue();
        $last_id    = 0;

        do {
            // Stałe, przygotowane zapytanie i kursor po kluczu głównym: żadna
            // liczba błędów autoryzacji nie zostanie poza pierwszą stroną.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, order_id, document_kind, refund_id FROM {$wpdb->prefix}nestero_fakt_invoices
                     WHERE id > %d AND state = 'failed' AND last_error_code = 'auth_failed'
                     ORDER BY id ASC LIMIT 200",
                    $last_id
                ),
                ARRAY_A
            );

            if ( ! is_array( $rows ) || count( $rows ) === 0 ) {
                break;
            }

            $batch_size = count( $rows );

            foreach ( $rows as $row ) {
                $last_id = (int) $row['id'];
                $repository->update(
                    $last_id,
                    array(
                        'state'              => 'queued',
                        'last_error_code'    => null,
                        'last_error_message' => null,
                    )
                );

                // Czwarty argument (`forced`) jest tu konieczny: te dokumenty raz już
                // przeszły reguły automatyzacji, a zatrzymał je wyłącznie błędny
                // token. Bez niego zadanie w kolejce sprawdzałoby reguły ponownie i
                // przy trybie ręcznym albo filtrze B2B samo by się pominęło.
                $queue->schedule(
                    'nestero_fakt_create_invoice',
                    array( (int) $row['order_id'], (string) $row['document_kind'], (int) $row['refund_id'], true )
                );
            }
        } while ( $batch_size === 200 );
    }

    /**
     * Handle the "disconnect account" link (FR-C-06), then redirect.
     */
    private function maybeHandleDisconnect(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sprawdzany niżej.
        if ( ! isset( $_GET['nestero_fakt_disconnect'] ) ) {
            return;
        }

        // Rozłączenie przychodzi linkiem (GET). Przy zapisie formularza (POST) nie
        // może się wykonać, nawet gdyby adres nadal niósł parametr akcji.
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) !== 'GET' ) {
            return;
        }

        if ( ! isset( $_GET[ Nonce::FIELD_DISCONNECT ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ Nonce::FIELD_DISCONNECT ] ) ), Nonce::ACTION_DISCONNECT ) ) {
            add_settings_error( Api::NOTICES_GROUP, 'nonce_error', esc_html__( 'The link has expired. The account was not disconnected.', 'nestero-integration-for-fakturownia' ), 'error' );
            return;
        }

        $container = Container::getInstance();

        // Usuwamy tylko dane połączenia — powiązania, logi i ustawienia zostają.
        $settings                            = $container->settings()->all();
        $settings['connection']['subdomain'] = '';
        $container->settings()->save( $settings );
        $container->credentials()->clear();
        $container->connectionStatus()->clear();
        $container->departments()->clear();
        delete_option( 'nestero_fakt_connection_failures' );

        add_settings_error( Api::NOTICES_GROUP, 'disconnected', esc_html__( 'The Fakturownia account has been disconnected. Order links and settings are unchanged.', 'nestero-integration-for-fakturownia' ), 'success' );

        $this->handled = true;
    }

    /* ---------------------------------------------------------------------
     * Fakturowanie
     * ------------------------------------------------------------------ */

    /**
     * Render the invoicing tab.
     */
    private function renderInvoicingTab(): void
    {
        $settings         = Container::getInstance()->settings()->all();
        $mode             = Container::getInstance()->settings()->automationMode();
        $trigger_statuses = (array) ( $settings['automation']['trigger_statuses'] ?? array( 'processing', 'completed' ) );
        $b2b_filter       = Container::getInstance()->settings()->b2bFilter();
        $skip_zero        = (bool) ( $settings['automation']['skip_zero'] ?? true );
        $sell_date_source = sanitize_key( (string) ( $settings['invoices']['sell_date_source'] ?? 'order_date' ) );
        $internal_note    = (bool) ( $settings['invoices']['internal_note'] ?? true );
        $customer_note    = (bool) ( $settings['invoices']['customer_note'] ?? false );
        $automatic        = 'nestero_fakt_mode!=manual';

        // Jedna sekcja na wszystkie decyzje „czy i kiedy wystawiać". Zakres
        // i statusy zależą od trybu, więc w trybie ręcznym znikają — wcześniej
        // stały widoczne i sugerowały, że coś jednak wystawi się samo.
        echo '<h2>' . esc_html__( 'When to issue an invoice', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Automatic invoices', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';

        $this->renderRadioCards(
            'nestero_fakt_mode',
            __( 'Automatic invoices', 'nestero-integration-for-fakturownia' ),
            $mode,
            array(
                'auto_always'         => array( __( 'For every order', 'nestero-integration-for-fakturownia' ), __( 'An invoice is created for every order that reaches one of the statuses below.', 'nestero-integration-for-fakturownia' ) ),
                'auto_when_requested' => array( __( 'Only when the customer asks', 'nestero-integration-for-fakturownia' ), __( 'Checkout shows an "I want a VAT invoice" box. Orders with a tax number or a company name always get an invoice.', 'nestero-integration-for-fakturownia' ) ),
                'manual'              => array( __( 'Never — I issue them by hand', 'nestero-integration-for-fakturownia' ), __( 'Nothing is issued on its own. Use the button on the order screen.', 'nestero-integration-for-fakturownia' ) ),
            )
        );

        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="' . esc_attr( $automatic ) . '">';
        echo '<th scope="row">' . esc_html__( 'Issue when the order is', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset aria-describedby="nestero-fakt-statuses-desc"><legend class="screen-reader-text">' . esc_html__( 'Issue when the order is', 'nestero-integration-for-fakturownia' ) . '</legend>';
        echo '<div class="nestero-fakt-checkbox-list">';

        // „Anulowane", „Zwrócone", „Nieudane" nie są na liście: faktura dla
        // sprzedaży, która się nie odbyła, wymaga potem korekty do zera.
        foreach ( OrderStatusHelper::triggerChoices() as $key => $label ) {
            echo '<label><input type="checkbox" name="nestero_fakt_trigger_statuses[]" value="' . esc_attr( (string) $key ) . '" ' . checked( in_array( (string) $key, $trigger_statuses, true ), true, false ) . ' /> ' . esc_html( (string) $label ) . '</label>';
        }

        echo '</div>';
        echo '</fieldset>';
        echo '<p class="description" id="nestero-fakt-statuses-desc">' . esc_html__( 'Usually "Processing" (paid) and "Completed". The invoice is issued the moment the order enters one of them.', 'nestero-integration-for-fakturownia' ) . '</p>';

        $risky = array_intersect( $trigger_statuses, OrderStatusHelper::RISKY_TRIGGERS );

        if ( count( $risky ) > 0 ) {
            echo '<p class="description nestero-fakt-description--warning">' . esc_html__( '"Pending payment" and "On hold" mean the order is not paid yet. An invoice issued then stays unpaid, and an order that is never paid needs a correction.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        echo '<p class="description">' . esc_html__( 'Cash on delivery orders become "Processing" before the money arrives — the invoice is marked paid only when the order is completed.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="' . esc_attr( $automatic ) . '">';
        echo '<th scope="row">' . esc_html__( 'Which orders', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';

        $this->renderRadioCards(
            'nestero_fakt_b2b_filter',
            __( 'Which orders', 'nestero-integration-for-fakturownia' ),
            $b2b_filter,
            array(
                'all'      => array( __( 'All orders', 'nestero-integration-for-fakturownia' ), '' ),
                'b2b_only' => array( __( 'Company orders only', 'nestero-integration-for-fakturownia' ), __( 'With a tax number or a company name.', 'nestero-integration-for-fakturownia' ) ),
                'b2c_only' => array( __( 'Private orders only', 'nestero-integration-for-fakturownia' ), __( 'Without a tax number and without a company name.', 'nestero-integration-for-fakturownia' ) ),
            )
        );

        echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_skip_zero" value="1" ' . checked( $skip_zero, true, false ) . ' /> ' . esc_html__( 'Skip orders worth 0 (100% coupons, free orders)', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        echo '<h2>' . esc_html__( 'What goes on the document', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_sell_date_source">' . esc_html__( 'Sale date', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<select id="nestero_fakt_sell_date_source" name="nestero_fakt_sell_date_source" aria-describedby="nestero-fakt-sell-date-desc">';
        echo '<option value="order_date" ' . selected( $sell_date_source, 'order_date', false ) . '>' . esc_html__( 'Order date', 'nestero-integration-for-fakturownia' ) . '</option>';
        echo '<option value="paid_date" ' . selected( $sell_date_source, 'paid_date', false ) . '>' . esc_html__( 'Payment date', 'nestero-integration-for-fakturownia' ) . '</option>';
        echo '</select>';
        echo '<p class="description" id="nestero-fakt-sell-date-desc">' . esc_html__( 'The issue date is always the day the invoice is created.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Notes', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Notes', 'nestero-integration-for-fakturownia' ) . '</legend>';
        echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_internal_note" value="1" ' . checked( $internal_note, true, false ) . ' /> ' . esc_html__( 'Add the order number as an internal note (visible only in Fakturownia)', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_customer_note" value="1" ' . checked( $customer_note, true, false ) . ' /> ' . esc_html__( 'Print the customer\'s order note on the invoice', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'Customer notes often hold delivery instructions, which is why printing them is off by default.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</fieldset>';
        echo '</td>';
        echo '</tr>';

        $mark_paid_on_issue = (bool) ( $settings['payments']['mark_paid_on_issue'] ?? true );
        $mark_paid          = (bool) ( $settings['payments']['mark_paid'] ?? true );

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Payment status', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Payment status', 'nestero-integration-for-fakturownia' ) . '</legend>';
        echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_mark_paid_on_issue" value="1" ' . checked( $mark_paid_on_issue, true, false ) . ' /> ' . esc_html__( 'Issue orders already paid online as paid, with the payment date', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_mark_paid" value="1" ' . checked( $mark_paid, true, false ) . ' /> ' . esc_html__( 'Mark the invoice as paid when the order is completed', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'Without the first option an invoice for a card or BLIK payment shows a due date and stays unpaid in Fakturownia until the order is completed.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</fieldset>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
    }

    /* ---------------------------------------------------------------------
     * Podatki i sprzedawca
     * ------------------------------------------------------------------ */

    /**
     * Render the taxes and seller tab.
     */
    private function renderTaxesTab(): void
    {
        $settings        = Container::getInstance()->settings()->all();
        $price_kind      = sanitize_key( (string) ( $settings['vat']['price_kind'] ?? 'gross' ) );
        $exempt_tax_kind = sanitize_text_field( (string) ( $settings['vat']['exempt_tax_kind'] ?? '' ) );

        // Stary enum Fakturowni nie był tekstem dla klienta — nie pokazujemy go
        // w polu, które teraz służy do wpisania podstawy prawnej.
        if ( in_array( strtolower( $exempt_tax_kind ), array( 'goods', 'services' ), true ) ) {
            $exempt_tax_kind = '';
        }

        echo '<h2>' . esc_html__( 'Prices and VAT', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Prices in the store', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';

        $this->renderRadioCards(
            'nestero_fakt_price_kind',
            __( 'Prices in the store', 'nestero-integration-for-fakturownia' ),
            $price_kind,
            array(
                'gross' => array( __( 'Include VAT (gross)', 'nestero-integration-for-fakturownia' ), __( 'Fakturownia works out the net amount.', 'nestero-integration-for-fakturownia' ) ),
                'net'   => array( __( 'Exclude VAT (net)', 'nestero-integration-for-fakturownia' ), __( 'Fakturownia adds VAT on top.', 'nestero-integration-for-fakturownia' ) ),
            )
        );

        echo '<p class="description">' . esc_html__( 'Choose what WooCommerce uses (WooCommerce → Settings → Tax). A mismatch is the most common reason an invoice differs from the order by a few cents.', 'nestero-integration-for-fakturownia' ) . '</p>';

        foreach ( self::taxSetupWarnings( $settings ) as $warning ) {
            echo '<p class="description nestero-fakt-description--warning">' . esc_html( $warning ) . '</p>';
        }

        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'VAT rates', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        $this->renderRateMappingTable( $settings );
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_exempt_tax_kind">' . esc_html__( 'Legal basis for VAT exemption', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" id="nestero_fakt_exempt_tax_kind" name="nestero_fakt_exempt_tax_kind" value="' . esc_attr( $exempt_tax_kind ) . '" class="large-text" placeholder="' . esc_attr__( 'Exempt under art. 113(1) of the VAT Act', 'nestero-integration-for-fakturownia' ) . '" aria-describedby="nestero-fakt-exempt-desc" />';
        echo '<p class="description" id="nestero-fakt-exempt-desc">' . esc_html__( 'Printed on invoices with the "zw" rate and sent to KSeF — the law requires it. For example: "Zwolnienie ze względu na nieprzekroczenie limitu obrotu (art. 113 ust 1 i 9 ustawy o VAT)". Leave empty if you do not sell VAT-exempt goods.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        $untaxed = (string) ( $settings['vat']['untaxed_code'] ?? 'auto' );

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_untaxed_code">' . esc_html__( 'Items without VAT', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<select id="nestero_fakt_untaxed_code" name="nestero_fakt_untaxed_code" aria-describedby="nestero-fakt-untaxed-desc">';
        foreach (
            array(
                'auto' => __( 'Automatically — like the products of the order', 'nestero-integration-for-fakturownia' ),
                '0'    => __( '0%', 'nestero-integration-for-fakturownia' ),
                'zw'   => __( 'Exempt (zw)', 'nestero-integration-for-fakturownia' ),
                'np'   => __( 'Not subject to VAT (np)', 'nestero-integration-for-fakturownia' ),
            ) as $value => $label
        ) {
            echo '<option value="' . esc_attr( $value ) . '"' . selected( $untaxed, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>';
        echo '<p class="description" id="nestero-fakt-untaxed-desc">' . esc_html__( 'Shipping, fees and products WooCommerce charged no VAT on. Automatically they get the rate of the products when all products share one zero rate (0, zw or np) — shipping follows the goods. Otherwise the invoice waits until you choose here or set a tax in WooCommerce.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        $np_tax_kind = (string) ( $settings['vat']['np_tax_kind'] ?? '' );

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_np_tax_kind">' . esc_html__( 'Basis for "not subject to VAT"', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<select id="nestero_fakt_np_tax_kind" name="nestero_fakt_np_tax_kind" aria-describedby="nestero-fakt-np-desc">';
        foreach (
            array(
                ''                  => __( '— none —', 'nestero-integration-for-fakturownia' ),
                'export_service'    => __( 'Supply of goods or services outside Poland', 'nestero-integration-for-fakturownia' ),
                'export_service_eu' => __( 'Services under art. 100(1)(4) of the VAT Act (EU)', 'nestero-integration-for-fakturownia' ),
            ) as $value => $label
        ) {
            echo '<option value="' . esc_attr( $value ) . '"' . selected( $np_tax_kind, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>';
        echo '<p class="description" id="nestero-fakt-np-desc">' . esc_html__( 'Sent with invoices that have "np" items. KSeF rejects such invoices without it.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        $this->renderSellerDetails( $settings );
    }

    /**
     * Tax settings that will make invoices differ from orders.
     *
     * Każdą z tych sytuacji audyt odtworzył na fakturach: rozbieżność trybu cen,
     * zaokrąglanie VAT na sumie i klasa 0% bez przypisanego kodu. Ostrzeżenie
     * stoi tam, gdzie da się je naprawić — przy ustawieniach podatków.
     *
     * @param array<string, mixed> $settings
     * @return array<int, string>
     */
    public static function taxSetupWarnings( array $settings ): array
    {
        $warnings   = array();
        $price_kind = ( $settings['vat']['price_kind'] ?? 'gross' ) === 'net' ? 'net' : 'gross';
        $wc_gross   = get_option( 'woocommerce_prices_include_tax', 'no' ) === 'yes';

        if ( get_option( 'woocommerce_calc_taxes', 'no' ) === 'yes' && ( $price_kind === 'gross' ) !== $wc_gross ) {
            $warnings[] = $wc_gross
                ? __( 'WooCommerce prices include VAT, but the plugin sends net prices. Choose "Include VAT (gross)" — otherwise invoices differ from orders by a few grosze.', 'nestero-integration-for-fakturownia' )
                : __( 'WooCommerce prices exclude VAT, but the plugin sends gross prices. Choose "Exclude VAT (net)" — otherwise invoices differ from orders by a few grosze.', 'nestero-integration-for-fakturownia' );
        }

        if ( get_option( 'woocommerce_tax_round_at_subtotal', 'no' ) === 'yes' ) {
            $warnings[] = __( 'WooCommerce rounds tax at subtotal level, while Fakturownia rounds VAT on each line. On orders with many cheap items the VAT on the invoice then differs from the order. Turn off "Round tax at subtotal level" in WooCommerce → Settings → Tax.', 'nestero-integration-for-fakturownia' );
        }

        $mapping = isset( $settings['vat']['rate_mapping'] ) && is_array( $settings['vat']['rate_mapping'] ) ? $settings['vat']['rate_mapping'] : array();
        $codes   = array_map( 'strval', array_values( $mapping ) );
        $codes[] = (string) ( $settings['vat']['untaxed_code'] ?? 'auto' );
        $basis   = trim( (string) ( $settings['vat']['exempt_tax_kind'] ?? '' ) );

        // Faktura z pozycją „zw" musi podawać podstawę zwolnienia (art. 106e
        // ust. 1 pkt 19), a KSeF bez niej odrzuca dokument; to samo „np".
        if ( in_array( 'zw', $codes, true ) && ( $basis === '' || in_array( strtolower( $basis ), array( 'goods', 'services' ), true ) ) ) {
            $warnings[] = __( 'A tax class is mapped to "zw", but the legal basis for the exemption is empty. Invoices with exempt items must state it, and KSeF rejects them without it.', 'nestero-integration-for-fakturownia' );
        }

        if ( in_array( 'np', $codes, true ) && ! in_array( (string) ( $settings['vat']['np_tax_kind'] ?? '' ), InvoicePayloadMapper::NP_TAX_KINDS, true ) ) {
            $warnings[] = __( 'A tax class is mapped to "np", but the basis for "not subject to VAT" is not chosen. KSeF rejects such invoices without it.', 'nestero-integration-for-fakturownia' );
        }

        // Podatki wyłączone w WooCommerce: żadna pozycja nie ma VAT, a automat
        // nie ma od czego wziąć kodu — każda faktura czekałaby na decyzję.
        if ( get_option( 'woocommerce_calc_taxes', 'no' ) !== 'yes' && ( $settings['vat']['untaxed_code'] ?? 'auto' ) === 'auto' ) {
            $warnings[] = __( 'Taxes are switched off in WooCommerce, so no invoice line has VAT. Choose under "Items without VAT" what goes on invoices — usually "zw" for sellers exempt under art. 113 — otherwise invoices wait for this choice.', 'nestero-integration-for-fakturownia' );
        }

        if ( class_exists( '\WC_Tax' ) ) {
            foreach ( (array) \WC_Tax::get_tax_rate_classes() as $tax_class ) {
                $slug = is_object( $tax_class ) && isset( $tax_class->slug ) ? (string) $tax_class->slug : '';

                if ( $slug === '' || ! empty( $mapping[ InvoicePayloadMapper::classKey( $slug ) ] ) ) {
                    continue;
                }

                $zero = false;

                foreach ( (array) \WC_Tax::get_rates_for_tax_class( $slug ) as $rate ) {
                    if ( is_object( $rate ) && isset( $rate->tax_rate ) && (float) $rate->tax_rate === 0.0 ) {
                        $zero = true;
                    }
                }

                if ( $zero && ( $mapping['0'] ?? '0' ) === '0' ) {
                    $warnings[] = sprintf(
                        /* translators: %s = tax class name */
                        __( 'The tax class "%s" has a 0%% rate but no VAT code below. Pick 0, zw or np for it — until then orders with these products are not invoiced.', 'nestero-integration-for-fakturownia' ),
                        is_object( $tax_class ) && isset( $tax_class->name ) ? (string) $tax_class->name : $slug
                    );
                }
            }
        }

        return $warnings;
    }

    /**
     * Seller details, collapsed: most accounts never need them.
     *
     * @param array<string, mixed> $settings
     */
    private function renderSellerDetails( array $settings ): void
    {
        $fields = array(
            'seller_name'      => array( __( 'Seller name', 'nestero-integration-for-fakturownia' ), 'regular-text', '' ),
            'seller_tax_no'    => array( __( 'Seller tax number', 'nestero-integration-for-fakturownia' ), 'regular-text', __( 'WooCommerce does not store it — type it in.', 'nestero-integration-for-fakturownia' ) ),
            'seller_street'    => array( __( 'Street and number', 'nestero-integration-for-fakturownia' ), 'regular-text', '' ),
            'seller_post_code' => array( __( 'Postcode', 'nestero-integration-for-fakturownia' ), 'small-text', '' ),
            'seller_city'      => array( __( 'City', 'nestero-integration-for-fakturownia' ), 'regular-text', '' ),
        );

        $filled = false;

        foreach ( array_keys( $fields ) as $key ) {
            $filled = $filled || trim( (string) ( $settings['invoices'][ $key ] ?? '' ) ) !== '';
        }

        echo '<details class="nestero-fakt-disclosure"' . ( $filled ? ' open' : '' ) . '>';
        echo '<summary>' . esc_html__( 'Seller details on the invoice', 'nestero-integration-for-fakturownia' ) . '</summary>';
        echo '<p>' . esc_html__( 'Fill these in only if Fakturownia rejects documents with "seller_name: cannot be blank". Left empty, the seller comes from your Fakturownia account or department.', 'nestero-integration-for-fakturownia' ) . '</p>';

        $store = SettingsForm::sellerFromStore( $this->storeAddress() );

        echo '<p>';
        echo '<button type="submit" class="button" name="nestero_fakt_fill_seller_from_wc" value="1" data-nf-fill-seller="' . esc_attr( (string) wp_json_encode( $store ) ) . '">' . esc_html__( 'Fill in from the WooCommerce store address', 'nestero-integration-for-fakturownia' ) . '</button> ';
        echo '<span id="nestero-fakt-fill-status" class="nestero-fakt-muted" role="status" aria-live="polite" hidden></span>';
        echo '</p>';

        echo '<table class="form-table" role="presentation">';

        foreach ( $fields as $key => $field ) {
            $value = sanitize_text_field( (string) ( $settings['invoices'][ $key ] ?? '' ) );

            echo '<tr>';
            echo '<th scope="row"><label for="nestero_fakt_' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th>';
            echo '<td><input type="text" id="nestero_fakt_' . esc_attr( $key ) . '" name="nestero_fakt_' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="' . esc_attr( $field[1] ) . '" />';

            if ( $field[2] !== '' ) {
                echo '<p class="description">' . esc_html( $field[2] ) . '</p>';
            }

            echo '</td>';
            echo '</tr>';
        }

        echo '</table>';
        echo '</details>';
    }

    /**
     * Render the WC-rate → Fakturownia-code mapping table (FR-V-01).
     *
     * Wiersze: klasy podatkowe WooCommerce (auto-detect) + stawki już zapisane
     * w mapowaniu. Auto-propozycja 1:1 po wartości procentowej.
     *
     * @param array<string, mixed> $settings
     */
    private function renderRateMappingTable( array $settings ): void
    {
        $mapping = isset( $settings['vat']['rate_mapping'] ) && is_array( $settings['vat']['rate_mapping'] )
            ? $settings['vat']['rate_mapping']
            : array();

        // Auto-detect KLAS podatkowych, nie samych procentów.
        //
        // Sam procent nie odróżnia stawki 0% od zwolnienia, a w Polsce to dwa
        // różne tytuły: 0% (WDT, eksport) zachowuje prawo do odliczenia, „zw"
        // (art. 43 / art. 113) nie — i inaczej trafiają do JPK_V7. Klasa
        // podatkowa WooCommerce jest jedyną informacją, która je rozdziela.
        //
        // WC_Tax::get_tax_rate_classes() zwraca OBIEKTY (tax_rate_class_id, name,
        // slug), a get_rates_for_tax_class() oczekuje sluga — przekazanie obiektu
        // kończyło się fatalem w sanitize_title(). Klasa standardowa ma pusty slug.
        $classes = array();

        if ( class_exists( '\WC_Tax' ) ) {
            $known = array( '' => __( 'Standard', 'nestero-integration-for-fakturownia' ) );

            foreach ( (array) \WC_Tax::get_tax_rate_classes() as $tax_class ) {
                if ( is_object( $tax_class ) && isset( $tax_class->slug ) ) {
                    $known[ (string) $tax_class->slug ] = (string) ( $tax_class->name ?? $tax_class->slug );
                } elseif ( is_string( $tax_class ) ) {
                    $known[ $tax_class ] = $tax_class;
                }
            }

            foreach ( $known as $slug => $name ) {
                $percents = array();

                foreach ( (array) \WC_Tax::get_rates_for_tax_class( (string) $slug ) as $rate ) {
                    if ( is_object( $rate ) && isset( $rate->tax_rate ) ) {
                        // Bez zaokrąglania do całości: 5,5% to nie 6%.
                        $percents[] = InvoicePayloadMapper::formatRate( (float) $rate->tax_rate );
                    }
                }

                $classes[ (string) $slug ] = array(
                    'name'     => $name,
                    'percents' => array_values( array_unique( $percents ) ),
                );
            }
        }

        if ( count( $classes ) === 0 ) {
            $classes = array(
                '' => array(
                    'name'     => __( 'Standard', 'nestero-integration-for-fakturownia' ),
                    'percents' => array( '23' ),
                ),
            );
        }

        echo '<table class="widefat striped nestero-fakt-rate-table">';
        echo '<thead><tr><th scope="col">' . esc_html__( 'WooCommerce tax class', 'nestero-integration-for-fakturownia' ) . '</th><th scope="col">' . esc_html__( 'Rate on the invoice', 'nestero-integration-for-fakturownia' ) . '</th></tr></thead><tbody>';

        foreach ( $classes as $slug => $data ) {
            $key     = InvoicePayloadMapper::classKey( (string) $slug );
            $percent = $data['percents'][0] ?? '';

            // Migracja bez cichej zmiany opodatkowania: dopóki klasa nie ma
            // własnego wpisu, pokazujemy wartość ze starego mapowania po
            // procencie. Zapis pierwszej edycji utrwala ją już per klasa.
            $placeholder = '';

            if ( isset( $mapping[ $key ] ) && $mapping[ $key ] !== '' ) {
                $value = sanitize_text_field( (string) $mapping[ $key ] );
            } elseif ( (string) $slug !== '' && in_array( '0', $data['percents'], true ) ) {
                // Klasa 0% bez wpisu: 0%, „zw" czy „np" — to wybór, którego za
                // właściciela sklepu nie robimy. Pole zostaje puste do decyzji.
                $value       = '';
                $placeholder = '0 / zw / np';
            } elseif ( $percent !== '' && isset( $mapping[ $percent ] ) ) {
                $value = sanitize_text_field( (string) $mapping[ $percent ] );
            } else {
                $value = $percent;
            }

            $label = $data['name'];

            if ( count( $data['percents'] ) > 0 ) {
                $label .= ' (' . implode( '%, ', $data['percents'] ) . '%)';
            }

            echo '<tr>';
            echo '<td>' . esc_html( $label ) . '</td>';
            echo '<td><input type="text" name="nestero_fakt_rate_mapping[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" class="small-text" aria-label="' . esc_attr(
                sprintf(
                    /* translators: %s = WooCommerce tax class name */
                    __( 'Rate on the invoice for: %s', 'nestero-integration-for-fakturownia' ),
                    $label
                )
            ) . '" aria-describedby="nestero-fakt-rates-desc" /></td>';
            echo '</tr>';
        }

        // Stare wpisy po procencie zostają jako awaryjne dopasowanie dla pozycji
        // bez rozpoznanej klasy (np. archiwalne zamówienia po zmianach w WC).
        $legacy = array_filter(
            array_keys( $mapping ),
            static function ( $key ): bool {
                return is_numeric( (string) $key );
            }
        );

        // Stawki skonfigurowane w WooCommerce, których nie ma ani w klasach, ani
        // po procencie (np. niemieckie 19% w klasie standardowej): bez wiersza nie
        // dało się ich zmapować, a zamówienie z taką stawką nie dostawało faktury.
        // Proponujemy ten sam procent — zapis zakładki go potwierdza.
        foreach ( $classes as $data ) {
            foreach ( $data['percents'] as $known_percent ) {
                if ( ! in_array( $known_percent, array( '23', '8', '5', '0' ), true ) && ! isset( $mapping[ $known_percent ] ) ) {
                    $mapping[ $known_percent ] = $known_percent;
                    $legacy[]                  = $known_percent;
                }
            }
        }

        $legacy = array_values( array_unique( array_map( 'strval', $legacy ) ) );

        if ( count( $legacy ) > 0 ) {
            sort( $legacy, SORT_NUMERIC );

            foreach ( array_reverse( $legacy ) as $percent ) {
                $label = sprintf(
                    /* translators: %s = VAT rate percentage */
                    __( 'Any other class at %s%%', 'nestero-integration-for-fakturownia' ),
                    (string) $percent
                );

                echo '<tr class="nestero-fakt-rate-table__fallback">';
                echo '<td>' . esc_html( $label ) . '</td>';
                echo '<td><input type="text" name="nestero_fakt_rate_mapping[' . esc_attr( (string) $percent ) . ']" value="' . esc_attr( sanitize_text_field( (string) $mapping[ $percent ] ) ) . '" class="small-text" aria-label="' . esc_attr( $label ) . '" aria-describedby="nestero-fakt-rates-desc" /></td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '<p class="description" id="nestero-fakt-rates-desc">' . esc_html__( 'Enter 23, 8, 5 or 0 for a rate, "zw" for exempt, "np" for not subject to VAT, "oo" for reverse charge. An order with a rate missing here gets no invoice — the plugin never guesses.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<details class="nestero-fakt-disclosure nestero-fakt-disclosure--inline">';
        echo '<summary>' . esc_html__( '0% or "zw"?', 'nestero-integration-for-fakturownia' ) . '</summary>';
        echo '<p>' . esc_html__( 'Both give zero tax, but they are not the same: 0% (intra-EU supply, export) keeps the right to deduct input VAT, while an exemption under art. 43 or art. 113 does not. Put them in separate WooCommerce tax classes so each gets the right code.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</details>';
    }

    /**
     * Store address as WooCommerce keeps it.
     *
     * @return array<string, string>
     */
    private function storeAddress(): array
    {
        return array(
            'name'      => (string) get_bloginfo( 'name' ),
            'address'   => trim( (string) get_option( 'woocommerce_store_address', '' ) ),
            'address_2' => trim( (string) get_option( 'woocommerce_store_address_2', '' ) ),
            'postcode'  => (string) get_option( 'woocommerce_store_postcode', '' ),
            'city'      => (string) get_option( 'woocommerce_store_city', '' ),
        );
    }

    /* ---------------------------------------------------------------------
     * Klienci i NIP
     * ------------------------------------------------------------------ */

    /**
     * Render the customers tab.
     */
    private function renderCustomersTab(): void
    {
        $settings         = Container::getInstance()->settings()->all();
        $add_nip_field    = (bool) ( $settings['customers']['add_nip_field'] ?? true );
        $validate_nip     = (bool) ( $settings['customers']['validate_nip'] ?? true );
        $nip_hard_block   = (bool) ( $settings['customers']['nip_hard_block'] ?? false );
        $nip_required_b2b = (bool) ( $settings['customers']['nip_required_b2b'] ?? false );

        echo '<p class="nestero-fakt-lede">' . esc_html__( 'What the customer sees at checkout. Company invoices need a correct tax number.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Tax number field', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" id="nestero_fakt_add_nip_field" name="nestero_fakt_add_nip_field" value="1" ' . checked( $add_nip_field, true, false ) . ' /> ' . esc_html__( 'Show a tax number (NIP) field at checkout', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description">' . esc_html__( 'It appears below the billing details, in the classic and the block checkout.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        // NIP z pola innej wtyczki (Flexible Checkout Fields, Checkout Field
        // Editor) — bez tego firma dostawała fakturę jak konsument.
        $nip_meta_key = (string) ( $settings['customers']['nip_meta_key'] ?? '' );

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_nip_meta_key">' . esc_html__( 'Tax number from another plugin', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" class="regular-text code" id="nestero_fakt_nip_meta_key" name="nestero_fakt_nip_meta_key" value="' . esc_attr( $nip_meta_key ) . '" placeholder="_billing_tax_no" />';
        echo '<p class="description">' . esc_html(
            sprintf(
                /* translators: %s = list of order meta keys */
                __( 'The order field (meta key) where another plugin, e.g. Flexible Checkout Fields, saves the tax number. These keys are read without setting anything: %s. Your own field above always comes first — if customers fill in another plugin\'s field, switch the one above off, or they see two tax number fields.', 'nestero-integration-for-fakturownia' ),
                implode( ', ', OrderFields::EXTERNAL_NIP_KEYS )
            )
        ) . '</p>';
        echo '</td>';
        echo '</tr>';

        $company_meta_key = (string) ( $settings['customers']['company_meta_key'] ?? '' );

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_company_meta_key">' . esc_html__( 'Company name from another plugin', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" class="regular-text code" id="nestero_fakt_company_meta_key" name="nestero_fakt_company_meta_key" value="' . esc_attr( $company_meta_key ) . '" placeholder="_billing_company_name" />';
        echo '<p class="description">' . esc_html(
            sprintf(
                /* translators: %s = list of order meta keys */
                __( 'The order field (meta key) where another plugin saves the company name, if it is not the WooCommerce "Company name" field. Read without setting anything: %s. A company name the customer enters is printed on the invoice instead of their first and last name; whether the invoice is a company invoice still depends on the tax number.', 'nestero-integration-for-fakturownia' ),
                implode( ', ', OrderFields::EXTERNAL_COMPANY_KEYS )
            )
        ) . '</p>';
        echo '</td>';
        echo '</tr>';

        // Walidacja i wymaganie NIP-u nie mają czego sprawdzać bez pola —
        // wcześniej stały widoczne i zaznaczone przy wyłączonym polu.
        echo '<tr data-nf-show-when="nestero_fakt_add_nip_field">';
        echo '<th scope="row">' . esc_html__( 'Tax number check', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Tax number check', 'nestero-integration-for-fakturownia' ) . '</legend>';
        echo '<label><input type="checkbox" name="nestero_fakt_validate_nip" value="1" ' . checked( $validate_nip, true, false ) . ' /> ' . esc_html__( 'Check that the tax number is valid', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description">' . esc_html__( 'A wrong number shows the customer a warning, but the order still goes through — you see the problem on the order screen.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<div class="nestero-fakt-nested" data-nf-show-when="nestero_fakt_validate_nip">';
        echo '<label><input type="checkbox" name="nestero_fakt_nip_hard_block" value="1" ' . checked( $nip_hard_block, true, false ) . ' /> ' . esc_html__( 'Stop the order when the tax number is invalid', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description nestero-fakt-description--warning">' . esc_html__( 'A single typo then blocks the sale. Use it only if every order must carry a correct tax number.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</div>';
        echo '</fieldset>';
        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="nestero_fakt_add_nip_field">';
        echo '<th scope="row">' . esc_html__( 'Company orders', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_nip_required_b2b" value="1" ' . checked( $nip_required_b2b, true, false ) . ' /> ' . esc_html__( 'Require a tax number when the customer enters a company name', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '</td>';
        echo '</tr>';

        $company_counts = (bool) ( $settings['customers']['company_name_means_b2b'] ?? false );

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Who is a company', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_company_name_means_b2b" value="1" ' . checked( $company_counts, true, false ) . ' /> ' . esc_html__( 'Also treat orders with only a company name (no tax number) as company orders', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description">' . esc_html__( 'Off by default: a tax number decides. Shoppers often type their own name or "-" into the company field, and the invoice then became a company invoice without a tax number — which Fakturownia may send to KSeF.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
    }

    /* ---------------------------------------------------------------------
     * E-maile
     * ------------------------------------------------------------------ */

    /**
     * Render the emails tab.
     */
    private function renderEmailsTab(): void
    {
        $settings      = Container::getInstance()->settings()->all();
        $channel       = Container::getInstance()->settings()->emailChannel();
        $when          = EmailDelivery::when( (bool) ( $settings['emails']['auto_send'] ?? true ), $channel );
        $attach_pdf    = (bool) ( $settings['emails']['attach_pdf'] ?? true );
        $wc_emails     = isset( $settings['emails']['attach_to_wc_emails'] ) && is_array( $settings['emails']['attach_to_wc_emails'] ) ? $settings['emails']['attach_to_wc_emails'] : array();
        $additional_to = isset( $settings['emails']['additional_to'] ) && is_array( $settings['emails']['additional_to'] ) ? $settings['emails']['additional_to'] : array();
        $sending       = 'nestero_fakt_email_when!=never';

        echo '<h2>' . esc_html__( 'Invoice e-mail to the customer', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Send the invoice', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';

        $this->renderRadioCards(
            'nestero_fakt_email_when',
            __( 'Send the invoice', 'nestero-integration-for-fakturownia' ),
            $when,
            array(
                EmailDelivery::WHEN_AUTO   => array( __( 'Automatically, once it is issued', 'nestero-integration-for-fakturownia' ), '' ),
                EmailDelivery::WHEN_MANUAL => array( __( 'Only when I send it from the order', 'nestero-integration-for-fakturownia' ), __( 'Use "Send e-mail" in the Fakturownia box on the order screen.', 'nestero-integration-for-fakturownia' ) ),
                EmailDelivery::WHEN_NEVER  => array( __( 'Never', 'nestero-integration-for-fakturownia' ), __( 'The plugin sends no invoice e-mails. The PDF can still go with WooCommerce e-mails below.', 'nestero-integration-for-fakturownia' ) ),
            )
        );

        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="' . esc_attr( $sending ) . '">';
        echo '<th scope="row">' . esc_html__( 'Send through', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';

        $this->renderRadioCards(
            'nestero_fakt_email_channel',
            __( 'Send through', 'nestero-integration-for-fakturownia' ),
            EmailDelivery::channelChoice( $channel ),
            array(
                EmailDelivery::CHANNEL_WOOCOMMERCE => array( __( 'WooCommerce (recommended)', 'nestero-integration-for-fakturownia' ), __( 'The store sends it in the WooCommerce e-mail template. You set the sender and the wording below.', 'nestero-integration-for-fakturownia' ) ),
                EmailDelivery::CHANNEL_FAKTUROWNIA => array( __( 'Fakturownia', 'nestero-integration-for-fakturownia' ), __( 'Fakturownia sends it. The wording and the sender are set in the Fakturownia panel.', 'nestero-integration-for-fakturownia' ) ),
            )
        );

        echo '</td>';
        echo '</tr>';

        echo '<tr data-nf-show-when="' . esc_attr( $sending ) . '">';
        echo '<th scope="row">' . esc_html__( 'PDF', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_attach_pdf" value="1" ' . checked( $attach_pdf, true, false ) . ' /> ' . esc_html__( 'Attach the invoice PDF', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description">' . esc_html__( 'Without it the customer gets a preview link, and anyone with that link can open the invoice.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        echo '<div data-nf-show-when="' . esc_attr( $sending . ';nestero_fakt_email_channel=woocommerce' ) . '">';
        echo '<h2>' . esc_html__( 'Message sent through WooCommerce', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Empty fields use the WooCommerce e-mail settings and the default wording.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '<table class="form-table" role="presentation">';

        $this->renderTextRow( 'nestero_fakt_from_name', __( 'Sender name', 'nestero-integration-for-fakturownia' ), (string) ( $settings['emails']['from_name'] ?? '' ), 'text', '' );
        $this->renderTextRow( 'nestero_fakt_from_email', __( 'Sender e-mail', 'nestero-integration-for-fakturownia' ), (string) ( $settings['emails']['from_email'] ?? '' ), 'email', __( 'Change it only if this domain is set up to send mail (SPF/DKIM) — otherwise invoices land in spam.', 'nestero-integration-for-fakturownia' ) );
        $this->renderTextRow( 'nestero_fakt_reply_to', __( 'Reply-to address', 'nestero-integration-for-fakturownia' ), (string) ( $settings['emails']['reply_to'] ?? '' ), 'email', '' );

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_email_subject">' . esc_html__( 'Subject', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" id="nestero_fakt_email_subject" name="nestero_fakt_email_subject" value="' . esc_attr( (string) ( $settings['emails']['subject'] ?? '' ) ) . '" class="large-text" placeholder="' . esc_attr( SendInvoiceEmail::defaultSubject() ) . '" aria-describedby="nestero-fakt-placeholders" />';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_email_message">' . esc_html__( 'Message', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<textarea id="nestero_fakt_email_message" name="nestero_fakt_email_message" class="large-text" rows="5" placeholder="' . esc_attr( SendInvoiceEmail::defaultMessage() ) . '" aria-describedby="nestero-fakt-placeholders">' . esc_textarea( (string) ( $settings['emails']['message'] ?? '' ) ) . '</textarea>';
        echo '<p class="description" id="nestero-fakt-placeholders">' . esc_html__( 'You can use {invoice_number}, {order_number} and {shop_name} in the subject and the message.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
        echo '</div>';

        echo '<div data-nf-show-when="' . esc_attr( $sending . ';nestero_fakt_email_channel=fakturownia' ) . '">';
        echo '<h2>' . esc_html__( 'Sent through Fakturownia', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_additional_to">' . esc_html__( 'Copy to', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<textarea id="nestero_fakt_additional_to" name="nestero_fakt_additional_to" class="large-text" rows="3" placeholder="ksiegowosc@firma.pl" aria-describedby="nestero-fakt-additional-desc">' . esc_textarea( implode( "\n", array_map( 'sanitize_email', $additional_to ) ) ) . '</textarea>';
        echo '<p class="description" id="nestero-fakt-additional-desc">' . esc_html__( 'Who else receives each invoice, one address per line (for example your accountant). Fakturownia allows five recipients including the customer.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
        echo '</div>';

        echo '<h2>' . esc_html__( 'WooCommerce e-mails', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Attach the invoice PDF to', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<fieldset aria-describedby="nestero-fakt-wc-emails-desc"><legend class="screen-reader-text">' . esc_html__( 'Attach the invoice PDF to', 'nestero-integration-for-fakturownia' ) . '</legend>';

        $wc_email_options = array(
            'customer_processing_order' => __( 'Order processing', 'nestero-integration-for-fakturownia' ),
            'customer_completed_order'  => __( 'Order completed', 'nestero-integration-for-fakturownia' ),
            'customer_invoice'          => __( 'Order details sent by hand', 'nestero-integration-for-fakturownia' ),
        );

        foreach ( $wc_email_options as $key => $label ) {
            echo '<p class="nestero-fakt-checkbox-row"><label><input type="checkbox" name="nestero_fakt_attach_to_wc_emails[]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $wc_emails, true ), true, false ) . ' /> ' . esc_html( $label ) . '</label></p>';
        }

        echo '</fieldset>';
        echo '<p class="description" id="nestero-fakt-wc-emails-desc">' . esc_html__( 'The PDF is attached only when the invoice already exists at the moment WooCommerce sends the e-mail.', 'nestero-integration-for-fakturownia' ) . '</p>';

        // Oba kanały naraz to ta sama faktura w dwóch mailach.
        if ( count( $wc_emails ) > 0 && $when === EmailDelivery::WHEN_AUTO ) {
            echo '<p class="description nestero-fakt-description--warning">' . esc_html__( 'The invoice e-mail is also sent automatically, so customers may get the same PDF twice. Keep one of the two.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        echo '</td>';
        echo '</tr>';
        echo '</table>';
    }

    /**
     * A labelled text-like input row.
     */
    private function renderTextRow( string $name, string $label, string $value, string $type, string $description ): void
    {
        echo '<tr>';
        echo '<th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th>';
        echo '<td>';
        echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text"';

        if ( $description !== '' ) {
            echo ' aria-describedby="' . esc_attr( $name . '-desc' ) . '"';
        }

        echo ' />';

        if ( $description !== '' ) {
            echo '<p class="description" id="' . esc_attr( $name . '-desc' ) . '">' . esc_html( $description ) . '</p>';
        }

        echo '</td>';
        echo '</tr>';
    }

    /* ---------------------------------------------------------------------
     * Zaawansowane
     * ------------------------------------------------------------------ */

    /**
     * Render the advanced tab.
     */
    private function renderAdvancedTab(): void
    {
        $settings    = Container::getInstance()->settings()->all();
        $retention   = (int) ( $settings['logs']['retention_days'] ?? Logger::DEFAULT_RETENTION_DAYS );
        $timeout     = (int) ( $settings['advanced']['timeout'] ?? 15 );
        $debug       = (bool) ( $settings['advanced']['debug'] ?? false );
        $delete_data = (bool) ( $settings['advanced']['delete_data_on_uninstall'] ?? false );

        echo '<p class="nestero-fakt-lede">' . esc_html__( 'The defaults suit most stores. Change these while diagnosing a problem.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<table class="form-table" role="presentation">';
        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_log_retention">' . esc_html__( 'Keep logs for', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="number" id="nestero_fakt_log_retention" name="nestero_fakt_log_retention" value="' . esc_attr( (string) $retention ) . '" class="small-text" min="1" aria-describedby="nestero-fakt-retention-desc" /> ' . esc_html__( 'days', 'nestero-integration-for-fakturownia' );
        echo '<p class="description" id="nestero-fakt-retention-desc">' . esc_html__( 'Older entries are removed automatically.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="nestero_fakt_timeout">' . esc_html__( 'Wait for Fakturownia', 'nestero-integration-for-fakturownia' ) . '</label></th>';
        echo '<td>';
        echo '<input type="number" id="nestero_fakt_timeout" name="nestero_fakt_timeout" value="' . esc_attr( (string) $timeout ) . '" class="small-text" min="1" max="120" aria-describedby="nestero-fakt-timeout-desc" /> ' . esc_html__( 'seconds', 'nestero-integration-for-fakturownia' );
        echo '<p class="description" id="nestero-fakt-timeout-desc">' . esc_html__( 'How long to wait for an answer before retrying later. Raise it if invoices with many items fail with a timeout.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Detailed logs', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_debug" value="1" ' . checked( $debug, true, false ) . ' /> ' . esc_html__( 'Record the full requests to Fakturownia and its answers', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description nestero-fakt-description--warning">' . esc_html__( 'Turn it on only while diagnosing a problem: the requests contain customers\' billing details, and they stay in the database for the log retention period. It switches itself off after three days.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';

        $allow_non_prod = (bool) ( $settings['advanced']['allow_non_production'] ?? false );
        $digest         = (bool) ( $settings['notifications']['daily_digest'] ?? false );
        $digest_email   = sanitize_email( (string) ( $settings['notifications']['digest_email'] ?? '' ) );

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Test and staging sites', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="nestero_fakt_allow_non_production" value="1" ' . checked( $allow_non_prod, true, false ) . ' /> ' . esc_html__( 'Send documents to Fakturownia even though WordPress reports a non-production environment', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p class="description">' . esc_html(
            sprintf(
                /* translators: %s = environment type reported by WordPress */
                __( 'This site reports the environment "%s". A copy of the store must not issue real invoices on the production account — tick this only on a site connected to a test Fakturownia account.', 'nestero-integration-for-fakturownia' ),
                function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production'
            )
        ) . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__( 'Daily summary', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" id="nestero_fakt_daily_digest" name="nestero_fakt_daily_digest" value="1" ' . checked( $digest, true, false ) . ' /> ' . esc_html__( 'E-mail me once a day when documents fail or wait for a decision', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<p data-nf-show-when="nestero_fakt_daily_digest"><label for="nestero_fakt_digest_email">' . esc_html__( 'Send to', 'nestero-integration-for-fakturownia' ) . '</label> <input type="email" id="nestero_fakt_digest_email" name="nestero_fakt_digest_email" value="' . esc_attr( $digest_email ) . '" class="regular-text" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '" /></p>';
        echo '<p class="description">' . esc_html__( 'Nothing is sent on days without problems.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</td>';
        echo '</tr>';
        echo '</table>';

        echo '<section class="nestero-fakt-danger-zone" aria-labelledby="nestero-fakt-uninstall-title">';
        echo '<h2 id="nestero-fakt-uninstall-title">' . esc_html__( 'When the plugin is deleted', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p><label><input type="checkbox" name="nestero_fakt_delete_data" value="1" ' . checked( $delete_data, true, false ) . ' /> ' . esc_html__( 'Also delete invoice links, logs, Fakturownia customer IDs and the product PKWiU/GTU fields', 'nestero-integration-for-fakturownia' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'Off by default, and it cannot be undone. The link between an order and its invoice number is often the only record of what a document was issued for. Tax numbers on orders and customer profiles are always kept.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '</section>';
    }

    /* ---------------------------------------------------------------------
     * Wspólne
     * ------------------------------------------------------------------ */

    /**
     * Radio group as selectable cards, with a proper fieldset and legend.
     *
     * @param array<string, array{0: string, 1: string}> $options Wartość => [etykieta, opis].
     */
    private function renderRadioCards( string $name, string $legend, string $current, array $options ): void
    {
        echo '<fieldset class="nestero-fakt-radio-list"><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';

        foreach ( $options as $value => $option ) {
            echo '<label>';
            echo '<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" ' . checked( $current, (string) $value, false ) . ' />';
            echo '<span class="nestero-fakt-radio-label">' . esc_html( $option[0] ) . '</span>';

            if ( $option[1] !== '' ) {
                echo '<span class="nestero-fakt-radio-desc">' . esc_html( $option[1] ) . '</span>';
            }

            echo '</label>';
        }

        echo '</fieldset>';
    }
}
