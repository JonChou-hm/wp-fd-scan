<?php
/**
 * Membership Form Template (CSS Version)
 *
 * Single-step form: email + terms -> success.
 *
 * @package MemberMagix
 */
if (!defined('ABSPATH')) exit;

// Upgrade context: set by content protection overlay for logged-in users without access
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable, not a true global.
$membermagix_upgrade_context = $membermagix_upgrade_context ?? false;

// Logged-in users see upgrade panel (if in upgrade context) or nothing
if (is_user_logged_in() && !$membermagix_upgrade_context) {
    echo '<!-- MMAX: user authenticated, form suppressed -->';
    return;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable, not a true global.
$membermagix_current_url = (is_ssl() ? 'https://' : 'http://') . sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? '')) . sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
$membermagix_terms_url = get_option('mmax_terms_page_url', '#');

// Build config for the Alpine.js component (passed via inline JSON, read by external JS)
$membermagix_form_config = wp_json_encode([
    'restUrl' => rest_url('mmax/v1/'),
    'nonce'   => wp_create_nonce('wp_rest'),
    'strings' => [
        'validEmail'    => __('Valid email is required.', 'membermagix'),
        'termsRequired' => __('You must accept the terms and conditions.', 'membermagix'),
        'networkError'  => __('Network error. Please try again.', 'membermagix'),
        'genericError'  => __('An error occurred. Please try again.', 'membermagix'),
    ],
]);
?>
<div x-data="mmaxMembershipForm(<?php echo esc_attr($membermagix_form_config); ?>)" class="mmax-membership-form">
<form method="post" autocomplete="off" data-mmax-form x-on:submit.prevent="submitForm()">
    <input type="hidden" name="mmax_redirect_url" id="mmax_redirect_url" value="<?php echo esc_url($membermagix_current_url); ?>" />
    <input type="hidden" name="mmax_ts" id="mmax_ts" value="" />
    <div style="position:absolute;left:-9999px;" aria-hidden="true">
        <input type="text" name="mmax_website" tabindex="-1" autocomplete="off" />
    </div>
    <?php // Bot detection: timestamp populated by Alpine init in mmax-membership-form.js ?>

    <!-- Step 1: Email + terms -->
    <div x-show="step === 'email'" class="mmax-step-enter">
        <div class="mmax-form-group">
            <label for="mmax_email" class="mmax-form-label"><?php esc_html_e('Email', 'membermagix'); ?></label>
            <input type="email"
                   id="mmax_email"
                   name="mmax_email"
                   x-model="formData.email"
                   class="mmax-form-input"
                   :class="{ 'mmax-has-error': errors.email }"
                   required />
            <div x-show="errors.email" x-text="errors.email" class="mmax-error-message"></div>
        </div>

        <div class="mmax-checkbox-group">
            <input type="checkbox"
                   id="mmax_terms"
                   name="mmax_terms"
                   x-model="formData.terms"
                   class="mmax-checkbox" />
            <label for="mmax_terms" class="mmax-checkbox-label">
                <?php
                printf(
                    /* translators: %s: link to Terms and Conditions page */
                    esc_html__('I agree to the %s', 'membermagix'),
                    '<a href="' . esc_url($membermagix_terms_url) . '" target="_blank">' . esc_html__('Terms and Conditions', 'membermagix') . '</a>'
                ); ?>
            </label>
        </div>
        <div x-show="errors.terms" x-text="errors.terms" class="mmax-error-message"></div>

        <button type="submit"
                :disabled="loading"
                class="mmax-submit-button"
                :class="{ 'mmax-loading': loading }">
            <span x-show="!loading"><?php esc_html_e('Send Magic Link', 'membermagix'); ?></span>
            <span x-show="loading" class="mmax-sr-only"><?php esc_html_e('Sending...', 'membermagix'); ?></span>
        </button>
    </div>

    <!-- Step 2: Success -->
    <div x-show="step === 'success'" x-cloak class="mmax-success-state mmax-step-enter">
        <svg class="mmax-success-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
        </svg>
        <h3 class="mmax-success-title"><?php esc_html_e('Check Your Email!', 'membermagix'); ?></h3>
        <p class="mmax-success-message"><?php esc_html_e('We\'ve sent you a secure login link. Click the link in your email to access the content.', 'membermagix'); ?></p>
        <div class="mmax-resend-container">
            <span x-show="resendCooldown <= 0">
                <?php esc_html_e('Didn\'t get it?', 'membermagix'); ?>
                <button type="button" class="mmax-resend-link" x-on:click="resendLink()" :disabled="loading"><?php esc_html_e('Resend', 'membermagix'); ?></button>
            </span>
            <span x-show="resendCooldown" class="mmax-resend-cooldown">
                <?php
                /* translators: %s: seconds remaining */
                printf(esc_html__('Resend available in %s', 'membermagix'), '<span x-text="resendCooldown"></span>s');
                ?>
            </span>
        </div>
    </div>

    <!-- Global error -->
    <div x-show="error" class="mmax-error-state mmax-fade-in">
        <span x-text="error"></span>
    </div>
</form>
</div>
