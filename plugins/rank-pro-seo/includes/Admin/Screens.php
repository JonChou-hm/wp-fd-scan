<?php
/**
 * Admin screens.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders admin pages.
 */
final class Screens {
	/**
	 * Dashboard.
	 *
	 * @return void
	 */
	public static function dashboard(): void {
		$stats = Audit::stats();
		$score = max( 0, 100 - ( $stats['critical'] * 8 ) - ( $stats['warning'] * 3 ) - $stats['opportunity'] );
		$last_audit = get_option( 'rank_pro_seo_last_audit' );
		$score_label = $score >= 85 ? __( 'Excellent', 'rank-pro-seo' ) : ( $score >= 70 ? __( 'Good', 'rank-pro-seo' ) : ( $score >= 45 ? __( 'Needs Work', 'rank-pro-seo' ) : __( 'Poor', 'rank-pro-seo' ) ) );
		$sitemap_url = \RankProSEO\Frontend\Sitemap::index_url();
		self::wrap_start( __( 'Dashboard', 'rank-pro-seo' ) );
		?>
		<div class="rank-pro-seo-dashboard">
			<div class="rwp-audit-hero" style="background: linear-gradient(135deg, #0f172a, #334155); margin-bottom: 24px; border-radius: 16px;">
				<div class="rwp-audit-hero-text">
					<span class="rwp-badge rwp-badge-info" style="margin-bottom: 12px; background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.2);">rankwppro.com</span>
					<h2><?php esc_html_e( 'SEO Command Center', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Professional workspace for audits, metadata, sitemaps, schema, redirects, indexing, and technical SEO decisions.', 'rank-pro-seo' ); ?></p>
					
					<div style="margin-top: 24px; display: flex; gap: 12px;">
						<a class="rwp-btn rwp-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues' ) ); ?>"><span class="dashicons dashicons-search"></span><?php esc_html_e( 'View Audit', 'rank-pro-seo' ); ?></a>
						<a class="rwp-btn" style="background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.2);" href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank"><span class="dashicons dashicons-networking"></span><?php esc_html_e( 'Open Sitemap', 'rank-pro-seo' ); ?></a>
					</div>
					<div class="rank-pro-seo-dashboard-url-card">
						<span class="dashicons dashicons-networking"></span>
						<div>
							<small><?php esc_html_e( 'Live Sitemap URL', 'rank-pro-seo' ); ?></small>
							<strong><?php echo esc_html( $sitemap_url ); ?></strong>
						</div>
					</div>
				</div>
				<div class="rwp-audit-score-box" style="text-align: center; min-width: 220px;">
					<div class="rank-pro-seo-mini-gauge" data-score="<?php echo esc_attr( (string) $score ); ?>" style="width: 140px; height: 140px; margin-bottom: 12px;">
						<svg viewBox="0 0 36 36">
							<path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" style="stroke: rgba(255,255,255,0.1);" />
							<path class="circle-progress" stroke-dasharray="<?php echo esc_attr( (string) $score ); ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" style="stroke: <?php echo $score >= 85 ? '#10b981' : ($score >= 70 ? '#f59e0b' : '#ef4444'); ?>;" />
						</svg>
						<div class="gauge-content">
							<span class="gauge-text" style="font-size: 38px; color: #ffffff;"><?php echo esc_html( (string) $score ); ?></span>
						</div>
					</div>
					<div style="color: #fff; font-weight: 600; font-size: 16px;"><?php echo esc_html( $score_label ); ?></div>
					<p style="color: rgba(255,255,255,0.7); font-size: 12px; margin: 4px 0 0;"><?php /* translators: 1: Date/Time */ echo esc_html( $last_audit ? sprintf( __( 'Last audit: %s', 'rank-pro-seo' ), $last_audit ) : __( 'Run an audit to generate live recommendations.', 'rank-pro-seo' ) ); ?></p>
				</div>
			</div>

			<div class="rank-pro-seo-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom: 24px;">
				<?php self::metric_card( __( 'Critical', 'rank-pro-seo' ), (string) $stats['critical'], __( 'Needs immediate action', 'rank-pro-seo' ), 'critical' ); ?>
				<?php self::metric_card( __( 'Warnings', 'rank-pro-seo' ), (string) $stats['warning'], __( 'Important improvements', 'rank-pro-seo' ), 'warning' ); ?>
				<?php self::metric_card( __( 'Opportunities', 'rank-pro-seo' ), (string) $stats['opportunity'], __( 'Growth recommendations', 'rank-pro-seo' ), 'opportunity' ); ?>
				<?php self::metric_card( __( 'Passed', 'rank-pro-seo' ), (string) $stats['passed'], __( 'Healthy checks', 'rank-pro-seo' ), 'passed' ); ?>
			</div>

			<div class="rank-pro-seo-grid" style="grid-template-columns: 2fr 1fr; margin-bottom: 32px;">
				<div class="rank-pro-seo-card">
					<div class="rank-pro-seo-card-header">
						<span class="dashicons dashicons-clipboard"></span>
						<h2><?php esc_html_e( 'Priority Queue: Recommended Fixes', 'rank-pro-seo' ); ?></h2>
					</div>
					<div class="rank-pro-seo-card-body" style="padding: 16px;">
						<?php self::issue_preview(); ?>
					</div>
					<div class="rank-pro-seo-card-footer" style="text-align: right;">
						<a class="rwp-btn rwp-btn-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues' ) ); ?>"><?php esc_html_e( 'Open full audit list', 'rank-pro-seo' ); ?> &rarr;</a>
					</div>
				</div>
				<div class="rank-pro-seo-card">
					<div class="rank-pro-seo-card-header">
						<span class="dashicons dashicons-admin-generic"></span>
						<h2><?php esc_html_e( 'Site Signals', 'rank-pro-seo' ); ?></h2>
					</div>
					<div class="rank-pro-seo-card-body" style="padding: 0;">
						<ul class="rank-pro-seo-checklist">
							<li style="padding: 16px 24px;"><span><?php esc_html_e( 'Sitemap', 'rank-pro-seo' ); ?></span><strong style="margin-left: auto;"><?php echo rank_pro_seo_is_module_enabled( 'sitemap' ) ? '<span class="rwp-badge rwp-badge-success">Enabled</span>' : '<span class="rwp-badge rwp-badge-danger">Disabled</span>'; ?></strong></li>
							<li style="padding: 16px 24px;"><span><?php esc_html_e( 'Schema', 'rank-pro-seo' ); ?></span><strong style="margin-left: auto;"><?php echo rank_pro_seo_is_module_enabled( 'schema' ) ? '<span class="rwp-badge rwp-badge-success">Enabled</span>' : '<span class="rwp-badge rwp-badge-danger">Disabled</span>'; ?></strong></li>
							<li style="padding: 16px 24px;"><span><?php esc_html_e( 'Permalinks', 'rank-pro-seo' ); ?></span><strong style="margin-left: auto;"><?php echo get_option( 'permalink_structure' ) ? '<span class="rwp-badge rwp-badge-success">Optimized</span>' : '<span class="rwp-badge rwp-badge-warning">Plain</span>'; ?></strong></li>
							<li style="padding: 16px 24px;"><span><?php esc_html_e( 'Social image', 'rank-pro-seo' ); ?></span><strong style="margin-left: auto;"><?php echo rank_pro_seo_get_option( 'social_fallback_image', '' ) ? '<span class="rwp-badge rwp-badge-success">Set</span>' : '<span class="rwp-badge rwp-badge-warning">Missing</span>'; ?></strong></li>
						</ul>
					</div>
				</div>
			</div>

			<div class="rank-pro-seo-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
				<?php self::tool_link( 'dashicons-edit-page', __( 'Titles & Meta', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-meta' ) ); ?>
				<?php self::tool_link( 'dashicons-media-code', __( 'Schema', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-schema' ) ); ?>
				<?php self::tool_link( 'dashicons-share', __( 'Social SEO', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-social' ) ); ?>
				<?php self::tool_link( 'dashicons-location-alt', __( 'Local SEO', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-local-seo' ) ); ?>
				<?php self::tool_link( 'dashicons-list-view', __( 'Bulk Editor', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-bulk-editor' ) ); ?>
				<?php self::tool_link( 'dashicons-format-image', __( 'Image SEO', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-image-seo' ) ); ?>
				<?php self::tool_link( 'dashicons-admin-links', __( 'Links', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-links' ) ); ?>
				<?php self::tool_link( 'dashicons-randomize', __( 'Redirects', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-redirects' ) ); ?>
				<?php self::tool_link( 'dashicons-update', __( 'IndexNow', 'rank-pro-seo' ), admin_url( 'admin.php?page=rank-pro-seo-indexnow' ) ); ?>
			</div>
		</div>
		<?php
		self::wrap_end();
	}

	/**
	 * Settings.
	 *
	 * @return void
	 */
	public static function settings(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		self::wrap_start( __( 'Titles & Meta', 'rank-pro-seo' ) );
		?>
		<form method="post">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="settings" />
			<div class="rank-pro-seo-settings-layout">
				<section class="rank-pro-seo-panel">
					<div class="rank-pro-seo-section-head">
						<div>
							<h2><?php esc_html_e( 'Global SEO Defaults', 'rank-pro-seo' ); ?></h2>
							<p><?php esc_html_e( 'Control the fallback metadata Rank Pro SEO uses when a page does not have custom SEO fields.', 'rank-pro-seo' ); ?></p>
						</div>
					</div>
					<div class="rank-pro-seo-grid-2">
						<p><label><?php esc_html_e( 'Experience Mode', 'rank-pro-seo' ); ?><input type="text" value="<?php esc_attr_e( 'Professional', 'rank-pro-seo' ); ?>" readonly /></label></p>
						<p><label><?php esc_html_e( 'Title Separator', 'rank-pro-seo' ); ?><input type="text" name="separator" value="<?php echo esc_attr( $options['separator'] ?? '-' ); ?>" /></label></p>
					</div>
					<p><label><?php esc_html_e( 'Default SEO Title Template', 'rank-pro-seo' ); ?><input class="widefat" type="text" name="title_template" value="<?php echo esc_attr( $options['title_template'] ?? '' ); ?>" /></label></p>
					<p><label><?php esc_html_e( 'Default Meta Description Template', 'rank-pro-seo' ); ?><input class="widefat" type="text" name="description_template" value="<?php echo esc_attr( $options['description_template'] ?? '' ); ?>" /></label></p>
					<div class="rank-pro-seo-token-row">
						<code>%title%</code><code>%sitename%</code><code>%separator%</code><code>%category%</code><code>%author%</code><code>%date%</code><code>%excerpt%</code>
					</div>
				</section>
				<section class="rank-pro-seo-panel">
					<div class="rank-pro-seo-section-head">
						<div>
							<h2><?php esc_html_e( 'Module Manager', 'rank-pro-seo' ); ?></h2>
							<p><?php esc_html_e( 'Disable modules you do not use. Disabled modules avoid unnecessary hooks and interface clutter where possible.', 'rank-pro-seo' ); ?></p>
						</div>
					</div>
					<div class="rank-pro-seo-modules">
						<?php foreach ( \RankProSEO\Core\Plugin::default_options()['modules'] as $module => $enabled ) : ?>
							<label><input type="checkbox" name="modules[<?php echo esc_attr( $module ); ?>]" value="1" <?php checked( ! empty( $options['modules'][ $module ] ) ); ?> /><span><strong><?php echo esc_html( ucwords( str_replace( '-', ' ', $module ) ) ); ?></strong><em><?php esc_html_e( 'Load this feature area', 'rank-pro-seo' ); ?></em></span></label>
						<?php endforeach; ?>
					</div>
				</section>
				<section class="rank-pro-seo-panel">
					<div class="rank-pro-seo-section-head">
						<div>
							<h2><?php esc_html_e( 'Robots & Data', 'rank-pro-seo' ); ?></h2>
							<p><?php esc_html_e( 'Advanced safety controls for robots.txt and uninstall behavior.', 'rank-pro-seo' ); ?></p>
						</div>
					</div>
					<p><label><?php esc_html_e( 'Custom robots.txt rules', 'rank-pro-seo' ); ?><textarea class="widefat" rows="6" name="robots_custom_rules"><?php echo esc_textarea( $options['robots_custom_rules'] ?? '' ); ?></textarea></label></p>
					<label class="rank-pro-seo-danger-option"><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $options['delete_data_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Delete Rank Pro SEO data when plugin is deleted', 'rank-pro-seo' ); ?></label>
				</section>
			</div>
			<div class="rank-pro-seo-savebar">
				<?php submit_button( __( 'Save Settings', 'rank-pro-seo' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Schema settings.
	 *
	 * @return void
	 */
	public static function schema(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		self::wrap_start( __( 'Schema', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="schema" />
			<div class="rank-pro-seo-section-head">
				<div>
					<h2><?php esc_html_e( 'Structured Data Defaults', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Set the default identity and schema behavior used across your site. Individual pages can still override their schema type.', 'rank-pro-seo' ); ?></p>
				</div>
			</div>
			<div class="rank-pro-seo-grid-2">
				<p><label><?php esc_html_e( 'Default Content Schema', 'rank-pro-seo' ); ?><select name="schema_default_type"><?php foreach ( array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'Product', 'Service', 'FAQPage', 'HowTo', 'LocalBusiness' ) as $type ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $options['schema_default_type'] ?? 'Article', $type ); ?>><?php echo esc_html( $type ); ?></option><?php endforeach; ?></select></label></p>
				<p><label><?php esc_html_e( 'Identity Type', 'rank-pro-seo' ); ?><select name="organization_type"><option value="Organization" <?php selected( $options['organization_type'] ?? '', 'Organization' ); ?>><?php esc_html_e( 'Organization', 'rank-pro-seo' ); ?></option><option value="Person" <?php selected( $options['organization_type'] ?? '', 'Person' ); ?>><?php esc_html_e( 'Person', 'rank-pro-seo' ); ?></option></select></label></p>
			</div>
			<p><label><?php esc_html_e( 'Identity Name', 'rank-pro-seo' ); ?><input type="text" name="organization_name" value="<?php echo esc_attr( $options['organization_name'] ?? get_bloginfo( 'name' ) ); ?>" /></label></p>
			<?php submit_button( __( 'Save Schema Settings', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Social settings.
	 *
	 * @return void
	 */
	public static function social(): void {
		$options  = get_option( 'rank_pro_seo_options', array() );
		$profiles = (array) ( $options['social_profiles'] ?? array() );
		self::wrap_start( __( 'Social SEO', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="social" />
			<div class="rank-pro-seo-section-head">
				<div>
					<h2><?php esc_html_e( 'Social Preview Defaults', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Set fallback Open Graph and X/Twitter data. Page-level social fields override these defaults.', 'rank-pro-seo' ); ?></p>
				</div>
			</div>
			<p>
				<label><?php esc_html_e( 'Fallback Social Image', 'rank-pro-seo' ); ?></label>
				<span class="rank-pro-seo-media-field">
					<input type="url" id="rank_pro_seo_social_fallback_image" name="social_fallback_image" value="<?php echo esc_attr( $options['social_fallback_image'] ?? '' ); ?>" />
					<button type="button" class="button rank-pro-seo-upload-button" data-target="rank_pro_seo_social_fallback_image"><?php esc_html_e( 'Upload Image', 'rank-pro-seo' ); ?></button>
				</span>
			</p>
			<div class="rank-pro-seo-grid-2">
				<p><label><?php esc_html_e( 'Facebook URL', 'rank-pro-seo' ); ?><input type="url" name="social_facebook" value="<?php echo esc_attr( $profiles['facebook'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'X/Twitter URL', 'rank-pro-seo' ); ?><input type="url" name="social_twitter" value="<?php echo esc_attr( $profiles['twitter'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'LinkedIn URL', 'rank-pro-seo' ); ?><input type="url" name="social_linkedin" value="<?php echo esc_attr( $profiles['linkedin'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Instagram URL', 'rank-pro-seo' ); ?><input type="url" name="social_instagram" value="<?php echo esc_attr( $profiles['instagram'] ?? '' ); ?>" /></label></p>
			</div>
			<?php submit_button( __( 'Save Social Settings', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Local SEO settings.
	 *
	 * @return void
	 */
	public static function local_seo(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		$local   = (array) ( $options['local_seo'] ?? array() );
		self::wrap_start( __( 'Local SEO', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="local_seo" />
			<div class="rank-pro-seo-section-head"><div><h2><?php esc_html_e( 'Local Business Profile', 'rank-pro-seo' ); ?></h2><p><?php esc_html_e( 'Add business details for LocalBusiness schema and stronger entity signals.', 'rank-pro-seo' ); ?></p></div></div>
			<div class="rank-pro-seo-grid-2">
				<p><label><?php esc_html_e( 'Business Name', 'rank-pro-seo' ); ?><input type="text" name="business_name" value="<?php echo esc_attr( $local['business_name'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Business Type', 'rank-pro-seo' ); ?><input type="text" name="business_type" value="<?php echo esc_attr( $local['business_type'] ?? 'LocalBusiness' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Phone', 'rank-pro-seo' ); ?><input type="text" name="phone" value="<?php echo esc_attr( $local['phone'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Email', 'rank-pro-seo' ); ?><input type="email" name="email" value="<?php echo esc_attr( $local['email'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Price Range', 'rank-pro-seo' ); ?><input type="text" name="price_range" value="<?php echo esc_attr( $local['price_range'] ?? '' ); ?>" placeholder="$$" /></label></p>
				<p><label><?php esc_html_e( 'Google Maps URL', 'rank-pro-seo' ); ?><input type="url" name="maps_url" value="<?php echo esc_attr( $local['maps_url'] ?? '' ); ?>" /></label></p>
			</div>
			<p><label><?php esc_html_e( 'Logo', 'rank-pro-seo' ); ?></label><span class="rank-pro-seo-media-field"><input type="url" id="rank_pro_seo_local_logo" name="local_logo" value="<?php echo esc_attr( $local['logo'] ?? '' ); ?>" /><button type="button" class="button rank-pro-seo-upload-button" data-target="rank_pro_seo_local_logo"><?php esc_html_e( 'Upload Logo', 'rank-pro-seo' ); ?></button></span></p>
			<p><label><?php esc_html_e( 'Address', 'rank-pro-seo' ); ?><textarea name="address" rows="3"><?php echo esc_textarea( $local['address'] ?? '' ); ?></textarea></label></p>
			<p><label><?php esc_html_e( 'Opening Hours', 'rank-pro-seo' ); ?><textarea name="opening_hours" rows="4" placeholder="Mo-Fr 09:00-17:00"><?php echo esc_textarea( $local['opening_hours'] ?? '' ); ?></textarea></label></p>
			<?php submit_button( __( 'Save Local SEO', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Webmaster verification.
	 *
	 * @return void
	 */
	public static function webmaster(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		$verify  = (array) ( $options['webmaster_verification'] ?? array() );
		self::wrap_start( __( 'Webmaster Verification', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="webmaster" />
			<div class="rank-pro-seo-section-head"><div><h2><?php esc_html_e( 'Verification Meta Tags', 'rank-pro-seo' ); ?></h2><p><?php esc_html_e( 'Paste only the verification content value. Rank Pro SEO outputs the correct meta tag securely.', 'rank-pro-seo' ); ?></p></div></div>
			<div class="rank-pro-seo-grid-2">
				<p><label><?php esc_html_e( 'Google Search Console', 'rank-pro-seo' ); ?><input type="text" name="google" value="<?php echo esc_attr( $verify['google'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Bing Webmaster Tools', 'rank-pro-seo' ); ?><input type="text" name="bing" value="<?php echo esc_attr( $verify['bing'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Pinterest Verification', 'rank-pro-seo' ); ?><input type="text" name="pinterest" value="<?php echo esc_attr( $verify['pinterest'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Yandex Verification', 'rank-pro-seo' ); ?><input type="text" name="yandex" value="<?php echo esc_attr( $verify['yandex'] ?? '' ); ?>" /></label></p>
			</div>
			<?php submit_button( __( 'Save Verification Codes', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * RSS SEO settings.
	 *
	 * @return void
	 */
	public static function rss(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		self::wrap_start( __( 'RSS SEO', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="rss" />
			<div class="rank-pro-seo-section-head"><div><h2><?php esc_html_e( 'RSS Attribution', 'rank-pro-seo' ); ?></h2><p><?php esc_html_e( 'Add source attribution to RSS feeds to help discourage low-quality scraping.', 'rank-pro-seo' ); ?></p></div></div>
			<p><label><?php esc_html_e( 'Before Feed Content', 'rank-pro-seo' ); ?><textarea name="rss_before" rows="4"><?php echo esc_textarea( $options['rss_before'] ?? '' ); ?></textarea></label></p>
			<p><label><?php esc_html_e( 'After Feed Content', 'rank-pro-seo' ); ?><textarea name="rss_after" rows="4"><?php echo esc_textarea( $options['rss_after'] ?? '' ); ?></textarea></label></p>
			<p class="description"><?php /* translators: 1: Variable */ esc_html_e( 'Available variable: %source_link%', 'rank-pro-seo' ); ?></p>
			<label class="rank-pro-seo-danger-option"><input type="checkbox" name="rss_canonical" value="1" <?php checked( ! empty( $options['rss_canonical'] ) ); ?> /> <?php esc_html_e( 'Add canonical source link to RSS items', 'rank-pro-seo' ); ?></label>
			<?php submit_button( __( 'Save RSS SEO', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Sitemap settings.
	 *
	 * @return void
	 */
	public static function sitemap(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		$selected_post_types = (array) ( $options['sitemap_post_types'] ?? array( 'post', 'page' ) );
		$selected_taxonomies = (array) ( $options['sitemap_taxonomies'] ?? array( 'category', 'post_tag' ) );
		$excluded_posts      = implode( ', ', array_map( 'absint', (array) ( $options['sitemap_excluded_posts'] ?? array() ) ) );
		$max_urls            = (int) ( $options['sitemap_max_urls'] ?? 1000 );
		$plain_fallback      = add_query_arg( 'rank_pro_seo_sitemap', 'index', home_url( '/' ) );
		$robots_url          = home_url( '/robots.txt' );
		$llms_url            = home_url( '/llms.txt' );
		self::wrap_start( __( 'XML Sitemap', 'rank-pro-seo' ) );
		?>
		<div class="rank-pro-seo-sitemap-page">
			<section class="rank-pro-seo-sitemap-hero">
				<div>
					<span class="rank-pro-seo-product-pill"><?php esc_html_e( 'Sitemap Control Center', 'rank-pro-seo' ); ?></span>
					<h2><?php esc_html_e( 'Search engine discovery, organized properly.', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Manage XML sitemaps, taxonomy coverage, image discovery, robots visibility, llms.txt references, and HTML sitemap output from one clean workspace.', 'rank-pro-seo' ); ?></p>
				</div>
				<div class="rank-pro-seo-sitemap-live-card">
					<span class="dashicons dashicons-sitemap"></span>
					<small><?php esc_html_e( 'Live XML Sitemap', 'rank-pro-seo' ); ?></small>
					<strong><?php echo esc_html( \RankProSEO\Frontend\Sitemap::index_url() ); ?></strong>
					<div class="rank-pro-seo-button-row">
						<a class="button button-primary" href="<?php echo esc_url( \RankProSEO\Frontend\Sitemap::index_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Sitemap', 'rank-pro-seo' ); ?></a>
						<a class="button" href="<?php echo esc_url( $plain_fallback ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Fallback URL', 'rank-pro-seo' ); ?></a>
					</div>
				</div>
			</section>

			<section class="rank-pro-seo-sitemap-stats">
				<?php self::sitemap_stat_card( 'dashicons-admin-post', __( 'Post Types', 'rank-pro-seo' ), (string) count( $selected_post_types ), __( 'Included in XML index', 'rank-pro-seo' ) ); ?>
				<?php self::sitemap_stat_card( 'dashicons-category', __( 'Taxonomies', 'rank-pro-seo' ), (string) count( $selected_taxonomies ), __( 'Category and term archives', 'rank-pro-seo' ) ); ?>
				<?php self::sitemap_stat_card( 'dashicons-format-image', __( 'Images', 'rank-pro-seo' ), ! empty( $options['sitemap_include_images'] ) ? __( 'On', 'rank-pro-seo' ) : __( 'Off', 'rank-pro-seo' ), __( 'Adds featured and attached images', 'rank-pro-seo' ) ); ?>
				<?php self::sitemap_stat_card( 'dashicons-layout', __( 'Browser View', 'rank-pro-seo' ), ! empty( $options['sitemap_browser_style'] ) ? __( 'Styled', 'rank-pro-seo' ) : __( 'Raw XML', 'rank-pro-seo' ), __( 'Human-friendly sitemap display', 'rank-pro-seo' ) ); ?>
			</section>

			<section class="rank-pro-seo-sitemap-grid">
				<form method="post" class="rank-pro-seo-panel rank-pro-seo-sitemap-settings">
					<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
					<input type="hidden" name="rank_pro_seo_action" value="sitemap" />
					<div class="rank-pro-seo-section-head">
						<div>
							<h2><?php esc_html_e( 'Sitemap Settings', 'rank-pro-seo' ); ?></h2>
							<p><?php esc_html_e( 'Choose exactly what search engines should discover. Rank Pro SEO generates the index and child sitemap files automatically.', 'rank-pro-seo' ); ?></p>
						</div>
					</div>
					<div class="rank-pro-seo-grid-2">
						<p><label><?php esc_html_e( 'Maximum URLs per sitemap', 'rank-pro-seo' ); ?><input type="number" min="100" max="50000" name="sitemap_max_urls" value="<?php echo esc_attr( (string) $max_urls ); ?>" /></label></p>
						<label class="rank-pro-seo-switch-row"><input type="checkbox" name="sitemap_include_images" value="1" <?php checked( ! empty( $options['sitemap_include_images'] ) ); ?> /><span><strong><?php esc_html_e( 'Image sitemap entries', 'rank-pro-seo' ); ?></strong><em><?php esc_html_e( 'Include featured images and attached images in post/page XML sitemaps.', 'rank-pro-seo' ); ?></em></span></label>
					</div>
					<label class="rank-pro-seo-switch-row"><input type="checkbox" name="sitemap_browser_style" value="1" <?php checked( ! empty( $options['sitemap_browser_style'] ) ); ?> /><span><strong><?php esc_html_e( 'Designed browser view for XML sitemap', 'rank-pro-seo' ); ?></strong><em><?php esc_html_e( 'Keep the sitemap valid XML for crawlers while showing a polished table layout in browsers.', 'rank-pro-seo' ); ?></em></span></label>
					<p><label><?php esc_html_e( 'Exclude posts/pages/products by ID', 'rank-pro-seo' ); ?><input class="widefat" type="text" name="sitemap_excluded_posts" value="<?php echo esc_attr( $excluded_posts ); ?>" placeholder="<?php esc_attr_e( 'Example: 12, 48, 109', 'rank-pro-seo' ); ?>" /></label></p>
					<div class="rank-pro-seo-sitemap-selector">
						<div>
							<h3><?php esc_html_e( 'Post Types', 'rank-pro-seo' ); ?></h3>
							<div class="rank-pro-seo-check-grid">
								<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type ) : ?>
									<label><input type="checkbox" name="sitemap_post_types[]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, $selected_post_types, true ) ); ?> /><span><?php echo esc_html( $post_type->label ); ?></span></label>
								<?php endforeach; ?>
							</div>
						</div>
						<div>
							<h3><?php esc_html_e( 'Taxonomies', 'rank-pro-seo' ); ?></h3>
							<div class="rank-pro-seo-check-grid">
								<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) : ?>
									<label><input type="checkbox" name="sitemap_taxonomies[]" value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php checked( in_array( $taxonomy->name, $selected_taxonomies, true ) ); ?> /><span><?php echo esc_html( $taxonomy->label ); ?></span></label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
					<div class="rank-pro-seo-savebar">
						<?php submit_button( __( 'Save Sitemap Settings', 'rank-pro-seo' ), 'primary', 'submit', false ); ?>
					</div>
				</form>

				<aside class="rank-pro-seo-sitemap-side">
					<div class="rank-pro-seo-panel">
						<div class="rank-pro-seo-panel-title"><div><span><?php esc_html_e( 'Connected Files', 'rank-pro-seo' ); ?></span><h3><?php esc_html_e( 'Discovery Links', 'rank-pro-seo' ); ?></h3></div></div>
						<ul class="rank-pro-seo-link-list">
							<li><span class="dashicons dashicons-sitemap"></span><div><strong><?php esc_html_e( 'XML sitemap index', 'rank-pro-seo' ); ?></strong><a href="<?php echo esc_url( \RankProSEO\Frontend\Sitemap::index_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( \RankProSEO\Frontend\Sitemap::index_url() ); ?></a></div></li>
							<li><span class="dashicons dashicons-media-text"></span><div><strong><?php esc_html_e( 'robots.txt', 'rank-pro-seo' ); ?></strong><a href="<?php echo esc_url( $robots_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $robots_url ); ?></a></div></li>
							<li><span class="dashicons dashicons-text-page"></span><div><strong><?php esc_html_e( 'llms.txt', 'rank-pro-seo' ); ?></strong><a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $llms_url ); ?></a></div></li>
						</ul>
					</div>
					<div class="rank-pro-seo-panel">
						<div class="rank-pro-seo-panel-title"><div><span><?php esc_html_e( 'HTML Sitemap', 'rank-pro-seo' ); ?></span><h3><?php esc_html_e( 'Shortcode Output', 'rank-pro-seo' ); ?></h3></div></div>
						<p><?php esc_html_e( 'Add a public HTML sitemap to any page with this shortcode.', 'rank-pro-seo' ); ?></p>
						<code class="rank-pro-seo-copy-code">[rank_pro_seo_sitemap]</code>
						<code class="rank-pro-seo-copy-code">[rank_pro_seo_sitemap post_type="post" limit="100"]</code>
					</div>
				</aside>
			</div>
		</div>
		<?php
		self::wrap_end();
	}

	/**
	 * Bulk SEO editor.
	 *
	 * @return void
	 */
	public static function bulk_editor(): void {
		self::wrap_start( __( 'Bulk SEO Editor', 'rank-pro-seo' ) );
		Bulk_Editor::render();
		self::wrap_end();
	}

	/**
	 * Image SEO screen.
	 *
	 * @return void
	 */
	public static function image_seo(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		self::wrap_start( __( 'Image SEO & Auto Attributes', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="image_seo" />
			<div class="rank-pro-seo-section-head">
				<div>
					<h2><?php esc_html_e( 'Automated Image Optimization Rules', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Automatically add descriptive ALT text and Title attributes to images that are missing them when rendered on your site.', 'rank-pro-seo' ); ?></p>
				</div>
			</div>

			<div class="rank-pro-seo-grid-2">
				<div class="rule-box">
					<label class="rank-pro-seo-switch-row">
						<input type="checkbox" name="image_seo_auto_alt" value="1" <?php checked( ! empty( $options['image_seo_auto_alt'] ) ); ?> />
						<span><strong><?php esc_html_e( 'Auto-Add Missing ALT Attributes', 'rank-pro-seo' ); ?></strong><em><?php esc_html_e( 'Injects ALT tags on images without alt text.', 'rank-pro-seo' ); ?></em></span>
					</label>
					<p>
						<label for="image_seo_alt_template"><strong><?php esc_html_e( 'ALT Text Template', 'rank-pro-seo' ); ?></strong></label>
						<input class="widefat rank-pro-seo-input" type="text" id="image_seo_alt_template" name="image_seo_alt_template" value="<?php echo esc_attr( $options['image_seo_alt_template'] ?? '%title% - %sitename%' ); ?>" />
					</p>
				</div>

				<div class="rule-box">
					<label class="rank-pro-seo-switch-row">
						<input type="checkbox" name="image_seo_auto_title" value="1" <?php checked( ! empty( $options['image_seo_auto_title'] ) ); ?> />
						<span><strong><?php esc_html_e( 'Auto-Add Missing Title Attributes', 'rank-pro-seo' ); ?></strong><em><?php esc_html_e( 'Injects title attributes on images.', 'rank-pro-seo' ); ?></em></span>
					</label>
					<p>
						<label for="image_seo_title_template"><strong><?php esc_html_e( 'Image Title Template', 'rank-pro-seo' ); ?></strong></label>
						<input class="widefat rank-pro-seo-input" type="text" id="image_seo_title_template" name="image_seo_title_template" value="<?php echo esc_attr( $options['image_seo_title_template'] ?? '%title%' ); ?>" />
					</p>
				</div>
			</div>

			<div class="rank-pro-seo-token-row">
				<small><?php esc_html_e( 'Available template variables:', 'rank-pro-seo' ); ?></small>
				<code>%title%</code><code>%filename%</code><code>%category%</code><code>%sitename%</code><code>%date%</code>
			</div>

			<div class="rank-pro-seo-savebar">
				<?php submit_button( __( 'Save Image SEO Rules', 'rank-pro-seo' ), 'primary', 'submit', false ); ?>
			</div>
		</form>

		<?php
		Reports::image_seo();
		self::wrap_end();
	}

	/**
	 * Code Manager screen.
	 *

	/**
	 * Links report.
	 *
	 * @return void
	 */
	public static function links(): void {
		self::wrap_start( __( 'Internal Link Analysis', 'rank-pro-seo' ) );
		Reports::links();
		self::wrap_end();
	}

	/**
	 * SEO issues.
	 *
	 * @return void
	 */
	public static function issues(): void {
		self::wrap_start( __( 'SEO Audit', 'rank-pro-seo' ) );
		if ( isset( $_GET['rank_pro_seo_audit_complete'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'SEO audit completed.', 'rank-pro-seo' ) . '</p></div>';
		}
		Audit::render();
		self::wrap_end();
	}

	/**
	 * Redirects.
	 *
	 * @return void
	 */
	public static function redirects(): void {
		Redirects::handle_actions();
		self::wrap_start( __( 'Redirects', 'rank-pro-seo' ) );
		Redirects::render();
		self::wrap_end();
	}

	/**
	 * 404 monitor.
	 *
	 * @return void
	 */
	public static function monitor_404(): void {
		self::wrap_start( __( '404 Monitor', 'rank-pro-seo' ) );
		Monitor_404::render();
		self::wrap_end();
	}

	/**
	 * IndexNow.
	 *
	 * @return void
	 */
	public static function indexnow(): void {
		self::wrap_start( __( 'IndexNow', 'rank-pro-seo' ) );
		IndexNow::render();
		self::wrap_end();
	}

	/**
	 * WooCommerce SEO.
	 *
	 * @return void
	 */
	public static function woocommerce(): void {
		self::wrap_start( __( 'WooCommerce SEO', 'rank-pro-seo' ) );
		echo '<div class="rank-pro-seo-panel">';
		if ( class_exists( 'WooCommerce' ) ) {
			echo '<p>' . esc_html__( 'WooCommerce product SEO is active. Product pages use Rank Pro SEO titles, descriptions, social metadata, and product JSON-LD with price, SKU, currency, and availability.', 'rank-pro-seo' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Open Products', 'rank-pro-seo' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'WooCommerce is not active. Activate WooCommerce to enable product SEO enhancements.', 'rank-pro-seo' ) . '</p>';
		}
		echo '</div>';
		self::wrap_end();
	}

	/**
	 * Import and export.
	 *
	 * @return void
	 */
	public static function import_export(): void {
		self::wrap_start( __( 'Import & Export', 'rank-pro-seo' ) );
		Import_Export::render();
		self::wrap_end();
	}

	/**
	 * Tools.
	 *
	 * @return void
	 */
	public static function tools(): void {
		self::wrap_start( __( 'System Status', 'rank-pro-seo' ) );
		System_Status::render();
		self::wrap_end();
	}

	/**
	 * Wizard.
	 *
	 * @return void
	 */
	public static function wizard(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		self::wrap_start( __( 'Setup Wizard', 'rank-pro-seo' ) );
		?>
		<form method="post" class="rank-pro-seo-panel rank-pro-seo-wizard">
			<?php wp_nonce_field( 'rank_pro_seo_save_settings' ); ?>
			<input type="hidden" name="rank_pro_seo_action" value="wizard" />
			<h2><?php esc_html_e( 'Launch Rank Pro SEO', 'rank-pro-seo' ); ?></h2>
			<p><?php esc_html_e( 'Set the essentials now. Every setting can be changed later.', 'rank-pro-seo' ); ?></p>
			<div class="rank-pro-seo-grid-2">
				<p><label><?php esc_html_e( 'Website Type', 'rank-pro-seo' ); ?><input type="text" name="site_type" value="<?php echo esc_attr( $options['site_type'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Blog, business, store, portfolio', 'rank-pro-seo' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Person or Organization', 'rank-pro-seo' ); ?><select name="organization_type"><option value="Organization"><?php esc_html_e( 'Organization', 'rank-pro-seo' ); ?></option><option value="Person"><?php esc_html_e( 'Person', 'rank-pro-seo' ); ?></option></select></label></p>
				<p><label><?php esc_html_e( 'Name', 'rank-pro-seo' ); ?><input type="text" name="organization_name" value="<?php echo esc_attr( $options['organization_name'] ?? get_bloginfo( 'name' ) ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Google Verification Code', 'rank-pro-seo' ); ?><input type="text" name="google_verification" value="<?php echo esc_attr( $options['webmaster_verification']['google'] ?? '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'GA4 Measurement ID', 'rank-pro-seo' ); ?><input type="text" name="analytics_id" value="<?php echo esc_attr( $options['analytics_id'] ?? '' ); ?>" /></label></p>
			</div>
			<?php submit_button( __( 'Finish Setup', 'rank-pro-seo' ) ); ?>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo' ) ); ?>"><?php esc_html_e( 'Skip Wizard', 'rank-pro-seo' ); ?></a>
		</form>
		<?php
		self::wrap_end();
	}

	/**
	 * Wrapper start.
	 *
	 * @param string $title Title.
	 * @return void
	 */
	private static function wrap_start( string $title ): void {
		echo '<div class="wrap rank-pro-seo-wrap"><div class="rank-pro-seo-shell"><div class="rank-pro-seo-topbar"><div><img class="rank-pro-seo-brand-logo" src="' . esc_url( RANK_PRO_SEO_URL . 'assets/images/rank-pro-seo-logo.png' ) . '" alt="' . esc_attr__( 'Rank Pro SEO', 'rank-pro-seo' ) . '" /><div><h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'Rank Pro SEO keeps essential WordPress SEO fast, free, and practical.', 'rank-pro-seo' ) . '</p></div></div><span class="rank-pro-seo-version">v' . esc_html( RANK_PRO_SEO_VERSION ) . '</span></div>';
		self::nav();
		if ( isset( $_GET['rank_pro_seo_saved'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings saved.', 'rank-pro-seo' ) . '</p></div>';
		}
	}

	/**
	 * Wrapper end.
	 *
	 * @return void
	 */
	private static function wrap_end(): void {
		echo '</div></div>';
	}

	/**
	 * Render app navigation.
	 *
	 * @return void
	 */
	private static function nav(): void {
		$current = sanitize_key( wp_unslash( $_GET['page'] ?? 'rank-pro-seo' ) );
		$items   = array(
			'rank-pro-seo'               => array( 'label' => __( 'Dashboard', 'rank-pro-seo' ), 'icon' => 'dashicons-chart-area' ),
			'rank-pro-seo-issues'        => array( 'label' => __( 'SEO Audit', 'rank-pro-seo' ), 'icon' => 'dashicons-search' ),
			'rank-pro-seo-bulk-editor'   => array( 'label' => __( 'Bulk Editor', 'rank-pro-seo' ), 'icon' => 'dashicons-list-view' ),
			'rank-pro-seo-meta'          => array( 'label' => __( 'Titles & Meta', 'rank-pro-seo' ), 'icon' => 'dashicons-admin-generic' ),
			'rank-pro-seo-schema'        => array( 'label' => __( 'Schema', 'rank-pro-seo' ), 'icon' => 'dashicons-tag' ),
			'rank-pro-seo-social'        => array( 'label' => __( 'Social', 'rank-pro-seo' ), 'icon' => 'dashicons-share' ),
			'rank-pro-seo-local-seo'     => array( 'label' => __( 'Local SEO', 'rank-pro-seo' ), 'icon' => 'dashicons-location-alt' ),
			'rank-pro-seo-webmaster'     => array( 'label' => __( 'Webmaster', 'rank-pro-seo' ), 'icon' => 'dashicons-visibility' ),
			'rank-pro-seo-code-manager'  => array( 'label' => __( 'Code Manager', 'rank-pro-seo' ), 'icon' => 'dashicons-editor-code' ),
			'rank-pro-seo-image-seo'     => array( 'label' => __( 'Image SEO', 'rank-pro-seo' ), 'icon' => 'dashicons-format-image' ),
			'rank-pro-seo-sitemap'       => array( 'label' => __( 'Sitemap', 'rank-pro-seo' ), 'icon' => 'dashicons-networking' ),
			'rank-pro-seo-redirects'     => array( 'label' => __( 'Redirects', 'rank-pro-seo' ), 'icon' => 'dashicons-randomize' ),
			'rank-pro-seo-404'           => array( 'label' => __( '404 Monitor', 'rank-pro-seo' ), 'icon' => 'dashicons-warning' ),
			'rank-pro-seo-indexnow'      => array( 'label' => __( 'IndexNow', 'rank-pro-seo' ), 'icon' => 'dashicons-update' ),
			'rank-pro-seo-woocommerce'   => array( 'label' => __( 'WooCommerce', 'rank-pro-seo' ), 'icon' => 'dashicons-cart' ),
			'rank-pro-seo-import-export' => array( 'label' => __( 'Import/Export', 'rank-pro-seo' ), 'icon' => 'dashicons-migrate' ),
			'rank-pro-seo-rss'           => array( 'label' => __( 'RSS SEO', 'rank-pro-seo' ), 'icon' => 'dashicons-rss' ),
			'rank-pro-seo-tools'         => array( 'label' => __( 'Tools', 'rank-pro-seo' ), 'icon' => 'dashicons-admin-tools' ),
			'rank-pro-seo-docs'          => array( 'label' => __( 'Docs', 'rank-pro-seo' ), 'icon' => 'dashicons-book', 'url' => 'https://rankwppro.com/docs.html', 'external' => true ),
		);

		echo '<nav class="rank-pro-seo-appnav" aria-label="' . esc_attr__( 'Rank Pro SEO navigation', 'rank-pro-seo' ) . '">';
		foreach ( $items as $slug => $item ) {
			$url    = $item['url'] ?? admin_url( 'admin.php?page=' . $slug );
			$is_external = ! empty( $item['external'] );
			echo '<a class="' . esc_attr( $current === $slug ? 'is-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $is_external ? ' target="_blank" rel="noopener"' : '' ) . '><span class="dashicons ' . esc_attr( $item['icon'] ) . '"></span>' . esc_html( $item['label'] ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Card.
	 *
	 * @param string $title Title.
	 * @param string $value Value.
	 * @param string $copy  Copy.
	 * @param string $type  Type.
	 * @return void
	 */
	private static function card( string $title, string $value, string $copy, string $type ): void {
		echo '<div class="rank-pro-seo-card is-' . esc_attr( $type ) . '"><span>' . esc_html( $title ) . '</span><strong>' . esc_html( $value ) . '</strong><p>' . esc_html( $copy ) . '</p></div>';
	}

	/**
	 * Metric card.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $copy  Copy.
	 * @param string $type  Type.
	 * @return void
	 */
	private static function metric_card( string $label, string $value, string $copy, string $type ): void {
		$icon_color = 'var(--rwp-info)';
		if ( 'critical' === $type ) $icon_color = 'var(--rwp-danger)';
		if ( 'warning' === $type ) $icon_color = 'var(--rwp-warning)';
		if ( 'passed' === $type ) $icon_color = 'var(--rwp-success)';
		
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=' . ( 'passed' === $type ? '' : $type ) ) ) . '" class="rank-pro-seo-card" style="text-decoration: none; padding: 24px;">';
		echo '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">';
		echo '<span style="color: var(--rwp-muted); font-size: 14px; font-weight: 600;">' . esc_html( $label ) . '</span>';
		echo '<div style="width: 12px; height: 12px; border-radius: 50%; background: ' . esc_attr( $icon_color ) . ';"></div>';
		echo '</div>';
		echo '<strong style="display: block; font-size: 32px; font-weight: 800; color: var(--rwp-text); line-height: 1; margin-bottom: 8px;">' . esc_html( $value ) . '</strong>';
		echo '<em style="display: block; color: var(--rwp-muted); font-size: 13px; font-style: normal;">' . esc_html( $copy ) . '</em>';
		echo '</a>';
	}

	/**
	 * Sitemap stat card.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $copy  Copy.
	 * @return void
	 */
	private static function sitemap_stat_card( string $icon, string $label, string $value, string $copy ): void {
		echo '<div class="rank-pro-seo-card" style="padding: 24px; display: flex; align-items: center; gap: 16px;">';
		echo '<div style="background: var(--rwp-primary-light); color: var(--rwp-primary); width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center;"><span class="dashicons ' . esc_attr( $icon ) . '" style="font-size: 24px; width: 24px; height: 24px;"></span></div>';
		echo '<div>';
		echo '<small style="color: var(--rwp-muted); font-size: 13px; font-weight: 600; display: block;">' . esc_html( $label ) . '</small>';
		echo '<strong style="color: var(--rwp-text); font-size: 24px; font-weight: 800; display: block; line-height: 1.2; margin: 4px 0;">' . esc_html( $value ) . '</strong>';
		echo '<em style="color: var(--rwp-muted); font-size: 12px; font-style: normal; display: block;">' . esc_html( $copy ) . '</em>';
		echo '</div></div>';
	}

	/**
	 * Tool link.
	 *
	 * @param string $icon  Icon.
	 * @param string $label Label.
	 * @param string $url   URL.
	 * @return void
	 */
	private static function tool_link( string $icon, string $label, string $url ): void {
		echo '<a class="rank-pro-seo-card" href="' . esc_url( $url ) . '" style="text-decoration: none; padding: 20px; display: flex; align-items: center; gap: 12px;">';
		echo '<div style="background: var(--rwp-bg); color: var(--rwp-primary); width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center;"><span class="dashicons ' . esc_attr( $icon ) . '"></span></div>';
		echo '<strong style="color: var(--rwp-text); font-size: 14px; font-weight: 600;">' . esc_html( $label ) . '</strong>';
		echo '</a>';
	}

	/**
	 * Issue preview for dashboard.
	 *
	 * @return void
	 */
	private static function issue_preview(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_pro_seo_audit';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY FIELD(severity, 'critical', 'warning', 'opportunity'), id DESC LIMIT 5" );

		if ( empty( $rows ) ) {
			echo '<div class="rank-pro-seo-empty-state"><strong>' . esc_html__( 'No audit issues yet', 'rank-pro-seo' ) . '</strong><p>' . esc_html__( 'Run a full SEO audit to populate prioritized recommendations.', 'rank-pro-seo' ) . '</p></div>';
			return;
		}

		echo '<div class="rank-pro-seo-issue-list">';
		foreach ( $rows as $row ) {
			$url = 'post' === $row->object_type && $row->object_id ? get_edit_post_link( (int) $row->object_id ) : admin_url( 'options-general.php' );
			echo '<a href="' . esc_url( $url ) . '"><span class="rank-pro-seo-badge is-' . esc_attr( $row->severity ) . '">' . esc_html( ucfirst( $row->severity ) ) . '</span><div><strong>' . esc_html( $row->message ) . '</strong><em>' . esc_html( $row->recommendation ) . '</em></div><span class="rank-pro-seo-issue-action">' . esc_html__( 'Fix', 'rank-pro-seo' ) . '</span></a>';
		}
		echo '</div>';
	}

	/**
	 * Dashboard feature card.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $title Title.
	 * @param string $copy  Description.
	 * @param string $url   URL.
	 * @param string $cta   CTA.
	 * @return void
	 */
	private static function feature_card( string $icon, string $title, string $copy, string $url, string $cta ): void {
		echo '<a class="rank-pro-seo-feature-card" href="' . esc_url( $url ) . '"><span class="dashicons ' . esc_attr( $icon ) . '"></span><strong>' . esc_html( $title ) . '</strong><p>' . esc_html( $copy ) . '</p><em>' . esc_html( $cta ) . '</em></a>';
	}

	/**
	 * Audit stats.
	 *
	 * @return array<string,int>
	 */
	private static function audit_stats(): array {
		$posts = get_posts( array( 'post_type' => get_post_types( array( 'public' => true ), 'names' ), 'post_status' => 'publish', 'numberposts' => 200, 'fields' => 'ids' ) );
		$stats = array( 'critical' => 0, 'warning' => 0, 'opportunity' => 0, 'passed' => 0 );
		foreach ( $posts as $post_id ) {
			$score = (int) get_post_meta( $post_id, '_rank_pro_seo_score', true );
			if ( 0 === $score ) {
				$stats['opportunity']++;
			} elseif ( $score < 45 ) {
				$stats['critical']++;
			} elseif ( $score < 70 ) {
				$stats['warning']++;
			} else {
				$stats['passed']++;
			}
		}
		return $stats;
	}

	/**
	 * Post issues table.
	 *
	 * @return void
	 */
	private static function post_issue_table(): void {
		$posts = get_posts( array( 'post_type' => get_post_types( array( 'public' => true ), 'names' ), 'post_status' => 'publish', 'numberposts' => 50 ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'SEO Score', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Focus Keyword', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Action', 'rank-pro-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$keywords = (array) get_post_meta( $post->ID, '_rank_pro_seo_keywords', true );
			$score    = (int) get_post_meta( $post->ID, '_rank_pro_seo_score', true );
			echo '<tr><td>' . esc_html( get_the_title( $post ) ) . '</td><td>' . esc_html( $score ? $score . '/100' : __( 'Not analyzed', 'rank-pro-seo' ) ) . '</td><td>' . esc_html( $keywords[0] ?? '' ) . '</td><td><a class="button" href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Fix Now', 'rank-pro-seo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}
}


