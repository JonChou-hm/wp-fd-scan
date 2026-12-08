<?php
/**
 * "Leave a review" admin notice.
 *
 * - Shown only on Storzen admin screens, after the plugin has been active for 7+ days.
 * - "Maybe later" snoozes the notice for 14 days; "Already did" hides it permanently.
 * - Styles live in assets/css/admin-review-notice.css (no inline <style>).
 *
 * @package storzen
 * @since   1.1.0
 */

if (! defined('ABSPATH')) {
	exit;
}

if (! class_exists('Storzen_Review_Notice')) {

	class Storzen_Review_Notice
	{

		/** Option: unix timestamp until which the notice is snoozed. */
		const OPT_SNOOZE_UNTIL = 'storzen_review_snooze_until';

		/** Snooze length for "Maybe later". */
		const SNOOZE_DAYS = 14;

		public function __construct()
		{
			add_action('admin_init', array($this, 'maybe_set_installed_date'));
			add_action('admin_init', array($this, 'maybe_dismiss'));
			add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
			add_action('admin_notices', array($this, 'render_notice'));
		}

		/**
		 * Fallback for sites where the plugin was already active before this
		 * option existed (register_activation_hook only fires on activation).
		 */
		public function maybe_set_installed_date()
		{
			if (false === get_option('storzen_installed_date')) {
				add_option('storzen_installed_date', time(), '', false); // autoload=false — only needed on admin notice check.
			}
		}

		/**
		 * Handles the "Maybe later" and "Already did" links.
		 */
		public function maybe_dismiss()
		{
			if (! isset($_GET['storzen_dismiss_review'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified on the next line.
				return;
			}

			$nonce = isset($_GET['_wpnonce']) ? sanitize_key(wp_unslash($_GET['_wpnonce'])) : '';
			if (! wp_verify_nonce($nonce, 'storzen_dismiss_review')) {
				return;
			}

			if (! current_user_can('manage_options')) {
				return;
			}

			$action = sanitize_key(wp_unslash($_GET['storzen_dismiss_review']));

			if ('maybe' === $action) {
				update_option(self::OPT_SNOOZE_UNTIL, time() + (self::SNOOZE_DAYS * DAY_IN_SECONDS), false);
			} else {
				update_option('storzen_review_dismissed', 1, false);
			}

			wp_safe_redirect(remove_query_arg(array('storzen_dismiss_review', '_wpnonce')));
			exit;
		}

		/**
		 * Whether the notice should be displayed for the current user and screen.
		 *
		 * @return bool
		 */
		private function should_show()
		{
			if (! current_user_can('manage_options')) {
				return false;
			}

			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if (! $screen || false === strpos((string) $screen->id, 'storzen')) {
				return false;
			}

			$installed_date = (int) get_option('storzen_installed_date');
			if (! $installed_date || $installed_date > strtotime('-7 days')) {
				return false;
			}

			if (get_option('storzen_review_dismissed')) {
				return false;
			}

			if ((int) get_option(self::OPT_SNOOZE_UNTIL, 0) > time()) {
				return false;
			}

			return true;
		}

		/**
		 * Enqueue the notice stylesheet on screens where the notice can appear.
		 *
		 * @param string $hook_suffix Current admin page hook suffix.
		 */
		public function enqueue_assets($hook_suffix)
		{
			if (! is_string($hook_suffix) || false === strpos($hook_suffix, 'storzen')) {
				return;
			}
			wp_enqueue_style('storzen-review-notice', STORZEN_CSS . '/admin-review-notice.css', array(), STORZEN_VERSION);
		}

		public function render_notice()
		{
			if (! $this->should_show()) {
				return;
			}

			$installed_date = (int) get_option('storzen_installed_date');
			$review_url     = 'https://wordpress.org/support/plugin/storzen/reviews/#new-post';
			$dismiss_url    = wp_nonce_url(
				add_query_arg('storzen_dismiss_review', '1'),
				'storzen_dismiss_review'
			);
			$maybe_url      = wp_nonce_url(
				add_query_arg('storzen_dismiss_review', 'maybe'),
				'storzen_dismiss_review'
			);

			$days = (int) floor((time() - $installed_date) / DAY_IN_SECONDS);
			?>
			<div class="szr-notice" role="region" aria-label="<?php esc_attr_e('Storzen review request', 'storzen'); ?>">
				<div class="szr-avatar" aria-hidden="true">⚡</div>

				<div class="szr-body">
					<p class="szr-title">
						<?php
						printf(
							/* translators: %d: number of days */
							esc_html__("You've been using Storzen for %d days — thank you! 🙌", 'storzen'),
							(int) $days
						);
						?>
					</p>
					<p class="szr-sub">
						<?php esc_html_e('If Storzen is helping your store, a quick review makes a big difference.', 'storzen'); ?>
						<span class="szr-stars" aria-label="<?php esc_attr_e('5 stars', 'storzen'); ?>">★★★★★</span>
					</p>
				</div>

				<div class="szr-actions">
					<a
						href="<?php echo esc_url($review_url); ?>"
						target="_blank"
						rel="noopener noreferrer"
						class="szr-btn szr-btn-primary"
						aria-label="<?php esc_attr_e('Leave a 5-star review on WordPress.org (opens in new tab)', 'storzen'); ?>">
						★ <?php esc_html_e('Leave a review', 'storzen'); ?>
					</a>

					<a href="<?php echo esc_url($maybe_url); ?>" class="szr-btn szr-btn-ghost">
						<?php esc_html_e('Maybe later', 'storzen'); ?>
					</a>

					<a
						href="<?php echo esc_url($dismiss_url); ?>"
						class="szr-dismiss"
						aria-label="<?php esc_attr_e("I already left a review, don't show again", 'storzen'); ?>">
						<?php esc_html_e('Already did ✓', 'storzen'); ?>
					</a>
				</div>
			</div>
			<?php
		}
	}
}
