<?php
if (!defined('ABSPATH')) exit;

/**
 * Privacy & data: what the plugin sends, to whom and why, and the controls for what is optional.
 *
 * Facts (checked against the code, 1.2.0):
 *  - Essential (needed for protection to work, only after activation): license checks, signed malware
 *    signature / firewall rule feeds, and update checks send the license key, this site's address and the
 *    WordPress, PHP and plugin versions to Silent Threads (WPMM_License::post).
 *  - Optional, OFF by default, each with its own switch:
 *      * attack sharing (WPMM_Network_Blocklist::OPTION_SHARE): blocked IP addresses, firewall rule IDs, hit
 *        counts and first/last-seen times, to build the network blocklist;
 *      * country lookup (WPMM_GeoIP::OPTION_ENABLED): IP addresses from the security log are sent to
 *        Silent Threads to show their country; looked up in memory, never stored there.
 *  - Third-party services the security checks use: wpvulnerability.net (installed plugin/theme names and
 *    versions, for vulnerability alerts), api.pwnedpasswords.com (the first 5 characters of a SHA-1 hash
 *    only, when the password policy checks a new password), api.wordpress.org (core and plugin checksums).
 *    With the Pro add-on: Google reCAPTCHA (only if you configure it) and the public FireHOL list (download).
 *  - Support tickets and chat send what you type, only when you use them.
 *  - No usage analytics, no advertising or tracking scripts, and no browser cookies set by this plugin
 *    (WordPress's own login cookies are unchanged).
 *
 * Consent for the optional items is recorded with a version, time and user, and can be changed at any time.
 * This screen never turns anything on by itself and never changes the defaults.
 */
class WPMM_Privacy {

    const OPTION_CONSENT = 'wpmm_privacy_consent';
    const CONSENT_VERSION = 1;
    const OPTION_SHARE = 'wpmm_network_share';
    const OPTION_GEO = 'wpmm_geoip_enabled';

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_menu'], 30);
        add_action('admin_post_wpmm_privacy_save', [__CLASS__, 'handle_save']);
        add_action('admin_init', [__CLASS__, 'add_policy_text']);
    }

    public static function register_menu() {
        add_submenu_page('', 'Privacy & data', 'Privacy & data', 'manage_options', 'wpmm-privacy', [__CLASS__, 'render_page']);
    }

    /** Suggested text for Settings > Privacy (the site owner's own privacy policy). */
    public static function add_policy_text() {
        if (!function_exists('wp_add_privacy_policy_content')) return;
        $text = '<p>' . esc_html__('This site uses the Silent Threads Security plugin to protect it against attacks. To check its license and receive signed security updates, the plugin sends the site address, the license key and the WordPress, PHP and plugin versions to Silent Threads. If the site owner turns on attack sharing, the IP addresses of blocked requests, with the firewall rule that blocked them and when, are sent to Silent Threads to protect other sites. The plugin records the IP address of visitors whose requests are blocked or who try to sign in, in its security log on this site.', 'silent-threads-security') . '</p>';
        wp_add_privacy_policy_content('Silent Threads Security', wp_kses_post($text));
    }

    public static function consent() {
        $c = get_option(self::OPTION_CONSENT, []);
        return is_array($c) ? $c : [];
    }

    public static function handle_save() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You do not have permission to do this.', 'silent-threads-security'));
        check_admin_referer('wpmm_privacy_save');
        $share = isset($_POST['share']) ? '1' : '0';
        $geo = isset($_POST['geo']);
        update_option(self::OPTION_SHARE, $share, false);
        update_option(self::OPTION_GEO, $geo, false);
        update_option(self::OPTION_CONSENT, [
            'version' => self::CONSENT_VERSION,
            'share'   => $share === '1',
            'geo'     => (bool) $geo,
            'at'      => time(),
            'user'    => get_current_user_id(),
        ], false);
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('privacy_choices_saved', 'share=' . $share . ' geo=' . ($geo ? '1' : '0'), 'Privacy choices saved (attack sharing, country lookup).');
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-privacy&saved=1'));
        exit;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) return;
        $share = get_option(self::OPTION_SHARE, '0') === '1';
        $geo = (bool) get_option(self::OPTION_GEO, false);
        $consent = self::consent();
        $origin = class_exists('WPMM_License') && method_exists('WPMM_License', 'site_origin') ? WPMM_License::site_origin() : '';
        ?>
        <div class="wrap wpmm-privacy">
            <h1><?php esc_html_e('Privacy & data', 'silent-threads-security'); ?></h1>
            <?php if (isset($_GET['saved'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
                <div class="notice notice-success" role="status"><p><?php esc_html_e('Your choices are saved.', 'silent-threads-security'); ?></p></div>
            <?php endif; ?>
            <p class="wpmm-privacy-lede"><?php esc_html_e('What Silent Threads Security sends from this site, to whom and why. Protection never depends on the optional items below.', 'silent-threads-security'); ?></p>

            <section class="wpmm-privacy-card" aria-labelledby="wpmm-pv-essential">
                <h2 id="wpmm-pv-essential"><?php esc_html_e('Essential: needed for protection', 'silent-threads-security'); ?></h2>
                <p><?php esc_html_e('After you activate a license, the plugin checks it and downloads signed malware signatures, firewall rules and updates from Silent Threads. Each request sends:', 'silent-threads-security'); ?></p>
                <ul>
                    <li><?php esc_html_e('this site\'s address and the license key;', 'silent-threads-security'); ?></li>
                    <li><?php esc_html_e('the WordPress, PHP and plugin versions (to send compatible updates).', 'silent-threads-security'); ?></li>
                </ul>
                <p><?php esc_html_e('Requests are signed and sent over HTTPS. Your posts, files, users and passwords are never sent.', 'silent-threads-security'); ?></p>
            </section>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wpmm-privacy-card" aria-labelledby="wpmm-pv-optional">
                <h2 id="wpmm-pv-optional"><?php esc_html_e('Optional: off unless you turn it on', 'silent-threads-security'); ?></h2>
                <?php wp_nonce_field('wpmm_privacy_save'); ?>
                <input type="hidden" name="action" value="wpmm_privacy_save">
                <p class="wpmm-privacy-choice">
                    <label><input type="checkbox" name="share" value="1" <?php checked($share); ?>> <strong><?php esc_html_e('Share blocked attacks', 'silent-threads-security'); ?></strong></label><br>
                    <span class="description"><?php esc_html_e('Sends the IP addresses this site blocked, the firewall rule IDs, hit counts and first/last-seen times, so the network blocklist can protect other sites. An address is listed only after several sites report it. No visitor content, URLs or user details are sent.', 'silent-threads-security'); ?></span>
                </p>
                <p class="wpmm-privacy-choice">
                    <label><input type="checkbox" name="geo" value="1" <?php checked($geo); ?>> <strong><?php esc_html_e('Show countries for IP addresses', 'silent-threads-security'); ?></strong></label><br>
                    <span class="description"><?php esc_html_e('Sends IP addresses from this site\'s security log to Silent Threads to look up their country. They are looked up in memory and not stored.', 'silent-threads-security'); ?></span>
                </p>
                <p><button type="submit" class="button button-primary"><?php esc_html_e('Save choices', 'silent-threads-security'); ?></button></p>
                <p class="description">
                    <?php if (!empty($consent['at'])): ?>
                        <?php echo esc_html(sprintf(
                            /* translators: 1: date and time, 2: consent text version */
                            __('Last changed %1$s (consent version %2$d). You can change or withdraw these at any time.', 'silent-threads-security'),
                            wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $consent['at']),
                            (int) ($consent['version'] ?? 1)
                        )); ?>
                    <?php else: ?>
                        <?php esc_html_e('Not changed yet: both are off unless they were turned on in the plugin\'s settings. You can change or withdraw them at any time.', 'silent-threads-security'); ?>
                    <?php endif; ?>
                </p>
            </form>

            <section class="wpmm-privacy-card" aria-labelledby="wpmm-pv-third">
                <h2 id="wpmm-pv-third"><?php esc_html_e('Other services the security checks use', 'silent-threads-security'); ?></h2>
                <ul>
                    <li><strong>wpvulnerability.net</strong>: <?php esc_html_e('the names and versions of installed plugins and themes, to warn about known vulnerabilities.', 'silent-threads-security'); ?></li>
                    <li><strong>api.pwnedpasswords.com</strong>: <?php esc_html_e('only the first 5 characters of a password\'s SHA-1 hash, when the password policy checks a new password. The password itself never leaves the site.', 'silent-threads-security'); ?></li>
                    <li><strong>api.wordpress.org</strong>: <?php esc_html_e('downloads official checksums to detect changed core and plugin files.', 'silent-threads-security'); ?></li>
                    <li><?php esc_html_e('With the Pro add-on: Google reCAPTCHA on the login form, only if you set it up; and a download of the public FireHOL IP list.', 'silent-threads-security'); ?></li>
                    <li><?php esc_html_e('Support tickets and chat send what you write, only when you use them.', 'silent-threads-security'); ?></li>
                </ul>
            </section>

            <section class="wpmm-privacy-card" aria-labelledby="wpmm-pv-cookies">
                <h2 id="wpmm-pv-cookies"><?php esc_html_e('Cookies and analytics', 'silent-threads-security'); ?></h2>
                <p><?php esc_html_e('The plugin sets no browser cookies of its own and has no usage analytics or tracking scripts, so there is nothing to accept. WordPress\'s own login cookies are unchanged. On this site the plugin keeps a security log (including IP addresses of blocked requests and sign-in attempts) for protection.','silent-threads-security'); ?></p>
                <?php if ($origin !== ''): ?>
                    <p><a href="<?php echo esc_url($origin . '/privacy'); ?>" target="_blank" rel="noopener"><?php esc_html_e('Silent Threads privacy policy', 'silent-threads-security'); ?></a> &middot; <a href="<?php echo esc_url($origin . '/cookies'); ?>" target="_blank" rel="noopener"><?php esc_html_e('Cookie policy (silenthreads.com)', 'silent-threads-security'); ?></a> &middot; <a href="<?php echo esc_url(admin_url('options-privacy.php?tab=policyguide')); ?>"><?php esc_html_e('Suggested text for your own privacy policy', 'silent-threads-security'); ?></a></p>
                <?php endif; ?>
            </section>
        </div>
        <?php
    }
}
