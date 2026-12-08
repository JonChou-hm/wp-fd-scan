<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Trial_Manager {
    private const COUNTERS_OPTION = 'pbggl_value_counters';
    private const STATE_OPTION = 'pbggl_trial_local_state';

    public function register_hooks(): void {
        add_action('init', [$this, 'maybe_initialize_trial'], 1);
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('pbggl_value_counter', [$this, 'increment'], 10, 2);
        add_action('pbggl_health_check', [$this, 'maybe_send_reminder'], 50);
    }

    public function maybe_initialize_trial(): void {
        if (!Entitlements::is_trial()) {
            return;
        }
        $state = get_option(self::STATE_OPTION, []);
        $state = is_array($state) ? $state : [];
        $trial_end = Entitlements::trial_ends_at();
        $fingerprint = gmdate('Y-m-d', $trial_end);
        if (($state['fingerprint'] ?? '') === $fingerprint) {
            return;
        }
        update_option(self::COUNTERS_OPTION, ['started_at' => time(), 'updated_at' => time()], false);
        update_option(self::STATE_OPTION, [
            'fingerprint' => $fingerprint,
            'ends_at' => $trial_end,
            'started_at' => time(),
            'reminders' => [],
        ], false);
    }

    public function increment(string $key, int $amount = 1): void {
        if (!Entitlements::is_trial()) {
            return;
        }
        $key = sanitize_key($key);
        if ($key === '' || $amount === 0) {
            return;
        }
        $counters = get_option(self::COUNTERS_OPTION, []);
        $counters = is_array($counters) ? $counters : [];
        $counters[$key] = max(0, (int)($counters[$key] ?? 0) + $amount);
        $counters['updated_at'] = time();
        update_option(self::COUNTERS_OPTION, $counters, false);
    }

    public function counters(): array {
        $counters = get_option(self::COUNTERS_OPTION, []);
        return is_array($counters) ? $counters : [];
    }

    public function maybe_send_reminder(): void {
        $state = get_option(self::STATE_OPTION, []);
        $state = is_array($state) ? $state : [];
        if (empty($state['started_at'])) {
            return;
        }
        $reminders = isset($state['reminders']) && is_array($state['reminders']) ? $state['reminders'] : [];
        $milestone = '';
        $subject = '';
        $message = '';
        $reminder_day = 0;
        if (Entitlements::is_trial()) {
            $days = Entitlements::trial_days_remaining();
            foreach ([1, 3, 7] as $threshold) {
                if ($days <= $threshold && empty($reminders['day_' . $threshold])) {
                    $reminder_day = $threshold;
                    break;
                }
            }
            if ($reminder_day === 0) {
                return;
            }
            $milestone = 'day_' . $reminder_day;
            $subject = sprintf(_n('[GGL Suite] %d day remains in your Pro trial', '[GGL Suite] %d days remain in your Pro trial', $days, 'ggl-suite'), $days);
            $message = sprintf(
                __('Your GGL Suite Pro trial has %1$d day(s) remaining. Your configuration will be preserved if the trial expires. Review your trial value and plan options here: %2$s', 'ggl-suite'),
                $days,
                admin_url('admin.php?page=pbggl')
            );
        } elseif (Entitlements::has_expired_trial()) {
            $milestone = 'expired';
            $subject = __('[GGL Suite] Your Pro trial has ended', 'ggl-suite');
            $message = sprintf(
                __('Your Pro configuration is preserved and Pro-only automation is paused. Review the value summary or restore Pro access here: %s', 'ggl-suite'),
                admin_url('admin.php?page=pbggl')
            );
        }
        if ($milestone === '' || !empty($reminders[$milestone])) {
            return;
        }
        $email = sanitize_email((string)get_option('admin_email'));
        if ($email !== '' && wp_mail($email, $subject, $message)) {
            $reminders[$milestone] = time();
            if ($reminder_day > 0) {
                foreach ([7, 3, 1] as $threshold) {
                    if ($threshold > $reminder_day && empty($reminders['day_' . $threshold])) {
                        $reminders['day_' . $threshold] = 'skipped';
                    }
                }
            }
            $state['reminders'] = $reminders;
            update_option(self::STATE_OPTION, $state, false);
        }
    }

    public function render_notice(): void {
        if (!current_user_can('manage_options') || !$this->is_plugin_screen()) {
            return;
        }
        if (Entitlements::is_trial()) {
            $days = Entitlements::trial_days_remaining();
            $class = in_array($days, [7, 3, 1, 0], true) ? 'notice notice-warning' : 'notice notice-info';
            echo '<div class="' . esc_attr($class) . '"><p><strong>' . esc_html(sprintf(
                _n('GGL Suite Pro trial: %d day remaining.', 'GGL Suite Pro trial: %d days remaining.', $days, 'ggl-suite'),
                $days
            )) . '</strong> ' . esc_html__('Your Pro configuration is retained when the trial ends; paid automation pauses until a Pro plan is active.', 'ggl-suite') . '</p></div>';
            return;
        }
        if (Entitlements::has_used_trial() && Entitlements::plan() === 'free') {
            $counters = $this->counters();
            $features = $this->used_pro_features($counters);
            echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__('Your GGL Suite Pro trial has ended.', 'ggl-suite') . '</strong> ';
            echo esc_html(sprintf(
                __('During evaluation, GGL Suite ran %1$d health checks, processed %2$d feed products, checked %3$d catalog products, completed %4$d advanced feed operations, created %5$d audiences, processed %6$d audience records, protected %7$d server events and recovered %8$d purchases. Your configuration is preserved.', 'ggl-suite'),
                (int)($counters['health_runs'] ?? 0),
                (int)($counters['feed_products_processed'] ?? 0),
                (int)($counters['catalog_products_checked'] ?? 0),
                (int)($counters['advanced_feed_operations'] ?? 0),
                (int)($counters['audiences_created'] ?? 0),
                (int)($counters['audience_records_processed'] ?? 0),
                (int)($counters['protected_events_delivered'] ?? 0),
                (int)($counters['recovered_purchases'] ?? 0)
            ));
            if (!empty($features)) {
                echo ' ' . esc_html(sprintf(__('Pro workflow areas actually used: %s.', 'ggl-suite'), implode(', ', $features)));
            }
            echo ' <a href="' . esc_url(pbggl_pricing_url()) . '">' . esc_html__('Choose a Pro plan', 'ggl-suite') . '</a></p></div>';
        }
    }

    private function used_pro_features(array $counters): array {
        $features = [];
        if ((int)($counters['advanced_feed_operations'] ?? 0) > 0) $features[] = __('advanced feeds', 'ggl-suite');
        if ((int)($counters['audiences_created'] ?? 0) > 0) $features[] = __('intelligent audiences', 'ggl-suite');
        if ((int)($counters['protected_events_delivered'] ?? 0) > 0 || (int)($counters['failed_recoveries'] ?? 0) > 0) $features[] = __('Purchase Protection', 'ggl-suite');
        if ((int)($counters['advanced_catalog_monitor_runs'] ?? 0) > 0) $features[] = __('advanced Catalog Health', 'ggl-suite');
        if ((int)($counters['profit_reporting_used'] ?? 0) > 0) $features[] = __('profit and POAS reporting', 'ggl-suite');
        if ((int)($counters['reconciliation_used'] ?? 0) > 0) $features[] = __('detailed reconciliation', 'ggl-suite');
        return $features;
    }

    private function is_plugin_screen(): bool {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return in_array($page, ['pbggl', 'pbggl-pluginbros', 'ggl-suite'], true);
    }
}
