<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Dashboard page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Dashboard_Page
 */
class NXTAF_Dashboard_Page {

	/**
	 * Render the dashboard page.
	 *
	 * @param array $view_data Dashboard view data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$page_title   = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Dashboard', 'nxt-affiliate' );
		$version      = isset( $view_data['version'] ) ? (string) $view_data['version'] : '';
		$quick_links  = isset( $view_data['quick_links'] ) && is_array( $view_data['quick_links'] ) ? $view_data['quick_links'] : array();
		$coming_soon  = isset( $view_data['coming_soon'] ) && is_array( $view_data['coming_soon'] ) ? $view_data['coming_soon'] : array();
		$release_note = isset( $view_data['release_note'] ) ? (string) $view_data['release_note'] : '';
		?>
		<div class="wrap">
			<style>
				.nxtaf-dashboard-release {
					margin-top: 20px;
					max-width: 1180px;
				}

				.nxtaf-dashboard-release__hero,
				.nxtaf-dashboard-release__panel {
					background: #fff;
					border: 1px solid #dcdcde;
					border-radius: 16px;
					box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
				}

				.nxtaf-dashboard-release__hero {
					padding: 28px;
					background:
						radial-gradient(circle at top right, rgba(2, 116, 190, 0.12), transparent 36%),
						linear-gradient(135deg, #ffffff 0%, #f7fbff 100%);
				}

				.nxtaf-dashboard-release__eyebrow {
					display: inline-flex;
					align-items: center;
					padding: 6px 10px;
					border-radius: 999px;
					background: rgba(2, 116, 190, 0.10);
					color: #0274be;
					font-size: 12px;
					font-weight: 600;
					letter-spacing: 0.04em;
					text-transform: uppercase;
				}

				.nxtaf-dashboard-release__hero h1 {
					margin: 14px 0 10px;
					font-size: 32px;
					line-height: 1.15;
				}

				.nxtaf-dashboard-release__hero p {
					margin: 0;
					max-width: 780px;
					color: #50575e;
					font-size: 15px;
					line-height: 1.7;
				}

				.nxtaf-dashboard-release__hero-actions {
					display: flex;
					flex-wrap: wrap;
					gap: 12px;
					margin-top: 20px;
				}

				.nxtaf-dashboard-release__shortcodes {
					margin-top: 20px;
					padding: 16px 18px;
					border: 1px solid #dcdcde;
					border-radius: 14px;
					background: rgba(255, 255, 255, 0.8);
				}

				.nxtaf-dashboard-release__shortcodes h2 {
					margin: 0 0 8px;
					font-size: 16px;
				}

				.nxtaf-dashboard-release__shortcodes p {
					margin: 0 0 12px;
					max-width: none;
					font-size: 14px;
					line-height: 1.6;
				}

				.nxtaf-dashboard-release__shortcode-list {
					display: grid;
					gap: 10px;
				}

				.nxtaf-dashboard-release__shortcode-item {
					display: flex;
					flex-wrap: wrap;
					align-items: center;
					gap: 10px 12px;
					color: #1d2327;
					font-size: 14px;
				}

				.nxtaf-dashboard-release__shortcode-item strong {
					min-width: 158px;
				}

				.nxtaf-dashboard-release__shortcode-item code {
					padding: 5px 8px;
					border: 1px solid #dcdcde;
					border-radius: 8px;
					background: #f6f7f7;
					font-size: 13px;
				}

				.nxtaf-dashboard-release__meta {
					margin-top: 18px;
					color: #646970;
					font-size: 13px;
				}

				.nxtaf-dashboard-release__grid {
					display: grid;
					grid-template-columns: minmax(0, 1.35fr) minmax(320px, 0.95fr);
					gap: 20px;
					margin-top: 20px;
				}

				.nxtaf-dashboard-release__panel {
					padding: 24px;
				}

				.nxtaf-dashboard-release__panel h2 {
					margin: 0 0 8px;
					font-size: 20px;
				}

				.nxtaf-dashboard-release__panel-intro {
					margin: 0 0 18px;
					color: #646970;
				}

				.nxtaf-dashboard-release__links {
					display: grid;
					grid-template-columns: repeat(2, minmax(0, 1fr));
					gap: 14px;
				}

				.nxtaf-dashboard-release__link-card {
					display: block;
					padding: 16px;
					border: 1px solid #dcdcde;
					border-radius: 14px;
					text-decoration: none;
					background: #fbfbfc;
					transition: border-color 0.18s ease, box-shadow 0.18s ease, transform 0.18s ease;
				}

				.nxtaf-dashboard-release__link-card:hover,
				.nxtaf-dashboard-release__link-card:focus {
					border-color: #0274be;
					box-shadow: 0 10px 24px rgba(2, 116, 190, 0.12);
					transform: translateY(-1px);
					outline: none;
				}

				.nxtaf-dashboard-release__link-card strong {
					display: block;
					margin-bottom: 6px;
					color: #0f172a;
					font-size: 15px;
				}

				.nxtaf-dashboard-release__link-card span {
					display: block;
					color: #50575e;
					line-height: 1.6;
				}

				.nxtaf-dashboard-release__soon-list {
					margin: 0;
					padding-left: 18px;
				}

				.nxtaf-dashboard-release__soon-list li {
					margin: 0 0 12px;
					color: #50575e;
					line-height: 1.6;
				}

				.nxtaf-dashboard-release__soon-list li:last-child {
					margin-bottom: 0;
				}

				.nxtaf-dashboard-release__note {
					margin-top: 18px;
					padding: 14px 16px;
					border-radius: 12px;
					background: #f6f7f7;
					color: #50575e;
				}

				@media (max-width: 960px) {
					.nxtaf-dashboard-release__grid,
					.nxtaf-dashboard-release__links {
						grid-template-columns: 1fr;
					}
				}
			</style>

			<div class="nxtaf-dashboard-release">
				<section class="nxtaf-dashboard-release__hero">
					<span class="nxtaf-dashboard-release__eyebrow"><?php esc_html_e( 'Welcome', 'nxt-affiliate' ); ?></span>
					<h1><?php echo esc_html( $page_title ); ?></h1>
					<p>
						<?php esc_html_e( 'Welcome to NXT Affiliate. This release includes the core tools you need to run applications, affiliates, tracking, commissions, payments, and portal settings with confidence.', 'nxt-affiliate' ); ?>
					</p>

					<div class="nxtaf-dashboard-release__hero-actions">
						<a class="button button-primary button-hero" href="<?php echo esc_url( add_query_arg( array( 'page' => NXTAF_Config::get_applications_page_slug() ), admin_url( 'admin.php' ) ) ); ?>">
							<?php esc_html_e( 'Open Applications', 'nxt-affiliate' ); ?>
						</a>
						<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => NXTAF_Config::get_settings_page_slug() ), admin_url( 'admin.php' ) ) ); ?>">
							<?php esc_html_e( 'Open Settings', 'nxt-affiliate' ); ?>
						</a>
					</div>

					<div class="nxtaf-dashboard-release__shortcodes">
						<h2><?php esc_html_e( 'Shortcode Guide', 'nxt-affiliate' ); ?></h2>
						<p>
							<?php esc_html_e( 'Use these shortcodes on your site pages to publish the affiliate registration form and affiliate portal.', 'nxt-affiliate' ); ?>
						</p>
						<div class="nxtaf-dashboard-release__shortcode-list">
							<div class="nxtaf-dashboard-release__shortcode-item">
								<strong><?php esc_html_e( 'Registration form', 'nxt-affiliate' ); ?></strong>
								<code>[nxt_affiliate_registration]</code>
							</div>
							<div class="nxtaf-dashboard-release__shortcode-item">
								<strong><?php esc_html_e( 'Affiliate portal', 'nxt-affiliate' ); ?></strong>
								<code>[nxtaf_affiliate_dashboard]</code>
							</div>
						</div>
					</div>

					<?php if ( '' !== $version ) : ?>
						<div class="nxtaf-dashboard-release__meta">
							<?php
							printf(
								/* translators: %s: plugin version */
								esc_html__( 'Current release: %s', 'nxt-affiliate' ),
								esc_html( $version )
							);
							?>
						</div>
					<?php endif; ?>
				</section>

				<div class="nxtaf-dashboard-release__grid">
					<section class="nxtaf-dashboard-release__panel">
						<h2><?php esc_html_e( 'What You Can Manage Today', 'nxt-affiliate' ); ?></h2>
						<p class="nxtaf-dashboard-release__panel-intro">
							<?php esc_html_e( 'Use these areas to manage your affiliate program while the advanced dashboard workspace is being prepared.', 'nxt-affiliate' ); ?>
						</p>

						<div class="nxtaf-dashboard-release__links">
							<?php foreach ( $quick_links as $link ) : ?>
								<a class="nxtaf-dashboard-release__link-card" href="<?php echo esc_url( isset( $link['url'] ) ? $link['url'] : '#' ); ?>">
									<strong><?php echo esc_html( isset( $link['label'] ) ? $link['label'] : '' ); ?></strong>
									<span><?php echo esc_html( isset( $link['description'] ) ? $link['description'] : '' ); ?></span>
								</a>
							<?php endforeach; ?>
						</div>
					</section>

					<aside class="nxtaf-dashboard-release__panel">
						<h2><?php esc_html_e( 'Advanced Dashboard Coming Soon', 'nxt-affiliate' ); ?></h2>
						<p class="nxtaf-dashboard-release__panel-intro">
							<?php esc_html_e( 'We are preparing a richer dashboard experience for upcoming updates.', 'nxt-affiliate' ); ?>
						</p>

						<ul class="nxtaf-dashboard-release__soon-list">
							<?php foreach ( $coming_soon as $item ) : ?>
								<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>

						<?php if ( '' !== $release_note ) : ?>
							<div class="nxtaf-dashboard-release__note">
								<?php echo esc_html( $release_note ); ?>
							</div>
						<?php endif; ?>
					</aside>
				</div>
			</div>
		</div>
		<?php
	}
}
