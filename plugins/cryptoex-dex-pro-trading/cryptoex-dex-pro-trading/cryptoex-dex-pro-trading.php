<?php
/**
 * Plugin Name: CryptoEx DEX Pro Trading
 * Plugin URI: https://cryptoex.online/dex-pro-trading
 * Description: Embeds professional live DEX Pro Trading charts, orderbooks, and real-time Multi-Chain Markets overview directly on your WordPress site.
 * Version: 1.0.0
 * Author: CryptoEx Team
 * Author URI: https://cryptoex.online
 * License: GPLv2 or later
 * Text Domain: cryptoex-dex-pro-trading
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CRYPTOEX_DEX_PRO_VERSION', '1.0.0');
define('CRYPTOEX_DEX_PRO_DIR', plugin_dir_path(__FILE__));
define('CRYPTOEX_DEX_PRO_URL', plugin_dir_url(__FILE__));

/**
 * 1. AUTOMATIC PAGE CREATION ON ACTIVATION
 */
register_activation_hook(__FILE__, 'cryptoex_dex_pro_activate');

function cryptoex_dex_pro_activate() {
    add_option('cryptoex_pro_trading_width', '100%');
    add_option('cryptoex_pro_trading_height', '880px');
    add_option('cryptoex_pro_trading_pair', 'BTC_USDT');
    add_option('cryptoex_pro_trading_theme', 'dark');

    add_option('cryptoex_pro_markets_width', '100%');
    add_option('cryptoex_pro_markets_height', '950px');
    add_option('cryptoex_pro_markets_theme', 'dark');

    // Create DEX Pro Trading page if not exists
    $trading_slug = 'dex-pro-trading';
    if (!get_page_by_path($trading_slug)) {
        wp_insert_post(array(
            'post_title'     => 'DEX Pro Trading Terminal',
            'post_name'      => $trading_slug,
            'post_content'   => '<!-- wp:shortcode -->[cryptoex_pro_trading]<!-- /wp:shortcode -->',
            'post_status'    => 'publish',
            'post_type'      => 'page',
            'comment_status' => 'closed',
            'ping_status'    => 'closed'
        ));
    }

    // Create DEX Pro Markets page if not exists
    $markets_slug = 'dex-pro-markets';
    if (!get_page_by_path($markets_slug)) {
        wp_insert_post(array(
            'post_title'     => 'DEX Pro Live Markets',
            'post_name'      => $markets_slug,
            'post_content'   => '<!-- wp:shortcode -->[cryptoex_pro_markets]<!-- /wp:shortcode -->',
            'post_status'    => 'publish',
            'post_type'      => 'page',
            'comment_status' => 'closed',
            'ping_status'    => 'closed'
        ));
    }

    flush_rewrite_rules();
}

/**
 * 2. SHORTCODES
 */

// A) [cryptoex_pro_trading] & alias [cryptoex_dex_pro_trading] pair="BTC_USDT" chain="" address="" width="100%" height="880px" theme="dark"
add_shortcode('cryptoex_pro_trading', 'cryptoex_pro_trading_shortcode');
add_shortcode('cryptoex_dex_pro_trading', 'cryptoex_pro_trading_shortcode');
function cryptoex_pro_trading_shortcode($atts) {
    $def_w = get_option('cryptoex_pro_trading_width', '100%');
    $def_h = get_option('cryptoex_pro_trading_height', '880px');
    $def_pair = get_option('cryptoex_pro_trading_pair', 'BTC_USDT');
    $def_theme = get_option('cryptoex_pro_trading_theme', 'dark');

    $a = shortcode_atts(array(
        'pair'    => $def_pair,
        'chain'   => '',
        'address' => '',
        'width'   => $def_w,
        'height'  => $def_h,
        'theme'   => $def_theme,
        'radius'  => '16px',
    ), $atts);

    $query = array('embed' => '1');
    if (!empty($a['pair'])) {
        $query['pair'] = strtoupper($a['pair']);
    }
    if (!empty($a['chain'])) {
        $query['chain'] = strtolower($a['chain']);
    }
    if (!empty($a['address'])) {
        $query['address'] = $a['address'];
    }
    if ($a['theme'] === 'light') {
        $query['theme'] = 'light';
    }

    $base_path = 'https://cryptoex.online/dex-pro-trading/';
    if (!empty($a['chain']) && !empty($a['address'])) {
        $base_path = 'https://cryptoex.online/dex-pro-trading/' . urlencode($a['chain']) . '/' . urlencode($a['address']);
    }

    $src = $base_path . '?' . http_build_query($query);

    $max_w = $a['width'];
    if (is_numeric($max_w)) $max_w .= 'px';

    $h = $a['height'];
    if (is_numeric($h)) $h .= 'px';

    $html = '<div class="cryptoex-pro-trading-wrapper" style="width:100%; max-width:' . esc_attr($max_w) . '; margin: 0 auto; box-sizing: border-box;">';
    $html .= '<iframe src="' . esc_url($src) . '" ';
    $html .= 'width="100%" height="' . esc_attr($h) . '" ';
    $html .= 'style="border:none; border-radius:' . esc_attr($a['radius']) . '; width:100%; display:block; box-shadow: 0 10px 30px rgba(0,0,0,0.4);" ';
    $html .= 'title="CryptoEx DEX Pro Trading Terminal" ';
    $html .= 'allow="clipboard-write; clipboard-read; ethereum; web-share" ';
    $html .= 'referrerpolicy="no-referrer" ';
    $html .= 'loading="lazy"></iframe>';
    $html .= '</div>';

    return $html;
}

// B) [cryptoex_pro_markets] & alias [cryptoex_spot_markets] width="100%" height="950px" theme="dark"
add_shortcode('cryptoex_pro_markets', 'cryptoex_pro_markets_shortcode');
add_shortcode('cryptoex_spot_markets', 'cryptoex_pro_markets_shortcode');
function cryptoex_pro_markets_shortcode($atts) {
    $def_w = get_option('cryptoex_pro_markets_width', '100%');
    $def_h = get_option('cryptoex_pro_markets_height', '950px');
    $def_theme = get_option('cryptoex_pro_markets_theme', 'dark');

    $a = shortcode_atts(array(
        'width'  => $def_w,
        'height' => $def_h,
        'theme'  => $def_theme,
        'radius' => '16px',
    ), $atts);

    $theme_param = ($a['theme'] === 'light') ? '&theme=light' : '';
    $src = 'https://cryptoex.online/dex-pro-markets/?embed=1' . $theme_param;

    $max_w = $a['width'];
    if (is_numeric($max_w)) $max_w .= 'px';

    $h = $a['height'];
    if (is_numeric($h)) $h .= 'px';

    $html = '<div class="cryptoex-pro-markets-wrapper" style="width:100%; max-width:' . esc_attr($max_w) . '; margin: 0 auto; box-sizing: border-box;">';
    $html .= '<iframe src="' . esc_url($src) . '" ';
    $html .= 'width="100%" height="' . esc_attr($h) . '" ';
    $html .= 'style="border:none; border-radius:' . esc_attr($a['radius']) . '; width:100%; display:block; box-shadow: 0 10px 30px rgba(0,0,0,0.35);" ';
    $html .= 'title="CryptoEx DEX Pro Live Markets" ';
    $html .= 'allow="clipboard-write; clipboard-read; ethereum; web-share" ';
    $html .= 'referrerpolicy="no-referrer" ';
    $html .= 'loading="lazy"></iframe>';
    $html .= '</div>';

    return $html;
}

/**
 * 3. ADMIN SETTINGS MENU
 */
add_action('admin_menu', 'cryptoex_dex_pro_menu');
function cryptoex_dex_pro_menu() {
    add_menu_page(
        'CryptoEx DEX Pro',
        'CryptoEx DEX Pro',
        'manage_options',
        'cryptoex-dex-pro-trading',
        'cryptoex_dex_pro_settings_page',
        'dashicons-chart-line',
        57
    );
}

function cryptoex_dex_pro_settings_page() {
    if (isset($_POST['cryptoex_pro_submit'])) {
        check_admin_referer('cryptoex_pro_save_settings');

        if (isset($_POST['cryptoex_pro_trading_width'])) {
            update_option('cryptoex_pro_trading_width', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_trading_width'])));
        }
        if (isset($_POST['cryptoex_pro_trading_height'])) {
            update_option('cryptoex_pro_trading_height', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_trading_height'])));
        }
        if (isset($_POST['cryptoex_pro_trading_pair'])) {
            update_option('cryptoex_pro_trading_pair', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_trading_pair'])));
        }
        if (isset($_POST['cryptoex_pro_trading_theme'])) {
            update_option('cryptoex_pro_trading_theme', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_trading_theme'])));
        }

        if (isset($_POST['cryptoex_pro_markets_width'])) {
            update_option('cryptoex_pro_markets_width', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_markets_width'])));
        }
        if (isset($_POST['cryptoex_pro_markets_height'])) {
            update_option('cryptoex_pro_markets_height', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_markets_height'])));
        }
        if (isset($_POST['cryptoex_pro_markets_theme'])) {
            update_option('cryptoex_pro_markets_theme', sanitize_text_field(wp_unslash($_POST['cryptoex_pro_markets_theme'])));
        }

        echo '<div class="notice notice-success is-dismissible"><p><strong>CryptoEx DEX Pro settings saved successfully!</strong></p></div>';
    }

    $t_width = get_option('cryptoex_pro_trading_width', '100%');
    $t_height = get_option('cryptoex_pro_trading_height', '880px');
    $t_pair = get_option('cryptoex_pro_trading_pair', 'BTC_USDT');
    $t_theme = get_option('cryptoex_pro_trading_theme', 'dark');

    $m_width = get_option('cryptoex_pro_markets_width', '100%');
    $m_height = get_option('cryptoex_pro_markets_height', '950px');
    $m_theme = get_option('cryptoex_pro_markets_theme', 'dark');
    ?>
    <div class="wrap" style="max-width: 900px;">
        <h1 style="display:flex; align-items:center; gap:10px;">
            <span style="background: linear-gradient(135deg, #0284c7 0%, #2563eb 100%); color:#fff; padding:6px 12px; border-radius:8px; font-weight:800; font-size:16px;">CryptoEx</span>
            DEX Pro Trading & Live Markets Settings
        </h1>
        <p style="color: #64748b; font-size: 14px;">Easily configure and embed live professional crypto trading terminals and multi-chain markets overview anywhere using shortcodes.</p>

        <form method="post" action="">
            <?php wp_nonce_field('cryptoex_pro_save_settings'); ?>

            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:20px; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top:0; border-bottom:1px solid #f1f5f9; padding-bottom:10px; color:#1e293b;">1. DEX Pro Trading Terminal Defaults</h2>
                <p style="color:#64748b;">Shortcode: <code>[cryptoex_pro_trading]</code> or with attributes: <code>[cryptoex_pro_trading pair="SOL_USDT" height="850px"]</code></p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Default Pair</th>
                        <td>
                            <input type="text" name="cryptoex_pro_trading_pair" value="<?php echo esc_attr($t_pair); ?>" class="regular-text" placeholder="e.g. BTC_USDT, ETH_USDT, SOL_USDT">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Default Width</th>
                        <td>
                            <input type="text" name="cryptoex_pro_trading_width" value="<?php echo esc_attr($t_width); ?>" class="regular-text" placeholder="e.g. 100% or 1200px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Default Height</th>
                        <td>
                            <input type="text" name="cryptoex_pro_trading_height" value="<?php echo esc_attr($t_height); ?>" class="regular-text" placeholder="e.g. 880px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Theme</th>
                        <td>
                            <select name="cryptoex_pro_trading_theme">
                                <option value="dark" <?php selected($t_theme, 'dark'); ?>>Dark Mode (Recommended)</option>
                                <option value="light" <?php selected($t_theme, 'light'); ?>>Light Mode</option>
                            </select>
                        </td>
                    </tr>
                </table>
            </div>

            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:20px; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top:0; border-bottom:1px solid #f1f5f9; padding-bottom:10px; color:#1e293b;">2. DEX Pro Live Markets Defaults</h2>
                <p style="color:#64748b;">Shortcode: <code>[cryptoex_pro_markets]</code> or with attributes: <code>[cryptoex_pro_markets height="900px"]</code></p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Default Width</th>
                        <td>
                            <input type="text" name="cryptoex_pro_markets_width" value="<?php echo esc_attr($m_width); ?>" class="regular-text" placeholder="e.g. 100%">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Default Height</th>
                        <td>
                            <input type="text" name="cryptoex_pro_markets_height" value="<?php echo esc_attr($m_height); ?>" class="regular-text" placeholder="e.g. 950px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Theme</th>
                        <td>
                            <select name="cryptoex_pro_markets_theme">
                                <option value="dark" <?php selected($m_theme, 'dark'); ?>>Dark Mode (Recommended)</option>
                                <option value="light" <?php selected($m_theme, 'light'); ?>>Light Mode</option>
                            </select>
                        </td>
                    </tr>
                </table>
            </div>

            <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:12px; padding:16px; margin-bottom:20px;">
                <h3 style="margin-top:0; font-size:14px; color:#0f172a;">⚡ Complete CryptoEx Web3 Suite</h3>
                <p style="margin:0; font-size:13px; color:#475569;">
                    Combine with <strong>CryptoEx DEX Screener & Multi-Chain Swap</strong> and <strong>CryptoEx DeFi Yield Screener & 1-Click Zap</strong> for the ultimate decentralized finance experience on WordPress.
                </p>
            </div>

            <p class="submit">
                <input type="submit" name="cryptoex_pro_submit" class="button button-primary" value="Save Changes" style="padding:4px 20px; height:38px; font-weight:600;">
            </p>
        </form>
    </div>
    <?php
}
