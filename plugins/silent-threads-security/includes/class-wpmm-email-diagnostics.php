<?php
if (!defined('ABSPATH')) exit;

/**
 * Email delivery diagnostics.
 *
 * Mail always goes through WordPress's own wp_mail(), so it uses whatever this site already has:
 * PHP's mail() (the server's mail program) by default, or SMTP / an email API when an SMTP plugin
 * is active. Nothing here sends mail differently; it only watches the result:
 *  - a failure (wp_mail_failed, wp_mail() returning false, or an error thrown by the mail layer)
 *    is logged without the message body and with the recipient masked, and explained in plain words;
 *  - an admin notice says the server's outgoing mail may be unavailable (until a later email is
 *    accepted, or the notice is dismissed);
 *  - Settings has an "Email delivery" card with a test email and what this server uses to send.
 * wp_mail() returning true only means the mail system accepted the message. It is never reported
 * as "delivered", because WordPress cannot see the recipient's inbox.
 */
class WPMM_Email_Diagnostics {

    const OPTION_RECENT_FAILURE = 'wpmm_email_last_failure';
    const OPTION_LAST_OK        = 'wpmm_email_last_ok';
    const OPTION_DISMISSED      = 'wpmm_email_notice_dismissed';

    /** Transport seen in the last phpmailer_init (mailer type and SMTP host only; never credentials). */
    protected static $transport = null;
    /** Set when a failure is recorded, so a false return without a reason can be caught as well. */
    protected static $failure_recorded = false;

    public static function init() {
        add_action('wp_mail_failed', [__CLASS__, 'on_mail_failed']);
        add_action('wp_mail_succeeded', [__CLASS__, 'on_mail_succeeded']);
        add_action('phpmailer_init', [__CLASS__, 'capture_transport'], PHP_INT_MAX);
        add_action('admin_notices', [__CLASS__, 'render_admin_notice']);
        add_action('admin_post_wpmm_email_test', [__CLASS__, 'handle_test_email']);
        add_action('admin_post_wpmm_email_notice_dismiss', [__CLASS__, 'handle_dismiss_notice']);
        add_filter('wp_mail_from', [__CLASS__, 'from_address']);
        add_filter('wp_mail_from_name', [__CLASS__, 'from_name']);
    }

    // Use a From address on THIS site's own domain (never @silenthreads.com - the customer's
    // server is not authorised to send for our domain and SPF/DMARC would reject it).
    public static function from_address($email) {
        // respect a From already configured by an SMTP plugin
        if ($email && stripos($email, 'wordpress@') !== 0) return $email;
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        $host = preg_replace('/^www\\./i', '', (string) $host);
        $candidate = $host ? 'wordpress@' . $host : '';
        return ($candidate && is_email($candidate)) ? $candidate : $email;
    }

    public static function from_name($name) {
        if ($name && $name !== 'WordPress') return $name;
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        return $site ? $site : 'Silent Threads';
    }

    /**
     * Send mail and report whether the mail system accepted it. On failure, log it (never the code), and if a
     * one-time code is supplied, stash it so a just-authenticated admin can see it on screen.
     */
    public static function send($to, $subject, $message, $headers = [], $onscreen_code = '') {
        self::clear_recent_failure();
        $ok = WPMM_Email_Template::mail($to, $subject, $message, $headers);
        if (!$ok && $onscreen_code !== '' && current_user_can('manage_options')) {
            set_transient('wpmm_onscreen_code_' . get_current_user_id(), $onscreen_code, 10 * MINUTE_IN_SECONDS);
        }
        return (bool) $ok;
    }

    public static function pop_onscreen_code() {
        $k = 'wpmm_onscreen_code_' . get_current_user_id();
        $c = get_transient($k);
        if ($c !== false) delete_transient($k);
        return $c === false ? '' : $c;
    }

    /* ------------------------------------------------------------------ recording */

    public static function capture_transport($phpmailer) {
        if (!is_object($phpmailer)) return;
        $mailer = isset($phpmailer->Mailer) ? strtolower((string) $phpmailer->Mailer) : '';
        $host   = '';
        if ($mailer === 'smtp' && !empty($phpmailer->Host)) {
            $host = sanitize_text_field((string) $phpmailer->Host) . (!empty($phpmailer->Port) ? ':' . (int) $phpmailer->Port : '');
        }
        self::$transport = ['mailer' => $mailer, 'host' => $host];
    }

    /** Called by WPMM_Email_Template::mail() before each send. */
    public static function begin_send() {
        self::$failure_recorded = false;
    }

    /** Called by WPMM_Email_Template::mail() when wp_mail() returned false without firing wp_mail_failed. */
    public static function failed_without_reason($to, $subject) {
        if (self::$failure_recorded) return;
        self::record_failure($to, $subject, 'wp_mail() returned false without giving a reason. Another plugin may have replaced or stopped WordPress mail.');
    }

    /** Called by WPMM_Email_Template::mail() when the mail layer threw an error instead of returning. */
    public static function failed_with_error($to, $subject, $throwable) {
        $msg = $throwable instanceof \Throwable ? $throwable->getMessage() : 'Unknown error';
        self::record_failure($to, $subject, $msg);
    }

    public static function on_mail_failed($error) {
        $data    = is_wp_error($error) ? $error->get_error_data() : null;
        $to      = is_array($data) && !empty($data['to']) ? $data['to'] : '';
        $subject = is_array($data) && !empty($data['subject']) ? $data['subject'] : '';
        $reason  = is_wp_error($error) ? $error->get_error_message() : '';
        self::record_failure($to, $subject, $reason);
    }

    public static function on_mail_succeeded($mail_data = []) {
        update_option(self::OPTION_LAST_OK, ['time' => time(), 'transport' => self::transport_label()], false);
    }

    protected static function record_failure($to, $subject, $reason) {
        self::$failure_recorded = true;
        try {
            $to_masked = self::mask_recipients($to);
            $subject   = $subject !== '' ? wp_strip_all_tags((string) $subject) : 'unknown subject';
            $reason    = self::redact($reason !== '' ? $reason : 'No reason given');
            $explain   = self::explain($reason);

            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('email_send_failed', $to_masked, sprintf(
                    'An email could not be sent to %s (subject: "%s"). Mail system said: %s. %s',
                    $to_masked, $subject, $reason, $explain
                ));
            }

            update_option(self::OPTION_RECENT_FAILURE, [
                'time'      => time(),
                'to'        => $to_masked,
                'subject'   => $subject,
                'reason'    => $reason,
                'transport' => self::transport_label(),
            ], false);
        } catch (\Throwable $e) {
            // Recording a failure must never break the operation that tried to send the email.
        }
    }

    /* ------------------------------------------------------------------ helpers */

    /** a***@example.com - enough to recognise the address, not enough to harvest it from a log. */
    public static function mask_recipients($to) {
        $list = is_array($to) ? $to : preg_split('/\s*,\s*/', (string) $to);
        $out  = [];
        foreach ((array) $list as $addr) {
            $addr = trim((string) $addr);
            if ($addr === '') continue;
            if (preg_match('/<([^>]+)>/', $addr, $m)) $addr = $m[1];
            $at = strrpos($addr, '@');
            $out[] = $at === false ? '***' : substr($addr, 0, 1) . '***' . substr($addr, $at);
        }
        return $out ? implode(', ', $out) : 'unknown recipient';
    }

    /** Keep the mail system's message readable but remove addresses and anything that looks like a secret. */
    public static function redact($reason) {
        $reason = wp_strip_all_tags((string) $reason);
        $reason = preg_replace_callback('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', function ($m) { return self::mask_recipients($m[0]); }, $reason);
        $reason = preg_replace('/((?:pass(?:word)?|pwd|secret|token|api[_-]?key|auth)\s*[=:]\s*)\S+/i', '$1[hidden]', $reason);
        $reason = trim(preg_replace('/\s+/', ' ', $reason));
        return function_exists('mb_substr') ? mb_substr($reason, 0, 300) : substr($reason, 0, 300);
    }

    /** Plain-language reason for the most common mail errors. */
    public static function explain($reason) {
        $r = (string) $reason;
        if (stripos($r, 'Could not instantiate mail function') !== false) {
            return 'PHP\'s mail() function failed on this server: WordPress handed the message to the server\'s own mail program and it refused it or is not available. Usual causes are mail() being disabled by the host, no mail program (sendmail) installed on the server (common on VPS, Docker and local test servers), or the host blocking or limiting outgoing mail. Your hosting provider can enable it, or you can send through SMTP with any SMTP plugin.';
        }
        if (preg_match('/undefined function mail|mail\(\) has been disabled/i', $r)) {
            return 'PHP\'s mail() function is disabled on this server. Ask your host to enable it, or send through SMTP with any SMTP plugin.';
        }
        if (preg_match('/could not authenticate|authentication (?:failed|unsuccessful)|535/i', $r)) {
            return 'The SMTP server rejected the username or password set in your SMTP plugin.';
        }
        if (preg_match('/SMTP connect\(\) failed|failed to connect|connection (?:refused|timed out)|could not connect/i', $r)) {
            return 'This server could not connect to the SMTP server set in your SMTP plugin. Check the host, port and encryption, and whether your host blocks outgoing mail ports.';
        }
        if (preg_match('/invalid address:\s*\((?:From|Sender)\)/i', $r)) {
            return 'The sender (From) address is not valid. This happens when the site address is an IP address or "localhost". Set a real From address with an SMTP plugin, or use a domain name for the site.';
        }
        if (preg_match('/invalid address|at least one recipient/i', $r)) {
            return 'The recipient address is not valid. Check the alert email address in Settings.';
        }
        if (preg_match('/sender address rejected|relay|not permitted|not allowed to send|SPF|DMARC/i', $r)) {
            return 'The mail server refused the sender or recipient (sender or relay policy). Sending from an address on this site\'s own domain, or through SMTP, usually fixes it.';
        }
        if (stripos($r, 'replaced or stopped') !== false) {
            return 'Check any plugin that changes how WordPress sends email.';
        }
        return 'The server\'s mail system reported an error. Your host or your SMTP plugin\'s email log will have more detail.';
    }

    protected static function transport_label() {
        $t = self::$transport;
        if (!$t) return '';
        switch ($t['mailer']) {
            case 'smtp':     return 'SMTP' . ($t['host'] ? ' (' . $t['host'] . ')' : '');
            case 'mail':     return 'PHP mail() (the server\'s mail program)';
            case 'sendmail': return 'sendmail';
            case 'qmail':    return 'qmail';
            default:         return $t['mailer'];
        }
    }

    /** Folder or file of the plugin a callback belongs to, or '' when it is WordPress core / this plugin. */
    protected static function callback_owner($callback) {
        try {
            if (is_string($callback) && strpos($callback, '::') !== false) $callback = explode('::', $callback, 2);
            if (is_array($callback) && count($callback) === 2) {
                $ref = new \ReflectionMethod(is_object($callback[0]) ? get_class($callback[0]) : $callback[0], $callback[1]);
            } elseif ($callback instanceof \Closure || is_string($callback)) {
                $ref = new \ReflectionFunction($callback);
            } else {
                return '';
            }
            return self::plugin_of_file((string) $ref->getFileName());
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected static function plugin_of_file($file) {
        $file = wp_normalize_path($file);
        foreach ([WP_PLUGIN_DIR, WPMU_PLUGIN_DIR] as $dir) {
            $dir = trailingslashit(wp_normalize_path($dir));
            if ($dir !== '/' && strpos($file, $dir) === 0) {
                $rel  = substr($file, strlen($dir));
                $slug = strtok($rel, '/');
                if ($slug === false || $slug === basename(WPMM_PLUGIN_DIR)) return '';
                return preg_replace('/\.php$/', '', $slug);
            }
        }
        return '';
    }

    /** What this server will use to send mail. Read-only; no credentials are read or shown. */
    public static function environment() {
        $env = [];

        // A plugin may replace wp_mail() itself (some email-API plugins do).
        $env['wp_mail_owner'] = '';
        try {
            $ref = new \ReflectionFunction('wp_mail');
            $env['wp_mail_owner'] = self::plugin_of_file((string) $ref->getFileName());
        } catch (\Throwable $e) {}

        // Plugins that adjust PHPMailer (SMTP plugins do this).
        $owners = [];
        global $wp_filter;
        if (isset($wp_filter['phpmailer_init']) && is_object($wp_filter['phpmailer_init'])) {
            foreach ((array) $wp_filter['phpmailer_init']->callbacks as $callbacks) {
                foreach ((array) $callbacks as $cb) {
                    $o = self::callback_owner($cb['function'] ?? null);
                    if ($o !== '') $owners[$o] = true;
                }
            }
        }
        $env['mail_plugins'] = array_keys($owners);

        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        $env['php_mail'] = function_exists('mail') && !in_array('mail', $disabled, true);
        $env['windows']  = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $env['sendmail_path'] = $env['windows'] ? '' : (string) ini_get('sendmail_path');
        $env['smtp_ini'] = $env['windows'] ? trim((string) ini_get('SMTP')) . ':' . (int) ini_get('smtp_port') : '';

        $env['from']     = apply_filters('wp_mail_from', 'wordpress@' . preg_replace('/^www\./i', '', (string) wp_parse_url(home_url(), PHP_URL_HOST)));
        $env['last_ok']  = get_option(self::OPTION_LAST_OK, null);
        $env['failure']  = self::get_recent_failure();
        return $env;
    }

    public static function get_recent_failure() {
        $failure = get_option(self::OPTION_RECENT_FAILURE, null);
        if (!is_array($failure) || empty($failure['time'])) return null;
        if ((time() - (int) $failure['time']) > 7 * DAY_IN_SECONDS) return null;
        return $failure;
    }

    public static function clear_recent_failure() {
        delete_option(self::OPTION_RECENT_FAILURE);
    }

    /* ------------------------------------------------------------------ admin UI */

    protected static function settings_url() {
        return admin_url('admin.php?page=wpmm-dashboard&view=settings') . '#wpmm-email-delivery';
    }

    public static function render_admin_notice() {
        if (!current_user_can('manage_options')) return;
        $failure = self::get_recent_failure();
        if (!$failure) return;
        $ok = get_option(self::OPTION_LAST_OK, null);
        if (is_array($ok) && !empty($ok['time']) && (int) $ok['time'] > (int) $failure['time']) return; // mail works again
        if ((int) get_option(self::OPTION_DISMISSED, 0) >= (int) $failure['time']) return;

        $dismiss = wp_nonce_url(admin_url('admin-post.php?action=wpmm_email_notice_dismiss'), 'wpmm_email_notice_dismiss');
        ?>
        <div class="notice notice-warning">
            <p><strong>Silent Threads Security: this server's outgoing email may not be working.</strong>
            An email to <?php echo esc_html($failure['to']); ?> (subject: "<?php echo esc_html($failure['subject']); ?>") could not be sent <?php echo esc_html(human_time_diff((int) $failure['time']) . ' ago'); ?>.
            Mail system said: <em><?php echo esc_html($failure['reason']); ?></em></p>
            <p><?php echo esc_html(self::explain($failure['reason'])); ?> Security protection (scans, firewall, login protection) keeps running; only email alerts are affected.</p>
            <p><a class="button button-primary" style="background:#702B38;border-color:#702B38;color:#FBF8F3;box-shadow:none;" href="<?php echo esc_url(self::settings_url()); ?>">Check email delivery</a>
            <a class="button" style="border-color:#B58A45;color:#111318;background:#FBF8F3;box-shadow:none;" href="<?php echo esc_url($dismiss); ?>">Dismiss</a></p>
        </div>
        <?php
    }

    public static function handle_dismiss_notice() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_email_notice_dismiss');
        update_option(self::OPTION_DISMISSED, time(), false);
        $back = wp_get_referer();
        wp_safe_redirect($back ? $back : admin_url());
        exit;
    }

    public static function handle_test_email() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_email_test');

        $to = isset($_POST['wpmm_test_to']) ? sanitize_email(wp_unslash($_POST['wpmm_test_to'])) : '';
        if (!$to || !is_email($to)) {
            $to = wp_get_current_user()->user_email ?: get_option('admin_email');
        }

        self::$transport = null;
        $before = get_option(self::OPTION_RECENT_FAILURE, null);
        $ok = WPMM_Email_Template::mail(
            $to,
            '[' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . '] Email delivery test',
            "This is a test email from Silent Threads Security.\n\nIf you can read this, email from " . home_url() . " reaches this inbox, and security alerts will too.\n\nSent " . wp_date('j F Y, H:i') . '.'
        );
        $after = get_option(self::OPTION_RECENT_FAILURE, null);

        $result = [
            'ok'        => (bool) $ok,
            'to'        => $to,
            'transport' => self::transport_label(),
            'reason'    => '',
            'time'      => time(),
        ];
        if (!$ok && is_array($after) && $after !== $before) {
            $result['reason'] = (string) $after['reason'];
        }
        set_transient('wpmm_email_test_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('email_test', self::mask_recipients($to), $ok
                ? 'Test email accepted by the mail system' . ($result['transport'] ? ' (' . $result['transport'] . ')' : '') . '. Delivery to the inbox cannot be confirmed by WordPress.'
                : 'Test email could not be sent. ' . ($result['reason'] ? 'Mail system said: ' . $result['reason'] : ''));
        }

        $back = wp_get_referer();
        if (!$back || strpos($back, 'page=wpmm') === false) $back = admin_url('admin.php?page=wpmm-dashboard&view=settings');
        wp_safe_redirect(add_query_arg('email_test', '1', remove_query_arg('email_test', $back)) . '#wpmm-email-delivery');
        exit;
    }

    /** "Email delivery" card for the Settings screen. */
    public static function render_settings_card() {
        if (!current_user_can('manage_options')) return;
        $env    = self::environment();
        $result = isset($_GET['email_test']) ? get_transient('wpmm_email_test_' . get_current_user_id()) : false;
        $me     = wp_get_current_user()->user_email ?: get_option('admin_email');

        if ($env['wp_mail_owner'] !== '') {
            $method = 'Handled by the plugin "' . $env['wp_mail_owner'] . '" (it replaces WordPress mail).';
        } elseif ($env['mail_plugins']) {
            $method = 'WordPress mail, adjusted by: ' . implode(', ', $env['mail_plugins']) . ' (usually an SMTP plugin).';
        } else {
            $method = 'WordPress mail through PHP mail(), the server\'s own mail program. No SMTP plugin detected (none is required).';
        }
        $row = function ($label, $value) {
            echo '<tr><th scope="row" style="width:190px;">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        };
        ?>
        <div class="wpmm2-card" id="wpmm-email-delivery">
            <div class="wpmm2-card-title">Email delivery</div>
            <div class="wpmm2-card-desc">Alerts, reports and login codes are sent with WordPress's own mail function, so they use whatever this site already uses: PHP mail() by default, or SMTP if you use an SMTP plugin. Send a test email to check it works. A message accepted by the mail system can still end up in spam, so look for it in your inbox.</div>

            <?php if (is_array($result)): ?>
                <?php if ($result['ok']): ?>
                    <div class="notice notice-success inline"><p><strong>Test email accepted by the mail system</strong><?php echo $result['transport'] ? ' (' . esc_html($result['transport']) . ')' : ''; ?> for <?php echo esc_html($result['to']); ?>. WordPress cannot confirm inbox delivery: check that inbox, and the spam folder, in the next few minutes.</p></div>
                <?php else: ?>
                    <div class="notice notice-error inline"><p><strong>The test email could not be sent.</strong><?php if ($result['reason']): ?> Mail system said: <em><?php echo esc_html($result['reason']); ?></em><?php endif; ?></p>
                    <p><?php echo esc_html(self::explain($result['reason'])); ?></p></div>
                <?php endif; ?>
            <?php endif; ?>

            <table class="form-table" role="presentation" style="margin-top:6px;">
                <?php
                $row('Sending method', $method);
                if ($env['wp_mail_owner'] === '' && !$env['mail_plugins']) {
                    $row('PHP mail()', $env['php_mail'] ? 'Available' : 'Disabled on this server (emails cannot be sent until your host enables it or an SMTP plugin is used)');
                    if ($env['windows']) {
                        $row('PHP mail server', $env['smtp_ini'] . ' (from php.ini)');
                    } elseif ($env['sendmail_path'] !== '') {
                        $row('Mail program', $env['sendmail_path']);
                    }
                }
                $row('From address', (string) $env['from']);
                $ok = $env['last_ok'];
                $row('Last email accepted', is_array($ok) && !empty($ok['time']) ? human_time_diff((int) $ok['time']) . ' ago' . (!empty($ok['transport']) ? ' via ' . $ok['transport'] : '') : 'None recorded yet');
                $f = $env['failure'];
                $row('Last failure', $f ? human_time_diff((int) $f['time']) . ' ago: ' . $f['reason'] : 'None in the last 7 days');
                ?>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-no-autosave style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:8px;">
                <?php wp_nonce_field('wpmm_email_test'); ?>
                <input type="hidden" name="action" value="wpmm_email_test">
                <label for="wpmm-test-to" class="screen-reader-text">Send the test email to</label>
                <input type="email" id="wpmm-test-to" name="wpmm_test_to" value="<?php echo esc_attr($me); ?>" class="regular-text" required>
                <button type="submit" class="wpmm2-btn is-primary">Send test email</button>
            </form>
        </div>
        <?php
        if (is_array($result)) delete_transient('wpmm_email_test_' . get_current_user_id());
    }
}
