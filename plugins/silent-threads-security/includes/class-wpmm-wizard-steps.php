<?php
if (!defined('ABSPATH')) exit;

class WPMM_Wizard_Steps {

    protected static function nav_buttons($show_skip = true) {
        ?>
        <div class="wpmm-wizard-nav">
            <?php if ($show_skip): ?>
                <button type="button" class="wpmm-wizard-btn-text wpmm-wizard-skip-step">Skip for now</button>
            <?php endif; ?>
            <button type="button" class="wpmm-wizard-btn-primary wpmm-wizard-continue">Continue</button>
        </div>
        <?php
    }

    public static function render_welcome($progress) {
        ?>
        <div class="wpmm-wizard-step wpmm-wizard-step-welcome">
            <div class="wpmm-wizard-icon">&#128737;</div>
            <h1>Let's secure your site in under 2 minutes.</h1>
            <p class="wpmm-wizard-subtitle">A few quick questions and we'll have real protection running - scans, a firewall, and alerts, all configured for you.</p>
            <button type="button" class="wpmm-wizard-btn-primary wpmm-wizard-btn-large wpmm-wizard-continue">Get Started</button>
            <p><button type="button" class="wpmm-wizard-btn-text wpmm-wizard-skip-wizard">Skip setup, I'll do it myself</button></p>
        </div>
        <?php
    }

    public static function render_baseline($progress) {
        global $wp_version;
        $php_version = PHP_VERSION;
        $plugin_count = count(get_option('active_plugins', []));
        $theme_count = count(wp_get_themes());
        $has_ssl = is_ssl() || strpos(home_url(), 'https://') === 0;
        // WordPress 7.2 turns WP_DEBUG on by default for environment type "local": not a live-site risk.
        $is_local_env = function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local';
        $debug_exposed = !$is_local_env && defined('WP_DEBUG') && WP_DEBUG && (!defined('WP_DEBUG_DISPLAY') || WP_DEBUG_DISPLAY);
        $php_outdated = version_compare($php_version, '8.0', '<');

        $recommendations = [];
        if ($php_outdated) {
            $recommendations[] = ['alert-triangle', 'warning', "PHP $php_version is outdated - ask your host to upgrade to PHP 8.0 or newer for better performance and security."];
        }
        if ($debug_exposed) {
            $recommendations[] = ['alert-triangle', 'danger', 'WP_DEBUG is enabled and visible on the front end - this can leak file paths and database details to visitors. This should be disabled on a live site.'];
        }
        if (!$has_ssl) {
            $recommendations[] = ['alert-triangle', 'warning', "This site isn't running over HTTPS - passwords and cookies can be intercepted on an unencrypted connection."];
        }
        if (empty($recommendations)) {
            $recommendations[] = ['check-circle-2', 'success', 'No obvious environment issues found - your basic setup looks healthy.'];
        }
        ?>
        <div class="wpmm-wizard-step" style="text-align:left;">
            <h1 style="text-align:center;">Checking your site&hellip;</h1>
            <p class="wpmm-wizard-subtitle" style="text-align:center;">A quick look at your environment - not a full malware scan yet, just the basics.</p>

            <div class="wpmm-wizard-baseline-grid">
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">WordPress</span><span class="wpmm-wizard-baseline-value"><?php echo esc_html($wp_version); ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">PHP</span><span class="wpmm-wizard-baseline-value"><?php echo esc_html($php_version); ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Active Plugins</span><span class="wpmm-wizard-baseline-value"><?php echo (int) $plugin_count; ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Themes Installed</span><span class="wpmm-wizard-baseline-value"><?php echo (int) $theme_count; ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">SSL / HTTPS</span><span class="wpmm-wizard-baseline-value"><?php echo $has_ssl ? '&#9989; Active' : '&#10060; Not detected'; ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Debug Mode</span><span class="wpmm-wizard-baseline-value"><?php echo $debug_exposed ? '&#9888;&#65039; Exposed' : '&#9989; Safe'; ?></span></div>
            </div>

            <h3 style="margin-top:20px;">Quick Recommendations</h3>
            <?php foreach ($recommendations as [$icon, $tone, $text]): ?>
                <div class="wpmm-wizard-rec wpmm-wizard-rec-<?php echo esc_attr($tone); ?>"><?php echo esc_html($text); ?></div>
            <?php endforeach; ?>

            <?php self::nav_buttons(); ?>
        </div>
        <?php
    }

    public static function render_schedule($progress) {
        $current = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_scan_schedule() : 'wpmm_weekly';
        $is_free_tier = false; 
        ?>
        <div class="wpmm-wizard-step" style="text-align:left;">
            <h1 style="text-align:center;">Scan Schedule</h1>
            <p class="wpmm-wizard-subtitle" style="text-align:center;">How often should we automatically scan your site for threats?</p>

            <label class="wpmm-wizard-check-row">
                <input type="radio" name="schedule" value="wpmm_7hours" <?php checked($current, 'wpmm_7hours'); ?> <?php checked(!in_array($current, ['wpmm_daily', 'wpmm_3days', 'wpmm_weekly'], true)); ?>>
                <span class="wpmm-wizard-check-text"><strong>Every 7 Hours</strong><br><span class="wpmm-wizard-check-desc">Recommended default - catches problems within hours, not days, with negligible performance impact.</span></span>
            </label>
            <label class="wpmm-wizard-check-row">
                <input type="radio" name="schedule" value="wpmm_daily" <?php checked($current, 'wpmm_daily'); ?>>
                <span class="wpmm-wizard-check-text"><strong>Daily</strong><br><span class="wpmm-wizard-check-desc">Most thorough - catches problems within 24 hours.</span></span>
            </label>
            <label class="wpmm-wizard-check-row">
                <input type="radio" name="schedule" value="wpmm_3days" <?php checked($current, 'wpmm_3days'); ?>>
                <span class="wpmm-wizard-check-text"><strong>Every 3 Days</strong><br><span class="wpmm-wizard-check-desc">A good balance for most sites.</span></span>
            </label>
            <label class="wpmm-wizard-check-row">
                <input type="radio" name="schedule" value="wpmm_weekly" <?php checked($current, 'wpmm_weekly'); ?>>
                <span class="wpmm-wizard-check-text"><strong>Weekly</strong><br><span class="wpmm-wizard-check-desc">Lightest touch - good for low-traffic or low-risk sites.</span></span>
            </label>

            <?php self::nav_buttons(); ?>
        </div>
        <?php
    }

    public static function save_schedule($post_data) {
        $schedule = isset($post_data['schedule']) ? sanitize_key($post_data['schedule']) : 'wpmm_weekly';
        if (class_exists('WPMM_Scanner')) {
            WPMM_Scanner::set_scan_schedule($schedule);
        }
        return true;
    }

    public static function render_hardening($progress) {
        $checks = class_exists('WPMM_Hardening') ? WPMM_Hardening::get_checks() : [];
        $has_https = class_exists('WPMM_Hardening') && WPMM_Hardening::site_has_https();
        ?>
        <div class="wpmm-wizard-step" style="text-align:left;">
            <h1 style="text-align:center;">Hardening Checklist</h1>
            <p class="wpmm-wizard-subtitle" style="text-align:center;">Common hardening steps, pre-selected with our recommended defaults. Uncheck anything you don't want, then apply the rest in one go.</p>

            <?php if (!$has_https): ?>
                <div class="wpmm-wizard-notice">HTTPS wasn't detected on this site, so "Secure Admin Cookies" and "Force HTTPS" are left unchecked below - turning those on without working HTTPS first could lock you out of wp-admin.</div>
            <?php endif; ?>

            <?php
            // Nginx never reads .htaccess: these four fixes are .htaccess rules only, so on Nginx they
            // can't be applied from here (the Hardening Center lists the equivalent Nginx rules).
            $server_software = strtolower(isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '');
            $is_nginx = strpos($server_software, 'nginx') !== false;
            $htaccess_only = ['protect_wp_config', 'disable_uploads_php', 'disable_directory_listing', 'block_sensitive_file_exposure'];
            if ($is_nginx): ?>
                <div class="wpmm-wizard-notice">This site runs on Nginx, which doesn't read .htaccess files. Four items below need a rule in your Nginx server config instead; the Hardening Center shows the exact lines to add. Everything else applies normally.</div>
            <?php endif; ?>

            <div id="wpmm-wizard-hardening-list">
                <?php foreach ($checks as $key => $meta):
                    $already_on = WPMM_Hardening::is_enabled($key);
                    $needs_nginx_rule = $is_nginx && in_array($key, $htaccess_only, true);
                    $can_fix = WPMM_Hardening::can_auto_fix($key) && !$needs_nginx_rule;
                    $recommend_checked = $can_fix && !$already_on;
                ?>
                    <label class="wpmm-wizard-check-row <?php echo (!$can_fix || $already_on) ? 'is-disabled' : ''; ?>">
                        <input type="checkbox" name="hardening_items[]" value="<?php echo esc_attr($key); ?>"
                            <?php checked($recommend_checked); ?>
                            <?php disabled(!$can_fix || $already_on); ?>>
                        <span class="wpmm-wizard-check-text">
                            <strong><?php echo esc_html($meta['label']); ?></strong>
                            <?php if ($already_on): ?><span class="wpmm-wizard-tag-done">already on</span>
                            <?php elseif ($needs_nginx_rule): ?><span class="wpmm-wizard-tag-note">Nginx: add the server rule</span>
                            <?php elseif (!$can_fix): ?><span class="wpmm-wizard-tag-note">needs HTTPS first</span><?php endif; ?>
                            <br><span class="wpmm-wizard-check-desc"><?php echo esc_html($meta['description']); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div id="wpmm-wizard-hardening-results"></div>

            <div class="wpmm-wizard-nav">
                <button type="button" class="wpmm-wizard-btn-text wpmm-wizard-skip-step">Skip for now</button>
                <button type="button" class="wpmm-wizard-btn-primary" id="wpmm-wizard-apply-hardening" data-custom-handler="1">Apply Selected</button>
            </div>
        </div>
        <?php ob_start(); ?>
        document.getElementById('wpmm-wizard-apply-hardening').addEventListener('click', function () {
            var btn = this;
            var checked = Array.from(document.querySelectorAll('#wpmm-wizard-hardening-list input:checked')).map(function (el) { return el.value; });
            btn.disabled = true;
            btn.textContent = 'Applying\u2026';

            window.wpmmWizardPost('wpmm_wizard_save_step', {
                nonce: window.wpmmWizard.saveNonce,
                step: window.wpmmWizard.currentStep,
                hardening_items: JSON.stringify(checked)
            }).then(function (res) {
                var resultsEl = document.getElementById('wpmm-wizard-hardening-results');
                if (res.success && res.data.results) {
                    var html = '<ul class="wpmm-wizard-fix-results">';
                    res.data.results.forEach(function (r) {
                        html += '<li class="' + (r.ok ? 'is-ok' : 'is-fail') + '">' + (r.ok ? '\u2713 ' : '\u2717 ') + r.label + (r.ok ? '' : ' \u2014 ' + r.error) + '</li>';
                    });
                    html += '</ul>';
                    resultsEl.innerHTML = html;
                }
                setTimeout(function () { window.wpmmWizardGoTo(window.wpmmWizard.nextStepUrl); }, 1400);
            }).catch(function () {
                btn.disabled = false;
                btn.textContent = 'Apply Selected';
            });
        });
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

public static function save_hardening($post_data) {
        $items = isset($post_data['hardening_items']) ? json_decode(wp_unslash($post_data['hardening_items']), true) : [];
        if (!is_array($items)) $items = [];

        $checks = class_exists('WPMM_Hardening') ? WPMM_Hardening::get_checks() : [];
        $results = [];

        foreach ($items as $key) {
            $key = sanitize_key($key);
            if (!isset($checks[$key])) continue;
            $outcome = WPMM_Hardening::apply_fix($key);
            $results[] = [
                'label' => $checks[$key]['label'],
                'ok'    => (bool) ($outcome['ok'] ?? false),
                'error' => $outcome['error'] ?? '',
            ];
        }

update_option('wpmm_wizard_hardening_results', $results, false);

        // Returned to the page so it can show what was applied and what failed (and why).
        return ['results' => $results];
    }

    public static function render_alerts($progress) {
        $settings = get_option('wpmm_notification_settings', [
            'email_enabled' => true, 'email_to' => get_option('admin_email'),
            'slack_enabled' => false, 'slack_webhook' => '',
            'discord_enabled' => false, 'discord_webhook' => '',
        ]);
        ?>
        <div class="wpmm-wizard-step" style="text-align:left;">
            <h1 style="text-align:center;">Alert Setup</h1>
            <p class="wpmm-wizard-subtitle" style="text-align:center;">Get notified the moment something needs your attention.</p>

            <label class="wpmm-wizard-check-row">
                <input type="checkbox" name="email_enabled" value="1" <?php checked(!empty($settings['email_enabled'])); ?>>
                <span class="wpmm-wizard-check-text"><strong>Email</strong><br>
                <input type="email" name="email_to" value="<?php echo esc_attr($settings['email_to'] ?: get_option('admin_email')); ?>" placeholder="you@example.com" style="width:100%; margin-top:6px;"></span>
            </label>
            <label class="wpmm-wizard-check-row">
                <input type="checkbox" name="slack_enabled" value="1" <?php checked(!empty($settings['slack_enabled'])); ?>>
                <span class="wpmm-wizard-check-text"><strong>Slack</strong> <span class="wpmm-wizard-check-desc">(optional)</span><br>
                <input type="text" name="slack_webhook" value="<?php echo esc_attr($settings['slack_webhook'] ?? ''); ?>" placeholder="https://hooks.slack.com/services/..." style="width:100%; margin-top:6px;"></span>
            </label>
            <label class="wpmm-wizard-check-row">
                <input type="checkbox" name="discord_enabled" value="1" <?php checked(!empty($settings['discord_enabled'])); ?>>
                <span class="wpmm-wizard-check-text"><strong>Discord</strong> <span class="wpmm-wizard-check-desc">(optional)</span><br>
                <input type="text" name="discord_webhook" value="<?php echo esc_attr($settings['discord_webhook'] ?? ''); ?>" placeholder="https://discord.com/api/webhooks/..." style="width:100%; margin-top:6px;"></span>
            </label>

            <div id="wpmm-wizard-alert-test-result"></div>

            <div class="wpmm-wizard-nav">
                <button type="button" class="wpmm-wizard-btn-text wpmm-wizard-skip-step">Skip for now</button>
                <div style="display:flex; gap:10px;">
                    <button type="button" class="wpmm-wizard-btn-text" id="wpmm-wizard-test-alert" style="border:1px solid #e2e8f0; border-radius:8px;" data-custom-handler="1">Send Test Alert</button>
                    <button type="button" class="wpmm-wizard-btn-primary wpmm-wizard-continue">Continue</button>
                </div>
            </div>
        </div>
        <?php ob_start(); ?>
        document.getElementById('wpmm-wizard-test-alert').addEventListener('click', function () {
            var btn = this;
            var fd = {
                nonce: window.wpmmWizard.saveNonce,
                step: window.wpmmWizard.currentStep,
                email_enabled: document.querySelector('[name=email_enabled]').checked ? '1' : '',
                email_to: document.querySelector('[name=email_to]').value,
                slack_enabled: document.querySelector('[name=slack_enabled]').checked ? '1' : '',
                slack_webhook: document.querySelector('[name=slack_webhook]').value,
                discord_enabled: document.querySelector('[name=discord_enabled]').checked ? '1' : '',
                discord_webhook: document.querySelector('[name=discord_webhook]').value,
                send_test: '1'
            };
            btn.textContent = 'Sending\u2026';
            window.wpmmWizardPost('wpmm_wizard_save_step', fd).then(function (res) {
                document.getElementById('wpmm-wizard-alert-test-result').innerHTML =
                    '<div class="wpmm-wizard-notice" style="margin-top:12px;">' + (res.success ? 'Test alert handed to the mail system - check your inbox (and spam folder); WordPress cannot confirm delivery.' : 'Could not send - check the details above.') + '</div>';
                btn.textContent = 'Send Test Alert';
            });
        });
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

    public static function save_alerts($post_data) {
        $settings = [
            'email_enabled'   => !empty($post_data['email_enabled']),
            'email_to'        => sanitize_email($post_data['email_to'] ?? get_option('admin_email')),
            'slack_enabled'   => !empty($post_data['slack_enabled']),
            'slack_webhook'   => esc_url_raw($post_data['slack_webhook'] ?? ''),
            'discord_enabled' => !empty($post_data['discord_enabled']),
            'discord_webhook' => esc_url_raw($post_data['discord_webhook'] ?? ''),
            'min_severity'    => 'high',
        ];
        update_option('wpmm_notification_settings', $settings);

        if (!empty($post_data['send_test']) && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('test', 'This is a test alert from the Silent Threads Security Setup Wizard.', 'high');
        }
        return true;
    }

    public static function render_2fa($progress) {
        $current_user = wp_get_current_user();
        $already_enabled = get_option(class_exists('WPMM_Two_Factor') ? WPMM_Two_Factor::OPTION_ENABLED : 'wpmm_2fa_enabled');
        ?>
        <div class="wpmm-wizard-step">
            <div class="wpmm-wizard-icon">&#128272;</div>
            <h1>Secure Your Account</h1>
            <p class="wpmm-wizard-subtitle">Two-factor authentication is the single highest-value thing you can do to protect <strong><?php echo esc_html($current_user->user_login); ?></strong>'s account. Even if your password leaks, an attacker still can't log in without the code sent to your email.</p>

            <?php if ($already_enabled): ?>
                <div class="wpmm-wizard-tag-done" style="display:inline-block; font-size:13px; padding:6px 14px;">Already enabled site-wide</div>
            <?php else: ?>
                <label class="wpmm-wizard-check-row" style="max-width:420px; margin:0 auto;">
                    <input type="checkbox" name="enable_2fa" value="1" checked>
                    <span class="wpmm-wizard-check-text"><strong>Enable Two-Factor Authentication</strong><br><span class="wpmm-wizard-check-desc">Required for administrators going forward.</span></span>
                </label>
            <?php endif; ?>

            <div class="wpmm-wizard-nav">
                <button type="button" class="wpmm-wizard-btn-text wpmm-wizard-skip-step">Skip for now</button>
                <button type="button" class="wpmm-wizard-btn-primary wpmm-wizard-continue">Continue</button>
            </div>
        </div>
        <?php
    }

    public static function save_2fa($post_data) {
        if (!empty($post_data['enable_2fa']) && class_exists('WPMM_Two_Factor')) {
            update_option(WPMM_Two_Factor::OPTION_ENABLED, 1);
            update_option(WPMM_Two_Factor::OPTION_SCOPE, 'administrators');
        }
        return true;
    }

    public static function render_first_scan($progress) {
        $summary = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_summary() : [];
        $has_scanned_before = !empty($summary['last_scan']);
        ?>
        <div class="wpmm-wizard-step">
            <h1>Run Your First Scan</h1>
            <p class="wpmm-wizard-subtitle">This runs in the background - you can move to the next step while it finishes.</p>

            <div id="wpmm-wizard-scan-status">
                <?php if ($has_scanned_before): ?>
                    <div class="wpmm-wizard-tag-done" style="display:inline-block; font-size:13px; padding:6px 14px;">Already scanned - last scan: <?php echo esc_html($summary['last_scan']); ?> UTC</div>
                <?php endif; ?>
            </div>

            <button type="button" class="wpmm-wizard-btn-primary wpmm-wizard-btn-large" id="wpmm-wizard-run-first-scan"><?php echo $has_scanned_before ? 'Run Another Scan' : 'Run Your First Scan Now'; ?></button>

            <?php self::nav_buttons(); ?>
        </div>
        <?php ob_start(); ?>
        document.getElementById('wpmm-wizard-run-first-scan').addEventListener('click', function () {
            var btn = this;
            btn.disabled = true;
            btn.textContent = 'Starting scan\u2026';
            window.wpmmWizardPost('wpmm_wizard_save_step', {
                nonce: window.wpmmWizard.saveNonce,
                step: window.wpmmWizard.currentStep,
                trigger_scan: '1'
            }).then(function (res) {
                document.getElementById('wpmm-wizard-scan-status').innerHTML =
                    '<div class="wpmm-wizard-notice">Scan running in the background - feel free to continue, this will keep going.</div>';
                btn.textContent = 'Scan Started';
            });
        });
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

public static function save_first_scan($post_data) {
        if (!empty($post_data['trigger_scan']) && class_exists('WPMM_Scanner')) {
            if (!wp_next_scheduled('wpmm_wizard_triggered_scan')) {
                wp_schedule_single_event(time(), 'wpmm_wizard_triggered_scan');
            }
            spawn_cron();
        }
        return true;
    }

    public static function render_complete($progress) {
        if (class_exists('WPMM_Wizard')) {
            WPMM_Wizard::mark_step_complete('complete');
        }

        $summary = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_summary() : [];
        $schedule_labels = ['wpmm_7hours' => 'Every 7 Hours', 'wpmm_daily' => 'Daily', 'wpmm_3days' => 'Every 3 Days', 'wpmm_weekly' => 'Weekly'];
        $schedule = class_exists('WPMM_Scanner') ? WPMM_Scanner::get_scan_schedule() : 'wpmm_weekly';
        $hardening_results = get_option('wpmm_wizard_hardening_results', []);
        $hardening_applied = count(array_filter($hardening_results, function ($r) { return $r['ok']; }));
        $notif_settings = get_option('wpmm_notification_settings', []);
        $alerts_on = !empty($notif_settings['email_enabled']) || !empty($notif_settings['slack_enabled']) || !empty($notif_settings['discord_enabled']);
        $tfa_on = (bool) get_option('wpmm_2fa_enabled');
        ?>
        <div class="wpmm-wizard-step wpmm-wizard-step-complete">
            <div class="wpmm-wizard-icon">&#9989;</div>
            <h1>You're all set.</h1>
            <p class="wpmm-wizard-subtitle">Here's what's now configured on your site.</p>

            <div class="wpmm-wizard-baseline-grid" style="text-align:left;">
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Scan Schedule</span><span class="wpmm-wizard-baseline-value"><?php echo esc_html($schedule_labels[$schedule] ?? 'Weekly'); ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Hardening Applied</span><span class="wpmm-wizard-baseline-value"><?php echo (int) $hardening_applied; ?> item(s)</span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Alerts</span><span class="wpmm-wizard-baseline-value"><?php echo $alerts_on ? '&#9989; Configured' : 'Not set up'; ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">Two-Factor Auth</span><span class="wpmm-wizard-baseline-value"><?php echo $tfa_on ? '&#9989; Enabled' : 'Not enabled'; ?></span></div>
                <div class="wpmm-wizard-baseline-item"><span class="wpmm-wizard-baseline-label">First Scan</span><span class="wpmm-wizard-baseline-value"><?php echo !empty($summary['last_scan']) ? '&#9989; Running/Complete' : 'Not started'; ?></span></div>
            </div>

            <a href="<?php echo esc_url(admin_url('admin.php?page=wpmm-dashboard')); ?>" class="wpmm-wizard-btn-primary wpmm-wizard-btn-large" style="margin-top:20px;">Go to Dashboard</a>
        </div>
        <?php
    }
}
