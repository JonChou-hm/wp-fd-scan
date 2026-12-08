<?php
/**
 * BulCommerce → About: what the plugin does, its version history (from
 * readme.txt), system information and, in the paid edition, the licence.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

final class AboutPage {

	public const SLUG = 'bulcom-about';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'About', 'bulcommerce' ), __( 'About', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Versions and their notes from readme.txt.
	 *
	 * @return array<string,string[]>
	 */
	public static function changelog( ?string $readme = null ): array {
		$readme = $readme ?? (string) @file_get_contents( BULCOMMERCE_DIR . 'readme.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own readme.
		$start  = strpos( $readme, '== Changelog ==' );
		if ( false === $start ) {
			return array();
		}
		$section = substr( $readme, $start + strlen( '== Changelog ==' ) );
		$end     = strpos( $section, "\n== " );
		$section = false === $end ? $section : substr( $section, 0, $end );
		$out     = array();
		$version = '';
		foreach ( preg_split( '/\R/', $section ) ?: array() as $line ) {
			if ( preg_match( '/^=\s*(.+?)\s*=$/', trim( $line ), $m ) ) {
				$version         = $m[1];
				$out[ $version ] = array();
			} elseif ( '' !== $version && preg_match( '/^\*\s+(.+)$/', trim( $line ), $m ) ) {
				$out[ $version ][] = $m[1];
			}
		}
		return $out;
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$pro       = \BulCommerce\Edition::is_pro();
		$changelog = self::changelog();
		AdminApp::open( self::SLUG );
		?>
		<section class="bulcom-hero">
			<span class="bulcom-hero__mark" aria-hidden="true">BC</span>
			<div class="bulcom-hero__text">
				<h2>BulCommerce<?php echo $pro ? ' Pro' : ''; ?></h2>
				<p><?php esc_html_e( 'The Bulgarian layer over WooCommerce: couriers (Econt, Speedy and more), cash on delivery, invoices and credit notes, the NRA audit file under Ordinance N-18 and prices in euro and leva - in one plugin, in Bulgarian.', 'bulcommerce' ); ?></p>
				<div class="bulcom-seg-group">
					<span class="bulcom-badge bulcom-badge--white"><?php echo esc_html( sprintf( /* translators: %s: version */ __( 'Version %s', 'bulcommerce' ), BULCOMMERCE_VERSION ) ); ?></span>
					<?php if ( $pro ) : ?>
						<span class="bulcom-badge bulcom-badge--white"><?php esc_html_e( 'Paid edition', 'bulcommerce' ); ?></span>
					<?php endif; ?>
					<span class="bulcom-badge bulcom-badge--white"><?php echo esc_html( sprintf( /* translators: %d: couriers */ _n( '%d courier integration', '%d courier integrations', count( \BulCommerce\Shipping\CourierProfiles::all() ), 'bulcommerce' ), count( \BulCommerce\Shipping\CourierProfiles::all() ) ) ); ?></span>
				</div>
			</div>
			<div class="bulcom-hero__actions">
				<a class="bulcom-btn bulcom-btn--white" href="#changelog"><?php esc_html_e( 'What\'s new', 'bulcommerce' ); ?></a>
				<a class="bulcom-btn bulcom-btn--white" href="<?php echo esc_url( AdminApp::url( SetupWizard::SLUG ) ); ?>"><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></a>
			</div>
		</section>

		<div class="bulcom-grid" style="grid-template-columns:minmax(0,1fr) minmax(0,340px)">
			<div>
				<section class="bulcom-card">
					<h2><?php esc_html_e( 'What the plugin does', 'bulcommerce' ); ?></h2>
					<?php
					$features = array(
						array( 'doc', __( 'Invoices, credit notes and sales documents', 'bulcommerce' ), __( 'Issued automatically, in gap-free series, as PDF and in e-mails; credit notes for refunds and cancellations.', 'bulcommerce' ) ),
						array( 'truck', __( 'Couriers', 'bulcommerce' ), __( 'Offices, lockers and addresses at the checkout, live prices, waybills, labels and tracking.', 'bulcommerce' ) ),
						array( 'coins', __( 'Cash on delivery', 'bulcommerce' ), __( 'What the couriers owe, what was received, parcels with a problem, and a risk check of the buyer\'s phone.', 'bulcommerce' ) ),
						array( 'scale', __( 'NRA and accounting', 'bulcommerce' ), __( 'Audit file under Ordinance N-18, Microinvest export, document archive and a monthly e-mail to the accountant.', 'bulcommerce' ) ),
						array( 'swap', __( 'Euro and leva', 'bulcommerce' ), __( 'Prices in both currencies at the fixed rate and documents for orders in other currencies at the ECB rate.', 'bulcommerce' ) ),
					);
					foreach ( $features as [ $glyph, $title, $text ] ) :
						?>
						<div class="bulcom-list-row" style="align-items:flex-start">
							<span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( $glyph, 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<div><strong style="display:block;font-size:13.5px"><?php echo esc_html( $title ); ?></strong><span class="bulcom-muted"><?php echo esc_html( $text ); ?></span></div>
						</div>
					<?php endforeach; ?>
				</section>

				<section class="bulcom-card" id="changelog">
					<h2><?php esc_html_e( 'Version history', 'bulcommerce' ); ?></h2>
					<div class="bulcom-changelog">
						<?php foreach ( array_slice( $changelog, 0, 5, true ) as $version => $notes ) : ?>
							<div class="bulcom-release">
								<strong><?php echo esc_html( (string) $version ); ?></strong>
								<ul>
									<?php foreach ( array_slice( $notes, 0, 12 ) as $note ) : ?>
										<li><?php echo esc_html( $note ); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			</div>

			<div>
				<section class="bulcom-card">
					<h2><?php esc_html_e( 'System information', 'bulcommerce' ); ?></h2>
					<dl class="bulcom-kv">
						<?php foreach ( array_slice( HelpPage::system_info(), 0, 4, true ) as $label => $value ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd>
						<?php endforeach; ?>
					</dl>
					<textarea readonly hidden data-bulcom-copy-source="about"><?php echo esc_textarea( HelpPage::system_text() ); ?></textarea>
					<p style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
						<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-copy="about"><?php esc_html_e( 'Copy for support', 'bulcommerce' ); ?></button>
						<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_diagnostic_report' ), 'bulcom_diagnostic_report' ) ); ?>"><?php esc_html_e( 'Download diagnostic report', 'bulcommerce' ); ?></a>
					</p>
				</section>

				<?php do_action( 'bulcommerce_about_license_card' ); // the paid edition renders its licence card here ?>

				<section class="bulcom-card">
					<h2><?php esc_html_e( 'Useful links', 'bulcommerce' ); ?></h2>
					<div class="bulcom-links">
						<a href="<?php echo esc_url( AdminApp::url( SettingsPage::SLUG ) ); ?>"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'settings', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Settings', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( AdminApp::url( HelpPage::SLUG ) ); ?>"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'flag', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Help and diagnostics', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'target', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'WooCommerce shipping zones', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( \BulCommerce\Support\Links::PRODUCT ); ?>" target="_blank" rel="noopener noreferrer"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'star', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Product page', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( \BulCommerce\Support\Links::CONTACT ); ?>" target="_blank" rel="noopener noreferrer"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'phone', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Support', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( 'mailto:' . \BulCommerce\Support\Links::EMAIL ); ?>"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'mail', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php echo esc_html( \BulCommerce\Support\Links::EMAIL ); ?></a>
						<a href="<?php echo esc_url( \BulCommerce\Support\Links::SUPPORT_POLICY ); ?>" target="_blank" rel="noopener noreferrer"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'doc', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Support policy', 'bulcommerce' ); ?></a>
						<a href="<?php echo esc_url( \BulCommerce\Support\Links::HOME ); ?>" target="_blank" rel="noopener noreferrer"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'home', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>wpsupporting.com</a>
						<a href="https://www.gnu.org/licenses/gpl-2.0.html" target="_blank" rel="noopener noreferrer"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'book', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Licence: GPLv2 or later', 'bulcommerce' ); ?></a>
					</div>
				</section>
			</div>
		</div>

		<p class="bulcom-footnote"><?php echo esc_html( \BulCommerce\Edition::is_pro() ? __( 'Econt, Speedy, BOX NOW, Pigeon Express and euShipments are trademarks of their respective owners.', 'bulcommerce' ) : __( 'Econt, Speedy, BOX NOW and Pigeon Express are trademarks of their respective owners.', 'bulcommerce' ) ); ?></p>
		<?php
		AdminApp::close();
	}
}
