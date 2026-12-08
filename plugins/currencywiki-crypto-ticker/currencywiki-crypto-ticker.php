<?php
/**
 * Plugin Name: Currency.Wiki Crypto Price Ticker
 * Plugin URI: https://wordpress.org/plugins/currencywiki-crypto-ticker/
 * Description: Live crypto prices on your site — scrolling ticker, coin card, market list, and crypto converter. 200+ coins, 9 fiat currencies, no API key and no tracking.
 * Version: 1.0.3
 * Author: Currency.Wiki
 * Author URI: https://currency.wiki
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: currencywiki-crypto-ticker
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

define('CWCR_VERSION', '1.0.3');
define('CWCR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CWCR_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CWCR_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Base URL for the embed endpoints (widget subdomain).
define('CWCR_WIDGET_BASE', 'https://widget.currency.wiki/crypto/v3');
// Online visual builder (localized landing) for the help page.
define('CWCR_BUILDER_URL', 'https://currency.wiki/crypto-widget');
// Option key holding the site-wide settings array.
define('CWCR_OPTION', 'cwcr_settings');
// Flag set on activation; drives the one-time credit opt-in prompt.
define('CWCR_NOTICE_OPTION', 'cwcr_welcome_notice');

/**
 * Currency.Wiki Crypto Price Ticker — lean embed wrapper.
 *
 * Renders the Currency.Wiki crypto widget (4 styles) via a shortcode and a
 * Gutenberg block. Live prices are fetched in the visitor's browser from a
 * CDN-cached quotes file; this plugin only builds the embed URL.
 *
 * Attribution ("Powered by Currency.Wiki") is OFF by default and only appears
 * when the site administrator explicitly enables it on the settings screen, or
 * sets branding="1" on an individual shortcode. Both are deliberate acts by the
 * site owner, per WordPress.org plugin guideline 10.
 */
class Cwiki_Crypto_Widget {

    private static $instance = null;

    /** Default embed options. */
    private $defaults = [
        'style'         => 'ticker',   // ticker | coin | list | converter
        'theme'         => 'auto',     // auto | light | dark
        'accent'        => '6d5efc',   // hex, no '#'
        'coins'         => '',          // ticker/list: "BTC,ETH,SOL" ('' = default set)
        'coin'          => 'BTC',       // single-coin card
        'quote'         => 'USD',       // display fiat for ticker/list/coin
        'from'          => 'BTC',       // converter
        'to'            => 'USD',       // converter
        'amount'        => '1',         // converter default amount
        'scroll'        => '1',         // ticker marquee on/off
        'branding'      => '',           // '' = follow the site setting (default off)
        'brandinglink'  => '',
    ];

    /** Per-style default iframe dimensions (must match CryptoWidgetController::STYLES). */
    private $dimensions = [
        'ticker'    => ['width' => 460, 'height' => 56],  // fluid — fills its container
        'coin'      => ['width' => 260, 'height' => 190],
        'list'      => ['width' => 300, 'height' => 320], // height also scales with coin count
        'converter' => ['width' => 300, 'height' => 240],
    ];

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', [$this, 'register_block']);

        add_shortcode('cwiki_crypto', [$this, 'render_shortcode']);
        add_shortcode('cwiki_crypto_ticker', [$this, 'render_shortcode']); // alias

        if (is_admin()) {
            add_action('admin_menu', [$this, 'add_admin_menu']);
            add_action('admin_init', [$this, 'register_settings']);
            add_action('admin_init', [$this, 'maybe_record_branding_choice']);
            add_action('admin_notices', [$this, 'render_welcome_notice']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
            add_filter('plugin_action_links_' . CWCR_PLUGIN_BASENAME, [$this, 'add_settings_link']);
        }
    }

    /* ---------------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------------- */

    public function register_settings() {
        register_setting(
            'cwcr_settings_group',
            CWCR_OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default'           => ['show_branding' => 0],
            ]
        );
    }

    public function sanitize_settings($input) {
        return [
            'show_branding' => (!empty($input['show_branding'])) ? 1 : 0,
        ];
    }

    /**
     * Has the administrator opted in to the "Powered by" credit?
     * Defaults to false — attribution never appears on the front end unless it
     * is switched on deliberately.
     */
    private function branding_enabled() {
        $opts = get_option(CWCR_OPTION, []);
        return is_array($opts) && !empty($opts['show_branding']);
    }

    /* ---------------------------------------------------------------------
     * Rendering
     * ------------------------------------------------------------------- */

    /**
     * Shortcode: [cwiki_crypto style="ticker" coins="BTC,ETH,SOL" theme="dark" ...]
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(array_merge($this->defaults, [
            'lang'  => $this->default_lang(),
        ]), $atts, 'cwiki_crypto');

        // An explicit branding attribute wins (the site owner wrote it into the
        // shortcode themselves); otherwise fall back to the site setting.
        $branding = ($atts['branding'] === '')
            ? ($this->branding_enabled() ? '1' : '0')
            : $this->bool_param($atts['branding']);

        $branding_link = ($atts['brandinglink'] === '')
            ? $branding
            : $this->bool_param($atts['brandinglink']);

        return $this->generate_embed([
            'style'        => $atts['style'],
            'theme'        => $atts['theme'],
            'accent'       => $atts['accent'],
            'coins'        => $this->clean_coins($atts['coins']),
            'coin'         => $this->clean_symbol($atts['coin']),
            'quote'        => $this->clean_symbol($atts['quote']),
            'from'         => $this->clean_symbol($atts['from']),
            'to'           => $this->clean_symbol($atts['to']),
            'amount'       => $atts['amount'],
            'scroll'       => $this->bool_param($atts['scroll']),
            'lang'         => $atts['lang'],
            'branding'     => $branding,
            'brandinglink' => $branding_link,
        ]);
    }

    /**
     * Gutenberg render callback (camelCase attributes → embed).
     */
    public function render_block($attributes) {
        $a = wp_parse_args($attributes, [
            'style'       => 'ticker',
            'theme'       => 'auto',
            'accent'      => '6d5efc',
            'coinsPreset' => 'top',
            'customCoins' => '',
            'coin'        => 'BTC',
            'quote'       => 'USD',
            'from'        => 'BTC',
            'to'          => 'USD',
            'amount'      => '1',
            'showScroll'  => true,
            'language'    => $this->default_lang(),
        ]);

        $branding = $this->branding_enabled() ? '1' : '0';

        return $this->generate_embed([
            'style'        => $a['style'],
            'theme'        => $a['theme'],
            'accent'       => $a['accent'],
            'coins'        => $this->resolve_coins($a['coinsPreset'], $a['customCoins']),
            'coin'         => $this->clean_symbol($a['coin']),
            'quote'        => $this->clean_symbol($a['quote']),
            'from'         => $this->clean_symbol($a['from']),
            'to'           => $this->clean_symbol($a['to']),
            'amount'       => $a['amount'],
            'scroll'       => !empty($a['showScroll']) ? '1' : '0',
            'lang'         => $a['language'],
            'branding'     => $branding,
            'brandinglink' => $branding,
        ]);
    }

    /**
     * Build the script-embed HTML for a normalized config array.
     * Uses the script injector (shadow DOM) so the ticker can stretch to its
     * container width.
     */
    private function generate_embed(array $c) {
        $style = isset($this->dimensions[$c['style']]) ? $c['style'] : 'ticker';

        $params = [
            'style'        => $style,
            'theme'        => in_array($c['theme'], ['light', 'dark', 'auto'], true) ? $c['theme'] : 'auto',
            'accent'       => ltrim((string) $c['accent'], '#'),
            'lang'         => $c['lang'] ?: 'en',
            'branding'     => $c['branding'] === '1' ? '1' : '0',
            'brandinglink' => $c['brandinglink'] === '1' ? '1' : '0',
            'source'       => 'wp',
        ];

        // Style-specific params (the server validates symbols and falls back safely).
        if (in_array($style, ['ticker', 'list'], true)) {
            if (!empty($c['coins'])) {
                $params['coins'] = $c['coins'];
            }
            if (!empty($c['quote'])) {
                $params['quote'] = $c['quote'];
            }
            if ($style === 'ticker') {
                $params['scroll'] = $c['scroll'] === '1' ? '1' : '0';
            }
        } elseif ($style === 'coin') {
            if (!empty($c['coin'])) {
                $params['coin'] = $c['coin'];
            }
            if (!empty($c['quote'])) {
                $params['quote'] = $c['quote'];
            }
        } else { // converter
            if (!empty($c['from'])) {
                $params['from'] = $c['from'];
            }
            if (!empty($c['to'])) {
                $params['to'] = $c['to'];
            }
            $amount = is_numeric($c['amount']) ? (string) $c['amount'] : '1';
            if ($amount !== '1') {
                $params['amount'] = $amount;
            }
        }

        $widget_id = 'cwcr-' . substr(md5(uniqid('', true)), 0, 8);
        $params['container'] = $widget_id;

        $script_url = CWCR_WIDGET_BASE . '/script.js?' . http_build_query($params);

        // Load the widget injector properly via the script queue (one handle per
        // instance so each embed targets its own container). The script finds its
        // container by the ?container= id, so footer loading is fine.
        $handle = 'cwcr-crypto-widget-' . $widget_id;
        wp_enqueue_script($handle, $script_url, array(), CWCR_VERSION, true);

        return sprintf(
            '<div class="currencywiki-crypto-ticker-wrapper"><div id="%s"></div></div>',
            esc_attr($widget_id)
        );
    }

    /* ---------------------------------------------------------------------
     * Gutenberg block registration
     * ------------------------------------------------------------------- */

    public function register_block() {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'cwcr-block-editor',
            CWCR_PLUGIN_URL . 'assets/js/block-editor.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'],
            CWCR_VERSION,
            true
        );
        wp_set_script_translations('cwcr-block-editor', 'currencywiki-crypto-ticker', CWCR_PLUGIN_DIR . 'languages');

        wp_localize_script('cwcr-block-editor', 'cwcrBlockData', [
            'previewUrl' => CWCR_WIDGET_BASE . '/embed',
            'builderUrl' => CWCR_BUILDER_URL,
            'defaultLang' => $this->default_lang(),
        ]);

        register_block_type('currency-wiki/crypto-price', [
            'editor_script'   => 'cwcr-block-editor',
            'render_callback' => [$this, 'render_block'],
            'attributes'      => [
                'style'       => ['type' => 'string',  'default' => 'ticker'],
                'theme'       => ['type' => 'string',  'default' => 'auto'],
                'accent'      => ['type' => 'string',  'default' => '6d5efc'],
                'coinsPreset' => ['type' => 'string',  'default' => 'top'],
                'customCoins' => ['type' => 'string',  'default' => ''],
                'coin'        => ['type' => 'string',  'default' => 'BTC'],
                'quote'       => ['type' => 'string',  'default' => 'USD'],
                'from'        => ['type' => 'string',  'default' => 'BTC'],
                'to'          => ['type' => 'string',  'default' => 'USD'],
                'amount'      => ['type' => 'string',  'default' => '1'],
                'showScroll'  => ['type' => 'boolean', 'default' => true],
                'language'    => ['type' => 'string',  'default' => $this->default_lang()],
            ],
        ]);
    }

    /** Ready-made coin sets for ticker/list styles (must match block-editor.js). */
    private $coin_presets = [
        'top'    => '', // server default: BTC,ETH,SOL,XRP,BNB,ADA,DOGE
        'top10'  => 'BTC,ETH,USDT,XRP,BNB,SOL,USDC,DOGE,ADA,TRX',
        'majors' => 'BTC,ETH,BNB,SOL,XRP',
    ];

    /**
     * Resolve the ticker/list coins string from a preset key + custom text.
     * Custom accepts symbols separated by commas, spaces, or new lines.
     */
    private function resolve_coins($preset, $custom) {
        if ($preset !== 'custom') {
            return $this->coin_presets[$preset] ?? '';
        }
        return $this->clean_coins($custom);
    }

    /** Normalize a free-form coin list to "BTC,ETH,..." (max 20 symbols). */
    private function clean_coins($raw) {
        $out = [];
        foreach (preg_split('/[\s,]+/', strtoupper((string) $raw)) as $sym) {
            $sym = preg_replace('/[^A-Z0-9]/', '', $sym);
            if ($sym !== '' && strlen($sym) <= 10 && !in_array($sym, $out, true)) {
                $out[] = $sym;
            }
            if (count($out) >= 20) {
                break;
            }
        }
        return implode(',', $out);
    }

    /** Normalize a single crypto/fiat symbol ("btc" → "BTC"). */
    private function clean_symbol($raw) {
        return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $raw)), 0, 10);
    }

    /* ---------------------------------------------------------------------
     * Admin (single light help / reference page)
     * ------------------------------------------------------------------- */

    public function add_admin_menu() {
        $icon = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M7 14l3-3 2 2 4-5"/></svg>'
        );

        add_menu_page(
            __('Crypto Widget', 'currencywiki-crypto-ticker'),
            __('Crypto Widget', 'currencywiki-crypto-ticker'),
            'manage_options',
            'currencywiki-crypto-ticker',
            [$this, 'render_admin_page'],
            $icon,
            80
        );
    }

    /**
     * Admin styles are enqueued rather than inlined in the template, so they go
     * through the normal dependency/versioning pipeline.
     */
    public function enqueue_admin_assets($hook) {
        if ($hook !== 'toplevel_page_currencywiki-crypto-ticker') {
            return;
        }

        wp_enqueue_style(
            'cwcr-admin',
            CWCR_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            CWCR_VERSION
        );
    }

    /* ---------------------------------------------------------------------
     * Credit opt-in
     * ------------------------------------------------------------------- */

    /**
     * Raise the one-time prompt flag when the plugin is switched on.
     */
    public static function on_activate() {
        add_option(CWCR_NOTICE_OPTION, 1);
    }

    /**
     * Record the administrator's answer to the credit prompt.
     *
     * 'yes' is the ONLY path that switches the credit on from the prompt, and
     * it takes a nonce plus manage_options, so the credit is never enabled
     * without a deliberate click by a site administrator.
     */
    public function maybe_record_branding_choice() {
        // Nonce first, before any other superglobal is read, so this reads
        // unambiguously as a verified request.
        $nonce = isset($_GET['_wpnonce']) ? sanitize_key(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, 'cwcr_branding_choice')) {
            return;
        }
        if (!isset($_GET['cwcr_branding_choice'])) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }

        $choice = sanitize_key(wp_unslash($_GET['cwcr_branding_choice']));
        $opts = get_option(CWCR_OPTION, []);
        if (!is_array($opts)) {
            $opts = [];
        }
        $opts['show_branding'] = ($choice === 'yes') ? 1 : 0;
        update_option(CWCR_OPTION, $opts);

        delete_option(CWCR_NOTICE_OPTION);

        wp_safe_redirect(remove_query_arg(['cwcr_branding_choice', '_wpnonce']));
        exit;
    }

    /**
     * One-time opt-in prompt shown after activation.
     *
     * A real question with two real answers. Nothing reaches the front end
     * unless "Yes" is clicked; "No thanks" records the refusal so the prompt
     * does not return, and ignoring it entirely leaves the credit off.
     */
    public function render_welcome_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (!get_option(CWCR_NOTICE_OPTION)) {
            return;
        }

        $yes_url = wp_nonce_url(add_query_arg('cwcr_branding_choice', 'yes'), 'cwcr_branding_choice');
        $no_url  = wp_nonce_url(add_query_arg('cwcr_branding_choice', 'no'), 'cwcr_branding_choice');
        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e('Currency.Wiki Crypto Price Ticker is ready.', 'currencywiki-crypto-ticker'); ?></strong>
                <?php esc_html_e('Add the "Crypto Price" block to any page, or use the [cwiki_crypto] shortcode.', 'currencywiki-crypto-ticker'); ?>
            </p>
            <p>
                <?php esc_html_e('Would you support our project by showing a small "Powered by Currency.Wiki" credit under your ticker? You can turn it off any time in Settings.', 'currencywiki-crypto-ticker'); ?>
            </p>
            <p>
                <a href="<?php echo esc_url($yes_url); ?>" class="button button-primary"><?php esc_html_e('Yes, show the credit', 'currencywiki-crypto-ticker'); ?></a>
                <a href="<?php echo esc_url($no_url); ?>" class="button"><?php esc_html_e('No thanks', 'currencywiki-crypto-ticker'); ?></a>
            </p>
        </div>
        <?php
    }

    public function add_settings_link($links) {
        $url = admin_url('admin.php?page=currencywiki-crypto-ticker');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . __('How to use', 'currencywiki-crypto-ticker') . '</a>');
        return $links;
    }

    public function render_admin_page() {
        // Localized builder link for the site's language.
        $lang = $this->default_lang();
        $builder = CWCR_BUILDER_URL;
        if ($lang && $lang !== 'en') {
            // The localized builder lives at /{locale}/crypto-widget for supported locales.
            $builder = 'https://currency.wiki/' . rawurlencode($lang) . '/crypto-widget';
        }

        // Build the style-preview cards here (method scope) so the template file
        // has no globals of its own. Each row carries a live-preview iframe URL
        // (the same /crypto/v3/embed endpoint the Gutenberg block previews with),
        // its natural dimensions, a short description, and a copyable shortcode.
        //
        // preview=1 keeps these dashboard renders out of the install tracker.
        // The iframe is an isolated, sandboxed document — it does not inject any
        // script into wp-admin — and every card still reads correctly (name,
        // description, shortcode) even if the remote host is unreachable, so the
        // page never depends on an external request just to be usable.
        $styles = [
            [
                'key'       => 'ticker',
                'name'      => __('Price Ticker', 'currencywiki-crypto-ticker'),
                'desc'      => __('Scrolling marquee of live coin prices and 24h change.', 'currencywiki-crypto-ticker'),
                'shortcode' => '[cwiki_crypto style="ticker"]',
                'url'       => $this->preview_url(['style' => 'ticker', 'quote' => 'USD', 'scroll' => '1']),
                'width'     => '100%',
                'height'    => 70,
                'wide'      => true,
            ],
            [
                'key'       => 'coin',
                'name'      => __('Coin Card', 'currencywiki-crypto-ticker'),
                'desc'      => __('One coin with its price, change, and sparkline.', 'currencywiki-crypto-ticker'),
                'shortcode' => '[cwiki_crypto style="coin" coin="BTC"]',
                'url'       => $this->preview_url(['style' => 'coin', 'coin' => 'BTC', 'quote' => 'USD']),
                'width'     => 260,
                'height'    => 210,
                'wide'      => false,
            ],
            [
                'key'       => 'list',
                'name'      => __('Market List', 'currencywiki-crypto-ticker'),
                'desc'      => __('A ranked table of the coins you choose.', 'currencywiki-crypto-ticker'),
                'shortcode' => '[cwiki_crypto style="list"]',
                'url'       => $this->preview_url(['style' => 'list', 'coins' => 'BTC,ETH,SOL,XRP,BNB', 'quote' => 'USD']),
                'width'     => 300,
                'height'    => 326,
                'wide'      => false,
            ],
            [
                'key'       => 'converter',
                'name'      => __('Crypto Converter', 'currencywiki-crypto-ticker'),
                'desc'      => __('Convert between any coin and a fiat currency.', 'currencywiki-crypto-ticker'),
                'shortcode' => '[cwiki_crypto style="converter" from="BTC" to="USD"]',
                'url'       => $this->preview_url(['style' => 'converter', 'from' => 'BTC', 'to' => 'USD']),
                'width'     => 300,
                'height'    => 240,
                'wide'      => false,
            ],
        ];

        include CWCR_PLUGIN_DIR . 'templates/admin-page.php';
    }

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------- */

    /** Normalize a shortcode boolean-ish value ("1"/"0"/"true"/"yes") to "1"/"0". */
    private function bool_param($value) {
        $v = strtolower(trim((string) $value));
        return in_array($v, ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
    }

    /**
     * Build a live-preview embed URL for the admin Styles gallery.
     *
     * Mirrors the Gutenberg block's preview: the isolated /crypto/v3/embed
     * document, with preview=1 so these dashboard renders are not counted as
     * installs. $params carries the style plus its style-specific options
     * (coins/coin/quote/from/to/scroll); the shared look (theme/accent/lang)
     * is filled in here.
     */
    private function preview_url(array $params) {
        $base = [
            'theme'    => 'auto',
            'accent'   => '6d5efc',
            'lang'     => $this->default_lang(),
            'branding' => '1',
            'preview'  => '1',
        ];

        return CWCR_WIDGET_BASE . '/embed?' . http_build_query(array_merge($base, $params));
    }

    /**
     * Map the WordPress site locale to a widget language code. The widget
     * normalizes unknown codes to their base language (or English), so returning
     * the site locale is safe; we only special-case the region variants the
     * widget stores explicitly (pt-br, zh, zh-tw).
     */
    private function default_lang() {
        $l = strtolower(str_replace('_', '-', get_locale()));
        $special = [
            'zh-cn' => 'zh', 'zh-hans' => 'zh', 'zh-sg' => 'zh',
            'zh-tw' => 'zh-tw', 'zh-hant' => 'zh-tw', 'zh-hk' => 'zh-tw',
            'pt-br' => 'pt-br', 'pt-pt' => 'pt',
        ];
        if (isset($special[$l])) {
            return $special[$l];
        }
        return $l ?: 'en';
    }
}

register_activation_hook(__FILE__, ['Cwiki_Crypto_Widget', 'on_activate']);

Cwiki_Crypto_Widget::get_instance();
