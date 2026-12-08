<?php
if (!defined('ABSPATH')) exit;

/**
 * Shows an informational "this is a Pro add-on feature" card with an Upgrade link.
 *
 * This is NOT a locked feature: the paid feature's code is not in this plugin at all
 * (it ships in the separate Pro add-on, hosted off WordPress.org). This card only
 * describes the feature and links to our pricing page, the same kind of upsell that
 * Yoast, Wordfence and others use. Allowed by the WordPress.org guidelines because
 * nothing functional is being withheld or unlocked here.
 */
class WPMM_Premium_Gate {

    // A feature is "available" when its code is present (shipped here, or added by the
    // Pro add-on). Shipped features always return true; add-on features return true only
    // when the add-on is active. This is not a licence lock.
    public static function has_access($feature) {
        return class_exists('WPMM_Plans') && WPMM_Plans::allows($feature);
    }

    public static function render_locked($feature_name = '', $description = '', $feature = '') {
        $plan = 'Pro';
        if (class_exists('WPMM_Plans') && $feature) {
            $addon = class_exists('WPMM_Plans') ? WPMM_Plans::addon_features() : [];
            // pick the plan label from the feature groups so the card names the right tier
            $plan = self::plan_label_for($feature);
        }
        $url = class_exists('WPMM_Plans') ? WPMM_Plans::pricing_url() : 'https://silenthreads.com/pricing';
        $lock = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
        ?>
        <div class="wpmm2-card wpmm-locked-card" style="text-align:center;padding:34px 24px;">
            <div style="opacity:.6;margin-bottom:10px;"><?php echo wp_kses($lock, class_exists('WPMM_Kses') ? WPMM_Kses::allowed() : []); ?></div>
            <div class="wpmm2-card-title" style="justify-content:center;"><?php echo esc_html($feature_name ?: 'Pro feature'); ?></div>
            <p class="wpmm2-text-secondary" style="max-width:560px;margin:8px auto 4px;"><?php echo esc_html($description ?: 'This feature is part of the Silent Threads Security Pro add-on.'); ?></p>
            <p class="wpmm2-text-muted-sm" style="margin:4px auto 16px;"><?php echo esc_html(sprintf('Available in the %s plan.', $plan)); ?></p>
            <a class="wpmm2-btn is-primary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">
                Upgrade to unlock
            </a>
        </div>
        <?php
    }

    // Kept for older call sites; same card.
    public static function render_install_addon($feature_name = '') {
        self::render_locked($feature_name, 'Install the Silent Threads Security Pro add-on to turn this on.', '');
    }

    protected static function plan_label_for($feature) {
        if (!class_exists('WPMM_Plans')) return 'Pro';
        $groups = ['Basic' => ['scan_deep','custom_scan','digest_custom_schedule','custom_login_url','login_recaptcha'],
                   'Agency' => ['multisite_hub','cross_site_intel','device_approval','session_fingerprinting','session_monitoring','auto_suspend_rogue_admins','step_up_auth','soar_playbooks']];
        foreach ($groups as $label => $feats) {
            if (in_array($feature, $feats, true)) return $label;
        }
        return 'Pro';
    }
}
