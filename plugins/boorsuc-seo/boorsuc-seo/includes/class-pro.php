<?php
/**
 * Free vs Pro upsell helpers (Yoast-style teasers).
 *
 * Pro features are provided by the separate Boorsuc SEO Pro add-on
 * (filter boorsuc_seo_is_pro), not by locking free local features behind a license.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Pro {

	/** Pro add-on info / download page (hosted on boorsuc.com, outside WordPress.org). */
	public const PRO_PLUGIN_DOWNLOAD_URL = 'https://boorsuc.com/';

	/**
	 * Whether Pro features are unlocked on this site.
	 * Requires Boorsuc SEO Pro add-on with a valid license (or BOORSUC_SEO_PRO for the vendor).
	 */
	public static function is_active(): bool {
		if ( defined( 'BOORSUC_SEO_PRO' ) && BOORSUC_SEO_PRO ) {
			return true;
		}

		/**
		 * Return true when the Pro add-on reports an active license.
		 *
		 * @param bool $is_pro Default false for the free plugin.
		 */
		return (bool) apply_filters( 'boorsuc_seo_is_pro', false );
	}

	/**
	 * Whether the Pro add-on plugin is installed and active.
	 */
	public static function is_pro_plugin_active(): bool {
		return defined( 'BOORSUC_SEO_PRO_VERSION' ) || class_exists( '\\BoorsucSEOPro\\Plugin' );
	}

	public static function pro_plugin_download_url(): string {
		/**
		 * Download URL for the Boorsuc SEO Pro zip.
		 *
		 * @param string $url Default production download.
		 */
		$url = (string) apply_filters( 'boorsuc_seo_pro_download_url', self::PRO_PLUGIN_DOWNLOAD_URL );

		return '' !== $url ? $url : self::PRO_PLUGIN_DOWNLOAD_URL;
	}

	public static function upsell_price_label(): string {
		return __( '$3.99/month', 'boorsuc-seo' );
	}

	/** Pro purchase / info page (Stripe checkout lives on boorsuc.com, not a raw Payment Link). */
	private const DEFAULT_PRO_URL = 'https://boorsuc.com/';

	public static function upsell_url(): string {
		/**
		 * Checkout / Payment Link URL for Get Pro.
		 *
		 * @param string $url Default production Payment Link.
		 */
		$url = (string) apply_filters( 'boorsuc_seo_pro_url', self::DEFAULT_PRO_URL );

		return '' !== $url ? $url : self::DEFAULT_PRO_URL;
	}

	/**
	 * Free-plugin upsell when Pro add-on is missing or inactive.
	 */
	public static function render_free_upsell_panel(): void {
		if ( self::is_active() ) {
			return;
		}

		$url      = self::upsell_url();
		$download = self::pro_plugin_download_url();
		$price    = self::upsell_price_label();
		$has_pro  = self::is_pro_plugin_active();
		?>
		<div class="boorsuc-seo-license-panel" data-license-panel>
			<div class="boorsuc-seo-license-panel__header">
				<h2><?php esc_html_e( 'Boorsuc SEO Pro', 'boorsuc-seo' ); ?></h2>
				<span class="boorsuc-seo-license-status is-inactive">
					<?php echo esc_html( $has_pro ? __( 'Add-on installed', 'boorsuc-seo' ) : __( 'Free', 'boorsuc-seo' ) ); ?>
				</span>
			</div>
			<div class="boorsuc-seo-license-panel__body">
				<p class="description">
					<?php
					if ( $has_pro ) {
						esc_html_e( 'Boorsuc SEO Pro is installed. Activate your license key in the panel below (provided by the Pro add-on).', 'boorsuc-seo' );
					} else {
						printf(
							/* translators: %s: price */
							esc_html__( 'Add full audit history, activity log, CSV export, and scheduled audits with email alerts for %s. Buy on boorsuc.com, then install the Pro add-on and activate your license key.', 'boorsuc-seo' ),
							esc_html( $price )
						);
					}
					?>
				</p>
				<?php if ( ! $has_pro ) : ?>
					<p class="boorsuc-seo-license-panel__actions">
						<?php if ( '' !== $url ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php
								printf(
									/* translators: %s: price */
									esc_html__( 'Get Pro — %s', 'boorsuc-seo' ),
									esc_html( $price )
								);
								?>
							</a>
						<?php endif; ?>
						<?php if ( '' !== $download ) : ?>
							<a class="button button-secondary" href="<?php echo esc_url( $download ); ?>">
								<?php esc_html_e( 'Download Pro plugin', 'boorsuc-seo' ); ?>
							</a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Soft Pro marketing teasers on the free Audit history page.
	 * Does not imply unlocking data already stored by free.
	 */
	public static function render_history_teaser_cards(): void {
		if ( self::is_active() ) {
			return;
		}

		$url      = self::upsell_url();
		$download = self::pro_plugin_download_url();
		$price    = self::upsell_price_label();
		$settings = admin_url( 'admin.php?page=boorsuc-settings' );
		$cta_url  = '' !== $url ? $url : $settings;

		$teasers = array(
			array(
				'title' => __( 'Multi-run audit history & trends', 'boorsuc-seo' ),
				'text'  => __( 'Pro adds ongoing history across many audit runs, with trend charts to compare open issues over time.', 'boorsuc-seo' ),
			),
			array(
				'title' => __( 'CSV export', 'boorsuc-seo' ),
				'text'  => __( 'Pro adds CSV export of the current audit and multi-run history for reporting or backups.', 'boorsuc-seo' ),
			),
			array(
				'title' => __( 'Activity log', 'boorsuc-seo' ),
				'text'  => __( 'Pro adds an activity log of who resolved, dismissed, or reopened issues — including AI-assisted fixes.', 'boorsuc-seo' ),
			),
			array(
				'title' => __( 'Scheduled audits & alerts', 'boorsuc-seo' ),
				'text'  => __( 'Pro adds daily, weekly, or monthly scheduled audits and email alerts when health drops.', 'boorsuc-seo' ),
			),
		);
		?>
		<div class="boorsuc-seo-pro-teasers" style="margin-top:24px;">
			<h2><?php esc_html_e( 'Get Boorsuc SEO Pro', 'boorsuc-seo' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: price */
					esc_html__( 'These are Pro add-on features (%s) from boorsuc.com — not locked copies of free data.', 'boorsuc-seo' ),
					esc_html( $price )
				);
				?>
			</p>
			<div class="boorsuc-seo-history-cards">
				<?php foreach ( $teasers as $teaser ) : ?>
					<div class="boorsuc-seo-history-card">
						<span class="boorsuc-seo-history-card__label"><?php echo esc_html( $teaser['title'] ); ?></span>
						<p class="description" style="margin:8px 0 12px;"><?php echo esc_html( $teaser['text'] ); ?></p>
						<p class="boorsuc-seo-history-card__meta">
							<a class="button button-secondary" href="<?php echo esc_url( $cta_url ); ?>"<?php echo '' !== $url ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
								<?php
								printf(
									/* translators: %s: price */
									esc_html__( 'Get Pro — %s', 'boorsuc-seo' ),
									esc_html( $price )
								);
								?>
							</a>
							<?php if ( '' !== $download ) : ?>
								<a class="button" href="<?php echo esc_url( $download ); ?>" style="margin-left:6px;">
									<?php esc_html_e( 'Download Pro', 'boorsuc-seo' ); ?>
								</a>
							<?php endif; ?>
						</p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Compact Pro teaser for Settings when schedule UI is not provided by the add-on.
	 */
	public static function render_settings_schedule_teaser(): void {
		if ( self::is_active() ) {
			return;
		}

		$url      = self::upsell_url();
		$download = self::pro_plugin_download_url();
		$price    = self::upsell_price_label();
		?>
		<div class="boorsuc-seo-pro-teaser-panel" style="margin-top:24px;padding:16px 20px;border:1px solid #c3c4c7;background:#fff;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Scheduled audits & alerts (Pro)', 'boorsuc-seo' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: price */
					esc_html__( 'Automatic audits, email alerts, and history retention controls are included with Boorsuc SEO Pro (%s) — a separate add-on from boorsuc.com.', 'boorsuc-seo' ),
					esc_html( $price )
				);
				?>
			</p>
			<p>
				<?php if ( '' !== $url ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php
						printf(
							/* translators: %s: price */
							esc_html__( 'Get Pro — %s', 'boorsuc-seo' ),
							esc_html( $price )
						);
						?>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $download ) : ?>
					<a class="button button-secondary" href="<?php echo esc_url( $download ); ?>">
						<?php esc_html_e( 'Download Pro plugin', 'boorsuc-seo' ); ?>
					</a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}
