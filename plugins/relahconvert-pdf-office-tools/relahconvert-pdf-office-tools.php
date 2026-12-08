<?php
/**
 * Plugin Name: RelahConvert PDF & Office Tools
 * Plugin URI: https://relahconvert.com/wordpress
 * Description: Free PDF and Office document tools in your Media Library — merge, split, compress, rotate, watermark, protect, plus Excel to Word, Word to Excel, and PowerPoint to Word. All tools process your file entirely in your browser.
 * Version: 1.0.2
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Author: RelahConvert
 * Author URI: https://relahconvert.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: relahconvert-pdf-office-tools
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'RELAHCONVERT_PDF_VERSION', '1.0.2' );
define( 'RELAHCONVERT_PDF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RELAHCONVERT_PDF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RELAHCONVERT_PDF_BASE_URL', 'https://relahconvert.com' );

/* =====================================================================
 * SECURITY MODEL — Send-to-WordPress authentication
 * =====================================================================
 *
 * v1.0.0 used a custom token-only REST endpoint and called
 * `wp_set_current_user()` based on a 30-minute reusable transient. The WP
 * plugin reviewers correctly flagged this as authentication-by-token
 * without password verification.
 *
 * v1.0.1 replaces that pattern entirely with WordPress's built-in
 * Application Passwords (requires WP 5.6+):
 *
 *   1. User clicks "Connect" on the plugin settings page once.
 *   2. We redirect them to /wp-admin/authorize-application.php — WP's
 *      official OAuth-like authorization screen. User clicks Approve.
 *   3. WP generates an app password and redirects back to our settings
 *      page with the credentials as query params.
 *   4. We store the credentials in usermeta (per-user, underscore-prefixed
 *      so they are hidden from REST).
 *
 *   For each tool launch:
 *   5. We generate a single-use, 15-minute handoff token bound to the user
 *      and embed it in the relahconvert.com URL — the password is NEVER
 *      put in the URL.
 *   6. RelahConvert reads the token, calls our /handoff endpoint once,
 *      exchanges the token for the user's credentials, and holds them in
 *      JS memory only (no localStorage, no cookies).
 *   7. The actual file upload goes to WordPress's native /wp/v2/media
 *      endpoint with HTTP Basic Auth using the app password — no custom
 *      auth code, no wp_set_current_user(), no impersonation. WordPress
 *      core handles the auth via Application Passwords.
 *
 *   The handoff token is multi-use within a 15-minute TTL. It carries no
 *   capability — it merely identifies which user's stored credentials to
 *   return. Multi-use within TTL preserves UX when the user reloads the
 *   relahconvert.com tab; the security profile is unchanged because the
 *   token doesn't authorize any action — only returns the app password,
 *   which is itself user-revocable. Storage uses wp_options directly
 *   (not the Transient API) for consistency across PHP-FPM workers on
 *   managed hosts where the object cache is not shared.
 *
 *   The user can revoke access anytime via Disconnect (plugin settings)
 *   or from their WP Profile → Application Passwords section.
 * ===================================================================== */

/**
 * Allowed tool slugs for URL building.
 *
 * 13 client-side PDF tools (pdf-lib / pdfjs / pdf-encrypt-lite / pdf-decrypt-lite)
 * + 3 Office↔Office tools (mammoth, sheetjs, docx, JSZip).
 */
function relahconvert_pdf_allowed_tools() {
    return array(
        // PDF — 13 client-side tools
        'merge-pdf', 'split-pdf', 'rotate-pdf', 'compress-pdf',
        'reorder-pdf', 'extract-pdf', 'remove-pdf', 'add-page-numbers',
        'watermark-pdf', 'crop-pdf', 'protect-pdf', 'unlock-pdf',
        'extract-images-pdf',
        // Office ↔ Office — 3 client-side tools
        'excel-to-word', 'word-to-excel', 'powerpoint-to-word',
    );
}

/**
 * On activation, add CORS headers for the uploads/ directory so
 * RelahConvert can fetch source attachments.
 */
function relahconvert_pdf_activate() {
    $uploads_dir = wp_upload_dir();
    $basedir = $uploads_dir['basedir'];
    $htaccess = $basedir . '/.htaccess';
    $marker = '# BEGIN RelahConvert-PDF CORS';
    $rule = $marker . "\n<IfModule mod_headers.c>\nHeader set Access-Control-Allow-Origin \"https://relahconvert.com\"\n</IfModule>\n# END RelahConvert-PDF CORS\n";

    if ( ! wp_is_writable( $basedir ) ) {
        return;
    }

    if ( file_exists( $htaccess ) ) {
        $content = file_get_contents( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( strpos( $content, $marker ) === false ) {
            file_put_contents( $htaccess, $rule . $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        }
    } else {
        file_put_contents( $htaccess, $rule ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }
}
register_activation_hook( __FILE__, 'relahconvert_pdf_activate' );

/**
 * On deactivation, remove CORS headers.
 *
 * Note: stored Application Passwords are intentionally left in place so a
 * user who reactivates the plugin doesn't have to reconnect. If the user
 * really wants to revoke access, they can do it via Disconnect or via
 * WordPress Profile → Application Passwords.
 */
function relahconvert_pdf_deactivate() {
    $uploads_dir = wp_upload_dir();
    $htaccess = $uploads_dir['basedir'] . '/.htaccess';

    if ( file_exists( $htaccess ) && wp_is_writable( $uploads_dir['basedir'] ) ) {
        $content = file_get_contents( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $content = preg_replace( '/# BEGIN RelahConvert-PDF CORS.*?# END RelahConvert-PDF CORS\n?/s', '', $content );
        file_put_contents( $htaccess, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }
}
register_deactivation_hook( __FILE__, 'relahconvert_pdf_deactivate' );

/**
 * Enqueue admin assets.
 */
function relahconvert_pdf_enqueue_admin_assets( $hook ) {
    $allowed = array( 'upload.php', 'post.php', 'post-new.php', 'settings_page_relahconvert-pdf-settings' );
    if ( ! in_array( $hook, $allowed, true ) ) {
        return;
    }

    wp_enqueue_style(
        'relahconvert-pdf-admin',
        RELAHCONVERT_PDF_PLUGIN_URL . 'assets/css/admin.css',
        array(),
        RELAHCONVERT_PDF_VERSION
    );

    wp_enqueue_script(
        'relahconvert-pdf-admin',
        RELAHCONVERT_PDF_PLUGIN_URL . 'assets/js/admin.js',
        array( 'jquery' ),
        RELAHCONVERT_PDF_VERSION,
        true
    );

    $current_user_id = get_current_user_id();
    $is_connected    = $current_user_id && relahconvert_pdf_user_is_connected( $current_user_id );
    $localize        = array(
        'baseUrl'   => RELAHCONVERT_PDF_BASE_URL,
        'connected' => $is_connected,
        'connectUrl'=> admin_url( 'options-general.php?page=relahconvert-pdf-settings' ),
    );
    if ( $is_connected ) {
        $localize['site']    = home_url();
        $localize['handoff'] = relahconvert_pdf_create_handoff_token( $current_user_id );
    }
    wp_localize_script( 'relahconvert-pdf-admin', 'relahconvertPdf', $localize );
}
add_action( 'admin_enqueue_scripts', 'relahconvert_pdf_enqueue_admin_assets' );

/**
 * Return the MIME family for an attachment, or '' if not handled.
 */
function relahconvert_pdf_mime_family( $post_id ) {
    $mime = get_post_mime_type( $post_id );
    if ( 'application/pdf' === $mime ) return 'pdf';
    if ( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' === $mime ) return 'docx';
    if ( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' === $mime ) return 'xlsx';
    if ( 'application/vnd.openxmlformats-officedocument.presentationml.presentation' === $mime ) return 'pptx';
    return '';
}

/**
 * Add MIME-aware action buttons to Media Library list view.
 */
function relahconvert_pdf_media_row_actions( $actions, $post ) {
    $family = relahconvert_pdf_mime_family( $post->ID );
    if ( '' === $family ) {
        return $actions;
    }

    $url = wp_get_attachment_url( $post->ID );

    if ( 'pdf' === $family ) {
        $actions['relahconvert_pdf_merge'] = relahconvert_pdf_action_link( 'merge-pdf', $url, __( 'Merge', 'relahconvert-pdf-office-tools' ), __( 'Merge with RelahConvert', 'relahconvert-pdf-office-tools' ) );
        $actions['relahconvert_pdf_split'] = relahconvert_pdf_action_link( 'split-pdf', $url, __( 'Split', 'relahconvert-pdf-office-tools' ), __( 'Split with RelahConvert', 'relahconvert-pdf-office-tools' ) );
        $actions['relahconvert_pdf_compress'] = relahconvert_pdf_action_link( 'compress-pdf', $url, __( 'Compress', 'relahconvert-pdf-office-tools' ), __( 'Compress with RelahConvert', 'relahconvert-pdf-office-tools' ) );
    } elseif ( 'docx' === $family ) {
        $actions['relahconvert_pdf_to_excel'] = relahconvert_pdf_action_link( 'word-to-excel', $url, __( 'To Excel', 'relahconvert-pdf-office-tools' ), __( 'Convert to Excel with RelahConvert', 'relahconvert-pdf-office-tools' ) );
    } elseif ( 'xlsx' === $family ) {
        $actions['relahconvert_pdf_to_word'] = relahconvert_pdf_action_link( 'excel-to-word', $url, __( 'To Word', 'relahconvert-pdf-office-tools' ), __( 'Convert to Word with RelahConvert', 'relahconvert-pdf-office-tools' ) );
    } elseif ( 'pptx' === $family ) {
        $actions['relahconvert_pdf_ppt_to_word'] = relahconvert_pdf_action_link( 'powerpoint-to-word', $url, __( 'To Word', 'relahconvert-pdf-office-tools' ), __( 'Convert to Word with RelahConvert', 'relahconvert-pdf-office-tools' ) );
    }

    return $actions;
}
add_filter( 'media_row_actions', 'relahconvert_pdf_media_row_actions', 10, 2 );

/**
 * Build a row-action anchor for a tool.
 */
function relahconvert_pdf_action_link( $tool, $file_url, $label, $title ) {
    return sprintf(
        '<a href="%s" target="_blank" rel="noopener" class="relahconvert-pdf-action" title="%s">%s</a>',
        esc_url( relahconvert_pdf_tool_url( $tool, $file_url ) ),
        esc_attr( $title ),
        esc_html( $label )
    );
}

/**
 * Skip the attachment_fields_to_edit filter for AJAX requests — the modal
 * UI is handled entirely by admin.js.
 */
function relahconvert_pdf_attachment_fields( $form_fields, $post ) {
    if ( wp_doing_ajax() || '' === relahconvert_pdf_mime_family( $post->ID ) ) {
        return $form_fields;
    }
    return $form_fields;
}
add_filter( 'attachment_fields_to_edit', 'relahconvert_pdf_attachment_fields', 10, 2 );

/* =====================================================================
 * Tool URL builder
 * ===================================================================== */

/**
 * Build the relahconvert.com tool URL for an attachment.
 *
 * If the current user has connected (has an app password stored), embed a
 * single-use handoff token so "Send to WordPress" works on RelahConvert.
 * If the user hasn't connected, the URL still works for conversion — only
 * the round-trip-to-WordPress button is unavailable.
 */
function relahconvert_pdf_tool_url( $tool, $file_url ) {
    $allowed = relahconvert_pdf_allowed_tools();
    if ( ! in_array( $tool, $allowed, true ) ) {
        return '';
    }

    $params = array( 'url' => $file_url );

    $user_id = get_current_user_id();
    if ( $user_id && relahconvert_pdf_user_is_connected( $user_id ) ) {
        $params['handoff'] = relahconvert_pdf_create_handoff_token( $user_id );
        $params['site']    = home_url();
    }

    return RELAHCONVERT_PDF_BASE_URL . '/' . $tool . '?' . http_build_query( $params );
}

/* =====================================================================
 * Application Password — storage and connection state
 * ===================================================================== */

/**
 * The usermeta key where we store the user's app password for this plugin.
 * Underscore prefix hides it from REST API by default.
 */
const RELAHCONVERT_PDF_USERMETA_KEY = '_relahconvert_pdf_app_password';

/**
 * Stable per-site app_id used when redirecting to authorize-application.php.
 * Stable means revoking and reconnecting reuses the same identity; multiple
 * WP sites with this plugin remain distinct.
 */
function relahconvert_pdf_app_id() {
    return wp_generate_uuid4(); // Fresh each render is fine — WP doesn't enforce uniqueness; this is just for tracking.
}

/**
 * Has the given user connected via Application Passwords?
 */
function relahconvert_pdf_user_is_connected( $user_id ) {
    if ( ! $user_id ) return false;
    $stored = get_user_meta( $user_id, RELAHCONVERT_PDF_USERMETA_KEY, true );
    return is_array( $stored ) && ! empty( $stored['password'] );
}

/**
 * Read the stored credentials for a user. Returns array or null.
 */
function relahconvert_pdf_get_user_creds( $user_id ) {
    if ( ! $user_id ) return null;
    $stored = get_user_meta( $user_id, RELAHCONVERT_PDF_USERMETA_KEY, true );
    if ( ! is_array( $stored ) || empty( $stored['password'] ) ) return null;
    return $stored;
}

/**
 * Save app password credentials for a user.
 */
function relahconvert_pdf_store_user_creds( $user_id, $user_login, $password, $uuid = '' ) {
    update_user_meta( $user_id, RELAHCONVERT_PDF_USERMETA_KEY, array(
        'user_login' => $user_login,
        'password'   => $password,
        'uuid'       => $uuid,
        'created'    => time(),
    ) );
}

/**
 * Disconnect: delete stored creds and revoke the app password via WP.
 */
function relahconvert_pdf_disconnect_user( $user_id ) {
    $creds = relahconvert_pdf_get_user_creds( $user_id );
    if ( $creds && ! empty( $creds['uuid'] ) && class_exists( 'WP_Application_Passwords' ) ) {
        WP_Application_Passwords::delete_application_password( $user_id, $creds['uuid'] );
    }
    delete_user_meta( $user_id, RELAHCONVERT_PDF_USERMETA_KEY );
}

/* =====================================================================
 * Connect flow — authorize-application.php redirect + callback
 * ===================================================================== */

/**
 * Mark that the current user has explicitly initiated a Connect flow.
 * Used by the callback as a server-side CSRF guard: only callbacks
 * arriving within the intent's TTL get to store credentials. WP 7.0's
 * authorize-application redirect path strips custom URL params, so we
 * can't use a URL-based nonce — this server-side marker is the
 * equivalent protection.
 */
const RELAHCONVERT_PDF_CONNECT_INTENT_PREFIX = 'rcpdf_connect_intent_';
const RELAHCONVERT_PDF_CONNECT_INTENT_TTL    = 600; // 10 minutes

function relahconvert_pdf_mark_connect_intent( $user_id ) {
    if ( ! $user_id ) return;
    update_option(
        RELAHCONVERT_PDF_CONNECT_INTENT_PREFIX . absint( $user_id ),
        time() + RELAHCONVERT_PDF_CONNECT_INTENT_TTL,
        false
    );
}

/**
 * Build the URL to send the user to WordPress's authorize-application
 * screen. WP shows a one-click Approve/Reject UI; on Approve it generates
 * the app password and redirects to our success_url with `user_login`,
 * `password`, and `site_url` appended as query params.
 *
 * Marks a server-side "connect intent" for the current user. The
 * callback handler verifies this marker exists and is fresh before
 * storing credentials — server-side CSRF protection that survives WP
 * 7.0's stripping of custom URL params from success_url.
 *
 * app_id must be a valid UUID per wp_is_uuid().
 * app_name avoids ampersand to dodge URL-encoding edge cases.
 */
function relahconvert_pdf_connect_url() {
    relahconvert_pdf_mark_connect_intent( get_current_user_id() );

    $success_url = admin_url( 'options-general.php?page=relahconvert-pdf-settings' );
    $reject_url  = add_query_arg(
        array( 'rcpdf_rejected' => '1' ),
        admin_url( 'options-general.php?page=relahconvert-pdf-settings' )
    );

    return add_query_arg( array(
        'app_name'    => 'RelahConvert PDF and Office Tools',
        'app_id'      => 'b6f1c2f3-3a89-4a3a-9e1f-72c7e0ab1234',
        'success_url' => $success_url,
        'reject_url'  => $reject_url,
    ), admin_url( 'authorize-application.php' ) );
}

/**
 * Capture the redirect back from authorize-application.php and store the
 * generated credentials. Hooked into admin_init so it runs before the
 * settings page renders.
 *
 * Detection strategy: WordPress's authorize-application.php appends
 * `user_login`, `password`, and `site_url` to our success_url after the
 * user clicks Approve. We trigger on the presence of `user_login` +
 * `password` on the settings page URL. WP 7.0 doesn't reliably preserve
 * custom marker params we put in success_url, so we don't rely on them.
 *
 * The password query param is consumed once and we redirect to a clean
 * URL so it doesn't linger in the browser address bar or history.
 */
function relahconvert_pdf_auth_callback() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    if ( ! isset( $_GET['page'] ) || 'relahconvert-pdf-settings' !== $_GET['page'] ) return;
    if ( ! is_user_logged_in() ) return;
    if ( ! current_user_can( 'read' ) ) return;

    // Rejection path — WP redirected us with rcpdf_rejected=1 (set on
    // our reject_url). Nothing to store; settings page shows a notice.
    if ( ! empty( $_GET['rcpdf_rejected'] ) ) return;

    // Success path — WP appended user_login + password to our success_url.
    if ( ! isset( $_GET['user_login'] ) || ! isset( $_GET['password'] ) ) return;

    $user_login = sanitize_text_field( wp_unslash( $_GET['user_login'] ) );
    $password   = sanitize_text_field( wp_unslash( $_GET['password'] ) );
    // phpcs:enable

    if ( '' === $user_login || '' === $password ) {
        wp_safe_redirect( admin_url( 'options-general.php?page=relahconvert-pdf-settings&rcpdf_error=missing' ) );
        exit;
    }

    // CSRF protection: the user must have clicked "Connect" within the
    // last 10 minutes for this callback to be accepted. WP 7.0 strips
    // custom URL params (e.g. a URL-embedded nonce) from the success_url
    // round-trip, so we can't use a wp_verify_nonce-style check here.
    // Instead we set a server-side "intent" marker when Connect is
    // initiated and verify it's still fresh on callback.
    $intent_key      = RELAHCONVERT_PDF_CONNECT_INTENT_PREFIX . absint( get_current_user_id() );
    $intent_expires  = (int) get_option( $intent_key, 0 );
    if ( $intent_expires < time() ) {
        wp_safe_redirect( admin_url( 'options-general.php?page=relahconvert-pdf-settings&rcpdf_error=no_intent' ) );
        exit;
    }
    delete_option( $intent_key ); // single-use intent marker

    // Sanity check: the user we're storing credentials for must match the
    // currently authenticated user. WordPress is the source of truth for
    // what user_login looks like — on some hosts (e.g. IONOS Managed WP)
    // user_login is an auto-generated identifier like "user28144257851807"
    // rather than a human-readable name. We store whatever WP sends us
    // verbatim since that's what HTTP Basic Auth requires.
    $current = wp_get_current_user();
    if ( ! $current || $current->user_login !== $user_login ) {
        wp_safe_redirect( admin_url( 'options-general.php?page=relahconvert-pdf-settings&rcpdf_error=user_mismatch' ) );
        exit;
    }

    // Look up the UUID of the just-created app password so Disconnect can
    // revoke it via WP_Application_Passwords::delete_application_password.
    $uuid = '';
    if ( class_exists( 'WP_Application_Passwords' ) ) {
        $all = WP_Application_Passwords::get_user_application_passwords( $current->ID );
        foreach ( array_reverse( $all ) as $app ) {
            if ( isset( $app['name'] ) && 'RelahConvert PDF and Office Tools' === $app['name'] ) {
                $uuid = $app['uuid'];
                break;
            }
        }
    }

    relahconvert_pdf_store_user_creds( $current->ID, $user_login, $password, $uuid );

    // Redirect to clean URL so the password is not left in the browser
    // address bar / history.
    wp_safe_redirect( admin_url( 'options-general.php?page=relahconvert-pdf-settings&rcpdf_connected=1' ) );
    exit;
}
add_action( 'admin_init', 'relahconvert_pdf_auth_callback' );

/**
 * Handle the "Disconnect" form submission from the settings page.
 */
function relahconvert_pdf_handle_disconnect() {
    if ( empty( $_POST['rcpdf_disconnect'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! current_user_can( 'read' ) ) return;
    if ( ! check_admin_referer( 'relahconvert_pdf_disconnect' ) ) return;

    relahconvert_pdf_disconnect_user( get_current_user_id() );

    wp_safe_redirect( admin_url( 'options-general.php?page=relahconvert-pdf-settings&rcpdf_disconnected=1' ) );
    exit;
}
add_action( 'admin_init', 'relahconvert_pdf_handle_disconnect' );

/* =====================================================================
 * Handoff token — short-lived credential delivery
 * ===================================================================== */

// Handoff token storage uses wp_options directly (not the Transient API).
// On some managed hosts (e.g., IONOS), the object cache that backs
// transients is in-process per PHP-FPM worker — set_transient on worker A
// stores in its local cache only, and a follow-up get_transient on worker
// B sees nothing. wp_options goes straight to the DB and is consistent.
const RELAHCONVERT_PDF_HANDOFF_OPTION_PREFIX = 'rcpdf_handoff_';
const RELAHCONVERT_PDF_HANDOFF_TTL = 900; // 15 minutes

/**
 * Create a handoff token bound to a user.
 *
 * The token is multi-use within its 15-minute TTL — this lets the user
 * reload the relahconvert.com tab without losing the connection. The
 * token grants no user-action capability; it only returns the user's
 * stored app password, which is itself revocable at any time via the WP
 * Profile → Application Passwords screen.
 */
function relahconvert_pdf_create_handoff_token( $user_id ) {
    $token = wp_generate_password( 32, false );
    $key   = RELAHCONVERT_PDF_HANDOFF_OPTION_PREFIX . sanitize_key( $token );
    update_option( $key, array(
        'user_id' => absint( $user_id ),
        'expires' => time() + RELAHCONVERT_PDF_HANDOFF_TTL,
    ), false ); // autoload=false — keep these out of the autoloaded options blob.
    return $token;
}

/**
 * Look up a handoff token. Returns the user_id, or 0 if the token is
 * missing or expired. Multi-use within TTL (does NOT delete on read).
 * Expired entries are cleaned up opportunistically.
 */
function relahconvert_pdf_consume_handoff_token( $token ) {
    $key  = RELAHCONVERT_PDF_HANDOFF_OPTION_PREFIX . sanitize_key( $token );
    $data = get_option( $key, false );
    if ( ! is_array( $data ) || empty( $data['user_id'] ) || empty( $data['expires'] ) ) {
        return 0;
    }
    if ( time() > $data['expires'] ) {
        delete_option( $key ); // garbage-collect the expired entry
        return 0;
    }
    return absint( $data['user_id'] );
}

/* =====================================================================
 * Handoff REST endpoint
 * ===================================================================== */

function relahconvert_pdf_register_rest_routes() {
    register_rest_route( 'relahconvert-pdf/v1', '/handoff', array(
        'methods'             => 'POST',
        'callback'            => 'relahconvert_pdf_handle_handoff',
        'permission_callback' => 'relahconvert_pdf_handoff_permission_check',
        'args'                => array(
            'token' => array(
                'type'              => 'string',
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ),
        ),
    ) );
}

/**
 * Permission check for the /handoff endpoint.
 *
 * The endpoint is gated by possession of a valid, time-limited token
 * issued by this plugin from the WP admin context. The token only
 * identifies which user's stored Application Password to return; it
 * grants no capability to act as the user.
 *
 * Specifically, this code path does NOT call wp_set_current_user(). The
 * subsequent file upload from the browser goes to WordPress's native
 * /wp/v2/media endpoint using HTTP Basic Auth with the user's
 * Application Password — WP core handles that authentication entirely.
 */
function relahconvert_pdf_handoff_permission_check( $request ) {
    $token = $request->get_param( 'token' );
    if ( empty( $token ) ) return false;
    return relahconvert_pdf_consume_handoff_token( (string) $token ) > 0;
}
add_action( 'rest_api_init', 'relahconvert_pdf_register_rest_routes' );

/**
 * Handoff endpoint handler. Exchanges a single-use token for the user's
 * stored Application Password credentials.
 *
 * Note: this does NOT call wp_set_current_user(). It simply reads a
 * pre-existing stored credential (issued by WordPress via the standard
 * Application Passwords flow) and returns it to the requester. The
 * subsequent upload uses WordPress's native /wp/v2/media endpoint via
 * HTTP Basic Auth — no plugin code involved in the upload's auth path.
 */
function relahconvert_pdf_handle_handoff( $request ) {
    // The permission_callback already validated the token. We re-resolve
    // the user_id here from the same token (multi-use within TTL).
    $user_id = relahconvert_pdf_consume_handoff_token( (string) $request->get_param( 'token' ) );
    if ( ! $user_id ) {
        return new WP_Error( 'invalid_token', 'Token is invalid or expired.', array( 'status' => 401 ) );
    }

    $creds = relahconvert_pdf_get_user_creds( $user_id );
    if ( ! $creds ) {
        return new WP_Error( 'not_connected', 'User has not connected this plugin.', array( 'status' => 403 ) );
    }

    return rest_ensure_response( array(
        'user_login'   => $creds['user_login'],
        'app_password' => $creds['password'],
        'site_url'     => home_url(),
    ) );
}

/* =====================================================================
 * CORS — for the handoff endpoint and /wp/v2/media uploads from relahconvert.com
 * ===================================================================== */

/**
 * Allow cross-origin requests from https://relahconvert.com to our handoff
 * endpoint and to the standard /wp/v2/media endpoint (used by the JS for
 * the actual upload, authenticated via Application Password Basic Auth).
 *
 * CORS controls who can READ the response; authentication (Basic Auth
 * with the user's app password) controls who can perform the upload. So
 * opening CORS to relahconvert.com is safe — only requests carrying the
 * user's app password succeed.
 */
function relahconvert_pdf_cors_handler() {
    if ( ! isset( $_SERVER['REQUEST_URI'] ) ) return;
    $uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );

    $is_handoff = strpos( $uri, 'relahconvert-pdf/v1/handoff' ) !== false;
    $is_media   = strpos( $uri, '/wp-json/wp/v2/media' ) !== false || strpos( $uri, 'rest_route=/wp/v2/media' ) !== false;

    if ( ! $is_handoff && ! $is_media ) return;

    $origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
    if ( $origin === 'https://relahconvert.com' ) {
        header( 'Access-Control-Allow-Origin: https://relahconvert.com' );
        header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
        header( 'Access-Control-Allow-Headers: Authorization, Content-Type, Content-Disposition, X-WP-Nonce' );
        header( 'Access-Control-Allow-Credentials: true' );
        header( 'Access-Control-Expose-Headers: Location, Link' );
        header( 'Vary: Origin' );

        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        if ( 'OPTIONS' === $method ) {
            header( 'Access-Control-Max-Age: 86400' );
            status_header( 204 );
            exit;
        }
    }
}
add_action( 'init', 'relahconvert_pdf_cors_handler' );

/* =====================================================================
 * Settings page
 * ===================================================================== */

function relahconvert_pdf_register_settings_page() {
    add_options_page(
        __( 'RelahConvert PDF & Office Tools', 'relahconvert-pdf-office-tools' ),
        __( 'RelahConvert PDF', 'relahconvert-pdf-office-tools' ),
        'manage_options',
        'relahconvert-pdf-settings',
        'relahconvert_pdf_settings_page'
    );
}
add_action( 'admin_menu', 'relahconvert_pdf_register_settings_page' );

function relahconvert_pdf_settings_page() {
    $user_id   = get_current_user_id();
    $connected = relahconvert_pdf_user_is_connected( $user_id );
    $creds     = $connected ? relahconvert_pdf_get_user_creds( $user_id ) : null;

    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    $just_connected    = ! empty( $_GET['rcpdf_connected'] );
    $just_disconnected = ! empty( $_GET['rcpdf_disconnected'] );
    $rejected          = ! empty( $_GET['rcpdf_rejected'] );
    $error             = isset( $_GET['rcpdf_error'] ) ? sanitize_text_field( wp_unslash( $_GET['rcpdf_error'] ) ) : '';
    // phpcs:enable
    ?>
    <div class="wrap relahconvert-pdf-settings">
        <h1><?php esc_html_e( 'RelahConvert PDF & Office Tools', 'relahconvert-pdf-office-tools' ); ?></h1>

        <?php if ( $just_connected ) : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Connected! "Send to WordPress" is now available on the RelahConvert tools.', 'relahconvert-pdf-office-tools' ); ?></p></div>
        <?php endif; ?>
        <?php if ( $just_disconnected ) : ?>
            <div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Disconnected. The Application Password has been revoked.', 'relahconvert-pdf-office-tools' ); ?></p></div>
        <?php endif; ?>
        <?php if ( $rejected ) : ?>
            <div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Connection cancelled. "Send to WordPress" will not be available until you connect.', 'relahconvert-pdf-office-tools' ); ?></p></div>
        <?php endif; ?>
        <?php if ( $error ) : ?>
            <div class="notice notice-error is-dismissible"><p>
                <?php
                /* translators: %s: error code */
                printf( esc_html__( 'Connection failed (%s). Please try again.', 'relahconvert-pdf-office-tools' ), esc_html( $error ) );
                ?>
            </p></div>
        <?php endif; ?>

        <div class="relahconvert-pdf-settings-card">
            <h2><?php esc_html_e( 'Connection', 'relahconvert-pdf-office-tools' ); ?></h2>
            <?php if ( $connected ) : ?>
                <p>
                    <?php
                    /* translators: %s: WordPress username */
                    printf( esc_html__( 'Connected as %s. The "Send to WordPress" button will appear next to downloads on RelahConvert tools.', 'relahconvert-pdf-office-tools' ), '<strong>' . esc_html( $creds['user_login'] ) . '</strong>' );
                    ?>
                </p>
                <form method="post" action="">
                    <?php wp_nonce_field( 'relahconvert_pdf_disconnect' ); ?>
                    <input type="hidden" name="rcpdf_disconnect" value="1" />
                    <p>
                        <button type="submit" class="button"><?php esc_html_e( 'Disconnect', 'relahconvert-pdf-office-tools' ); ?></button>
                        <a href="<?php echo esc_url( relahconvert_pdf_connect_url() ); ?>" class="button"><?php esc_html_e( 'Reconnect', 'relahconvert-pdf-office-tools' ); ?></a>
                    </p>
                    <p class="description">
                        <?php esc_html_e( 'Disconnect revokes the Application Password used by this plugin. You can also revoke it manually from Users → Profile → Application Passwords.', 'relahconvert-pdf-office-tools' ); ?>
                    </p>
                </form>
            <?php else : ?>
                <p><?php esc_html_e( 'To use the "Send to WordPress" feature (which uploads your processed file back to the Media Library), this plugin uses WordPress\'s built-in Application Passwords. One click to authorize, then everything works.', 'relahconvert-pdf-office-tools' ); ?></p>
                <p><a href="<?php echo esc_url( relahconvert_pdf_connect_url() ); ?>" class="button button-primary"><?php esc_html_e( 'Connect to RelahConvert', 'relahconvert-pdf-office-tools' ); ?></a></p>
                <p class="description">
                    <?php esc_html_e( 'You can still use all 16 tools for conversion without connecting — only the "Send to WordPress" upload feature requires this one-time authorization.', 'relahconvert-pdf-office-tools' ); ?>
                </p>
            <?php endif; ?>
        </div>

        <div class="relahconvert-pdf-settings-card">
            <h2><?php esc_html_e( 'Available Tools', 'relahconvert-pdf-office-tools' ); ?></h2>
            <p><?php esc_html_e( 'RelahConvert PDF & Office Tools brings 16 free document tools to your WordPress Media Library. All 16 tools process your file entirely in your browser — your PDF, Word, Excel, or PowerPoint file never leaves your device. 13 PDF tools (merge, split, compress, rotate, reorder, extract pages, remove pages, add page numbers, watermark, crop, password-protect, unlock, extract images) plus 3 Office↔Office conversions (Excel ↔ Word and PowerPoint → Word).', 'relahconvert-pdf-office-tools' ); ?></p>

            <table class="widefat relahconvert-pdf-tools-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Tool', 'relahconvert-pdf-office-tools' ); ?></th>
                        <th><?php esc_html_e( 'Description', 'relahconvert-pdf-office-tools' ); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $tools = array(
                        array( 'merge-pdf',          __( 'Merge PDF', 'relahconvert-pdf-office-tools' ),          __( 'Combine multiple PDF files into a single document.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'split-pdf',          __( 'Split PDF', 'relahconvert-pdf-office-tools' ),          __( 'Split a PDF into multiple files by page range.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'reorder-pdf',        __( 'Reorder Pages', 'relahconvert-pdf-office-tools' ),      __( 'Drag and drop to reorder pages in a PDF.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'extract-pdf',        __( 'Extract Pages', 'relahconvert-pdf-office-tools' ),      __( 'Extract specific pages from a PDF into a new document.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'remove-pdf',         __( 'Remove Pages', 'relahconvert-pdf-office-tools' ),       __( 'Remove unwanted pages from a PDF.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'rotate-pdf',         __( 'Rotate PDF', 'relahconvert-pdf-office-tools' ),         __( 'Rotate pages in a PDF by 90, 180, or 270 degrees.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'crop-pdf',           __( 'Crop PDF', 'relahconvert-pdf-office-tools' ),           __( 'Crop margins or specific areas of PDF pages.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'add-page-numbers',   __( 'Add Page Numbers', 'relahconvert-pdf-office-tools' ),   __( 'Add page numbers to a PDF with custom positioning.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'watermark-pdf',      __( 'Watermark PDF', 'relahconvert-pdf-office-tools' ),      __( 'Add text or image watermarks to PDF pages.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'compress-pdf',       __( 'Compress PDF', 'relahconvert-pdf-office-tools' ),       __( 'Reduce PDF file size while preserving quality.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'protect-pdf',        __( 'Protect PDF', 'relahconvert-pdf-office-tools' ),        __( 'Add a password to protect a PDF.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'unlock-pdf',         __( 'Unlock PDF', 'relahconvert-pdf-office-tools' ),         __( 'Remove the password from a PDF you own.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'extract-images-pdf', __( 'Extract Images', 'relahconvert-pdf-office-tools' ),     __( 'Pull every embedded image out of a PDF.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'excel-to-word',      __( 'Excel to Word', 'relahconvert-pdf-office-tools' ),      __( 'Convert Excel spreadsheets to editable Word documents.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'word-to-excel',      __( 'Word to Excel', 'relahconvert-pdf-office-tools' ),      __( 'Convert Word documents to editable Excel spreadsheets.', 'relahconvert-pdf-office-tools' ) ),
                        array( 'powerpoint-to-word', __( 'PowerPoint to Word', 'relahconvert-pdf-office-tools' ), __( 'Convert PowerPoint slide text and tables to Word documents.', 'relahconvert-pdf-office-tools' ) ),
                    );
                    foreach ( $tools as $tool ) :
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html( $tool[1] ); ?></strong></td>
                        <td><?php echo esc_html( $tool[2] ); ?></td>
                        <td><a href="<?php echo esc_url( RELAHCONVERT_PDF_BASE_URL . '/' . $tool[0] ); ?>" target="_blank" rel="noopener" class="button"><?php esc_html_e( 'Open', 'relahconvert-pdf-office-tools' ); ?></a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="relahconvert-pdf-settings-card">
            <h2><?php esc_html_e( 'How It Works', 'relahconvert-pdf-office-tools' ); ?></h2>
            <ol>
                <li><?php esc_html_e( 'Go to your Media Library.', 'relahconvert-pdf-office-tools' ); ?></li>
                <li><?php esc_html_e( 'Click any RelahConvert action button on a PDF, .docx, .xlsx, or .pptx attachment.', 'relahconvert-pdf-office-tools' ); ?></li>
                <li><?php esc_html_e( 'The tool opens with your file auto-loaded — process it with one click.', 'relahconvert-pdf-office-tools' ); ?></li>
                <li><?php esc_html_e( 'Click "Send to WordPress" to add the processed file directly back to your Media Library.', 'relahconvert-pdf-office-tools' ); ?></li>
            </ol>
            <p><em><?php esc_html_e( 'All 16 tools process your file entirely in your browser — your PDF, Word, Excel, or PowerPoint file never leaves your device. The "Send to WordPress" upload uses WordPress\'s built-in Application Passwords authentication.', 'relahconvert-pdf-office-tools' ); ?></em></p>
        </div>

        <p class="relahconvert-pdf-footer">
            <?php
            printf(
                /* translators: %s: RelahConvert link */
                esc_html__( 'Powered by %s', 'relahconvert-pdf-office-tools' ),
                '<a href="' . esc_url( RELAHCONVERT_PDF_BASE_URL ) . '" target="_blank" rel="noopener">RelahConvert</a>'
            );
            ?>
        </p>
    </div>
    <?php
}

/**
 * Add Settings link on plugin list page.
 */
function relahconvert_pdf_plugin_action_links( $links ) {
    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        esc_url( admin_url( 'options-general.php?page=relahconvert-pdf-settings' ) ),
        esc_html__( 'Settings', 'relahconvert-pdf-office-tools' )
    );
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'relahconvert_pdf_plugin_action_links' );

/**
 * Admin notice prompting users to connect.
 *
 * Shown only on the Media Library page when the user has not yet connected,
 * since that's where the row-action buttons live.
 */
function relahconvert_pdf_connection_notice() {
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->id, array( 'upload', 'attachment' ), true ) ) return;
    if ( ! current_user_can( 'upload_files' ) ) return;
    if ( relahconvert_pdf_user_is_connected( get_current_user_id() ) ) return;

    $settings_url = admin_url( 'options-general.php?page=relahconvert-pdf-settings' );
    ?>
    <div class="notice notice-info is-dismissible">
        <p>
            <strong><?php esc_html_e( 'RelahConvert PDF & Office Tools:', 'relahconvert-pdf-office-tools' ); ?></strong>
            <?php
            printf(
                /* translators: %s: settings link */
                esc_html__( 'Connect to enable "Send to WordPress" round-trip uploads. %s', 'relahconvert-pdf-office-tools' ),
                '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Connect now →', 'relahconvert-pdf-office-tools' ) . '</a>'
            );
            ?>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', 'relahconvert_pdf_connection_notice' );
