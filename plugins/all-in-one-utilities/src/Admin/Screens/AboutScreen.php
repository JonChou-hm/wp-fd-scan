<?php
/**
 * About screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Menu;
use WordTenance\AllInOneUtilities\Admin\SetupRequest;
use WordTenance\AllInOneUtilities\Admin\UpgradeMenu;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin family at a glance: one section per plugin (Free, Pro, the
 * Woo Add-on and the Tools Add-on) with what it adds and whether it's
 * active here, beside a "Your plugins" sidebar -- the same two-column
 * layout as the Settings screen.
 */
final class AboutScreen {

	private const SITE_URL = 'https://wordtenance.com';

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		$products = self::products();

		AdminShell::page_start(
			array(
				'title'       => __( 'About', 'all-in-one-utilities' ),
				'description' => __( 'The All-in-One Utilities family by WordTenance: what each plugin adds, and which ones are active on this site.', 'all-in-one-utilities' ),
				'class'       => 'aiou-about',
			)
		);

		$total = array_sum( array_map( array( self::class, 'count' ), $products ) );

		wp_enqueue_script( 'aiou-about', AIOU_URL . 'assets/js/about.js', array(), (string) filemtime( AIOU_PATH . 'assets/js/about.js' ), true );
		wp_localize_script(
			'aiou-about',
			'aiouAbout',
			array(
				/* translators: %s: number of matching features */
				'found' => __( '%s matching features', 'all-in-one-utilities' ),
				'none'  => __( 'No feature matches. Try another word, or ask in Chat.', 'all-in-one-utilities' ),
			)
		);
		?>
		<div class="aiou-about__filter" data-aiou-about-filter hidden>
			<label for="aiou-about-search">
				<?php
				/* translators: %s: number of features */
				echo esc_html( sprintf( __( 'Search all %s features', 'all-in-one-utilities' ), number_format_i18n( $total ) ) );
				?>
			</label>
			<input type="search" id="aiou-about-search" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. two-factor, checkout, backup', 'all-in-one-utilities' ); ?>" autocomplete="off" />
			<p class="aiou-muted" aria-live="polite" data-aiou-about-status></p>
		</div>
		<?php
		foreach ( $products as $id => $product ) {
			$this->render_product( $id, $product );
		}

		AdminShell::page_aside();
		?>
					<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'Your plugins', 'all-in-one-utilities' ); ?>">
						<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'Your plugins', 'all-in-one-utilities' ); ?></h2>
						<div class="aiou-doc-panel__body">
							<ul class="aiou-about__plugins">
								<?php foreach ( $products as $id => $product ) : ?>
									<li>
										<a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $product['short'] ); ?></a>
										<?php self::render_status( $product ); ?>
									</li>
								<?php endforeach; ?>
							</ul>

							<h3><?php esc_html_e( 'Need help?', 'all-in-one-utilities' ); ?></h3>
							<p><?php esc_html_e( 'Send your question to support with the System Report attached -- it tells us your WordPress, PHP and plugin versions.', 'all-in-one-utilities' ); ?></p>
							<p>
								<a class="aiou-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-system-report#aiou-support' ) ); ?>">
									<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
									<?php esc_html_e( 'Email support', 'all-in-one-utilities' ); ?>
								</a>
							</p>
							<p><?php esc_html_e( 'Rather have us set it up? Tell us what you need and we\'ll estimate the hours first.', 'all-in-one-utilities' ); ?></p>
							<p><a class="aiou-btn aiou-btn--ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SetupRequest::PAGE ) ); ?>"><?php esc_html_e( 'Request setup', 'all-in-one-utilities' ); ?></a></p>
							<p><a href="<?php echo esc_url( self::SITE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Visit WordTenance', 'all-in-one-utilities' ); ?></a></p>
						</div>
					</aside>
		<?php
		AdminShell::page_end();
	}

	/**
	 * One plugin's section.
	 *
	 * @param string               $id      Anchor id.
	 * @param array<string, mixed> $product Product data.
	 * @return void
	 */
	private function render_product( string $id, array $product ): void {
		?>
		<section class="aiou-settings-section aiou-owner--<?php echo esc_attr( $product['owner'] ); ?> aiou-about__product" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="aiou-about-<?php echo esc_attr( $id ); ?>">
			<div class="aiou-about__head">
				<h2 id="aiou-about-<?php echo esc_attr( $id ); ?>">
					<?php echo esc_html( $product['name'] ); ?>
					<?php SettingsPage::render_owner_badge( $product['owner'] ); ?>
				</h2>
				<?php self::render_status( $product ); ?>
			</div>
			<p class="description"><?php echo esc_html( $product['intro'] ); ?></p>

			<?php if ( ! empty( $product['new'] ) ) : ?>
				<h3 class="aiou-list__group-title"><?php echo esc_html( $product['new_title'] ); ?></h3>
				<ul class="aiou-about__new">
					<?php foreach ( $product['new'] as $item ) : ?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h3 class="aiou-about__count">
				<?php
				/* translators: %s: number of features */
				echo esc_html( sprintf( _n( '%s feature', '%s features', self::count( $product ), 'all-in-one-utilities' ), number_format_i18n( self::count( $product ) ) ) );
				?>
			</h3>

			<div class="aiou-about__groups">
				<?php foreach ( $product['features'] as $group => $data ) : ?>
					<?php
					// Older add-ons (via the filter) may still pass a plain list of names.
					$items = isset( $data['items'] ) ? (array) $data['items'] : (array) $data;
					?>
					<div class="aiou-about__group" data-aiou-about-group>
						<h4 class="aiou-list__group-title"><?php echo esc_html( (string) $group ); ?></h4>
						<?php if ( ! empty( $data['where'] ) ) : ?>
							<p class="aiou-about__where"><?php echo esc_html( (string) $data['where'] ); ?></p>
						<?php endif; ?>
						<ul class="aiou-about__features">
							<?php foreach ( $items as $item ) : ?>
								<?php $item = (array) $item; ?>
								<li data-aiou-about-item>
									<span class="dashicons dashicons-yes" aria-hidden="true"></span>
									<span>
										<strong><?php echo esc_html( (string) $item[0] ); ?></strong>
										<?php if ( ! empty( $item[1] ) ) : ?>
											<span class="aiou-about__desc"><?php echo esc_html( (string) $item[1] ); ?></span>
										<?php endif; ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="aiou-list__footer aiou-about__actions">
				<?php if ( 'active' === $product['status'] ) : ?>
					<?php foreach ( $product['links'] as $label => $url ) : ?>
						<a class="aiou-btn<?php echo ( array_keys( $product['links'] )[0] ?? null ) === $label ? '' : ' aiou-btn--ghost'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				<?php elseif ( 'inactive' === $product['status'] ) : ?>
					<span class="aiou-muted"><?php echo esc_html( $product['note'] ); ?></span>
					<a class="aiou-btn" href="<?php echo esc_url( admin_url( 'plugins.php?s=' . rawurlencode( $product['name'] ) ) ); ?>"><?php esc_html_e( 'Activate on the Plugins screen', 'all-in-one-utilities' ); ?></a>
				<?php else : ?>
					<span class="aiou-muted"><?php echo esc_html( $product['note'] ); ?></span>
					<a class="aiou-btn" href="<?php echo esc_url( (string) ( $product['url'] ?? self::SITE_URL ) ); ?>" target="_blank" rel="noopener noreferrer">
						<?php
						/* translators: %s: plugin short name, e.g. "Pro" */
						echo esc_html( sprintf( __( 'Get %s', 'all-in-one-utilities' ), $product['short'] ) );
						?>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'all-in-one-utilities' ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * How many features a plugin lists.
	 *
	 * @param array<string, mixed> $product Product data.
	 * @return int
	 */
	private static function count( array $product ): int {
		$count = 0;
		foreach ( (array) ( $product['features'] ?? array() ) as $data ) {
			$count += count( isset( $data['items'] ) ? (array) $data['items'] : (array) $data );
		}
		return $count;
	}

	/**
	 * A plugin's status pill.
	 *
	 * @param array<string, mixed> $product Product data.
	 * @return void
	 */
	public static function render_status( array $product ): void {

		if ( 'active' === $product['status'] ) {
			printf(
				'<span class="aiou-pill is-dark">%s</span>',
				/* translators: %s: version number */
				esc_html( sprintf( __( 'Active · v%s', 'all-in-one-utilities' ), $product['version'] ) )
			);
			return;
		}

		printf(
			'<span class="aiou-pill">%s</span>',
			esc_html( 'inactive' === $product['status'] ? __( 'Installed, not active', 'all-in-one-utilities' ) : __( 'Not installed', 'all-in-one-utilities' ) )
		);
	}

	/**
	 * Whether a plugin is active, installed but inactive, or missing.
	 *
	 * @param string $constant Version constant the plugin defines when loaded.
	 * @param string $file     Plugin basename.
	 * @return array{status:string,version:string}
	 */
	private static function state( string $constant, string $file ): array {

		if ( defined( $constant ) ) {
			return array(
				'status'  => 'active',
				'version' => (string) constant( $constant ),
			);
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();

		return array(
			'status'  => isset( $plugins[ $file ] ) ? 'inactive' : 'missing',
			'version' => isset( $plugins[ $file ] ) ? (string) $plugins[ $file ]['Version'] : '',
		);
	}

	/**
	 * Every plugin in the family, Free first. Also used by the Dashboard's
	 * "Your plugins" widget.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function products(): array {

		$settings = static function ( string $tab = '' ): string {
			return admin_url( 'admin.php?page=' . Menu::SLUG . '-settings' . ( '' !== $tab ? '&tab=' . $tab : '' ) );
		};
		$tools    = static function ( string $tab = '' ): string {
			return admin_url( 'admin.php?page=' . Menu::SLUG . '-tools' . ( '' !== $tab ? '&tab=' . $tab : '' ) );
		};
		$woo      = static function ( string $tab = '' ): string {
			return admin_url( 'admin.php?page=aiou-woo' . ( '' !== $tab ? '&tab=' . $tab : '' ) );
		};

		$products = array(
			'free'  => array(
				'name'      => __( 'All-in-One Utilities', 'all-in-one-utilities' ),
				'short'     => __( 'All-in-One Utilities', 'all-in-one-utilities' ),
				'owner'     => 'free',
				'status'    => 'active',
				'version'   => AIOU_VERSION,
				'intro'     => __( 'The free core plugin, by WordTenance: everyday site utilities in one place, each one off until you turn it on.', 'all-in-one-utilities' ),
				/* translators: %s: the plugin's version number, e.g. 2.1.0. */
				'new_title' => sprintf( __( "What's new in %s", 'all-in-one-utilities' ), AIOU_VERSION ),
				'new'       => array(
					__( 'WooCommerce Country States: the UK County (and any state WooCommerce shows as optional) stays optional when "Make the state required" is on.', 'all-in-one-utilities' ),
					__( 'Cleaner state lists: duplicates removed, all 83 Russian regions, and Kosovo\'s 7 districts added.', 'all-in-one-utilities' ),
					__( 'Declared compatible with WooCommerce\'s High-Performance Order Storage and the Cart and Checkout blocks.', 'all-in-one-utilities' ),
				),
				'features'  => AboutFeatures::free(),
				'links'     => array(
					__( 'Open Settings', 'all-in-one-utilities' ) => $settings(),
					__( 'Tools', 'all-in-one-utilities' ) => $tools(),
				),
				'note'      => '',
			),
			'pro'   => array(
				'name'     => __( 'All-in-One Utilities Pro', 'all-in-one-utilities' ),
				'short'    => __( 'Pro', 'all-in-one-utilities' ),
				'owner'    => 'pro',
				'intro'    => __( 'Adds Pro sections to the Settings tabs you already use -- more control over users, security, the admin area, email and content.', 'all-in-one-utilities' ),
				'features' => AboutFeatures::pro(),
				'url'      => UpgradeMenu::PRO_URL,
				'links'    => array(
					__( 'Open Settings', 'all-in-one-utilities' ) => $settings(),
					__( 'License', 'all-in-one-utilities' )       => admin_url( 'admin.php?page=' . Menu::SLUG . '-license#aiou-license-pro' ),
				),
				'note'     => __( 'A separate plugin; needs All-in-One Utilities active.', 'all-in-one-utilities' ),
			) + self::state( 'AIOU_PRO_VERSION', 'all-in-one-utilities-pro/all-in-one-utilities-pro.php' ),
			'woo'   => array(
				'name'     => __( 'All-in-One Utilities Woo Add-on', 'all-in-one-utilities' ),
				'short'    => __( 'Woo Add-on', 'all-in-one-utilities' ),
				'owner'    => 'woo',
				'intro'    => __( 'Store tools for WooCommerce, on their own "WooCommerce" page with a tab for each feature.', 'all-in-one-utilities' ),
				'features' => AboutFeatures::woo(),
				'url'      => UpgradeMenu::WOO_URL,
				'links'    => array(
					__( 'Open WooCommerce page', 'all-in-one-utilities' ) => $woo(),
					__( 'License', 'all-in-one-utilities' )               => admin_url( 'admin.php?page=' . Menu::SLUG . '-license#aiou-license-woo' ),
				),
				'note'     => __( 'A separate plugin; needs All-in-One Utilities and WooCommerce active.', 'all-in-one-utilities' ),
			) + self::state( 'AIOU_WOO_VERSION', 'all-in-one-utilities-woo-addon/all-in-one-utilities-woo-addon.php' ),
			'tools' => array(
				'name'     => __( 'All-in-One Utilities Tools', 'all-in-one-utilities' ),
				'short'    => __( 'Tools Add-on', 'all-in-one-utilities' ),
				'owner'    => 'tools',
				'intro'    => __( 'Plugin, theme and core version tools, added as tabs on the Tools screen.', 'all-in-one-utilities' ),
				'features' => AboutFeatures::tools(),
				'url'      => UpgradeMenu::TOOLS_URL,
				'links'    => array(
					__( 'Open Tools', 'all-in-one-utilities' ) => $tools( 'downloads' ),
					__( 'License', 'all-in-one-utilities' )    => admin_url( 'admin.php?page=' . Menu::SLUG . '-license#aiou-license-tools' ),
				),
				'note'     => __( 'A separate plugin; needs All-in-One Utilities active.', 'all-in-one-utilities' ),
			) + self::state( 'AIOU_TOOLS_VERSION', 'all-in-one-utilities-tools/all-in-one-utilities-tools.php' ),
			'chat'  => array(
				'name'     => __( 'All-in-One Utilities Chat', 'all-in-one-utilities' ),
				'short'    => __( 'Chat', 'all-in-one-utilities' ),
				'owner'    => 'chat',
				'intro'    => __( 'Ask about, and find, the settings of All-in-One Utilities and its add-ons from one chat screen.', 'all-in-one-utilities' ),
				'features' => AboutFeatures::chat(),
				'url'      => UpgradeMenu::CHAT_URL,
				'links'    => array(
					__( 'Open Chat', 'all-in-one-utilities' )   => admin_url( 'admin.php?page=aiou-chat' ),
					__( 'Chat button', 'all-in-one-utilities' ) => $settings( 'admin' ),
					__( 'License', 'all-in-one-utilities' )     => admin_url( 'admin.php?page=' . Menu::SLUG . '-license#aiou-license-chat' ),
				),
				'note'     => __( 'A separate plugin; needs All-in-One Utilities active.', 'all-in-one-utilities' ),
			) + self::state( 'AIOU_CHAT_VERSION', 'all-in-one-utilities-chat/all-in-one-utilities-chat.php' ),
		);

		/**
		 * Filters the plugins listed on the About screen.
		 *
		 * @since 2.0.0
		 *
		 * @param array $products Products keyed by anchor id.
		 */
		return (array) apply_filters( 'aiou_about_products', $products );
	}
}
