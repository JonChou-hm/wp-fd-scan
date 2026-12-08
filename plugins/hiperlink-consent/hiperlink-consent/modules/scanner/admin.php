<?php
/**
 * Scanner module: the Scanner tab under Settings > Consent, its buttons (Scan now, Hold until consent), the weekly job's
 * schedule and its notice. Loaded only in the dashboard. Nothing is requested while a screen loads: a scan runs only
 * when the owner presses Scan now, or once a week when the owner turns that on.
 */

namespace Hiperlink\Consent\Scanner;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/scan.php';

const BLOCKER_OPTION = 'hiperlink_consent_script-blocker';

function sanitize( $input ) {
    return array( 'weekly' => is_array( $input ) && ! empty( $input['weekly'] ) ? 1 : 0 );
}

function register_settings() {
    register_setting( 'hiperlink_consent_scanner', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\Consent\Scanner\sanitize', 'default' => array() ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** The weekly job exists only while the owner wants it. */
function sync_cron() {
    $next = wp_next_scheduled( CRON );
    if ( settings()['weekly'] && ! $next ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', CRON );
    } elseif ( ! settings()['weekly'] && $next ) {
        wp_clear_scheduled_hook( CRON );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\sync_cron' );

function labels() {
    return array(
        'necessary' => __( 'Necessary', 'hiperlink-consent' ),
        'analytics' => __( 'Analytics', 'hiperlink-consent' ),
        'marketing' => __( 'Marketing', 'hiperlink-consent' ),
        'none'      => __( 'No cookies, but the visitor\'s IP address reaches the service', 'hiperlink-consent' ),
        'unknown'   => __( 'Unknown: check what it does', 'hiperlink-consent' ),
    );
}

function status_labels() {
    return array(
        'loads'          => __( 'Loads for every visitor', 'hiperlink-consent' ),
        'no-js'          => __( 'A pixel for visitors without JavaScript', 'hiperlink-consent' ),
        'google-message' => __( 'Google\'s consent message decides', 'hiperlink-consent' ),
        'consent-mode'   => __( 'Loads, but Consent Mode keeps its cookies off until consent', 'hiperlink-consent' ),
        'held'           => __( 'Waits for consent', 'hiperlink-consent' ),
    );
}

/**
 * What the owner can do about one service: array( text, button ), where button is '' (none), 'hold' (add its address
 * to the Script blocker) or 'blocker' (turn the Script blocker on).
 */
function advice( $key, $row ) {
    $blocker = \Hiperlink\Consent\module_enabled( 'script-blocker' );
    if ( 'no-js' === $row['status'] ) {
        return $blocker
            ? array( __( 'Printed where the Script blocker does not look: remove this pixel in the theme or plugin that adds it.', 'hiperlink-consent' ), '' )
            : array( __( 'The Script blocker removes such pixels: turn it on.', 'hiperlink-consent' ), 'blocker' );
    }
    if ( 'loads' !== $row['status'] ) {
        return array( __( 'Nothing to do.', 'hiperlink-consent' ), '' );
    }
    if ( 'google-fonts' === $key ) {
        return array( __( 'Fonts from Google send each visitor\'s IP address to Google. Serve them from your own site instead (many themes have a setting for it).', 'hiperlink-consent' ), '' );
    }
    if ( ! worrying( $row ) ) {
        return array( __( 'Nothing to do.', 'hiperlink-consent' ), '' );
    }
    $script = in_array( 'script', $row['kinds'], true ) && ! empty( $row['hosts'] );
    switch ( $row['by'] ) {
        case 'google-tag':
            return array( __( 'Another plugin or your theme adds this Google tag without a Consent Mode default before it that denies its cookies. Enter its ID on the Google tag tab and stop the other code from adding it.', 'hiperlink-consent' ), '' );
        case 'google-message':
            return array( __( 'In the EEA, AdSense needs Google\'s consent message or another consent platform certified by Google: choose Google\'s consent message on the Banner tab.', 'hiperlink-consent' ), '' );
        case 'banner':
            return array( __( 'The banner is not shown on this page, so this is not held. It is held once something on the page waits for consent.', 'hiperlink-consent' ), '' );
        case 'embeds':
            if ( ! \Hiperlink\Consent\module_enabled( 'embeds' ) ) {
                return array( __( 'Turn on the Embeds behind consent module.', 'hiperlink-consent' ), '' );
            }
            return array( __( 'It is not in post content, so Embeds behind consent does not see it (a widget, a template or a page builder).', 'hiperlink-consent' ), $script ? 'hold' : '' );
        case 'blocker':
            return $blocker
                ? array( __( 'Printed where the Script blocker does not look (post content, a block or a template), or loaded from a plugin\'s own script file: add that file\'s address on the Script blocker tab.', 'hiperlink-consent' ), '' )
                : array( __( 'The Script blocker knows this one: turn it on.', 'hiperlink-consent' ), 'blocker' );
    }
    if ( $script ) {
        return array( __( 'Hold it until consent: the button adds its address to the Script blocker.', 'hiperlink-consent' ), 'hold' );
    }
    return array( __( 'If it sets cookies or follows visitors, remove it or ask its provider for a version without cookies.', 'hiperlink-consent' ), '' );
}

function check_request( $action ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-consent' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( $action );
}

/** Scan now. */
function handle_scan() {
    check_request( 'hiperlink_consent_scan' );
    run_scan( false );
    wp_safe_redirect( add_query_arg( 'scanned', '1', \Hiperlink\Consent\tab_url( 'scanner' ) ) );
    exit;
}
add_action( 'admin_post_hiperlink_consent_scan', __NAMESPACE__ . '\handle_scan' );

/**
 * Hold until consent: adds a host from the last scan to the Script blocker's own list with the chosen category and
 * turns the Script blocker on (the button says so). Without a host it only turns the Script blocker on.
 */
function handle_hold() {
    check_request( 'hiperlink_consent_scan_hold' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check_request().
    $host = isset( $_POST['host'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['host'] ) ) ) : '';
    $cat  = isset( $_POST['cat'] ) && 'analytics' === sanitize_key( wp_unslash( $_POST['cat'] ) ) ? 'analytics' : 'marketing';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $scan  = last_scan();
    $found = false;
    foreach ( $scan ? $scan['services'] : array() as $row ) {
        $found = $found || in_array( $host, (array) $row['hosts'], true );
    }
    $done = '';
    if ( '' !== $host && $found && preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $host ) ) {
        $saved = get_option( BLOCKER_OPTION, array() );
        $extra = is_array( $saved ) && isset( $saved['extra'] ) && is_array( $saved['extra'] ) ? $saved['extra'] : array();
        if ( ! isset( $extra[ $host ] ) && count( $extra ) < 50 ) {
            $extra[ $host ] = $cat;
        }
        update_option( BLOCKER_OPTION, array( 'extra' => $extra ) );
        $done = $host;
    } elseif ( '' !== $host ) {
        wp_die( esc_html__( 'That address was not found in the last scan.', 'hiperlink-consent' ), '', array( 'response' => 400 ) );
    }
    if ( ! \Hiperlink\Consent\module_enabled( 'script-blocker' ) ) {
        // Every module as it is now (also those still on their default), with the Script blocker on.
        $modules = array();
        foreach ( array_keys( \Hiperlink\Consent\modules() ) as $id ) {
            $modules[ $id ] = \Hiperlink\Consent\module_enabled( $id ) ? 1 : 0;
        }
        $modules['script-blocker'] = 1;
        update_option( \Hiperlink\Consent\MODULES_OPTION, $modules );
    }
    wp_safe_redirect( add_query_arg( 'held', '' === $done ? 'blocker' : rawurlencode( $done ), \Hiperlink\Consent\tab_url( 'scanner' ) ) );
    exit;
}
add_action( 'admin_post_hiperlink_consent_scan_hold', __NAMESPACE__ . '\handle_hold' );

/**
 * After a weekly scan found something new that loads before consent, the owner hears it only on this plugin's own
 * screens (Filip, 26. 11. 2026: setup reminders stay off the Dashboard and other screens): one inline notice on
 * Settings > Consent above every tab but the Scanner's (which shows the scan itself), and a line in the plugin's row on
 * the Plugins screen. Both go away once the Scanner tab is opened.
 */
function alert_names() {
    $scan = current_user_can( 'manage_options' ) ? last_scan() : null;
    return $scan && ! empty( $scan['alert'] ) ? implode( ', ', array_map( 'strval', $scan['alert'] ) ) : '';
}

function notice( $tab = '' ) {
    // The first screen shows it in the status card, the Scanner tab shows the scan itself.
    $names = in_array( $tab, array( '', 'scanner' ), true ) ? '' : alert_names();
    if ( '' === $names ) {
        return;
    }
    echo '<div class="notice notice-warning inline"><p>';
    /* translators: %s: names of services, separated by commas */
    echo esc_html( sprintf( __( 'The weekly scan found something new that loads before visitors agree: %s.', 'hiperlink-consent' ), $names ) );
    echo ' <a href="' . esc_url( \Hiperlink\Consent\tab_url( 'scanner' ) ) . '">' . esc_html__( 'See the scan', 'hiperlink-consent' ) . '</a></p></div>';
}
add_action( 'hiperlink_consent_page_notices', __NAMESPACE__ . '\notice' );

function row_meta( $links, $file ) {
    $names = plugin_basename( dirname( __DIR__, 2 ) . '/hiperlink-consent.php' ) === $file ? alert_names() : '';
    if ( '' !== $names ) {
        /* translators: %s: names of services, separated by commas */
        $links[] = '<a href="' . esc_url( \Hiperlink\Consent\tab_url( 'scanner' ) ) . '"><strong>' . esc_html( sprintf( __( 'Scanner: new before consent: %s', 'hiperlink-consent' ), $names ) ) . '</strong></a>';
    }
    return $links;
}
add_filter( 'plugin_row_meta', __NAMESPACE__ . '\row_meta', 10, 2 );

/** The cookies of this site in the administrator's own browser, read by a few lines of script on the Scanner tab. */
function enqueue( $hook ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses whether the tab's script is needed.
    if ( 'settings_page_' . \Hiperlink\Consent\PAGE !== $hook || ! isset( $_GET['tab'] ) || 'scanner' !== $_GET['tab'] ) {
        return;
    }
    wp_register_script( 'hiperlink-consent-scanner', false, array(), \Hiperlink\Consent\VERSION, array( 'in_footer' => true ) );
    wp_enqueue_script( 'hiperlink-consent-scanner' );
    wp_add_inline_script( 'hiperlink-consent-scanner', browser_script() );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\enqueue' );

function browser_script() {
    $data = array(
        'table'  => cookie_table(),
        'labels' => labels(),
        'none'   => __( 'Your browser has no cookies of this site that a script can read.', 'hiperlink-consent' ),
    );
    return 'window.hiperlinkConsentScan=' . wp_json_encode( $data ) . ';'
        . '(function(d,s){var b=d.getElementById("hiperlink-consent-browser-cookies");if(!b){return;}'
        . 'var n=d.cookie.split(/;\s*/).map(function(c){return c.split("=")[0];}).filter(Boolean),k=Object.keys(s.table);'
        . 'if(!n.length){var r=b.insertRow(),c=r.insertCell();c.colSpan=3;c.textContent=s.none;return;}'
        . 'n.forEach(function(x){var m=k.filter(function(p){return 0===x.indexOf(p);})[0],v=m?s.table[m]:["","unknown"],r=b.insertRow();'
        . '[x,v[0],s.labels[v[1]]].forEach(function(t){r.insertCell().textContent=t;});});}(document,window.hiperlinkConsentScan));';
}

function date_time( $time ) {
    return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $time );
}

/**
 * The message after Hold until consent redirects back to this tab (?held=<address> or ?held=blocker). Display only:
 * nothing is changed from the query string, the change itself was made by handle_hold() after its nonce check.
 */
function render_held_notice() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a message after a redirect, display only.
    if ( ! isset( $_GET['held'] ) ) {
        return;
    }
    $held = sanitize_text_field( wp_unslash( $_GET['held'] ) );
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    echo '<div class="notice notice-success inline"><p>' . esc_html(
        'blocker' === $held
            ? __( 'The Script blocker is on. Scan again to check.', 'hiperlink-consent' )
            /* translators: %s: address of a server, such as stats.example.com */
            : sprintf( __( '%s was added to the Script blocker, which is on. Scan again to check.', 'hiperlink-consent' ), $held )
    ) . '</p></div>';
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $scan = last_scan();
    if ( $scan && ! empty( $scan['alert'] ) ) {
        // Seen: the dashboard notice goes away.
        $scan['alert'] = array();
        update_option( SCAN_OPTION, $scan, false );
    }
    render_held_notice();
    echo '<p>' . esc_html__( 'The scan loads a few pages of your site the way a new visitor sees them, without cookies, and lists what comes from other services: scripts, embeds, pixels, fonts and the cookies the pages set. Each one gets a suggested category and what happens before the visitor agrees. Nothing is sent anywhere else.', 'hiperlink-consent' ) . '</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
    wp_nonce_field( 'hiperlink_consent_scan' );
    echo '<input type="hidden" name="action" value="hiperlink_consent_scan"><button type="submit" class="button button-primary">' . esc_html__( 'Scan now', 'hiperlink-consent' ) . '</button> ';
    if ( $scan ) {
        /* translators: %s: date and time of the scan */
        echo esc_html( sprintf( $scan['auto'] ? __( 'Last scan: %s (weekly).', 'hiperlink-consent' ) : __( 'Last scan: %s.', 'hiperlink-consent' ), date_time( $scan['time'] ) ) );
    } else {
        echo esc_html__( 'Not scanned yet.', 'hiperlink-consent' );
    }
    echo '</p></form>';
    if ( $scan ) {
        render_scan( $scan );
    }
    echo '<h2>' . esc_html__( 'Cookies in your browser', 'hiperlink-consent' ) . '</h2>';
    echo '<p>' . esc_html__( 'Cookies of this site that your own browser has now, including those from your earlier visits and choices. Cookies that only the server can read are not listed.', 'hiperlink-consent' ) . '</p>';
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Cookie', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Service', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Suggested category', 'hiperlink-consent' ) . '</th></tr></thead><tbody id="hiperlink-consent-browser-cookies"></tbody></table>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_consent_scanner' );
    echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Weekly scan', 'hiperlink-consent' ) . '</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr( OPTION ) . '[weekly]" value="1"' . checked( settings()['weekly'], 1, false ) . '> ' . esc_html__( 'Scan once a week and show on this page and on the Plugins screen when something new loads before consent', 'hiperlink-consent' ) . '</label>';
    echo '</td></tr></tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-consent' ) );
    echo '</form>';
    echo '<p><strong>' . esc_html__( 'Limits', 'hiperlink-consent' ) . '</strong></p><ul class="ul-disc">';
    echo '<li>' . esc_html__( 'Scripts run in the visitor\'s browser, not in the scan: a tracker that another script adds later, and the cookies scripts set, are found only through the scripts that load them. The list of your browser\'s cookies shows those.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'Up to four pages are scanned: the home page, the newest post, the privacy policy and the shop. Pages with their own trackers (a landing page, a form) are not.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'A firewall or Cloudflare can stop your site from loading its own pages; the scan then shows the error.', 'hiperlink-consent' ) . '</li>';
    echo '<li>' . esc_html__( 'Categories are suggestions. You decide, and the rules that apply to you decide, what needs consent.', 'hiperlink-consent' ) . '</li>';
    echo '</ul>';
}

function render_scan( $scan ) {
    $labels   = labels();
    $statuses = status_labels();
    echo '<ul class="ul-disc">';
    foreach ( $scan['pages'] as $page ) {
        if ( 200 === (int) $page['code'] ) {
            /* translators: %s: address of a page */
            $text = sprintf( __( '%s: scanned', 'hiperlink-consent' ), $page['url'] );
        } elseif ( $page['code'] ) {
            /* translators: 1: address of a page, 2: HTTP status code */
            $text = sprintf( __( '%1$s: not scanned, the site answered with HTTP %2$d', 'hiperlink-consent' ), $page['url'], (int) $page['code'] );
        } else {
            /* translators: 1: address of a page, 2: error message */
            $text = sprintf( __( '%1$s: not scanned (%2$s)', 'hiperlink-consent' ), $page['url'], $page['error'] );
        }
        echo '<li>' . esc_html( $text ) . '</li>';
    }
    echo '</ul>';
    echo '<h2>' . esc_html__( 'Services on your pages', 'hiperlink-consent' ) . '</h2>';
    if ( ! $scan['services'] ) {
        echo '<p>' . esc_html__( 'Nothing from other services was found.', 'hiperlink-consent' ) . '</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Service', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Suggested category', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Before consent', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'What to do', 'hiperlink-consent' ) . '</th></tr></thead><tbody>';
        foreach ( $scan['services'] as $key => $row ) {
            list( $text, $button ) = advice( $key, $row );
            echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong>';
            if ( $row['hosts'] ) {
                echo '<br><code>' . esc_html( implode( ', ', $row['hosts'] ) ) . '</code>';
            }
            echo '</td><td>' . esc_html( $labels[ $row['cat'] ] ?? $row['cat'] ) . '</td>';
            echo '<td>' . ( worrying( $row ) ? '<strong>' . esc_html( $statuses[ $row['status'] ] ) . '</strong>' : esc_html( $statuses[ $row['status'] ] ) ) . '</td><td>' . esc_html( $text );
            if ( $button ) {
                render_hold( 'hold' === $button ? $row['hosts'][0] : '', 'analytics' === $row['cat'] ? 'analytics' : 'marketing' );
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<h2>' . esc_html__( 'Cookies the pages set', 'hiperlink-consent' ) . '</h2>';
    if ( ! $scan['cookies'] ) {
        echo '<p>' . esc_html__( 'The scanned pages set no cookies for a new visitor.', 'hiperlink-consent' ) . '</p>';
        return;
    }
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Cookie', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Service', 'hiperlink-consent' ) . '</th><th scope="col">' . esc_html__( 'Suggested category', 'hiperlink-consent' ) . '</th></tr></thead><tbody>';
    foreach ( $scan['cookies'] as $name => $cookie ) {
        $flag = in_array( $cookie['cat'], array( 'analytics', 'marketing' ), true );
        echo '<tr><td><code>' . esc_html( (string) $name ) . '</code></td><td>' . esc_html( $cookie['service'] ) . '</td><td>' . esc_html( $labels[ $cookie['cat'] ] ?? $cookie['cat'] );
        if ( $flag ) {
            echo '<br><strong>' . esc_html__( 'Set by your server before the visitor agrees.', 'hiperlink-consent' ) . '</strong>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}

/** Hold until consent (an address, with a category to choose) or Turn on the Script blocker (no address). */
function render_hold( $host, $cat ) {
    static $n = 0;
    $n++;
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">';
    wp_nonce_field( 'hiperlink_consent_scan_hold' );
    echo '<input type="hidden" name="action" value="hiperlink_consent_scan_hold"><input type="hidden" name="host" value="' . esc_attr( $host ) . '">';
    if ( '' !== $host ) {
        $id = 'hiperlink-consent-hold-' . $n;
        echo '<label for="' . esc_attr( $id ) . '" class="screen-reader-text">' . esc_html__( 'Category', 'hiperlink-consent' ) . '</label><select id="' . esc_attr( $id ) . '" name="cat">';
        foreach ( array( 'analytics', 'marketing' ) as $option ) {
            echo '<option value="' . esc_attr( $option ) . '"' . ( $option === $cat ? ' selected' : '' ) . '>' . esc_html( labels()[ $option ] ) . '</option>';
        }
        echo '</select> ';
    }
    $label = '' !== $host
        ? ( \Hiperlink\Consent\module_enabled( 'script-blocker' ) ? __( 'Hold until consent', 'hiperlink-consent' ) : __( 'Hold until consent (turns on the Script blocker)', 'hiperlink-consent' ) )
        : __( 'Turn on the Script blocker', 'hiperlink-consent' );
    echo '<button type="submit" class="button button-small">' . esc_html( $label ) . '</button></form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\Consent\register_tab( 'scanner', __( 'Scanner', 'hiperlink-consent' ), __NAMESPACE__ . '\render_tab' );
} );
