<?php
/**
 * Bobs Order Manager staff mobile PWA: private order alerts, standards based Web Push.
 * Deliberately uses a payload-less push and retrieves the private data from WP after auth.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class BOBSORMA_Mobile {
    const PATH = 'bobs-order-manager-mobile';
    const PREF = '_bobsorma_mobile_prefs';
    const FEED = '_bobsorma_mobile_feed';
    const SUBS = '_bobsorma_mobile_subscriptions';

    public static function capable() { return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_orders' ); }
    public static function types() {
        return apply_filters( 'bobsorma_mobile_alert_types', array( 'paid' => 'New order' ) );
    }
    public static function install() {
        self::routes();
        flush_rewrite_rules( false );
        self::key_pair();
    }
    public static function boot() {
        add_action( 'init', array( __CLASS__, 'routes' ) );
        add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
        add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
        add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 50 );
        add_action( 'admin_post_bobsorma_mobile_save_trigger', array( __CLASS__, 'save_trigger' ) );
        add_action( 'admin_post_bobsorma_mobile_send_install_email', array( __CLASS__, 'send_install_email' ) );
        add_action( 'wp_login_failed', array( __CLASS__, 'login_failed' ), 10, 1 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
        add_action( 'wp_ajax_bobsorma_mobile_feed', array( __CLASS__, 'ajax_feed' ) );
        add_action( 'wp_ajax_bobsorma_mobile_overview', array( __CLASS__, 'ajax_overview' ) );
        add_action( 'wp_ajax_bobsorma_mobile_subscribe', array( __CLASS__, 'ajax_subscribe' ) );
        add_action( 'wp_ajax_bobsorma_mobile_unsubscribe', array( __CLASS__, 'ajax_unsubscribe' ) );
        add_action( 'wp_ajax_bobsorma_mobile_preferences', array( __CLASS__, 'ajax_preferences' ) );
        add_action( 'wp_ajax_bobsorma_mobile_test', array( __CLASS__, 'ajax_test' ) );
        add_action( 'bobsorma_mobile_send_pending', array( __CLASS__, 'send_pending' ), 10, 2 );
        add_action( 'woocommerce_new_order', array( __CLASS__, 'new_order_alert' ), 35 );
        add_action( 'woocommerce_payment_complete', array( __CLASS__, 'paid_alert' ), 35 );
        add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'paid_alert' ), 35 );
        add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'paid_alert' ), 35 );
    }
    public static function routes() {
        add_rewrite_rule( '^' . self::PATH . '/worker\.js$', 'index.php?bobsorma_mobile_asset=worker', 'top' );
        add_rewrite_rule( '^' . self::PATH . '/manifest\.webmanifest$', 'index.php?bobsorma_mobile_asset=manifest', 'top' );
        add_rewrite_rule( '^' . self::PATH . '/icon-(192|512)\.png$', 'index.php?bobsorma_mobile_asset=icon&bobsorma_icon_size=$matches[1]', 'top' );
        add_rewrite_rule( '^' . self::PATH . '/?$', 'index.php?bobsorma_mobile_asset=app', 'top' );
    }
    public static function maybe_flush() {
        if ( get_option( 'bobsorma_mobile_routes_version' ) !== '3' ) {
            flush_rewrite_rules( false );
            update_option( 'bobsorma_mobile_routes_version', '3', false );
        }
    }
    public static function query_vars( $vars ) { $vars[] = 'bobsorma_mobile_asset'; $vars[] = 'bobsorma_icon_size'; return $vars; }
    public static function url( $path = '' ) { return home_url( '/' . self::PATH . '/' . ltrim( $path, '/' ) ); }
    /** Version both app assets after branding changes to bypass old install metadata. */
    private static function asset_revision() {
        return absint( get_option( 'bobsorma_mobile_icon_revision', 1 ) );
    }
    private static function manifest_url() {
        return add_query_arg( array( 'ver' => BOST_VERSION, 'brand' => self::asset_revision() ), self::url( 'manifest.webmanifest' ) );
    }
    private static function worker_url() {
        return add_query_arg( array( 'ver' => BOST_VERSION, 'brand' => self::asset_revision() ), self::url( 'worker.js' ) );
    }
    public static function admin_menu() {
        add_submenu_page( 'bost-tracking', 'Order Manager Mobile', 'Mobile App', 'manage_woocommerce', 'bobsorma-mobile', array( __CLASS__, 'admin_page' ) );
    }
    /** Staff-only WordPress Media Library UI for choosing a licensed custom notification sound. */
    public static function admin_assets() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( ! self::capable() || ! isset( $_GET['page'] ) || 'bobsorma-mobile' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { return; }
        wp_enqueue_media();
        wp_enqueue_script( 'bobsorma-mobile-admin', plugins_url( 'assets/mobile-admin.js', BOST_FILE ), array( 'jquery' ), BOST_VERSION, true );
        wp_localize_script( 'bobsorma-mobile-admin', 'BOBSORMAMobileAdmin', array(
            'bundled' => plugins_url( 'assets/till-chime.wav', BOST_FILE ),
            'original' => plugins_url( 'assets/till-chime.wav', BOST_FILE ),
            'defaultIcon' => plugins_url( 'assets/mobile-icon-192.png', BOST_FILE ),
            'configuredIconId' => absint( get_option( 'bobsorma_mobile_app_icon', 0 ) ),
            'activeIconId' => self::app_icon_id(),
            'activeIcons' => array( '192' => self::icon_url( 192 ), '512' => self::icon_url( 512 ) ),
            'label' => __( 'Choose an MP3 or WAV sound', 'bobs-order-manager-for-woocommerce' ),
            'install' => array(
                'app' => self::url(),
                'manifest' => self::manifest_url(),
                'worker' => self::worker_url(),
            ),
        ) );
    }
    public static function sound_mode() {
        // Legacy development builds used an MP3 that cannot be redistributed.
        // Preserve the saved option but resolve its retired value to the safe
        // built-in chime, leaving merchant-uploaded audio selections untouched.
        $mode = get_option( 'bobsorma_mobile_sound_mode', 'classic' );
        return 'custom' === $mode ? 'custom' : 'classic';
    }
    public static function valid_sound_attachment( $id ) {
        $id = absint( $id );
        if ( ! $id || 'attachment' !== get_post_type( $id ) ) { return false; }
        return in_array( get_post_mime_type( $id ), array( 'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/ogg' ), true ) && (bool) wp_get_attachment_url( $id );
    }
    public static function sound_url() {
        if ( 'custom' === self::sound_mode() ) {
            $id = absint( get_option( 'bobsorma_mobile_sound_attachment', 0 ) );
            if ( self::valid_sound_attachment( $id ) ) { return wp_get_attachment_url( $id ); }
        }
        // Original GPL-compatible chime is included in the public Free package.
        // Missing attachments and legacy development-MP3 selections use it.
        return plugins_url( 'assets/till-chime.wav', BOST_FILE );
    }
    public static function app_name() {
        $name = sanitize_text_field( (string) get_option( 'bobsorma_mobile_app_name', 'Bobs Order Manager' ) );
        return $name !== '' ? $name : 'Bobs Order Manager';
    }
    public static function app_icon_id() {
        return self::app_icon_id_from_attachment( absint( get_option( 'bobsorma_mobile_app_icon', 0 ) ) );
    }
    /**
     * Build two real, public PNG files in WordPress uploads. Unlike a rewrite-based
     * image endpoint, these URLs work when the host/CDN caches images or custom
     * rewrites are unavailable. Attachment IDs are validated before file access.
     */
    private static function icon_assets( $id ) {
        $uploads = wp_upload_dir();
        if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) || ! empty( $uploads['error'] ) ) { return false; }
        $dir = trailingslashit( $uploads['basedir'] ) . 'bobs-order-manager-mobile';
        $url = trailingslashit( $uploads['baseurl'] ) . 'bobs-order-manager-mobile';
        $result = array();
        foreach ( array( 192, 512 ) as $size ) {
            $file = 'app-icon-' . absint( $id ) . '-' . $size . '.png';
            $result[ $size ] = array( 'path' => trailingslashit( $dir ) . $file, 'url' => trailingslashit( $url ) . $file );
        }
        return $result;
    }
    private static function icon_files_ready( $assets ) {
        if ( ! $assets ) { return false; }
        foreach ( array( 192, 512 ) as $size ) {
            if ( empty( $assets[ $size ]['path'] ) || ! is_readable( $assets[ $size ]['path'] ) ) { return false; }
            $dimensions = @getimagesize( $assets[ $size ]['path'] );
            if ( ! $dimensions || (int) $dimensions[0] !== $size || (int) $dimensions[1] !== $size || 'image/png' !== ( $dimensions['mime'] ?? '' ) ) { return false; }
        }
        return true;
    }
    /** Return true or a safe explanation for the wp-admin settings screen. */
    private static function generate_icon_files( $id ) {
        if ( ! $id || $id !== self::app_icon_id_from_attachment( $id ) ) { return 'Choose a square PNG or JPEG at least 512 × 512 pixels from the Media Library.'; }
        $source = get_attached_file( $id );
        if ( ! $source || ! is_readable( $source ) ) { return 'The original Media Library image cannot be read on this server. Check the media file or upload it again.'; }
        $assets = self::icon_assets( $id );
        if ( ! $assets ) { return 'WordPress could not locate its uploads folder.'; }
        $directory = dirname( $assets[192]['path'] );
        if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) { return 'WordPress could not create the mobile icon folder in uploads. Check folder permissions.'; }
        foreach ( array( 192, 512 ) as $size ) {
            $editor = wp_get_image_editor( $source );
            if ( is_wp_error( $editor ) ) { return 'The server image editor cannot open this icon. Try another PNG or JPEG image.'; }
            $resize = $editor->resize( $size, $size, true );
            if ( is_wp_error( $resize ) ) { return 'WordPress could not resize the icon. Check available image-processing support.'; }
            $saved = $editor->save( $assets[ $size ]['path'], 'image/png' );
            if ( is_wp_error( $saved ) || ! is_readable( $assets[ $size ]['path'] ) ) { return 'WordPress could not save the resized icon in uploads. Check write permissions.'; }
        }
        if ( ! self::icon_files_ready( $assets ) ) { return 'The generated icon files could not be verified. Please upload a different PNG or JPEG.'; }
        return true;
    }
    /** Shared validation for an attachment ID without relying on the saved option. */
    private static function app_icon_id_from_attachment( $id ) {
        $id = absint( $id );
        if ( ! $id || 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) { return 0; }
        $src = wp_get_attachment_image_src( $id, 'full' );
        return $src && (int) $src[1] >= 512 && (int) $src[1] === (int) $src[2] && in_array( get_post_mime_type( $id ), array( 'image/png', 'image/jpeg' ), true ) ? $id : 0;
    }
    public static function icon_url( $size = 192 ) {
        $size = 512 === (int) $size ? 512 : 192;
        $id = self::app_icon_id();
        if ( $id ) {
            static $attempted = array();
            $assets = self::icon_assets( $id );
            // Migrate existing v0.3.17 selections once per page load; avoid
            // repeatedly invoking the image editor when a host cannot write.
            if ( $assets && ! self::icon_files_ready( $assets ) && empty( $attempted[ $id ] ) ) {
                $attempted[ $id ] = true;
                self::generate_icon_files( $id );
            }
            if ( self::icon_files_ready( $assets ) ) {
                $url = $assets[ $size ]['url'];
                if ( 'https' === wp_parse_url( self::url(), PHP_URL_SCHEME ) ) { $url = set_url_scheme( $url, 'https' ); }
                return add_query_arg( 'v', absint( get_option( 'bobsorma_mobile_icon_revision', 1 ) ), $url );
            }
        }
        return plugins_url( 'assets/mobile-icon-' . $size . '.png', BOST_FILE );
    }
    /** Keep the previous URL working for already installed versions of the PWA. */
    private static function serve_icon() {
        $size = absint( get_query_var( 'bobsorma_icon_size' ) );
        if ( ! in_array( $size, array( 192, 512 ), true ) ) { status_header( 404 ); return; }
        $url = self::icon_url( $size );
        $target_host = wp_parse_url( $url, PHP_URL_HOST );
        $trusted_hosts = array( wp_parse_url( plugins_url( 'assets/mobile-icon-' . $size . '.png', BOST_FILE ), PHP_URL_HOST ) );
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['baseurl'] ) ) {
            $trusted_hosts[] = wp_parse_url( $uploads['baseurl'], PHP_URL_HOST );
        }
        $icon_id = self::app_icon_id();
        if ( $icon_id ) {
            $attachment_url = wp_get_attachment_url( $icon_id );
            if ( $attachment_url ) {
                $trusted_hosts[] = wp_parse_url( $attachment_url, PHP_URL_HOST );
            }
        }
        // Only hosts belonging to this plugin's icon or the configured WP uploads
        // area may be added. This preserves image CDNs without open redirects.
        if ( $target_host && in_array( $target_host, $trusted_hosts, true ) ) {
            add_filter( 'allowed_redirect_hosts', static function ( $hosts ) use ( $target_host ) {
                $hosts[] = $target_host;
                return array_unique( $hosts );
            } );
        }
        wp_safe_redirect( $url, 302 );
        exit;
    }
    public static function admin_page() {
        if ( ! self::capable() ) { wp_die( 'Not authorised.' ); }
        $mode = self::sound_mode();
        $id = absint( get_option( 'bobsorma_mobile_sound_attachment', 0 ) );
        $url = self::valid_sound_attachment( $id ) ? wp_get_attachment_url( $id ) : '';
        $icon_id = self::app_icon_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( isset( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['updated'] ) ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>Mobile app settings saved successfully.</p></div>';
        }
        echo '<div class="wrap"><h1>Bobs Order Manager Mobile</h1><p>Install the staff app on your phone. Free includes new-order notifications; Pro adds dispatch alerts.</p>';
        echo '<p><a class="button button-primary" href="' . esc_url( self::url() ) . '" target="_blank" rel="noopener">Open Mobile App</a> <button type="button" class="button" id="bobsorma-mobile-install-check">Check app installation</button></p>';
        echo '<div id="bobsorma-mobile-install-result" role="status" aria-live="polite" style="max-width:720px;padding:10px 16px;background:#f6f7f7;border-left:4px solid #72aee6;display:none"><strong>App installation check</strong><ol id="bobsorma-mobile-install-tests"></ol><p class="description">These checks run in this browser. After fixing a problem, open the app in Chrome on Android or Safari on iPhone; an existing Home Screen shortcut may need to be removed before reinstalling.</p></div>';
        // The installation link is not an access token: every recipient still needs their own staff login.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( isset( $_GET['email_status'] ) && is_string( $_GET['email_status'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
            $status = sanitize_key( wp_unslash( $_GET['email_status'] ) );
            $messages = array(
                'accepted' => 'WordPress accepted the app-instructions email for sending. Check the recipient inbox (and spam folder). Delivery is not guaranteed.',
                'invalid' => 'Enter a valid email address and try again.',
                'failed' => 'WordPress could not send the email. Check the website mail settings and try again.',
                'limited' => 'Please wait before sending another invitation. Email sending is rate-limited to prevent accidental duplicates.',
            );
            if ( isset( $messages[ $status ] ) ) {
                $kind = 'accepted' === $status ? 'notice-success' : 'notice-error';
                echo '<div class="notice ' . esc_attr( $kind ) . ' is-dismissible"><p>' . esc_html( $messages[ $status ] ) . '</p></div>';
            }
        }
        $current = wp_get_current_user();
        $default_email = $current && ! empty( $current->user_email ) ? $current->user_email : '';
        echo '<div class="card" style="max-width:720px;padding:4px 20px 16px;margin:16px 0">';
        echo '<h2>Send app link to a phone by email</h2>';
        echo '<p>Send the install link and step-by-step instructions for iPhone and Android. The recipient must already have their own authorised WordPress staff account; this email does not grant access.</p>';
        echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
        echo '<input type="hidden" name="action" value="bobsorma_mobile_send_install_email">';
        wp_nonce_field( 'bobsorma_mobile_send_install_email' );
        echo '<p><label for="bobsorma-mobile-install-email"><strong>Email address</strong></label></p>';
        echo '<p><input type="email" id="bobsorma-mobile-install-email" name="install_email" class="regular-text" autocomplete="email" required value="' . esc_attr( $default_email ) . '" placeholder="manager@example.com"></p>';
        echo '<p><button class="button button-secondary" type="submit">Send app link &amp; instructions</button></p>';
        echo '</form><p class="description">Includes signing in, installing on iPhone/Android, enabling push alerts, enabling the sale sound and sending a test notification. No customer or order details are emailed.</p>';
        $sender = self::store_mail_sender();
        if ( $sender['address'] ) { echo '<p class="description">Email sender: <strong>' . esc_html( $sender['name'] . ' <' . $sender['address'] . '>' ) . '</strong>. Change this in WooCommerce &rarr; Settings &rarr; Emails &rarr; Email sender options.</p>'; }
        echo '</div>';

        $trigger = get_option( 'bobsorma_mobile_order_trigger', 'paid' );
        echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="bobsorma_mobile_save_trigger">';
        wp_nonce_field( 'bobsorma_mobile_trigger' );
        echo '<h2>New-order alert</h2><p><label for="bobsorma-mobile-trigger"><strong>When should staff be notified?</strong></label></p><select id="bobsorma-mobile-trigger" name="trigger">';
        foreach ( array( 'paid' => 'When payment is confirmed (recommended)', 'placed' => 'When a new order is placed (including unpaid)' ) as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $trigger, $key, false ) . '>' . esc_html( $label ) . '</option>'; }
        echo '</select>';
        echo '<h2>Installed app name &amp; icon</h2>';
        echo '<p><label for="bobsorma-mobile-app-name"><strong>App name shown on phones</strong></label></p>';
        echo '<p><input type="text" id="bobsorma-mobile-app-name" name="app_name" class="regular-text" maxlength="45" value="' . esc_attr( self::app_name() ) . '"></p>';
        echo '<p><strong>App icon</strong> (square PNG or JPEG, at least 512 × 512 pixels)</p>';
        echo '<input id="bobsorma-mobile-icon-id" name="app_icon" type="hidden" value="' . esc_attr( $icon_id ) . '">';
        echo '<p><img id="bobsorma-mobile-icon-preview" src="' . esc_url( self::icon_url() ) . '" width="72" height="72" alt="Current app icon" style="vertical-align:middle;object-fit:contain;border-radius:12px;background:#f0f2f5;margin-right:12px">';
        echo '<button type="button" class="button" id="bobsorma-mobile-icon-pick">Choose icon</button> <button type="button" class="button" id="bobsorma-mobile-icon-clear">Use original icon</button></p>';
        echo '<p id="bobsorma-mobile-icon-status" class="description">' . ( $icon_id ? 'Saved icon: <strong>' . esc_html( get_the_title( $icon_id ) ) . '</strong>. ' : 'Using the original Bobs icon. ' ) . 'Click <strong>Save mobile settings</strong> after choosing a new icon.</p>';
        if ( $icon_id ) { echo '<p class="description"><a href="' . esc_url( self::icon_url( 512 ) ) . '" target="_blank" rel="noopener">Open saved 512px app icon</a></p>'; }
        echo '<p class="description">The active app icon is the icon shown above; the installer should use it on both Android and iPhone. After changing an icon, remove the old Home Screen app and install again. The phone may otherwise retain its earlier icon. The small Android notification status-bar badge is a separate monochrome parcel silhouette.</p>';
        if ( absint( get_option( 'bobsorma_mobile_app_icon', 0 ) ) && ! $icon_id ) {
            echo '<p class="notice notice-error" style="padding:10px">A saved custom icon could not be validated. Choose and save a square PNG/JPEG of at least 512 pixels, then run Check app installation.</p>';
        }
        echo '<h2>New-sale sound (Free)</h2><p>Choose the sound played for new orders while the staff app is open and sound has been enabled on that device.</p>';
        echo '<p><label for="bobsorma-mobile-sound"><strong>Sound</strong></label></p><select id="bobsorma-mobile-sound" name="sound_mode">';
        foreach ( array( 'classic' => 'Included Bobs chime', 'custom' => 'My own sound from the Media Library' ) as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( $mode, $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select><div id="bobsorma-mobile-custom" style="margin:12px 0">';
        echo '<input id="bobsorma-mobile-attachment" name="sound_attachment" type="hidden" value="' . esc_attr( $id ) . '">';
        echo '<button id="bobsorma-mobile-pick" class="button" type="button">Choose MP3/WAV</button> <button id="bobsorma-mobile-clear" class="button" type="button">Clear custom sound</button>';
        echo '<p id="bobsorma-mobile-selection">' . esc_html( $url ? wp_basename( wp_parse_url( $url, PHP_URL_PATH ) ) : 'No custom sound selected' ) . '</p>';
        echo '<input type="hidden" id="bobsorma-mobile-custom-url" value="' . esc_url( $url ) . '"></div>';
        echo '<p><audio id="bobsorma-mobile-sound-preview" controls preload="none" src="' . esc_url( self::sound_url() ) . '">Audio preview not supported.</audio></p>';
        echo '<p><button class="button button-primary" type="submit">Save mobile settings</button></p></form>';
        echo '<p><strong>Audio rights:</strong> The built-in chime is included under GPLv2-or-later. To use another sound, upload an audio file you have permission to use. The development-only MP3 is not distributed.</p>';
        echo '<p>On iPhone use Share → Add to Home Screen, then enable notifications inside the app. On Android use the browser Install option.</p>';
        echo '<p><strong>Sound limitation:</strong> Your chosen sound plays while the app is open and audio is enabled. Background notifications, including those when the phone is locked, use the phone\'s standard alert sound; websites cannot choose a custom sound for those notifications.</p>';
        echo '<p>Requires HTTPS, notification permission and outgoing connections to the device push provider. WordPress scheduling may delay delivery.</p></div>';
    }
    /** HTML setup guide sent through the site's existing WordPress mailer. No login tokens or customer data. */
    public static function install_email_html( $app_url, $shop_name ) {
        $app_url = esc_url( $app_url );
        $shop_name = esc_html( $shop_name );
        $instructions = array(
            '<!doctype html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:20px;background:#f3f5f8;font-family:Arial,Helvetica,sans-serif;color:#243044">',
            '<div style="max-width:620px;margin:0 auto;background:#fff;border:1px solid #e0e4e9;border-radius:10px;padding:26px">',
            '<h1 style="font-size:24px;margin:0 0 8px">' . esc_html( self::app_name() ) . '</h1>',
            '<p style="color:#586778;margin-top:0">Your staff app installation guide for ' . $shop_name . '.</p>',
            '<p>Use the secure link below on the phone where you want to receive order alerts:</p>',
            '<p style="margin:22px 0"><a href="' . $app_url . '" style="background:#2057c9;color:#fff;text-decoration:none;padding:13px 20px;border-radius:6px;display:inline-block;font-weight:bold">Open staff mobile app</a></p>',
            '<p style="font-size:13px;word-wrap:break-word">App address: <a href="' . $app_url . '">' . $app_url . '</a></p>',
            '<h2 style="font-size:18px;margin-top:26px">Before installing</h2>',
            '<p>Open the link on your phone to see the <strong>Bobs Order Manager sign-in screen</strong>. Use your own existing shop administrator or authorised manager account. If your shop uses two-factor authentication or an alternative login provider, choose <strong>Use shop sign-in / 2FA</strong> on the app login screen. This link does not create an account or grant access. Your shop must use HTTPS.</p>',
            '<h2 style="font-size:18px;margin-top:26px">iPhone / iPad (Safari)</h2>',
            '<ol><li>Open the link in <strong>Safari</strong> and sign in.</li><li>Tap the <strong>Share</strong> button, then choose <strong>Add to Home Screen</strong> (you may need to scroll).</li><li>Tap <strong>Add</strong> to place the app icon on your Home Screen.</li><li>Open the app from that icon, tap <strong>Enable push notifications</strong> and choose <strong>Allow</strong> when asked.</li><li>Tap <strong>Enable sale sound</strong> if you want the cha-ching while the app is open.</li></ol>',
            '<p style="font-size:13px;color:#586778">iPhone/iPad web push requires iOS/iPadOS 16.4 or later and the Home Screen installation.</p>',
            '<h2 style="font-size:18px;margin-top:26px">Android (Chrome)</h2>',
            '<ol><li>Open the link in <strong>Chrome</strong> and sign in.</li><li>Open Chrome menu and select <strong>Install app</strong> or <strong>Add to Home screen</strong> (wording varies).</li><li>Follow the installation prompt and open the new Home Screen icon.</li><li>Tap <strong>Enable push notifications</strong> and allow notifications.</li><li>Tap <strong>Enable sale sound</strong> to hear the till sound when the app is open.</li></ol>',
            '<h2 style="font-size:18px;margin-top:26px">Check orders and parcels</h2>',
            '<p>Once signed in, the app shows <strong>Orders at a glance</strong> and <strong>Parcel dispatch</strong>. Tap an order to view products, quantities, shipping progress and tracking. Tap Open full order if you need to edit anything in WooCommerce.</p>',
            '<h2 style="font-size:18px;margin-top:26px">Test your setup</h2>',
            '<ol><li>Open the installed app and sign in on its branded login screen.</li><li>Tap <strong>Settings</strong> beside the Admin link at the top of the app.</li><li>Enable push notifications and your sale sound, then choose your order alerts.</li><li>Tap <strong>Send test alert</strong> to check notifications.</li><li>Return to <strong>Dashboard</strong> to see Orders at a glance, Parcel dispatch and Recent alerts.</li></ol>',
            '<p style="background:#f2f5fa;padding:12px;border-left:3px solid #2057c9;font-size:13px"><strong>About sounds:</strong> The selected cash-register sound plays only while the app is open and audio is enabled. When the app is closed or the phone is locked, your phone uses its usual notification sound. Push alerts also depend on internet access and your phone settings.</p>',
            '<p style="font-size:13px;color:#586778">If you cannot install or receive alerts, check your browser, system notification permissions, login and internet connection. Ask your shop administrator if you need staff access.</p>',
            '<hr style="border:0;border-top:1px solid #eee;margin:24px 0"><p style="font-size:12px;color:#687686">This staff-app guide was sent from ' . $shop_name . '. If you were not expecting it, you can ignore this email.</p>',
            '</div></body></html>',
        );
        return implode( "\n", $instructions );
    }
    public static function send_install_email() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Not authorised to send app instructions.' ); }
        check_admin_referer( 'bobsorma_mobile_send_install_email' );
        $email = isset( $_POST['install_email'] ) ? sanitize_email( wp_unslash( $_POST['install_email'] ) ) : '';
        $redirect = admin_url( 'admin.php?page=bobsorma-mobile' );
        if ( ! is_email( $email ) ) {
            wp_safe_redirect( add_query_arg( 'email_status', 'invalid', $redirect ) ); exit;
        }
        $user_id = get_current_user_id();
        $limit_key = 'bobsorma_mobile_install_mail_' . $user_id;
        $day_key = 'bobsorma_mobile_install_day_' . $user_id;
        $daily_count = (int) get_transient( $day_key );
        if ( get_transient( $limit_key ) || $daily_count >= 10 ) {
            wp_safe_redirect( add_query_arg( 'email_status', 'limited', $redirect ) ); exit;
        }
        // Guard against accidental rapid resubmissions and outbound email abuse.
        set_transient( $limit_key, 1, 30 );
        set_transient( $day_key, $daily_count + 1, DAY_IN_SECONDS );
        $site_name = sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
        $subject = 'Install ' . self::app_name() . ' — ' . $site_name;
        $body = self::install_email_html( self::url(), $site_name );
        // Explicit shop sender: WordPress otherwise defaults to wordpress@shop-domain.
        // Respect WooCommerce email settings and its standard sender filters.
        $sender = self::store_mail_sender();
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        if ( $sender['address'] ) {
            $headers[] = 'From: ' . $sender['name'] . ' <' . $sender['address'] . '>';
        }
        $accepted = wp_mail( $email, $subject, $body, $headers );
        wp_safe_redirect( add_query_arg( 'email_status', $accepted ? 'accepted' : 'failed', $redirect ) ); exit;
    }
    /** WooCommerce's configured store email identity, not WordPress's default sender. */
    public static function store_mail_sender() {
        $address = sanitize_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
        if ( function_exists( 'WC' ) && class_exists( 'WooCommerce' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Existing WooCommerce filter, not a custom plugin hook.
            $address = sanitize_email( (string) apply_filters( 'woocommerce_email_from_address', $address ) );
        }
        if ( ! is_email( $address ) ) { $address = sanitize_email( (string) get_option( 'admin_email', '' ) ); }
        if ( ! is_email( $address ) ) { $address = ''; }
        $name = (string) get_option( 'woocommerce_email_from_name', '' );
        if ( function_exists( 'WC' ) && class_exists( 'WooCommerce' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Existing WooCommerce filter, not a custom plugin hook.
            $name = (string) apply_filters( 'woocommerce_email_from_name', $name );
        }
        if ( '' === trim( $name ) ) { $name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ); }
        // Prevent untrusted option/filter text from injecting mail headers.
        $name = trim( str_replace( array( "\r", "\n", '<', '>' ), ' ', wp_strip_all_tags( $name ) ) );
        return array( 'name' => $name ?: 'Shop', 'address' => $address );
    }
    /** Failed core login attempts made through our branded PWA start page. */
    public static function login_failed( $username ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core failed-login hook only redirects to the local login page.
        if ( isset( $_POST['bobsorma_mobile_login'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['bobsorma_mobile_login'] ) ) ) {
            wp_safe_redirect( add_query_arg( 'login_error', '1', self::url() ) );
            exit;
        }
    }
    public static function save_trigger() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Not authorised.' ); }
        check_admin_referer( 'bobsorma_mobile_trigger' );
        $trigger = isset( $_POST['trigger'] ) ? sanitize_key( wp_unslash( $_POST['trigger'] ) ) : 'paid';
        if ( ! in_array( $trigger, array( 'paid', 'placed' ), true ) ) { wp_die( 'Invalid alert type.' ); }
        $mode = isset( $_POST['sound_mode'] ) ? sanitize_key( wp_unslash( $_POST['sound_mode'] ) ) : 'uploaded';
        if ( ! in_array( $mode, array( 'uploaded', 'classic', 'custom' ), true ) ) { wp_die( 'Invalid sound selection.' ); }
        $id = isset( $_POST['sound_attachment'] ) ? absint( wp_unslash( $_POST['sound_attachment'] ) ) : 0;
        if ( 'custom' === $mode && ! self::valid_sound_attachment( $id ) ) { wp_die( 'Choose a valid MP3, WAV or OGG audio file from the Media Library.' ); }
        $name = isset( $_POST['app_name'] ) && is_scalar( $_POST['app_name'] ) ? sanitize_text_field( wp_unslash( $_POST['app_name'] ) ) : self::app_name();
        $name = trim( $name );
        if ( '' === $name || ( function_exists( 'mb_strlen' ) ? mb_strlen( $name ) : strlen( $name ) ) > 45 ) { wp_die( 'Enter an app name of 1–45 characters.' ); }
        $new_icon = isset( $_POST['app_icon'] ) ? absint( wp_unslash( $_POST['app_icon'] ) ) : 0;
        if ( $new_icon ) {
            if ( ! self::app_icon_id_from_attachment( $new_icon ) ) { wp_die( 'Choose a square PNG/JPEG image at least 512 by 512 pixels.' ); }
            $assets = self::icon_assets( $new_icon );
            if ( ! self::icon_files_ready( $assets ) || $new_icon !== self::app_icon_id() ) {
                $generated = self::generate_icon_files( $new_icon );
                if ( true !== $generated ) { wp_die( esc_html( $generated ) ); }
            }
        }
        if ( $name !== self::app_name() || $new_icon !== self::app_icon_id() ) {
            update_option( 'bobsorma_mobile_icon_revision', time(), false );
        }
        update_option( 'bobsorma_mobile_app_name', $name, false );
        update_option( 'bobsorma_mobile_app_icon', $new_icon, false );
        update_option( 'bobsorma_mobile_order_trigger', $trigger, false );
        update_option( 'bobsorma_mobile_sound_mode', $mode, false );
        update_option( 'bobsorma_mobile_sound_attachment', $id, false );
        wp_safe_redirect( admin_url( 'admin.php?page=bobsorma-mobile&updated=1' ) ); exit;
    }
    public static function serve() {
        $asset = get_query_var( 'bobsorma_mobile_asset' );
        if ( ! in_array( $asset, array( 'app', 'worker', 'manifest', 'icon' ), true ) ) { return; }
        if ( 'worker' === $asset ) { self::worker(); exit; }
        if ( 'icon' === $asset ) { self::serve_icon(); exit; }
        if ( 'manifest' === $asset ) { self::manifest(); exit; }
        if ( ! is_user_logged_in() ) { self::login(); exit; }
        if ( ! self::capable() ) { status_header( 403 ); wp_die( 'Staff access required.' ); }
        self::app(); exit;
    }
    /** Custom mobile login UI. Authentication itself stays with wp-login.php (MFA/SSO compatible). */
    public static function login() {
        nocache_headers();
        // Never collect staff credentials through our custom form on an insecure connection.
        // Core wp-login.php and SSO/2FA remain available when the shop is correctly configured for HTTPS.
        if ( ! is_ssl() ) {
            status_header( 403 );
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'X-Robots-Tag: noindex, nofollow', true );
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Secure connection required</title></head><body><main style="font:16px system-ui,sans-serif;max-width:500px;margin:10vh auto;padding:24px"><h1>HTTPS required</h1><p>Bobs Order Manager Mobile requires a secure HTTPS connection before staff can sign in. Ask the shop administrator to check the website SSL settings.</p></main></body></html>';
            return;
        }
        status_header( 200 );
        header( 'Content-Type: text/html; charset=utf-8' );
        header( 'X-Robots-Tag: noindex, nofollow', true );
        $site_name = get_bloginfo( 'name' );
        wp_enqueue_style( 'bobsorma-mobile-standalone-style', plugins_url( 'assets/mobile-app.css', BOST_FILE ), array(), BOST_VERSION );
        wp_enqueue_script( 'bobsorma-mobile-install', plugins_url( 'assets/mobile-install.js', BOST_FILE ), array(), BOST_VERSION, false );
        wp_add_inline_script( 'bobsorma-mobile-install', 'window.BDTMobileInstall = ' . wp_json_encode( array( 'worker' => self::worker_url() ) ) . ';', 'before' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        $failed = isset( $_GET['login_error'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['login_error'] ) );
        ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#2057c9"><meta name="robots" content="noindex,nofollow"><link rel="manifest" href="<?php echo esc_url( self::manifest_url() ); ?>"><link rel="icon" type="image/png" href="<?php echo esc_url( self::icon_url( 192 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( self::icon_url( 512 ) ); ?>"><meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( self::app_name() ); ?>"> <title>Staff sign in — <?php echo esc_html( self::app_name() ); ?></title><?php wp_print_styles( 'bobsorma-mobile-standalone-style' ); ?></head><body class="login-body">
<main class="login-shell"><div class="login-mark" aria-hidden="true"><img src="<?php echo esc_url( self::icon_url( 192 ) ); ?>" width="58" height="58" alt=""></div><div class="login-title"><span class="eyebrow">STAFF ACCESS</span><h1><?php echo esc_html( self::app_name() ); ?></h1><p><?php echo esc_html( $site_name ); ?> · Mobile</p></div><section class="login-panel"><h2>Welcome back</h2><p class="login-intro">Sign in to see the latest shop orders and parcel dispatches.</p>
<?php if ( $failed ) : ?><p class="login-error" role="alert">Sign-in unsuccessful. Check your details or use your shop's normal sign-in for additional verification.</p><?php endif; ?>
<form method="post" action="<?php echo esc_url( wp_login_url( self::url() ) ); ?>">
<label for="mobile-log">Username or email</label><input id="mobile-log" type="text" name="log" autocomplete="username" required autocapitalize="none" spellcheck="false">
<label for="mobile-pwd">Password</label><input id="mobile-pwd" type="password" name="pwd" autocomplete="current-password" required>
<label class="login-remember"><input type="checkbox" name="rememberme" value="forever" checked> Keep me signed in</label>
<input type="hidden" name="redirect_to" value="<?php echo esc_attr( self::url() ); ?>"><input type="hidden" name="bobsorma_mobile_login" value="1">
<button class="login-button" type="submit" name="wp-submit" value="Log In">Sign in securely</button></form>
<div class="login-help"><a href="<?php echo esc_url( wp_lostpassword_url( self::url() ) ); ?>">Forgot password?</a><a href="<?php echo esc_url( wp_login_url( self::url() ) ); ?>">Use shop sign-in / 2FA</a></div></section><p class="login-foot">Authorised shop staff only. Your password is checked by WordPress, not stored by this app.</p></main>
<?php wp_print_scripts( 'bobsorma-mobile-install' ); ?>
</body></html>
<?php
    }
    private static function manifest() {
        header( 'Content-Type: application/manifest+json; charset=utf-8' );
        // Refresh immediately after an icon/name change; Chrome can otherwise retain the
        // previous (now stale) icon reference while trying to install the app.
        header( 'Cache-Control: no-cache, max-age=0, must-revalidate' );
        header( 'X-Content-Type-Options: nosniff' );
        $icons = array(
            array( 'src' => self::icon_url( 192 ), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
            array( 'src' => self::icon_url( 512 ), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
        );
        // Advertise EXACTLY one icon for each size. The earlier fallback entries
        // duplicated both sizes and some phones chose the original icon even when
        // a valid custom icon was configured. The installation diagnostic must
        // report an unavailable chosen image, never disguise it as a green tick.
        echo wp_json_encode( array(
            'id' => self::url(),
            'name' => self::app_name(),
            'short_name' => function_exists( 'mb_substr' ) ? mb_substr( self::app_name(), 0, 18 ) : self::app_name(),
            'start_url' => self::url(),
            'scope' => self::url(),
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#2057c9',
            'icons' => $icons,
        ) );
    }
    private static function worker() {
        header( 'Content-Type: application/javascript; charset=utf-8' );
        header( 'Cache-Control: no-store, max-age=0' );
        header( 'X-Content-Type-Options: nosniff' );
        $home = self::url();
        ?>
const HOME = <?php echo wp_json_encode( $home ); ?>;
self.addEventListener('push', event => {
  event.waitUntil((async () => {
    let title = <?php echo wp_json_encode( self::app_name() ); ?>, body = 'A new shop notification is available.', url = HOME, tag = 'bobsorma-order-update';
    // The push itself intentionally contains no customer data or event ID. Several alerts
    // can be queued together, so the latest feed item may NOT be the one which caused
    // this push. Keep the lock-screen message generic rather than mislabel a parcel/order.
    // Specific order references remain available inside the authenticated app feed.
    title = <?php echo wp_json_encode( self::app_name() ); ?>;
    body = 'Open Bobs Order Manager to see the latest orders and dispatch alerts.';
    await self.registration.showNotification(title, {
      body, icon: <?php echo wp_json_encode( self::icon_url( 192 ) ); ?>,
      badge: <?php echo wp_json_encode( plugins_url( 'assets/mobile-badge-96.png', BOST_FILE ) ); ?>,
      tag, data:{url}, silent:false
    });
  })());
});
self.addEventListener('notificationclick', event => {
  event.notification.close();
  event.waitUntil((async () => {
    const destination = HOME; // Always open the installed staff app, never a WooCommerce admin order page.
    const target = new URL(destination, self.location.origin);
    if (target.origin !== self.location.origin) return;
    const clientsList = await clients.matchAll({type:'window',includeUncontrolled:true});
    for (const c of clientsList) { if (new URL(c.url).pathname === target.pathname && 'focus' in c) { await c.focus(); return; } }
    if (clients.openWindow) await clients.openWindow(target.href);
  })());
});
self.addEventListener('install', e => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
<?php
    }
    public static function app() {
        nocache_headers();
        header( 'Content-Type: text/html; charset=utf-8' );
        header( 'X-Robots-Tag: noindex, nofollow', true );
        $key = self::key_pair();
        $prefs = self::prefs( get_current_user_id() );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        $settings_view = isset( $_GET['view'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['view'] ) );
        $config = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'bobsorma_mobile_staff' ), 'worker' => self::worker_url(), 'vapid' => $key['public'] ?? '', 'types' => self::types(), 'prefs' => $prefs, 'chime' => self::sound_url(), 'https' => 'https' === (string) wp_parse_url( self::url(), PHP_URL_SCHEME ), 'view' => $settings_view ? 'settings' : 'home' );
        wp_enqueue_style( 'bobsorma-mobile-standalone-style', plugins_url( 'assets/mobile-app.css', BOST_FILE ), array(), BOST_VERSION );
        wp_enqueue_script( 'bobsorma-mobile-install', plugins_url( 'assets/mobile-install.js', BOST_FILE ), array(), BOST_VERSION, false );
        wp_enqueue_script( 'bobsorma-mobile-dashboard', plugins_url( 'assets/mobile-app.js', BOST_FILE ), array(), BOST_VERSION, false );
        wp_add_inline_script( 'bobsorma-mobile-dashboard', 'window.BDTMobile = ' . wp_json_encode( $config ) . ';', 'before' );
        $settings_url = add_query_arg( 'view', 'settings', self::url() );
        ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#2057c9"><meta name="robots" content="noindex,nofollow"><link rel="manifest" href="<?php echo esc_url( self::manifest_url() ); ?>"><link rel="icon" type="image/png" href="<?php echo esc_url( self::icon_url( 192 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( self::icon_url( 512 ) ); ?>"><meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( self::app_name() ); ?>"> <title><?php echo esc_html( $settings_view ? 'Settings' : 'Dashboard' ); ?> — <?php echo esc_html( self::app_name() ); ?></title><?php wp_print_styles( 'bobsorma-mobile-standalone-style' ); ?></head>
<body><main class="app-shell"><header class="app-header"><div class="brand"><span class="brand-icon" aria-hidden="true"><img src="<?php echo esc_url( self::icon_url( 192 ) ); ?>" width="38" height="38" alt=""></span><div><strong><?php echo esc_html( self::app_name() ); ?></strong><span>Staff mobile dashboard</span></div></div><nav class="top-links" aria-label="App navigation"><a href="<?php echo esc_url( $settings_view ? self::url() : $settings_url ); ?>"><?php echo $settings_view ? 'Dashboard' : 'Settings'; ?></a><span aria-hidden="true">·</span><a href="<?php echo esc_url( admin_url( 'admin.php?page=bost-tracking' ) ); ?>">Admin</a></nav></header>
<?php if ( $settings_view ) : ?>
<section class="page-heading"><span class="eyebrow">YOUR DEVICE</span><h1>Settings</h1><p>Choose how order notifications work on this phone.</p></section>
<section class="panel settings-panel"><div class="section-heading"><div><h2>Push notifications</h2><p class="hint">Receive new order alerts even when the app is closed, if your phone allows it.</p></div></div><p id="status" role="status" class="status-line">Checking device…</p><button id="enable" type="button">Enable push notifications</button><button id="disable" type="button" class="secondary">Stop notifications on this phone</button></section>
<section class="panel settings-panel"><h2>New-sale sound</h2><p class="hint">Play your chosen cha-ching while the app is open. Background sounds are controlled by your phone.</p><button id="sound" type="button" class="secondary">Enable sale sound 🔔</button></section>
<section class="panel settings-panel"><h2>My notifications</h2><div id="choices"></div><button id="test" type="button" class="secondary">Send test alert</button></section>
<section class="panel settings-panel"><h2>App help</h2><p class="hint">Install from your browser's menu to keep the app on your Home Screen. Allow notifications in your phone settings. If your shop uses two-factor authentication, use the normal shop sign-in link on the login page.</p></section>
<?php else : ?>
<section class="page-heading"><span class="eyebrow">LIVE SHOP OVERVIEW</span><h1>Orders &amp; dispatch</h1><p>Your latest WooCommerce activity, all in one place.</p></section>
<section class="panel overview-panel"><div class="section-heading"><div><h2>Orders at a glance</h2><p class="hint">Latest 20 processing orders · read-only</p></div><button class="secondary refresh" type="button" id="refresh-overview">↻ Refresh</button></div><div id="overview-counts" class="overview-counts" aria-label="Order summary"></div><div id="overview-status" role="status" class="overview-updated">Loading orders…</div><div id="orders" class="order-list" aria-live="polite"></div></section>
<section class="panel"><div class="section-heading"><div><h2>Parcel dispatch</h2><p class="hint">Latest 20 dispatched parcels · 10 per page</p></div><span class="heading-icon" aria-hidden="true">🚚</span></div><div id="dispatches" class="dispatch-list" aria-live="polite"><p class="hint">Loading parcels…</p></div><nav id="dispatch-pages" class="dispatch-pages" aria-label="Parcel dispatch pages"></nav></section>
<section class="panel"><div class="section-heading"><div><h2>Recent alerts</h2><p class="hint">New orders and dispatch notifications</p></div><span class="heading-icon" aria-hidden="true">🔔</span></div><p id="alert-status" class="sr-only" role="status"></p><ul id="events"><li>Loading notifications…</li></ul></section>
<?php endif; ?>
<footer><a href="<?php echo esc_url( wp_logout_url( self::url() ) ); ?>">Sign out</a><span aria-hidden="true"> · </span>Staff access only</footer></main>
<?php wp_print_scripts( array( 'bobsorma-mobile-install', 'bobsorma-mobile-dashboard' ) ); ?></body></html>
<?php
    }
    public static function prefs( $user_id ) {
        $known = self::types();
        $saved = get_user_meta( $user_id, self::PREF, true );
        $out = array();
        foreach ( $known as $key => $label ) { $out[ $key ] = is_array( $saved ) && array_key_exists( $key, $saved ) ? (bool) $saved[ $key ] : true; }
        return $out;
    }
    private static function authorized() { if ( ! is_user_logged_in() || ! self::capable() ) { wp_send_json_error( array( 'message' => 'Staff access required.' ), 403 ); } }
    private static function verify() { self::authorized(); check_ajax_referer( 'bobsorma_mobile_staff', 'nonce' ); }
    public static function ajax_feed() {
        self::verify();
        nocache_headers();
        $events = get_user_meta( get_current_user_id(), self::FEED, true );
        wp_send_json_success( array( 'events' => is_array( $events ) ? array_slice( $events, 0, 25 ) : array() ) );
    }

    /** Staff-only mobile snapshot. Uses WooCommerce CRUD for both HPOS and classic stores. */
    public static function ajax_overview() {
        self::verify();
        nocache_headers();
        if ( ! function_exists( 'wc_get_orders' ) || ! class_exists( 'BOBSORMA_Fulfilment' ) ) {
            wp_send_json_error( array( 'message' => 'WooCommerce orders are not available.' ), 503 );
        }
        wp_send_json_success( self::overview_data() );
    }
    public static function overview_data() {
        // Intentionally bounded. No customer address, email, phone or order notes are transmitted.
        $processing = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'processing' ), 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC' ) );
        // Look across recently MODIFIED orders so completed/older shipments still appear.
        // Bounded to avoid scanning the shop's whole history on every foreground refresh.
        $recent = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
        $processing = is_array( $processing ) ? $processing : array();
        $processing_ids = array();
        foreach ( $processing as $one ) { if ( $one instanceof WC_Order ) { $processing_ids[ $one->get_id() ] = true; } }
        $recent = array_merge( $processing, is_array( $recent ) ? $recent : array() );
        $scanned = array();
        $orders = array();
        $dispatches = array();
        $counts = array( 'orders' => 0, 'awaiting' => 0, 'dispatched' => 0 );
        
        $couriers = BOST_Plugin::couriers();
        $statuses = BOST_Plugin::statuses();
        foreach ( $recent as $index => $order ) {
            if ( ! $order instanceof WC_Order || isset( $scanned[ $order->get_id() ] ) ) { continue; }
            $scanned[ $order->get_id() ] = true;
            $progress = BOBSORMA_Fulfilment::progress( $order );
            $is_collection = BOBSORMA_Fulfilment::is_collection( $order );
            $ready = (bool) $order->get_meta( '_bobsorma_collection_ready_at', true );
            $all_shipments = BOST_Plugin::get_shipments( $order->get_id() );
            $sent_dates = BOBSORMA_Fulfilment::dispatch_dates( $order );
            $shipments = array();
            $dispatched_count = 0;
            foreach ( array_slice( (array) $all_shipments, 0, 30 ) as $shipment ) {
                $parcel_id = absint( $shipment['id'] ?? 0 );
                if ( ! $parcel_id ) { continue; }
                $courier_key = sanitize_key( $shipment['courier'] ?? '' );
                $courier = 'other' === $courier_key && ! empty( $shipment['custom_courier'] ) ? (string) $shipment['custom_courier'] : (string) ( $couriers[ $courier_key ]['name'] ?? 'Courier' );
                $dispatched = ! empty( $sent_dates[ $parcel_id ] );
                $stamp = $dispatched ? self::dispatch_timestamp( $sent_dates[ $parcel_id ] ) : 0;
                $tracking = sanitize_text_field( $shipment['tracking_number'] ?? '' );
                $status_key = sanitize_key( $shipment['status'] ?? '' );
                $item = array(
                    'id' => $parcel_id, 'courier' => sanitize_text_field( $courier ), 'tracking' => $tracking,
                    'dispatched' => $dispatched, 'dispatched_at' => $stamp,
                    'status' => sanitize_text_field( $statuses[ $status_key ] ?? 'Tracking added' ),
                    'status_source' => sanitize_key( $shipment['status_source'] ?? '' ),
                );
                $shipments[] = $item;
                if ( $dispatched ) {
                    ++$dispatched_count;
                    $dispatches[] = array_merge( $item, array(
                        'order_id' => (int) $order->get_id(),
                        'number' => (string) $order->get_order_number(),
                        'order_url' => esc_url_raw( $order->get_edit_order_url() ),
                    ) );
                }
            }
            if ( isset( $processing_ids[ $order->get_id() ] ) ) {
                $items = array();
                foreach ( $order->get_items( 'line_item' ) as $line ) {
                    if ( count( $items ) >= 20 ) { break; }
                    $items[] = array( 'name' => sanitize_text_field( $line->get_name() ), 'qty' => (int) $line->get_quantity() );
                }
                $date = $order->get_date_created();
                $first = trim( (string) $order->get_billing_first_name() . ' ' . (string) $order->get_billing_last_name() );
                $orders[] = array(
                    'id' => (int) $order->get_id(), 'number' => (string) $order->get_order_number(),
                    'date' => $date ? $date->getTimestamp() : 0,
                    'status' => wc_get_order_status_name( $order->get_status() ),
                    'total' => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
                    'customer' => sanitize_text_field( $first ),
                    'items' => $items, 'item_count' => count( $order->get_items( 'line_item' ) ),
                    'mode' => $is_collection ? 'collection' : 'delivery',
                    'collection_ready' => $ready,
                    'sent' => (int) $progress['sent'], 'pending' => (int) $progress['pending'],
                    'total_qty' => (int) $progress['total'], 'parcels' => $shipments,
                    'parcels_dispatched' => $dispatched_count,
                    'order_url' => esc_url_raw( $order->get_edit_order_url() ),
                );
                if ( ! $is_collection && (int) $progress['pending'] > 0 && (int) $progress['total'] > 0 && ! $order->has_status( array( 'cancelled', 'refunded', 'failed', 'trash' ) ) ) { ++$counts['awaiting']; }

            }
        }
        // Dates are stored as UTC when parcels are marked dispatched. Sort across the 20 recent orders.
        usort( $dispatches, static function ( $a, $b ) { return (int) $b['dispatched_at'] <=> (int) $a['dispatched_at']; } );
        $counts['orders'] = count( $orders );
        $counts['dispatched'] = min( 20, count( $dispatches ) );
        return array( 'orders' => $orders, 'dispatches' => array_slice( $dispatches, 0, 20 ), 'counts' => $counts,
            'scope' => 'Orders: latest 20 processing. Dispatches: latest 20 parcels found among 200 recently modified orders.', 'updated' => time() );
    }
    public static function dispatch_timestamp( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) { return 0; }
        $dt = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
        return $dt && $dt->format( 'Y-m-d H:i:s' ) === $value ? $dt->getTimestamp() : 0;
    }
    public static function ajax_preferences() {
        self::verify();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checks staff permission and AJAX nonce before request processing.
        $type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
        if ( ! array_key_exists( $type, self::types() ) ) { wp_send_json_error( array( 'message' => 'Invalid notification type.' ), 400 ); }
        $prefs = self::prefs( get_current_user_id() );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checks staff permission and AJAX nonce before request processing.
        $enabled = isset( $_POST['enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) : '';
        $prefs[ $type ] = '1' === $enabled;
        update_user_meta( get_current_user_id(), self::PREF, $prefs );
        wp_send_json_success( array( 'prefs' => $prefs ) );
    }
    public static function valid_endpoint( $url ) {
        if ( strlen( $url ) > 2048 || 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) { return false; }
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        if ( ! $host || false !== strpos( $host, ':' ) || wp_parse_url( $url, PHP_URL_USER ) || wp_parse_url( $url, PHP_URL_PORT ) ) { return false; }
        // Limit outgoing subscription requests to documented browser push service infrastructure.
        $approved = array( 'fcm.googleapis.com', 'updates.push.services.mozilla.com', 'push.services.mozilla.com', 'web.push.apple.com', 'wns2-blu.notify.windows.com', 'wns.notify.windows.com' );
        return in_array( $host, $approved, true ) || ( strlen( $host ) > 15 && '.push.apple.com' === substr( $host, -15 ) );
    }
    public static function ajax_subscribe() {
        self::verify();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checks staff permission and AJAX nonce before request processing.
        $url = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '';
        if ( ! self::valid_endpoint( $url ) ) { wp_send_json_error( array( 'message' => 'Unsupported or invalid browser push endpoint.' ), 400 ); }
        $rows = get_user_meta( get_current_user_id(), self::SUBS, true );
        if ( ! is_array( $rows ) ) { $rows = array(); }
        $hash = hash( 'sha256', $url );
        $rows[ $hash ] = array( 'endpoint' => $url, 'created' => time() );
        // Max 8 devices per staff member; old entries removed first.
        uasort( $rows, static function ( $a, $b ) { return (int) $a['created'] <=> (int) $b['created']; } );
        $rows = array_slice( $rows, -8, null, true );
        update_user_meta( get_current_user_id(), self::SUBS, $rows );
        wp_send_json_success( array( 'message' => 'This device is subscribed.' ) );
    }
    public static function ajax_unsubscribe() {
        self::verify();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checks staff permission and AJAX nonce before request processing.
        $url = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '';
        $rows = get_user_meta( get_current_user_id(), self::SUBS, true );
        if ( is_array( $rows ) ) { unset( $rows[ hash( 'sha256', $url ) ] ); update_user_meta( get_current_user_id(), self::SUBS, $rows ); }
        wp_send_json_success();
    }
    public static function ajax_test() {
        self::verify();
        $id = get_current_user_id();
        if ( get_transient( 'bobsorma_mobile_test_' . $id ) ) { wp_send_json_error( array( 'message' => 'Please allow a minute before trying again.' ), 429 ); }
        set_transient( 'bobsorma_mobile_test_' . $id, 1, MINUTE_IN_SECONDS );
        $event = array( 'id' => 'test-' . wp_generate_uuid4(), 'type' => 'test', 'title' => 'Test notification — your staff app is connected', 'url' => self::url(), 'time' => time() );
        self::push_to_feed( $id, $event );
        self::schedule( $id, $event['id'] );
        wp_send_json_success( array( 'message' => 'Test notification queued.' ) );
    }
    public static function new_order_alert( $order_id ) {
        if ( 'placed' !== get_option( 'bobsorma_mobile_order_trigger', 'paid' ) || ! function_exists( 'wc_get_order' ) ) { return; }
        $order = wc_get_order( absint( $order_id ) );
        if ( ! $order || 'shop_order' !== $order->get_type() || $order->get_meta( '_bobsorma_mobile_order_alerted', true ) ) { return; }
        $order->update_meta_data( '_bobsorma_mobile_order_alerted', gmdate( 'Y-m-d H:i:s' ) );
        $order->save();
        self::alert( 'paid', $order, 'placed-' . $order->get_id(), sprintf( 'New order #%s placed', $order->get_order_number() ) );
    }
    public static function paid_alert( $order_id ) {
        if ( 'paid' !== get_option( 'bobsorma_mobile_order_trigger', 'paid' ) || ! function_exists( 'wc_get_order' ) ) { return; }
        $order = wc_get_order( absint( $order_id ) );
        if ( ! $order || ! $order->is_paid() || ! $order->get_date_paid() || 'shop_order' !== $order->get_type() || $order->get_meta( '_bobsorma_mobile_paid_alerted', true ) ) { return; }
        $order->update_meta_data( '_bobsorma_mobile_paid_alerted', gmdate( 'Y-m-d H:i:s' ) );
        $order->save();
        self::alert( 'paid', $order, 'paid-' . $order->get_id(), sprintf( 'Order #%s has been paid', $order->get_order_number() ) );
    }
    public static function alert( $type, $order, $event_key, $title ) {
        if ( ! $order instanceof WC_Order || ! array_key_exists( $type, self::types() ) ) { return; }
        $event = array( 'id' => sanitize_key( $event_key ), 'type' => $type, 'title' => sanitize_text_field( $title ), 'url' => $order->get_edit_order_url(), 'time' => time() );
        $users = get_users( array( 'role__in' => array( 'administrator', 'shop_manager' ), 'fields' => 'ID' ) );
        foreach ( $users as $user_id ) {
            if ( ! user_can( $user_id, 'manage_woocommerce' ) && ! user_can( $user_id, 'edit_shop_orders' ) ) { continue; }
            $prefs = self::prefs( $user_id );
            if ( empty( $prefs[ $type ] ) ) { continue; }
            if ( self::push_to_feed( $user_id, $event ) ) { self::schedule( $user_id, $event['id'] ); }
        }
    }
    public static function push_to_feed( $user_id, $event ) {
        $feed = get_user_meta( $user_id, self::FEED, true );
        if ( ! is_array( $feed ) ) { $feed = array(); }
        foreach ( $feed as $row ) { if ( is_array( $row ) && isset( $row['id'] ) && $row['id'] === $event['id'] ) { return false; } }
        array_unshift( $feed, $event );
        update_user_meta( $user_id, self::FEED, array_slice( $feed, 0, 50 ) );
        return true;
    }
    private static function schedule( $user_id, $event_id ) {
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'bobsorma_mobile_send_pending', array( $user_id, $event_id ), 'bobs-order-manager' );
        } else {
            wp_schedule_single_event( time() + 5, 'bobsorma_mobile_send_pending', array( $user_id, $event_id ) );
        }
    }
    public static function send_pending( $user_id, $event_id ) {
        if ( ! user_can( $user_id, 'manage_woocommerce' ) && ! user_can( $user_id, 'edit_shop_orders' ) ) { return; }
        $feed = get_user_meta( $user_id, self::FEED, true );
        if ( ! is_array( $feed ) ) { return; }
        $matched = false;
        $event_type = '';
        foreach ( $feed as $row ) {
            if ( is_array( $row ) && isset( $row['id'] ) && (string) $row['id'] === (string) $event_id ) {
                $matched = true;
                $event_type = isset( $row['type'] ) ? sanitize_key( $row['type'] ) : '';
                break;
            }
        }
        if ( ! $matched ) { return; }
        // Respect a staff member opting out between alert creation and queued delivery.
        // A manual test notification remains opt-in by virtue of its button action.
        if ( 'test' !== $event_type && ( ! array_key_exists( $event_type, self::types() ) || empty( self::prefs( $user_id )[ $event_type ] ) ) ) { return; }
        $subscriptions = get_user_meta( $user_id, self::SUBS, true );
        if ( ! is_array( $subscriptions ) ) { return; }
        foreach ( $subscriptions as $key => $row ) {
            $status = self::send_empty_push( $row['endpoint'] ?? '' );
            if ( in_array( $status, array( 404, 410 ), true ) ) { unset( $subscriptions[ $key ] ); }
        }
        update_user_meta( $user_id, self::SUBS, $subscriptions );
    }
    public static function key_pair() {
        $keys = get_option( 'bobsorma_mobile_vapid' );
        if ( is_array( $keys ) && ! empty( $keys['private'] ) && ! empty( $keys['public'] ) ) { return $keys; }
        if ( ! function_exists( 'openssl_pkey_new' ) ) { return array(); }
        $resource = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
        if ( ! $resource || ! openssl_pkey_export( $resource, $private ) ) { return array(); }
        $details = openssl_pkey_get_details( $resource );
        if ( empty( $details['ec']['x'] ) || empty( $details['ec']['y'] ) ) { return array(); }
        $pub = "\x04" . $details['ec']['x'] . $details['ec']['y'];
        $keys = array( 'private' => $private, 'public' => self::b64( $pub ) );
        if ( ! add_option( 'bobsorma_mobile_vapid', $keys, '', 'no' ) ) {
            // Two first-time app requests may generate keys together. Never overwrite
            // the pair already committed by another request: doing so breaks existing
            // subscriptions on customers' phones.
            $existing = get_option( 'bobsorma_mobile_vapid' );
            if ( is_array( $existing ) && ! empty( $existing['private'] ) && ! empty( $existing['public'] ) ) { return $existing; }
            update_option( 'bobsorma_mobile_vapid', $keys, false );
        }
        return $keys;
    }
    private static function b64( $v ) { return rtrim( strtr( base64_encode( $v ), '+/', '-_' ), '=' ); }
    private static function der_raw( $signature ) {
        $bytes = array_values( unpack( 'C*', $signature ) );
        if ( count( $bytes ) < 8 || 0x30 !== $bytes[0] ) { return false; }
        $p = 1; $length = $bytes[$p++];
        if ( $length & 0x80 ) { $count = $length & 0x7f; $length = 0; for ( $i=0; $i<$count; $i++ ) { $length = ($length << 8) | $bytes[$p++]; } }
        $out = '';
        for ( $i=0; $i<2; $i++ ) {
            if ( ! isset( $bytes[$p] ) || 0x02 !== $bytes[$p++] ) { return false; }
            $n = $bytes[$p++]; $chunk = substr( $signature, $p, $n ); $p += $n;
            $chunk = ltrim( $chunk, "\0" );
            if ( strlen( $chunk ) > 32 ) { return false; }
            $out .= str_pad( $chunk, 32, "\0", STR_PAD_LEFT );
        }
        return strlen( $out ) === 64 ? $out : false;
    }
    public static function vapid_token( $endpoint ) {
        if ( ! self::valid_endpoint( $endpoint ) ) { return false; }
        $keys = self::key_pair();
        if ( empty( $keys['private'] ) ) { return false; }
        $parts = wp_parse_url( $endpoint );
        $aud = $parts['scheme'] . '://' . $parts['host'];
        $email = sanitize_email( get_option( 'admin_email' ) );
        if ( ! is_email( $email ) ) { return false; }
        $header = self::b64( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
        $payload = self::b64( wp_json_encode( array( 'aud' => $aud, 'exp' => time() + 3600, 'sub' => 'mailto:' . $email ) ) );
        $signing = $header . '.' . $payload;
        $private = openssl_pkey_get_private( $keys['private'] );
        if ( ! $private || ! openssl_sign( $signing, $der, $private, OPENSSL_ALGO_SHA256 ) ) { return false; }
        $raw = self::der_raw( $der );
        return $raw ? $signing . '.' . self::b64( $raw ) : false;
    }
    public static function send_empty_push( $endpoint ) {
        if ( ! self::valid_endpoint( $endpoint ) ) { return 0; }
        $jwt = self::vapid_token( $endpoint );
        $keys = self::key_pair();
        if ( ! $jwt || empty( $keys['public'] ) ) { return 0; }
        $response = wp_remote_post( $endpoint, array(
            'timeout' => 8, 'redirection' => 0, 'reject_unsafe_urls' => true,
            'headers' => array( 'TTL' => '180', 'Urgency' => 'normal', 'Authorization' => 'vapid t=' . $jwt . ', k=' . $keys['public'] ),
            'body' => '',
        ) );
        return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
    }
}
