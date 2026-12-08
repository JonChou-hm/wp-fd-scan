<?php
/**
 * Plugin Name:       Hiperlink Consent
 * Description:       Google Analytics 4 or Google Tag Manager with Google Consent Mode v2 and a light cookie banner of its own (accept, reject, settings), in modules you can switch on and off. No outside consent service, and nothing is added to your pages until you set it up.
 * Version:           1.1.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Hiperlink Digital
 * Author URI:        https://hiperlink.digital/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hiperlink-consent
 */

namespace Hiperlink\Consent;

defined( 'ABSPATH' ) || exit;

const VERSION        = '1.1.3';
const MODULES_OPTION = 'hiperlink_consent_modules';
const BANNER_OPTION  = 'hiperlink_consent_banner';
const PAGE           = 'hiperlink-consent';

/*
 * Modules live in modules/<id>/. meta.php returns the module's default state, order and a 'text' function giving its
 * label and description (called only when the settings page renders, so nothing is translated before init);
 * module.php is loaded only when the module is on, and a module's admin.php only in the dashboard. A module adds its
 * own settings tab with register_tab(). Options of a module start with hiperlink_consent_<id>. Translations come from
 * translate.wordpress.org, which WordPress loads for the text domain hiperlink-consent by itself.
 */

/** All modules with their meta, sorted by order: id => array( text, default, order ). */
function modules() {
    static $modules = null;
    if ( null === $modules ) {
        $modules = array();
        foreach ( glob( __DIR__ . '/modules/*/meta.php' ) ?: array() as $file ) {
            $id   = basename( dirname( $file ) );
            $meta = require $file;
            if ( preg_match( '/^[a-z0-9-]+$/', $id ) && is_array( $meta ) ) {
                $modules[ $id ] = array_merge( array( 'text' => null, 'default' => false, 'order' => 50 ), $meta );
            }
        }
        uasort( $modules, static function ( $a, $b ) {
            return $a['order'] <=> $b['order'];
        } );
    }
    return $modules;
}

/** Whether a module is on: the saved choice, or the module's default before anything is saved. */
function module_enabled( $id ) {
    $saved   = get_option( MODULES_OPTION, null );
    $modules = modules();
    if ( ! isset( $modules[ $id ] ) ) {
        return false;
    }
    return is_array( $saved ) ? ! empty( $saved[ $id ] ) : (bool) $modules[ $id ]['default'];
}

/** Settings tabs of the modules that are on: id => array( label, render callback ). */
function tabs( $add = null ) {
    static $tabs = array();
    if ( is_array( $add ) ) {
        $tabs[ $add[0] ] = array( $add[1], $add[2] );
    }
    return $tabs;
}

/** Called by a module to show its settings under Settings > Consent. */
function register_tab( $id, $label, $render ) {
    tabs( array( $id, $label, $render ) );
}

/** URL of a tab on the settings page. */
function tab_url( $tab = '' ) {
    return admin_url( 'options-general.php?page=' . PAGE . ( $tab ? '&tab=' . $tab : '' ) );
}

/*
 * Consent state shared by the modules. The visitor's choice is kept in the first-party cookie hiperlink_consent as
 * "<revision>.<analytics 0|1><marketing 0|1>", for example "1.10". A choice made under an older revision counts as no
 * choice, so raising the revision asks everyone again.
 */

/** Banner settings with their defaults; the Google tag module reads the categories and the revision from them too. */
function banner_settings() {
    $defaults = array(
        'cats'   => array( 'analytics', 'marketing' ),
        'days'   => 180,
        'always' => 0,
        'rev'    => 1,
        'texts'  => array(),
        'stats'  => 0,
        'cmp'    => 'own',
        'colors' => array(),
        'button' => 0,
    );
    $saved = get_option( BANNER_OPTION, array() );
    $s     = array_merge( $defaults, is_array( $saved ) ? array_intersect_key( $saved, $defaults ) : array() );
    $s['cmp']   = 'google' === $s['cmp'] ? 'google' : 'own';
    $s['cats']  = 'google' === $s['cmp'] ? $defaults['cats'] : array_values( array_intersect( array( 'analytics', 'marketing' ), (array) $s['cats'] ) );
    $s['days']  = max( 1, min( 395, (int) $s['days'] ) );
    $s['rev']   = max( 1, (int) $s['rev'] );
    $s['texts']  = is_array( $s['texts'] ) ? $s['texts'] : array();
    $s['colors'] = is_array( $s['colors'] ) ? $s['colors'] : array();
    return $s;
}

/**
 * Whether Google's consent message (Funding Choices, the AdSense privacy message, an IAB TCF CMP) asks visitors instead
 * of this plugin's banner. Then no banner of ours is shown, the Google tag gets Consent Mode defaults only for the
 * regions where Google's message asks, and the scripts and embeds that wait for consent follow the visitor's TCF answers.
 */
function google_cmp() {
    return (bool) apply_filters( 'hiperlink_consent_google_cmp', 'google' === banner_settings()['cmp'] );
}

/**
 * One attribute of an HTML tag as written (still HTML-encoded), or null when the tag does not have it. The attributes are read left to right as a
 * browser reads them, so text such as title="set src=x" is never taken for the attribute itself, an unquoted value may
 * contain "=", and of two attributes with the same name the first counts. $tag is a whole tag or only its attributes.
 */
function tag_attribute( $tag, $name ) {
    $tag = (string) $tag;
    $pos = preg_match( '/^\s*<[a-z][a-z0-9-]*/i', $tag, $m ) ? strlen( $m[0] ) : 0;
    while ( preg_match( '/\G[\s\/]*([^\s"\'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>`]*)))?/', $tag, $m, 0, $pos ) ) {
        $pos += strlen( $m[0] );
        if ( 0 === strcasecmp( $m[1], $name ) ) {
            return ( $m[2] ?? '' ) . ( $m[3] ?? '' ) . ( $m[4] ?? '' );
        }
    }
    return null;
}

/** Consent categories the visitor can allow (necessary cookies are always on and not listed). */
function categories() {
    return banner_settings()['cats'];
}

/** Whether something on this page waits for consent: a Google tag, a blocked script, or another plugin (filter). */
function consent_needed() {
    return (bool) apply_filters( 'hiperlink_consent_needed', false );
}

/*
 * Quiet mode (javni-dodaci/README.md, "Tihi način / quiet mode"): with Hiperlink Security's "Hide footprints" module or
 * define( 'HIPERLINK_QUIET', true ), every public name (ids, classes, attributes, the cookie, events, script handles,
 * the REST route) becomes a name made from this site's salt, and consent.js and banner.css are served as copies from
 * uploads/ with those names written in, so visitors and scanners find no name or path of this plugin.
 */

/** Quiet mode: the constant, then the filter, then the option Hiperlink Security sets. Never a database query. */
function quiet() {
    if ( defined( 'HIPERLINK_QUIET' ) ) {
        return (bool) HIPERLINK_QUIET;
    }
    $all = wp_load_alloptions();
    $on  = ! empty( $all['hiperlink_quiet'] );
    return did_action( 'plugins_loaded' ) ? (bool) apply_filters( 'hiperlink_quiet', $on ) : $on;
}

/** A public name in quiet mode: 6 characters, a letter (a-p) first, then hex; the same on every request, different on every site. */
function quiet_name( $purpose ) {
    $h = hash_hmac( 'sha256', 'hiperlink-quiet|' . $purpose, wp_salt( 'auth' ) );
    return chr( 97 + hexdec( $h[0] ) ) . substr( $h, 1, 5 );
}

/** A public name: the fixed one, or in quiet mode this site's name for it. Attributes keep their data- prefix. */
function name( $fixed ) {
    if ( ! quiet() ) {
        return $fixed;
    }
    return 0 === strpos( $fixed, 'data-' ) ? 'data-' . quiet_name( 'consent|' . $fixed ) : quiet_name( 'consent|' . $fixed );
}

/** The rest of quiet mode (names list, copies, cleanup): loaded when a page is built in quiet mode, and in the dashboard. */
function load_quiet() {
    require_once __DIR__ . '/includes/quiet.php';
}
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || quiet() ) {
    load_quiet();
}

/*
 * Options read on every front-end request (the module choice and each module's settings) exist autoloaded and tiny, so
 * a site that is not set up makes no database query for them. They are created on activation (on every site for a
 * network activation), for each new site of a network where the plugin is active, and otherwise once, on the first
 * request that finds them missing among the autoloaded options (a subsite never opened in the dashboard, an update
 * without reactivation). Existing values are never changed.
 */

/** Names of the options read on every request: name => value when it is created. */
function autoload_options() {
    $options = array();
    $choice  = array();
    foreach ( modules() as $id => $module ) {
        $choice[ $id ]                            = $module['default'] ? 1 : 0;
        $options[ 'hiperlink_consent_' . $id ] = array();
    }
    return array( MODULES_OPTION => $choice ) + $options;
}

function ensure_options() {
    foreach ( autoload_options() as $name => $value ) {
        if ( ! add_option( $name, $value, '', true ) && function_exists( 'wp_set_option_autoload' ) ) {
            // It exists but is not autoloaded (saved by other means): autoload it, so it is not a query on each request.
            wp_set_option_autoload( $name, true );
        }
    }
}

/** Whether every option read on each request is among the autoloaded ones (no query: they are loaded already). */
function options_ready() {
    $loaded = wp_load_alloptions();
    foreach ( array_keys( autoload_options() ) as $name ) {
        if ( ! isset( $loaded[ $name ] ) ) {
            return false;
        }
    }
    return true;
}

/**
 * On activation; with a network activation on the network's sites (the first 1000, so a large network does not time
 * out; the others create their options on their first request).
 */
function activate( $network_wide = false ) {
    if ( $network_wide && is_multisite() ) {
        foreach ( get_sites( array( 'fields' => 'ids', 'number' => 1000 ) ) as $site_id ) {
            switch_to_blog( $site_id );
            ensure_options();
            restore_current_blog();
        }
        return;
    }
    ensure_options();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );

/** A new site of a network where the plugin is network-active. */
function initialize_site( $site ) {
    if ( isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ plugin_basename( __FILE__ ) ] ) ) {
        switch_to_blog( (int) $site->blog_id );
        ensure_options();
        restore_current_blog();
    }
}
add_action( 'wp_initialize_site', __NAMESPACE__ . '\initialize_site', 200 );

if ( ! options_ready() ) {
    ensure_options();
}

foreach ( array_keys( modules() ) as $hiperlink_consent_id ) {
    if ( module_enabled( $hiperlink_consent_id ) ) {
        require __DIR__ . '/modules/' . $hiperlink_consent_id . '/module.php';
        if ( is_admin() && is_readable( __DIR__ . '/modules/' . $hiperlink_consent_id . '/admin.php' ) ) {
            require __DIR__ . '/modules/' . $hiperlink_consent_id . '/admin.php';
        }
    }
}
unset( $hiperlink_consent_id );

// The shared look of Hiperlink plugins' settings pages (hl-admin, javni-dodaci/brand/admin-ui/), in the dashboard only.
if ( is_admin() ) {
    require_once __DIR__ . '/includes/hl-admin/ui.php';
}

/* Settings > Consent: the list of modules and a tab for each module that is on. */

function sanitize_modules( $input ) {
    $clean = array();
    foreach ( array_keys( modules() ) as $id ) {
        $clean[ $id ] = is_array( $input ) && ! empty( $input[ $id ] ) ? 1 : 0;
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_consent_modules', MODULES_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\sanitize_modules' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function add_page() {
    add_options_page( __( 'Hiperlink Consent', 'hiperlink-consent' ), __( 'Consent', 'hiperlink-consent' ), 'manage_options', PAGE, __NAMESPACE__ . '\render_page' );
}
add_action( 'admin_menu', __NAMESPACE__ . '\add_page' );

function render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $tabs = tabs();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which tab to show.
    $current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
    if ( '' !== $current && ! isset( $tabs[ $current ] ) ) {
        $current = '';
    }
    // The shared look of Hiperlink plugins (hl-admin): header with the version, the status card on the first screen.
    echo '<div class="wrap hl-admin">';
    UI\page_header(
        array(
            'title'   => get_admin_page_title(),
            'version' => VERSION,
            'links'   => array(
                array( 'https://hiperlink.digital/plugins/', __( 'Help', 'hiperlink-consent' ) ),
                array( 'https://hiperlink.digital/', 'Hiperlink Digital' ),
            ),
            'new_tab' => __( '(opens in a new tab)', 'hiperlink-consent' ),
        )
    );
    if ( '' === $current ) {
        UI\status_card( status_card_args() );
    }
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Consent sections', 'hiperlink-consent' ) . '">';
    echo '<a href="' . esc_url( tab_url() ) . '" class="nav-tab' . ( '' === $current ? ' nav-tab-active' : '' ) . '"' . ( '' === $current ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Modules', 'hiperlink-consent' ) . '</a>';
    foreach ( $tabs as $id => $tab ) {
        echo '<a href="' . esc_url( tab_url( $id ) ) . '" class="nav-tab' . ( $current === $id ? ' nav-tab-active' : '' ) . '"' . ( $current === $id ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab[0] ) . '</a>';
    }
    echo '</nav>';
    // A module's notice for the owner (the Scanner's weekly finding), here instead of on the Dashboard or other screens.
    do_action( 'hiperlink_consent_page_notices', $current );
    if ( '' !== $current ) {
        call_user_func( $tabs[ $current ][1] );
        echo '</div>';
        return;
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_modules' );
    UI\modules(
        array(
            'title'     => __( 'Modules', 'hiperlink-consent' ),
            'note'      => __( 'Each module works on its own and can be turned off. Nothing is added to your pages until you enter a Google tag ID or turn on a module that needs the banner.', 'hiperlink-consent' ),
            'prefix'    => 'hiperlink-consent-module',
            'rows'      => module_rows(),
            'advanced'  => __( 'Advanced', 'hiperlink-consent' ),
            'save'      => __( 'Save changes', 'hiperlink-consent' ),
            'save_note' => __( 'This plugin is a tool, not legal advice: you decide which texts and categories your site shows, and whether they meet the rules that apply to you.', 'hiperlink-consent' ),
        )
    );
    echo '</form></div>';
}

/** The modules as rows for the switches; a module that is on links to its tab, the rarely needed ones are under Advanced. */
function module_rows() {
    $rows = array();
    $tabs = tabs();
    foreach ( modules() as $id => $module ) {
        list( $label, $description ) = is_callable( $module['text'] ) ? call_user_func( $module['text'] ) : array( $id, '' );
        $on = module_enabled( $id );
        if ( empty( $module['settings'] ) && isset( $module['settings'] ) ) {
            $description .= ' ' . __( '(No settings.)', 'hiperlink-consent' );
        }
        $rows[ $id ] = array(
            'name'        => $label,
            'description' => $description,
            'field'       => MODULES_OPTION . '[' . $id . ']',
            'checked'     => $on,
            'link'        => $on && isset( $tabs[ $id ] ) ? array( tab_url( $id ), 'scanner' === $id ? __( 'Open', 'hiperlink-consent' ) : __( 'Settings', 'hiperlink-consent' ) ) : null,
            'advanced'    => ! empty( $module['advanced'] ),
        );
    }
    return $rows;
}

/**
 * The status card on the first screen: whether visitors see the banner and what makes it show (or what is missing),
 * and the Scanner's weekly finding while it is new.
 */
function status_card_args() {
    $banner  = module_enabled( 'banner' ) && function_exists( __NAMESPACE__ . '\Banner\banner_shown_to_visitors' );
    $tag     = module_enabled( 'google-tag' ) && function_exists( __NAMESPACE__ . '\GoogleTag\tag_id' ) ? GoogleTag\tag_id() : '';
    $badges  = array();
    $actions = array();
    if ( '' !== $tag ) {
        /* translators: %s: Google tag ID such as G-ABC123DEF4 */
        $badges[] = array( 'ok', sprintf( __( 'Google tag %s', 'hiperlink-consent' ), $tag ) );
    }
    foreach ( array( 'script-blocker' => __( 'Script blocker on', 'hiperlink-consent' ), 'embeds' => __( 'Embeds wait for consent', 'hiperlink-consent' ), 'log' => __( 'Consent log on', 'hiperlink-consent' ) ) as $id => $label ) {
        if ( module_enabled( $id ) ) {
            $badges[] = array( 'ok', $label );
        }
    }
    if ( ! module_enabled( 'banner' ) ) {
        $card = array( __( 'The banner is off', 'hiperlink-consent' ), __( 'Turn on the Cookie banner module below, or nothing asks your visitors and waiting scripts never run.', 'hiperlink-consent' ) );
    } elseif ( google_cmp() ) {
        $card = array( __( 'Google\'s consent message asks your visitors', 'hiperlink-consent' ), __( 'This banner is never shown; embeds, blocked scripts and the Google tag follow the answers given in Google\'s message.', 'hiperlink-consent' ) );
    } elseif ( $banner && Banner\banner_shown_to_visitors() ) {
        $card      = array( __( 'Visitors without a stored choice see the banner', 'hiperlink-consent' ), __( 'Nothing that waits for consent runs before the visitor allows its category.', 'hiperlink-consent' ) );
        $actions[] = array( 'url' => add_query_arg( name( 'hiperlink_consent_preview' ), '1', home_url( '/' ) ), 'label' => __( 'Preview banner', 'hiperlink-consent' ) );
        $actions[] = array( 'url' => tab_url( 'banner' ), 'label' => __( 'Banner settings', 'hiperlink-consent' ) );
    } else {
        $card = array( __( 'The banner is not shown yet', 'hiperlink-consent' ), __( 'Nothing on your pages needs consent yet. Add a Google tag ID, or turn on the Script blocker or Embeds behind consent.', 'hiperlink-consent' ) );
        if ( module_enabled( 'google-tag' ) ) {
            $actions[] = array( 'url' => tab_url( 'google-tag' ), 'label' => __( 'Add a Google tag ID', 'hiperlink-consent' ), 'primary' => true );
        }
    }
    $new = function_exists( __NAMESPACE__ . '\Scanner\alert_names' ) ? Scanner\alert_names() : '';
    if ( '' !== $new ) {
        /* translators: %s: names of services, separated by commas */
        $badges[]  = array( 'review', sprintf( __( 'New before consent: %s', 'hiperlink-consent' ), $new ) );
        $actions[] = array( 'url' => tab_url( 'scanner' ), 'label' => __( 'See the scan', 'hiperlink-consent' ) );
    }
    return array(
        'label'   => __( 'Consent status', 'hiperlink-consent' ),
        'title'   => $card[0],
        'text'    => $card[1],
        'badges'  => $badges,
        'actions' => array_slice( $actions, -2 ),
    );
}

/** The shared stylesheet loads on Settings > Consent only. */
function admin_styles( $hook ) {
    if ( 'settings_page_' . PAGE === $hook ) {
        UI\enqueue( 'hiperlink-consent-hl-admin', plugins_url( 'assets/hl-admin.css', __FILE__ ) );
    }
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\admin_styles' );

/**
 * Hiperlink Cache keeps whole pages. When it is active, saving any setting of this plugin clears it, so visitors get
 * the new tag, banner or texts at once instead of the owner having to clear it.
 */
function clear_page_cache() {
    if ( has_action( 'hiperlink_cache_clear_all' ) ) {
        do_action( 'hiperlink_cache_clear_all' );
    }
}

// Also for saves from WP-CLI or the REST API, so not only in the dashboard.
foreach ( array_keys( autoload_options() ) as $hiperlink_consent_option ) {
    add_action( 'update_option_' . $hiperlink_consent_option, __NAMESPACE__ . '\clear_page_cache', 10, 0 );
}
unset( $hiperlink_consent_option );

function action_links( $links ) {
    array_unshift( $links, '<a href="' . esc_url( tab_url() ) . '">' . esc_html__( 'Settings', 'hiperlink-consent' ) . '</a>' );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\action_links' );
