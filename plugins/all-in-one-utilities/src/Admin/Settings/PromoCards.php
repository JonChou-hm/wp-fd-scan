<?php
/**
 * Promotion cards for the Settings screen's right-hand column.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

use WordTenance\AllInOneUtilities\Admin\Menu;
use WordTenance\AllInOneUtilities\Admin\Promotions;
use WordTenance\AllInOneUtilities\Admin\Screens\AboutScreen;
use WordTenance\AllInOneUtilities\Admin\UpgradeMenu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the right-hand cards on the `aiou_settings_promo_cards` filter
 * and the banners on `aiou_settings_bottom_banners` (see `AdminShell`).
 *
 * The cards are one "family" card -- Pro, the Woo Add-on (on stores),
 * Tools and Chat, each shown as active, installed or with a link to what
 * it adds -- and a review card whose five stars open the WordPress.org
 * review form at that rating. They appear on Free's screens and on the
 * Woo Add-on's page, so every screen in the family shows the same cards.
 */
final class PromoCards {

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'aiou_settings_promo_cards', array( self::class, 'cards' ), 10, 2 );
		add_filter( 'aiou_settings_bottom_banners', array( self::class, 'bottom_banners' ), 10, 2 );
	}

	/**
	 * The pages the cards appear on: Free's Settings screen ('default'),
	 * the Tools screen ('tools'), the other shell screens ('pages') and the
	 * Woo Add-on's own page ('woo').
	 *
	 * @var string[]
	 */
	private const PAGES = array( 'default', 'tools', 'pages', 'woo' );

	/**
	 * Build the card list for a given settings page: one card for the whole
	 * plugin family, then the review card.
	 *
	 * @param array<int,array<string,mixed>> $cards Cards already collected.
	 * @param string                         $page  The `registry_page` being rendered.
	 * @return array<int,array<string,mixed>>
	 */
	public static function cards( array $cards, string $page ): array {

		if ( ! in_array( $page, self::PAGES, true ) || ! Promotions::enabled() ) {
			return $cards;
		}

		$cards[] = array(
			'class'  => 'aiou-family-card',
			'render' => array( self::class, 'render_family' ),
		);

		$cards[] = array(
			'class'  => 'aiou-review-card',
			'render' => array( self::class, 'render_review' ),
		);

		return $cards;
	}

	/**
	 * The add-ons in the family card: Pro, the Woo Add-on (on stores only),
	 * Tools and Chat, each with a one-line pitch.
	 *
	 * @return array<string,array{name:string,pitch:string,icon:string,status:string}>
	 */
	private static function addon_items(): array {

		$products = AboutScreen::products();
		$pitches  = array(
			'pro'   => array( 'dashicons-star-filled', __( 'Two-factor login, SMTP, a custom login URL and branded emails, in the tabs you already use.', 'all-in-one-utilities' ) ),
			'woo'   => array( 'dashicons-cart', __( 'Cart rules, checkout fields, abandoned carts and reward points for your store.', 'all-in-one-utilities' ) ),
			'tools' => array( 'dashicons-admin-tools', __( 'Roll plugins back, back up before every update, and download any plugin as a ZIP.', 'all-in-one-utilities' ) ),
			'chat'  => array( 'dashicons-format-chat', __( 'Ask what any setting does and where to find it, from one chat screen.', 'all-in-one-utilities' ) ),
		);

		$family = array();

		foreach ( $pitches as $id => $pitch ) {

			if ( empty( $products[ $id ] ) || ( 'woo' === $id && ! class_exists( 'WooCommerce' ) ) ) {
				continue;
			}

			$family[ $id ] = array(
				'name'   => (string) $products[ $id ]['short'],
				'pitch'  => $pitch[1],
				'icon'   => $pitch[0],
				'status' => (string) ( $products[ $id ]['status'] ?? 'missing' ),
			);
		}

		return $family;
	}

	/**
	 * Print the family card.
	 *
	 * @return void
	 */
	public static function render_family(): void {

		$about  = admin_url( 'admin.php?page=' . Menu::SLUG . '-about' );
		$family = self::addon_items();
		$all_on = ! array_filter(
			$family,
			static function ( array $item ): bool {
				return 'active' !== $item['status'];
			}
		);
		?>
		<h3 class="aiou-promo-card__title"><?php echo esc_html( $all_on ? __( 'Your All-in-One Utilities plugins', 'all-in-one-utilities' ) : __( 'Do more with All-in-One Utilities', 'all-in-one-utilities' ) ); ?></h3>
		<ul class="aiou-family">
			<?php foreach ( $family as $id => $item ) : ?>
				<li class="aiou-family__item aiou-family__item--<?php echo esc_attr( $id ); ?>">
					<span class="aiou-family__icon dashicons <?php echo esc_attr( $item['icon'] ); ?>" aria-hidden="true"></span>
					<span class="aiou-family__text">
						<span class="aiou-family__name">
							<?php echo esc_html( $item['name'] ); ?>
							<?php if ( 'active' === $item['status'] ) : ?>
								<span class="aiou-family__tag aiou-family__tag--active"><?php esc_html_e( 'Active', 'all-in-one-utilities' ); ?></span>
							<?php elseif ( 'inactive' === $item['status'] ) : ?>
								<a class="aiou-family__tag" href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=inactive' ) ); ?>"><?php esc_html_e( 'Installed, activate', 'all-in-one-utilities' ); ?></a>
							<?php endif; ?>
						</span>
						<?php if ( 'active' !== $item['status'] ) : ?>
							<span class="aiou-family__pitch"><?php echo esc_html( $item['pitch'] ); ?></span>
							<?php if ( 'missing' === $item['status'] ) : ?>
								<a class="aiou-family__more" href="<?php echo esc_url( $about . '#' . $id ); ?>">
									<?php
									/* translators: %s: add-on name, e.g. "Pro" */
									echo esc_html( sprintf( __( "See what's in %s", 'all-in-one-utilities' ), $item['name'] ) );
									?>
									<span aria-hidden="true">&rarr;</span>
								</a>
							<?php endif; ?>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( ! defined( 'AIOU_PRO_VERSION' ) ) : ?>
			<a class="aiou-promo-card__cta" href="<?php echo esc_url( UpgradeMenu::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'all-in-one-utilities' ); ?> <span aria-hidden="true">&rarr;</span></a>
		<?php endif; ?>
		<p class="aiou-family__footer">
			<a href="<?php echo esc_url( $about ); ?>"><?php esc_html_e( 'Compare all plugins', 'all-in-one-utilities' ); ?></a>
			&middot;
			<a href="https://wordtenance.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'More from WordTenance', 'all-in-one-utilities' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Print the review card.
	 *
	 * @return void
	 */
	public static function render_review(): void {
		?>
		<h3 class="aiou-promo-card__title"><?php esc_html_e( 'Enjoying All-in-One Utilities?', 'all-in-one-utilities' ); ?></h3>
		<?php echo Promotions::stars_html( 'aiou-stars--large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars_html(). ?>
		<p class="aiou-promo-card__body"><?php esc_html_e( 'A review on WordPress.org takes a minute and helps other site owners trust the plugin.', 'all-in-one-utilities' ); ?></p>
		<a class="aiou-promo-card__cta" href="<?php echo esc_url( Promotions::review_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a 5-star review', 'all-in-one-utilities' ); ?> <span aria-hidden="true">&rarr;</span></a>
		<?php
	}

	/**
	 * The wide banners under the content card: Pro, then -- on a store --
	 * the WooCommerce Add-on, each while it isn't active.
	 *
	 * @param array<int,array<string,mixed>> $banners Banners so far.
	 * @param string                         $page    The `registry_page` being rendered, or 'tools'.
	 * @return array<int,array<string,mixed>>
	 */
	public static function bottom_banners( array $banners, string $page ): array {

		if ( ! in_array( $page, array( 'default', 'tools', 'pages' ), true ) ) {
			return $banners;
		}

		if ( ! defined( 'AIOU_PRO_VERSION' ) ) {
			$banners[] = array(
				'owner'     => 'pro',
				'title'     => __( 'Upgrade to All-in-One Utilities Pro', 'all-in-one-utilities' ),
				'body'      => __( 'Adds Pro sections to the Settings tabs you already use -- more control over users, security, the admin area, email and content.', 'all-in-one-utilities' ),
				'tags'      => array(
					__( 'Users', 'all-in-one-utilities' ),
					__( 'Security', 'all-in-one-utilities' ),
					__( 'Login & admin', 'all-in-one-utilities' ),
					__( 'Email', 'all-in-one-utilities' ),
					__( 'Performance & developer', 'all-in-one-utilities' ),
				),
				'features'  => array(
					__( 'Two-factor authentication', 'all-in-one-utilities' ),
					__( 'Custom login URL', 'all-in-one-utilities' ),
					__( 'SMTP', 'all-in-one-utilities' ),
					__( 'Branded HTML email templates', 'all-in-one-utilities' ),
					__( 'Bulk role assignment', 'all-in-one-utilities' ),
					__( 'Code snippets', 'all-in-one-utilities' ),
				),
				'cta_label' => __( "See what's in Pro", 'all-in-one-utilities' ),
				'cta_url'   => admin_url( 'admin.php?page=aiou-about#pro' ),
			);
		}

		if ( class_exists( 'WooCommerce' ) && ! defined( 'AIOU_WOO_VERSION' ) ) {
			$banners[] = array(
				'owner'     => 'woo',
				'title'     => __( 'Get the All-in-One Utilities Woo Add-on', 'all-in-one-utilities' ),
				'body'      => __( 'Store tools for WooCommerce, on their own "WooCommerce" page with a tab for each feature.', 'all-in-one-utilities' ),
				'tags'      => array(
					__( 'Cart & checkout', 'all-in-one-utilities' ),
					__( 'Products & shop', 'all-in-one-utilities' ),
					__( 'Customers & orders', 'all-in-one-utilities' ),
					__( 'Maintenance', 'all-in-one-utilities' ),
				),
				'features'  => array(
					__( 'Cart rules: order limits, quantities, notices, automatic coupons', 'all-in-one-utilities' ),
					__( 'Checkout fields', 'all-in-one-utilities' ),
					__( 'Abandoned cart recovery', 'all-in-one-utilities' ),
					__( 'reCAPTCHA on login, registration and checkout', 'all-in-one-utilities' ),
					__( 'Back-in-stock alerts and low stock digest', 'all-in-one-utilities' ),
					__( 'Reward points for visits and purchases', 'all-in-one-utilities' ),
				),
				'cta_label' => __( "See what's in the add-on", 'all-in-one-utilities' ),
				'cta_url'   => admin_url( 'admin.php?page=aiou-about#woo' ),
			);
		}

		return $banners;
	}
}
