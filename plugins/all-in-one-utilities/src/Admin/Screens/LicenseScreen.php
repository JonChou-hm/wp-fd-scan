<?php
/**
 * License screen: one place for every add-on's license.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;
use WordTenance\AllInOneUtilities\Admin\Settings\Sort;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All-In-One Utilities → License. Free has no license of its own; each
 * active add-on adds its license card here through the
 * `aiou_license_products` filter: an entry keyed by its id, with `name`,
 * `owner` (badge: 'pro', 'woo', 'tools', 'chat'), `description`,
 * `render` (a callable printing the card) and `priority` (order).
 *
 * The menu item only appears when at least one add-on is listed.
 */
final class LicenseScreen {

	public const FILTER = 'aiou_license_products';

	/**
	 * The add-ons with a license, in their own order.
	 *
	 * @return array<string,array{name:string,owner:string,description:string,render:callable,priority:int}>
	 */
	public static function products(): array {

		$products = apply_filters( 'aiou_license_products', array() );
		$clean    = array();

		foreach ( is_array( $products ) ? $products : array() as $id => $product ) {
			if ( ! is_array( $product ) || empty( $product['render'] ) || ! is_callable( $product['render'] ) ) {
				continue;
			}

			$clean[ sanitize_key( (string) $id ) ] = array(
				'name'        => (string) ( $product['name'] ?? $id ),
				'owner'       => sanitize_key( (string) ( $product['owner'] ?? 'external' ) ),
				'description' => (string) ( $product['description'] ?? '' ),
				'render'      => $product['render'],
				'priority'    => (int) ( $product['priority'] ?? 50 ),
			);
		}

		return Sort::by_priority( $clean );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		$products = self::products();

		AdminShell::page_start(
			array(
				'title'       => __( 'License', 'all-in-one-utilities' ),
				'description' => __( 'Activate each add-on\'s license to receive its signed updates in the Plugins screen. Every feature works without a license.', 'all-in-one-utilities' ),
				'class'       => 'aiou-license',
			)
		);

		if ( ! $products ) {
			echo '<section class="aiou-settings-section"><p class="description">' . esc_html__( 'None of the add-ons that need a license is active.', 'all-in-one-utilities' ) . '</p></section>';
		}

		foreach ( $products as $id => $product ) {
			?>
			<section class="aiou-settings-section aiou-owner--<?php echo esc_attr( $product['owner'] ); ?> aiou-license__product" id="aiou-license-<?php echo esc_attr( $id ); ?>" aria-labelledby="aiou-license-<?php echo esc_attr( $id ); ?>-title">
				<h2 id="aiou-license-<?php echo esc_attr( $id ); ?>-title">
					<?php echo esc_html( $product['name'] ); ?>
					<?php SettingsPage::render_owner_badge( $product['owner'] ); ?>
				</h2>
				<?php if ( '' !== $product['description'] ) : ?>
					<p class="description"><?php echo esc_html( $product['description'] ); ?></p>
				<?php endif; ?>
				<?php call_user_func( $product['render'] ); ?>
			</section>
			<?php
		}

		AdminShell::page_aside();
		?>
					<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'About licenses', 'all-in-one-utilities' ); ?>">
						<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'About licenses', 'all-in-one-utilities' ); ?></h2>
						<div class="aiou-doc-panel__body">
							<ul>
								<li><?php esc_html_e( 'Each add-on has its own key. You find it in your WordTenance account.', 'all-in-one-utilities' ); ?></li>
								<li><?php esc_html_e( 'A license gives updates only: every feature works without one.', 'all-in-one-utilities' ); ?></li>
								<li><?php esc_html_e( 'Moving to another site? Deactivate the license here first, then activate it there.', 'all-in-one-utilities' ); ?></li>
							</ul>
						</div>
					</aside>
		<?php
		AdminShell::page_end();
	}
}
