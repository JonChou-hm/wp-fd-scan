<?php
/**
 * The Cryptoway payment gateway for WooCommerce.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Gateway extends \WC_Payment_Gateway {

    private const DEFAULT_INVOICE_LIFETIME_MINUTES = 60;

    public function __construct() {

        $this->id                 = 'cryptoway';
        // The payment methods screen needs an image URL (an inline image shows as a grey
        // box) and a square slot, so the mark file rather than the wordmark.
        $this->icon               = CRYPTOWAY_PLUGIN_URL . 'assets/mark.png';
        $this->has_fields         = false;
        $this->method_title       = 'Cryptoway';
        $this->method_description = __( 'Accept cryptocurrency payments via Cryptoway.', 'cryptoway-payments' );
        $this->supports           = [ 'products' ];

        $this->init_form_fields();
        $this->init_settings();

        $strings = self::resolved_strings( $this->settings );

        $this->title       = $strings['title'];
        $this->description = $strings['description'];
        $this->enabled     = $this->get_option( 'enabled' );

        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            [ $this, 'process_admin_options' ]
        );

        // Retired settings are not written back on save.
        add_filter(
            'woocommerce_settings_api_sanitized_fields_' . $this->id,
            [ self::class, 'drop_retired_settings' ]
        );

        // After every save the callback key is fetched from Cryptoway anew.
        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            [ $this, 'refresh_callback_key_after_save' ],
            20
        );
    }

    /** Reasons the gateway cannot work yet, keyed by setting. */
    public function get_configuration_problems(): array {
        $problems = [];

        if ( '' === trim( (string) $this->get_option( 'api_key_id' ) ) ) {
            $problems['api_key_id'] = __( 'The Project ID is not filled in.', 'cryptoway-payments' );
        }
        if ( '' === trim( (string) $this->get_option( 'api_key_secret' ) ) ) {
            $problems['api_key_secret'] = __( 'The secret key is not filled in.', 'cryptoway-payments' );
        }
        return $problems;
    }

    /** Saved translations: [ locale => [ 'title' => ..., 'description' => ... ] ]. */
    public static function get_translations( array $settings ): array {
        $raw = $settings['translations'] ?? '';

        if ( is_array( $raw ) ) {
            return $raw;
        }
        if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
            return [];
        }

        $decoded = json_decode( $raw, true );

        return is_array( $decoded ) ? $decoded : [];
    }

    /**
     * Title and description for the current language: exact locale, then the same
     * language, then the base fields.
     */
    public static function resolved_strings( array $settings ): array {

        $fallback = [
            'title'       => (string) ( $settings['title'] ?? __( 'Cryptocurrency', 'cryptoway-payments' ) ),
            'description' => (string) ( $settings['description'] ?? '' ),
        ];

        $translations = self::get_translations( $settings );

        if ( ! $translations ) {
            return $fallback;
        }

        $locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

        $candidates = [ $locale ];

        $language = strtok( $locale, '_' );
        foreach ( array_keys( $translations ) as $known ) {
            if ( strtok( (string) $known, '_' ) === $language ) {
                $candidates[] = $known;
            }
        }

        foreach ( $candidates as $candidate ) {
            $entry = $translations[ $candidate ] ?? null;
            if ( ! is_array( $entry ) ) {
                continue;
            }

            $title       = trim( (string) ( $entry['title'] ?? '' ) );
            $description = trim( (string) ( $entry['description'] ?? '' ) );

            // An empty translation field must not wipe out the base value.
            return [
                'title'       => '' !== $title ? $title : $fallback['title'],
                'description' => '' !== $description ? $description : $fallback['description'],
            ];
        }

        return $fallback;
    }

    /**
     * Languages offered in the picker: installed ones, already translated ones, English
     * and the current one.
     */
    private function available_locales(): array {
        $locales = function_exists( 'get_available_languages' ) ? get_available_languages() : [];
        $locales = array_merge( [ 'en_US', get_locale() ], $locales, array_keys( self::get_translations( $this->settings ) ) );
        $locales = array_values( array_unique( array_filter( $locales ) ) );
        sort( $locales );

        return $locales;
    }

    private function locale_label( string $locale ): string {
        $names = [
            'en_US' => 'English (US)',
            'en_GB' => 'English (UK)',
            'ru_RU' => 'Русский',
            'uk'    => 'Українська',
            'kk'    => 'Қазақша',
            'de_DE' => 'Deutsch',
            'fr_FR' => 'Français',
            'es_ES' => 'Español',
            'it_IT' => 'Italiano',
            'pt_BR' => 'Português (Brasil)',
            'tr_TR' => 'Türkçe',
            'pl_PL' => 'Polski',
            'zh_CN' => '中文',
        ];

        return isset( $names[ $locale ] ) ? $names[ $locale ] . ' — ' . $locale : $locale;
    }

    /** The translations table in the gateway settings. */
    public function generate_translations_html( string $key, array $data ): string {

        $field_key    = $this->get_field_key( $key );
        $translations = self::get_translations( $this->settings );
        $locales      = $this->available_locales();

        $base_title       = (string) $this->get_option( 'title' );
        $base_description = (string) $this->get_option( 'description' );

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $data['title'] ?? '' ); ?></label>
            </th>
            <td class="forminp">
                <fieldset class="cryptoway-i18n" id="<?php echo esc_attr( $field_key ); ?>">

                    <div class="cryptoway-i18n__base">
                        <span class="cryptoway-i18n__badge"><?php esc_html_e( 'Default', 'cryptoway-payments' ); ?></span>
                        <div class="cryptoway-i18n__base-text">
                            <strong><?php echo esc_html( '' !== $base_title ? $base_title : __( 'no title set', 'cryptoway-payments' ) ); ?></strong>
                            <?php if ( '' !== $base_description ) : ?>
                                <span><?php echo esc_html( $base_description ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="cryptoway-i18n__rows">
                        <?php foreach ( $translations as $locale => $entry ) : ?>
                            <?php $this->render_translation_row( (string) $locale, (array) $entry, $locales ); ?>
                        <?php endforeach; ?>
                    </div>

                    <p class="cryptoway-i18n__empty"<?php echo $translations ? ' hidden' : ''; ?>>
                        <?php esc_html_e( 'No translations yet.', 'cryptoway-payments' ); ?>
                    </p>

                    <template class="cryptoway-i18n__template">
                        <?php $this->render_translation_row( '', [], $locales ); ?>
                    </template>

                    <p class="cryptoway-i18n__actions">
                        <button type="button" class="button cryptoway-i18n__add">
                            <span aria-hidden="true">+</span>
                            <?php esc_html_e( 'Add language', 'cryptoway-payments' ); ?>
                        </button>
                    </p>

                    <?php if ( ! empty( $data['description'] ) ) : ?>
                        <p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
                    <?php endif; ?>
                </fieldset>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /** One translation row, for saved values and for the template. */
    private function render_translation_row( string $locale, array $entry, array $locales ): void {
        ?>
        <div class="cryptoway-i18n__row">
            <div class="cryptoway-i18n__lang">
                <select name="cryptoway_tr_locale[]" class="cryptoway-i18n__locale">
                    <?php foreach ( $locales as $option ) : ?>
                        <option value="<?php echo esc_attr( $option ); ?>" <?php selected( $option, $locale ); ?>>
                            <?php echo esc_html( $this->locale_label( $option ) ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button-link cryptoway-i18n__remove"
                        aria-label="<?php esc_attr_e( 'Remove language', 'cryptoway-payments' ); ?>">
                    <?php esc_html_e( 'Remove', 'cryptoway-payments' ); ?>
                </button>
            </div>

            <div class="cryptoway-i18n__fields">
                <label>
                    <span><?php esc_html_e( 'Title', 'cryptoway-payments' ); ?></span>
                    <input type="text" name="cryptoway_tr_title[]"
                           value="<?php echo esc_attr( (string) ( $entry['title'] ?? '' ) ); ?>"
                           placeholder="<?php esc_attr_e( 'for example, Pay with crypto', 'cryptoway-payments' ); ?>">
                </label>
                <label>
                    <span><?php esc_html_e( 'Description', 'cryptoway-payments' ); ?></span>
                    <textarea name="cryptoway_tr_description[]" rows="2"
                              placeholder="<?php esc_attr_e( 'short text under the title', 'cryptoway-payments' ); ?>"><?php
                        echo esc_textarea( (string) ( $entry['description'] ?? '' ) );
                    ?></textarea>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Remove whitespace and invisible characters that come with a copied key
     * (non-breaking space, zero-width and direction marks). trim() does not catch them,
     * and the signature then fails. Keys never contain spaces.
     */
    private static function clean_key( string $value ): string {
        $clean = preg_replace( '/[\s\x{00A0}\x{180E}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]+/u', '', $value );
        return null === $clean ? trim( $value ) : $clean;
    }

    /*
     * Project ID and Secret key are required. WooCommerce catches the exception per field:
     * the stored value stays and the message is shown above the form. The secret field is
     * posted blank when its stored value is kept, so "missing" means neither typed nor stored.
     */
    public function validate_api_key_id_field( string $key, $value ): string {
        $clean = self::clean_key( (string) $value );

        if ( '' === $clean ) {
            throw new \Exception( esc_html__( 'Project ID is required — copy it from the project\'s API keys window in the Cryptoway account.', 'cryptoway-payments' ) );
        }

        return $clean;
    }

    public function validate_api_key_secret_field( string $key, $value ): string {
        $kept = $this->keep_secret_if_blank( $key, (string) $value );

        if ( '' === trim( $kept ) ) {
            throw new \Exception( esc_html__( 'Secret key is required — copy it from the project\'s API keys window in the Cryptoway account.', 'cryptoway-payments' ) );
        }

        return $kept;
    }

    /**
     * Fetch the callback key after every settings save, so a store switched to another
     * project does not keep the old key. A failure is shown above the form (admin_options()).
     */
    public function refresh_callback_key_after_save(): void {

        $this->init_settings();

        if ( '' === trim( (string) $this->get_option( 'api_key_id' ) )
            || '' === trim( (string) $this->get_option( 'api_key_secret' ) ) ) {
            return;
        }

        $result = CallbackKey::refresh();

        // CallbackKey writes the option directly; keep this object in step.
        $this->init_settings();

        if ( $result['ok'] ) {
            delete_transient( self::key_notice_name() );
            return;
        }

        // A transient, not a property: WooCommerce re-creates the gateways after the save
        // hook and may redirect before the page is drawn.
        set_transient( self::key_notice_name(), $result['error'], 5 * MINUTE_IN_SECONDS );
    }

    /** Per-user name of the "could not get the callback key" notice. */
    private static function key_notice_name(): string {
        return 'cryptoway_key_notice_' . get_current_user_id();
    }

    /**
     * A secret field rendered empty, unlike WooCommerce's password type, which prints the
     * stored value into the page source. Empty on save keeps the stored value.
     */
    public function generate_cryptoway_secret_html( string $key, array $data ): string {

        $field_key = $this->get_field_key( $key );
        $data      = wp_parse_args( $data, [ 'title' => '', 'description' => '' ] );
        $saved     = '' !== trim( (string) $this->get_option( $key ) );

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $data['title'] ); ?></label>
            </th>
            <td class="forminp">
                <fieldset>
                    <input class="input-text regular-input"
                           type="password"
                           name="<?php echo esc_attr( $field_key ); ?>"
                           id="<?php echo esc_attr( $field_key ); ?>"
                           value=""
                           autocomplete="off"
                           spellcheck="false"
                           placeholder="<?php echo esc_attr(
                               $saved
                                   ? __( 'A key is saved — type a new one to replace it', 'cryptoway-payments' )
                                   : __( 'Not set', 'cryptoway-payments' )
                           ); ?>">
                    <?php if ( '' !== (string) $data['description'] ) : ?>
                        <p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
                    <?php endif; ?>
                </fieldset>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Keep a stored secret when its field came back empty: the field is always rendered
     * empty, so any save would otherwise wipe the key.
     */
    private function keep_secret_if_blank( string $key, string $value ): string {

        $stored = (string) $this->get_option( $key );

        // WooCommerce checks the nonce before validators; the capability is checked here too.
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return $stored;
        }

        $clean = self::clean_key( $value );

        return '' === $clean ? $stored : $clean;
    }

    /** Assemble the translations from the form into JSON. */
    public function validate_translations_field( string $key, $value ): string {

        // WooCommerce checks both on save, but this handler reads the request itself.
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return (string) ( $this->settings['translations'] ?? '' );
        }

        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['_wpnonce'] ) ), 'woocommerce-settings' ) ) {
            return (string) ( $this->settings['translations'] ?? '' );
        }

        $locales = isset( $_POST['cryptoway_tr_locale'] )
            ? map_deep( wp_unslash( $_POST['cryptoway_tr_locale'] ), 'sanitize_text_field' )
            : [];
        $titles = isset( $_POST['cryptoway_tr_title'] )
            ? map_deep( wp_unslash( $_POST['cryptoway_tr_title'] ), 'sanitize_text_field' )
            : [];
        $descriptions = isset( $_POST['cryptoway_tr_description'] )
            ? map_deep( wp_unslash( $_POST['cryptoway_tr_description'] ), 'sanitize_textarea_field' )
            : [];

        $locales      = (array) $locales;
        $titles       = (array) $titles;
        $descriptions = (array) $descriptions;

        $result = [];

        foreach ( $locales as $index => $locale ) {

            $locale = sanitize_text_field( (string) $locale );

            if ( '' === $locale || ! preg_match( '/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $locale ) ) {
                continue;
            }

            $title       = sanitize_text_field( (string) ( $titles[ $index ] ?? '' ) );
            $description = sanitize_textarea_field( (string) ( $descriptions[ $index ] ?? '' ) );

            if ( '' === $title && '' === $description ) {
                continue;
            }

            $result[ $locale ] = [
                'title'       => $title,
                'description' => $description,
            ];
        }

        return $result ? (string) wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) : '';
    }

    /**
     * Whether a pay link from the API is on a Cryptoway domain: the customer is redirected
     * to it, so a tampered response must not send them elsewhere.
     */
    public static function pay_url_is_trusted( string $url ): bool {

        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

        if ( '' === $host ) {
            return false;
        }

        /**
         * Domains the pay link may live on. Subdomains count.
         *
         * @param string[] $domains
         * @param string   $url
         */
        $domains = (array) apply_filters( 'cryptoway_pay_url_domains', [ 'cryptoway.com' ], $url );

        foreach ( $domains as $domain ) {
            $domain = strtolower( ltrim( (string) $domain, '.' ) );

            if ( '' !== $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the webhook URL is unreachable from the internet (localhost, private IPs,
     * non-public domains): notifications sent there never arrive.
     */
    public static function webhook_url_is_local( ?string $url = null ): bool {

        $url  = $url ?? rest_url( 'cryptoway/v1/webhook' );
        $host = wp_parse_url( $url, PHP_URL_HOST );

        if ( ! is_string( $host ) || '' === $host ) {
            return true;
        }

        $host = strtolower( $host );

        if ( in_array( $host, [ 'localhost', '127.0.0.1', '::1', '0.0.0.0' ], true ) ) {
            return true;
        }

        // Domains that do not exist in public DNS.
        foreach ( [ '.local', '.localhost', '.test', '.invalid', '.example' ] as $suffix ) {
            if ( str_ends_with( $host, $suffix ) ) {
                return true;
            }
        }

        // Addresses from private ranges.
        if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
            return ! filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }

        return false;
    }

    public function init_form_fields(): void {
        $this->form_fields = [

            'enabled' => [
                'title'   => __( 'Payment method', 'cryptoway-payments' ),
                'type'    => 'checkbox',
                'label'   => __( 'Accept cryptocurrency payments', 'cryptoway-payments' ),
                'default' => 'no',
            ],

            // A noun: WooCommerce shows it after "Payment via" on the order screen and after
            // "Payment method:" in emails, and the wordmark beside it names Cryptoway at checkout.
            'title' => [
                'title'   => __( 'Name at checkout', 'cryptoway-payments' ),
                'type'    => 'text',
                'default' => __( 'Cryptocurrency', 'cryptoway-payments' ),
            ],

            'description' => [
                'title'   => __( 'Text under the name', 'cryptoway-payments' ),
                'type'    => 'textarea',
                'default' => __( 'Pay for your order in cryptocurrency via Cryptoway.', 'cryptoway-payments' ),
            ],

            'translations' => [
                'title'   => __( 'Other languages', 'cryptoway-payments' ),
                'type'    => 'translations',
                'default' => '',
            ],

            'keys_help' => [
                'type' => 'cryptoway_keys_help',
            ],

            // The callback key has no field: it is fetched on save and stored as callback_key_secret.
            'api_key_id' => [
                'title'             => __( 'Project ID', 'cryptoway-payments' ),
                'type'              => 'text',
                'default'           => '',
                'custom_attributes' => [ 'required' => 'required' ],
            ],

            'api_key_secret' => [
                'title'   => __( 'Secret key', 'cryptoway-payments' ),
                'type'    => 'cryptoway_secret',
                'default' => '',
            ],

            'invoice_lifetime' => [
                'title'             => __( 'Time to pay', 'cryptoway-payments' ),
                'type'              => 'number',
                'default'           => self::DEFAULT_INVOICE_LIFETIME_MINUTES,
                'description'       => __( '15–1440 minutes.', 'cryptoway-payments' ),
                'custom_attributes' => [ 'min' => '15', 'max' => '1440', 'step' => '1' ],
            ],

            'project_info' => [
                'title' => __( 'Cryptoway project', 'cryptoway-payments' ),
                'type'  => 'cryptoway_project',
            ],
        ];
    }

    /**
     * Settings keys of earlier versions that nothing reads. WooCommerce saves the whole
     * stored array back, so they are dropped here. callback_key_secret is in use.
     */
    private const RETIRED_SETTINGS = [
        'test_mode',
        'expired_behaviour',
        'debug',
        'api_guide',
        'connection',
        'keys_status',
        'network_fee_info',
        'autoconvert_info',
        'page_style_info',
        'money_rules_info',
        'min_amount',
        'max_amount',
    ];

    /**
     * Drop retired keys from the settings being saved.
     *
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    public static function drop_retired_settings( $settings ) {
        if ( ! is_array( $settings ) ) {
            return $settings;
        }

        return array_diff_key( $settings, array_flip( self::RETIRED_SETTINGS ) );
    }

    /** One line above the key fields: where to copy them from. */
    public function generate_cryptoway_keys_help_html( string $key, array $data ): string {

        $account = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
            esc_url( 'https://account.cryptoway.com' ),
            esc_html__( 'Cryptoway account', 'cryptoway-payments' )
        );

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"></th>
            <td class="forminp">
                <p class="description">
                    <?php
                    printf(
                        /* translators: %s - link "Cryptoway account" */
                        esc_html__( 'Project ID and Secret key: %s → Projects → your project → API keys.', 'cryptoway-payments' ),
                        $account // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
                    );
                    ?>
                </p>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /** One line pointing to the settings that live in the Cryptoway project. */
    public function generate_cryptoway_project_html( string $key, array $data ): string {
        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ?? '' ); ?></th>
            <td class="forminp">
                <p class="description">
                    <?php esc_html_e( 'Payment page design, auto-conversion, the customer fee and markup are set in your project.', 'cryptoway-payments' ); ?>
                    <a href="<?php echo esc_url( 'https://account.cryptoway.com/projects' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open projects', 'cryptoway-payments' ); ?></a>
                </p>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /** Show the callback key notice and missing settings above the form. */
    public function admin_options(): void {

        $key_notice = get_transient( self::key_notice_name() );

        if ( is_string( $key_notice ) && '' !== $key_notice ) {
            delete_transient( self::key_notice_name() );

            echo '<div class="notice notice-warning inline"><p>'
                . esc_html( sprintf(
                    /* translators: %s - why the request failed, e.g. an API error message */
                    __( 'Could not get the callback key from Cryptoway: %s. It will be fetched again automatically.', 'cryptoway-payments' ),
                    rtrim( $key_notice, ". \t\n\r" )
                ) )
                . '</p></div>';
        }

        $problems = $this->get_configuration_problems();

        if ( $problems ) {
            echo '<div class="notice notice-warning inline"><p><strong>'
                . esc_html__( 'Not everything is filled in yet:', 'cryptoway-payments' )
                . '</strong></p><ul style="list-style:disc;margin-left:20px">';
            foreach ( $problems as $problem ) {
                echo '<li>' . esc_html( $problem ) . '</li>';
            }
            echo '</ul></div>';
        }

        parent::admin_options();
    }

    /** How many coins to show at checkout. */
    public const COINS_SHOWN = 4;

    /** Coins listed under the payment method. */
    public const COINS = [ 'BTC', 'ETH', 'USDT', 'USDC', 'TRX', 'TON', 'BNB', 'SOL', 'LTC', 'POL', 'DOGE' ];

    /**
     * Coins at checkout.
     *
     * @return string[]
     */
    public static function supported_coins(): array {
        /**
         * Coins shown in the payment-method block. Accepted coins are set in the Cryptoway
         * project; this list is only for display.
         *
         * @param string[] $coins
         */
        return (array) apply_filters( 'cryptoway_checkout_coins', self::COINS );
    }

    /** Description for the classic checkout: text and coins. */
    public function get_description(): string {

        $text  = (string) parent::get_description();
        $coins = Coins::for_checkout( self::supported_coins() );
        $shown = array_slice( $coins, 0, self::COINS_SHOWN );
        $rest  = count( $coins ) - count( $shown );

        // Layout is duplicated inline so the block stays readable if the stylesheet is not loaded.
        $row  = 'display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0;padding:0;list-style:none';
        $chip = 'display:inline-flex;align-items:center;gap:7px;padding:5px 13px 5px 5px;'
            . 'border:1px solid rgba(17,17,17,.13);border-radius:999px;line-height:1.5;white-space:nowrap';

        ob_start();
        ?>
        <span class="cryptoway-method">
            <?php if ( '' !== trim( $text ) ) : ?>
                <span class="cryptoway-method__text"><?php echo esc_html( $text ); ?></span>
            <?php endif; ?>

            <?php if ( $shown ) : ?>
                <ul class="cryptoway-method__coins" style="<?php echo esc_attr( $row ); ?>">
                    <?php foreach ( $shown as $coin ) : ?>
                        <li class="cryptoway-coin" style="<?php echo esc_attr( $chip ); ?>">
                            <img class="cryptoway-coin__mark" src="<?php echo esc_attr( $coin['icon'] ); ?>"
                                 width="22" height="22" alt="" aria-hidden="true"
                                 style="display:block;width:22px;height:22px;border-radius:50%">
                            <span class="cryptoway-coin__name"><?php echo esc_html( $coin['name'] ); ?></span>
                            <?php if ( '' !== $coin['network'] ) : ?>
                                <span class="cryptoway-coin__net"><?php echo esc_html( $coin['network'] ); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>

                    <?php if ( $rest > 0 ) : ?>
                        <li class="cryptoway-coin cryptoway-coin--more"
                            style="<?php echo esc_attr( $chip ); ?>;padding:5px 13px;border-style:dashed;opacity:.72">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %s - number of other coins */
                                _n( 'and %s more', 'and %s more', $rest, 'cryptoway-payments' ),
                                number_format_i18n( $rest )
                            ) );
                            ?>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

        </span>
        <?php
        return (string) ob_get_clean();
    }

    public function process_payment( $order_id ): array {

        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            wc_add_notice( __( 'Order not found. Reload the page and try again.', 'cryptoway-payments' ), 'error' );
            return [ 'result' => 'failure' ];
        }

        $order_manager = new OrderManager( $order );

        // Reuse the previous pay link only while it is alive: a renewal email may be opened
        // long after the link expired.
        $existing_pay_url    = $order_manager->get_pay_url();
        $existing_invoice_id = $order_manager->get_invoice_id();

        // A retired test-mode order holds a link to a page that no longer exists.
        if ( '' !== $existing_pay_url
            && '' !== $existing_invoice_id
            && ! OrderManager::is_legacy_test_order( $order )
            && $order->has_status( [ 'pending', 'on-hold', 'failed' ] )
            && $order_manager->payment_link_is_alive() ) {

            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->info(
                    sprintf(
                        'Order #%1$s: reusing the existing pay link %2$s (invoice %3$s, state "%4$s")',
                        $order->get_order_number(),
                        $existing_pay_url,
                        $existing_invoice_id,
                        $order_manager->get_invoice_status()
                    ),
                    [ 'source' => 'cryptoway-payments' ]
                );
            }

            $this->empty_cart();
            return [
                'result'   => 'success',
                'redirect' => $existing_pay_url,
            ];
        }

        $callback_url     = rest_url( 'cryptoway/v1/webhook' );
        $lifetime_minutes = max( 15, min( 1440, (int) $this->get_option( 'invoice_lifetime', self::DEFAULT_INVOICE_LIFETIME_MINUTES ) ) );
        $deadline_at      = gmdate( 'Y-m-d\TH:i:s\Z', time() + $lifetime_minutes * 60 );

        // Renewal orders are labelled as such in the wallet and in the Cryptoway email.
        $is_renewal = function_exists( 'wcs_order_contains_renewal' )
            && wcs_order_contains_renewal( $order );

        if ( $is_renewal ) {
            /* translators: %s - order number */
            $name = sprintf( __( 'Subscription renewal #%1$s', 'cryptoway-payments' ), $order->get_order_number() );
            /* translators: 1: order number, 2: store name */
            $note = sprintf( __( 'Subscription renewal #%1$s at %2$s', 'cryptoway-payments' ), $order->get_order_number(), get_bloginfo( 'name' ) );
        } else {
            /* translators: %s - order number */
            $name = sprintf( __( 'Order #%1$s', 'cryptoway-payments' ), $order->get_order_number() );
            /* translators: 1: order number, 2: store name */
            $note = sprintf( __( 'Payment for order #%1$s at %2$s', 'cryptoway-payments' ), $order->get_order_number(), get_bloginfo( 'name' ) );
        }

        // A new invoice must not replace one that took money; if Cryptoway cannot be asked,
        // nothing is started. A retired test-mode invoice is unknown to Cryptoway.
        if ( ! OrderManager::is_legacy_test_order( $order ) ) {
            $check = $order_manager->check_before_new_invoice();

            if ( 'unknown' === $check['verdict'] ) {
                wc_add_notice(
                    __( 'The crypto payment could not be started right now. Please try again in a minute or choose another payment method.', 'cryptoway-payments' ),
                    'error'
                );
                $order->add_order_note( sprintf(
                    /* translators: %s - error message from the API */
                    __( 'Cryptoway: the earlier payment of this order could not be checked, so no new payment was created — %s', 'cryptoway-payments' ),
                    $check['error'] instanceof \WP_Error ? $check['error']->get_error_message() : ''
                ) );
                return [ 'result' => 'failure' ];
            }

            if ( 'paid' === $check['verdict'] ) {
                $order = $order_manager->get_order();
                $order->add_order_note(
                    __( 'Cryptoway: the customer tried to pay again, but money is already on an earlier payment of this order. No new payment was created.', 'cryptoway-payments' )
                );

                $this->empty_cart();
                return [
                    'result'   => 'success',
                    'redirect' => $order->get_checkout_order_received_url(),
                ];
            }
        }

        $api = ApiClient::from_settings();

        // external_id is saved before the request: if the response is lost but the invoice
        // exists, its notification still finds the order. A retired test-mode order is paid
        // for real now and loses its test flag.
        $external_id = $order_manager->assign_new_external_id();
        $order->delete_meta_data( OrderManager::META_LEGACY_TEST );
        $order->save();

        $result = $api->create_invoice( [
            'name'                 => $name,
            'description'          => $note,
            'target_value_fiat'    => (float) wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
            'target_currency_fiat' => $order->get_currency(),
            'external_id'          => $external_id,
            'callback_url'         => $callback_url,
            'deadline_at'          => $deadline_at,
            'redirect_url'         => $order->get_checkout_order_received_url(),
        ] );

        if ( is_wp_error( $result ) ) {
            // A short message for the customer; the details go to the order note and the log.
            wc_add_notice(
                __( 'The crypto payment could not be started right now. Please try again in a minute or choose another payment method.', 'cryptoway-payments' ),
                'error'
            );

            $order->add_order_note( sprintf(
                /* translators: %s - error message from the API */
                __( 'Cryptoway: could not create the payment — %s', 'cryptoway-payments' ),
                $result->get_error_message()
            ) );

            return [ 'result' => 'failure' ];
        }

        $payment_url = (string) ( $result['pay_url'] ?? '' );

        if ( '' === $payment_url ) {
            wc_add_notice( __( 'The payment link could not be created. Please try another payment method or contact the store.', 'cryptoway-payments' ), 'error' );
            $order->add_order_note( __( 'Cryptoway: no payment link was returned.', 'cryptoway-payments' ) );
            return [ 'result' => 'failure' ];
        }

        if ( ! self::pay_url_is_trusted( $payment_url ) ) {
            wc_add_notice( __( 'The payment link could not be created. Please try another payment method or contact the store.', 'cryptoway-payments' ), 'error' );
            $order->add_order_note( sprintf(
                /* translators: %s - the payment link that was refused */
                __( 'Cryptoway: refused to send the customer to %s — that address is not a Cryptoway domain. No payment was started.', 'cryptoway-payments' ),
                $payment_url
            ) );
            return [ 'result' => 'failure' ];
        }

        // Only now, with the new invoice in hand, is the old one put aside.
        if ( '' !== $existing_invoice_id ) {
            $order_manager->retire_current_invoice();
        }

        $order_manager->save_invoice_data( $result );
        // No note of its own: WooCommerce writes a status-change note only when the order was
        // not pending already, and a checkout order always is.
        $order->update_status( 'pending' );

        // The pay link is logged at info level: it is the first thing to check when a
        // customer reports being sent to the wrong place.
        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->info(
                sprintf(
                    'Order #%1$s: invoice %2$s created in %3$d request(s) to Cryptoway, sending the buyer to %4$s',
                    $order->get_order_number(),
                    (string) ( $result['id'] ?? '?' ),
                    ApiClient::requests_made(),
                    $payment_url
                ),
                [ 'source' => 'cryptoway-payments' ]
            );
        }

        if ( self::webhook_url_is_local( $callback_url ) ) {
            $order->add_order_note( sprintf(
                /* translators: %s - callback URL */
                __( 'Cryptoway: the payment was created with a notification address that cannot be reached from the internet (%s). The notification will not arrive — the status will update on the periodic check instead.', 'cryptoway-payments' ),
                $callback_url
            ) );
        }

        $this->empty_cart();

        return [
            'result'   => 'success',
            'redirect' => $payment_url,
        ];
    }

    private function empty_cart(): void {

        // On "pay for order" the cart may hold a different, unplaced order: leave it alone.
        if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
            return;
        }
        if ( isset( $_GET['pay_for_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }

        if ( function_exists( 'WC' ) && WC()->cart ) {
            WC()->cart->empty_cart();
        }
    }

    /** The Cryptoway wordmark beside the payment method name. */
    public function get_icon(): string {
        // Dark wordmark by default; checkout.js swaps in the light one from the data
        // attribute when the actual background is dark (the theme, not prefers-color-scheme,
        // sets the background).
        $html = sprintf(
            '<img src="%1$s" data-cw-logo-light="%2$s" alt="%3$s"'
                . ' class="cryptoway-logo__img" width="%4$d" height="%5$d" decoding="async">',
            esc_attr( Brand::wordmark_uri() ),
            esc_attr( Brand::wordmark_uri( true ) ),
            esc_attr__( 'Cryptoway', 'cryptoway-payments' ),
            Brand::WORDMARK_W,
            Brand::WORDMARK_H
        );

        // WooCommerce's own filter name.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return apply_filters( 'woocommerce_gateway_icon', $html, $this->id );
    }

    public function is_available(): bool {

        if ( ! parent::is_available() ) {
            return false;
        }

        if ( $this->get_configuration_problems() ) {
            return false;
        }

        return true;
    }
}
