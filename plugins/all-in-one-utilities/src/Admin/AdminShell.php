<?php
/**
 * The three-column shell shared by the Settings and Tools screens.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the pieces of the Settings and Tools screens' shared layout,
 * modeled on Yoast SEO's settings screen at the user's request: a left
 * column with the plugin logo, a quick search and collapsible groups of
 * links; a white content card in the middle; promotion cards on the right;
 * and wide promotion banners under the content card.
 *
 *     <div class="wrap aiou-wrap aiou-shell"><div class="aiou-shell__grid">
 *         AdminShell::nav( ... );
 *         <div class="aiou-shell__main"> ...card... AdminShell::bottom_banners( ... ); </div>
 *         <div class="aiou-shell__aside aiou-settings-sidebar"> ... AdminShell::promo_cards( ... ); </div>
 *     </div></div>
 */
final class AdminShell {

	/**
	 * Render the left column: logo, quick search, then the link groups.
	 *
	 * @param string                          $subtitle Screen name under the logo, e.g. "Settings".
	 * @param array<int,array<string,mixed>>  $groups   Each with 'id', 'label', optional 'icon' (a dashicons class
	 *                                                  suffix) and 'open', and 'items': each with 'label', 'url',
	 *                                                  and optional 'current' and 'anchor' (an element id on this
	 *                                                  page the link scrolls to, for scroll-tracking).
	 * @param array<int,array<string,string>> $index    Search entries, each with 'label', 'context', 'url' and
	 *                                                  optional 'keywords'.
	 * @return void
	 */
	public static function nav( string $subtitle, array $groups, array $index ): void {
		?>
		<nav class="aiou-shell__nav" aria-label="<?php echo esc_attr( $subtitle ); ?>">
			<?php self::restore_collapsed(); ?>
			<div class="aiou-shell__brand">
				<span class="aiou-shell__logo" aria-hidden="true"><?php echo Menu::ICON_SVG; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant SVG literal. ?></span>
				<span class="aiou-shell__brand-text">
					<strong><?php esc_html_e( 'All-In-One Utilities', 'all-in-one-utilities' ); ?></strong>
					<span><?php echo esc_html( $subtitle ); ?></span>
				</span>
			</div>

			<div class="aiou-search" data-aiou-search>
				<label class="screen-reader-text" for="aiou-search-input"><?php esc_html_e( 'Search settings', 'all-in-one-utilities' ); ?></label>
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<input type="search" id="aiou-search-input" class="aiou-search__input" placeholder="<?php esc_attr_e( 'Quick search...', 'all-in-one-utilities' ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="aiou-search-results" />
				<kbd class="aiou-search__kbd" aria-hidden="true">Ctrl K</kbd>
				<ul class="aiou-search__results" id="aiou-search-results" role="listbox" hidden></ul>
				<script type="application/json" class="aiou-search__index"><?php echo wp_json_encode( array_values( $index ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
				<button type="button" class="aiou-search__open" data-aiou-search-open title="<?php esc_attr_e( 'Quick search', 'all-in-one-utilities' ); ?>">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Quick search', 'all-in-one-utilities' ); ?></span>
				</button>
			</div>

			<ul class="aiou-nav">
				<?php foreach ( $groups as $group ) : ?>
					<?php
					$list_id = 'aiou-nav-' . sanitize_html_class( (string) $group['id'] );
					$open    = ! empty( $group['open'] );
					$items   = array_values( (array) $group['items'] );
					$first   = (array) ( $items[0] ?? array() );
					?>
					<li class="aiou-nav__group">
						<button type="button" class="aiou-nav__toggle" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $list_id ); ?>"<?php echo ! empty( $first['url'] ) ? ' data-aiou-href="' . esc_url( (string) $first['url'] ) . '"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( (string) ( $group['icon'] ?? 'dashicons-admin-generic' ) ); ?>" aria-hidden="true"></span>
							<span class="aiou-nav__label"><?php echo esc_html( (string) $group['label'] ); ?></span>
							<span class="aiou-nav__chevron" aria-hidden="true"></span>
						</button>
						<ul class="aiou-nav__items" id="<?php echo esc_attr( $list_id ); ?>" data-aiou-label="<?php echo esc_attr( (string) $group['label'] ); ?>"<?php echo $open ? '' : ' hidden'; ?>>
							<?php foreach ( $items as $item ) : ?>
								<?php $current = ! empty( $item['current'] ); ?>
								<li>
									<a class="aiou-nav__link<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( (string) $item['url'] ); ?>"<?php echo $current ? ' aria-current="page"' : ''; ?><?php echo ! empty( $item['anchor'] ) ? ' data-aiou-anchor="' . esc_attr( (string) $item['anchor'] ) . '"' : ''; ?>><?php echo esc_html( (string) $item['label'] ); ?></a>
								</li>
							<?php endforeach; ?>
						</ul>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php self::collapse_button(); ?>
		</nav>
		<?php
	}

	/**
	 * Put the left column back in the state its "Collapse menu" button left
	 * it in (kept per browser), before the page is drawn -- a script at the
	 * end of the page would show it expanded for a moment first.
	 *
	 * @return void
	 */
	private static function restore_collapsed(): void {
		?>
		<script>try{if('1'===window.localStorage.getItem('aiouNavCollapsed')){document.currentScript.closest('.aiou-shell').classList.add('aiou-shell--collapsed');}}catch(e){}</script>
		<?php
	}

	/**
	 * The "Collapse menu" button at the foot of the left column, which
	 * narrows it to icons to give the content more room (as WordPress's
	 * own admin menu does). `admin-settings.js` handles it.
	 *
	 * @return void
	 */
	private static function collapse_button(): void {
		?>
		<button type="button" class="aiou-shell__collapse" data-aiou-nav-collapse aria-expanded="true">
			<span class="dashicons dashicons-admin-collapse" aria-hidden="true"></span>
			<span class="aiou-shell__collapse-label"><?php esc_html_e( 'Collapse menu', 'all-in-one-utilities' ); ?></span>
		</button>
		<?php
	}

	/**
	 * Open a non-settings screen (Dashboard, System Report, About, Database
	 * Cleanup) in the shell, the way Yoast SEO's own "General" page looks:
	 * the plugin's pages listed down the left, then a header card -- a
	 * greeting on the Dashboard -- above the screen's own content cards.
	 * Follow with the screen's markup, then `page_aside()`, the sidebar's
	 * markup, and `page_end()`.
	 *
	 * @param array<string,string> $args {
	 *     Page settings.
	 *
	 *     @type string $title       Header card title (plain text).
	 *     @type string $description Line under the title.
	 *     @type string $class       Extra classes for the wrap.
	 * }
	 * @return void
	 */
	public static function page_start( array $args ): void {

		$args = wp_parse_args(
			$args,
			array(
				'title'       => '',
				'description' => '',
				'class'       => '',
			)
		);

		?>
		<div class="wrap aiou-wrap aiou-shell aiou-shell--page <?php echo esc_attr( $args['class'] ); ?>">
			<div class="aiou-shell__grid">
				<?php self::page_nav(); ?>

				<div class="aiou-shell__main">
					<hr class="wp-header-end" />

					<header class="aiou-shell__card aiou-shell__intro">
						<h1><?php echo esc_html( $args['title'] ); ?></h1>
						<?php if ( '' !== $args['description'] ) : ?>
							<p><?php echo esc_html( $args['description'] ); ?></p>
						<?php endif; ?>
					</header>
		<?php
	}

	/**
	 * Close a page's main column (adding the bottom banners) and open its
	 * right column.
	 *
	 * @return void
	 */
	public static function page_aside(): void {
		self::bottom_banners( 'pages' );
		?>
				</div>

				<div class="aiou-shell__aside aiou-settings-sidebar">
		<?php
	}

	/**
	 * Close a page: the promotion cards, then the shell itself.
	 *
	 * @return void
	 */
	public static function page_end(): void {
		self::promo_cards( 'pages' );
		?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The left column for non-settings screens: the logo, then one link per
	 * page in this plugin's admin menu -- read from the menu itself, so the
	 * add-ons' pages (and only those the user may open) appear too.
	 *
	 * @return void
	 */
	private static function page_nav(): void {

		global $submenu;

		$icons = array(
			Menu::SLUG                    => 'dashicons-dashboard',
			Menu::SLUG . '-settings'      => 'dashicons-admin-settings',
			'aiou-woo'                    => 'dashicons-cart',
			Menu::SLUG . '-tools'         => 'dashicons-admin-tools',
			Menu::SLUG . '-system-report' => 'dashicons-clipboard',
			Menu::SLUG . '-about'         => 'dashicons-info-outline',
			'aiou-database-cleanup'       => 'dashicons-database',
			'aiou-email-log'              => 'dashicons-email-alt',
			'aiou-chat'                   => 'dashicons-format-chat',
		);

		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu highlight.
		?>
		<nav class="aiou-shell__nav" aria-label="<?php esc_attr_e( 'All-In-One Utilities', 'all-in-one-utilities' ); ?>">
			<?php self::restore_collapsed(); ?>
			<div class="aiou-shell__brand">
				<span class="aiou-shell__logo" aria-hidden="true"><?php echo Menu::ICON_SVG; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant SVG literal. ?></span>
				<span class="aiou-shell__brand-text">
					<strong><?php esc_html_e( 'All-In-One Utilities', 'all-in-one-utilities' ); ?></strong>
					<span>
						<?php
						printf(
							/* translators: %s: link to the WordTenance website. */
							esc_html__( 'by %s', 'all-in-one-utilities' ),
							'<a class="aiou-shell__brand-link" href="https://wordtenance.com" target="_blank" rel="noopener noreferrer">WordTenance<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'all-in-one-utilities' ) . '</span></a>'
						);
						?>
					</span>
				</span>
			</div>

			<ul class="aiou-nav aiou-nav--pages">
				<?php foreach ( (array) ( $submenu[ Menu::SLUG ] ?? array() ) as $entry ) : ?>
					<?php
					$slug = (string) ( $entry[2] ?? '' );
					// Store links (see UpgradeMenu) stay in the admin menu only.
					if ( '' === $slug || str_contains( $slug, '://' ) || ! current_user_can( (string) ( $entry[1] ?? 'manage_options' ) ) ) {
						continue;
					}
					$is_current = $slug === $current;
					?>
					<li>
						<a class="aiou-nav__page<?php echo $is_current ? ' is-current' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( $icons[ $slug ] ?? 'dashicons-admin-generic' ); ?>" aria-hidden="true"></span>
							<span class="aiou-nav__page-label"><?php echo esc_html( wp_strip_all_tags( (string) $entry[0] ) ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php self::collapse_button(); ?>
		</nav>
		<?php
	}

	/**
	 * A dashicon for a settings tab's nav group.
	 *
	 * @param string $tab_id Tab id.
	 * @return string Dashicons class.
	 */
	public static function tab_icon( string $tab_id ): string {

		$icons = array(
			'users'                => 'dashicons-admin-users',
			'login'                => 'dashicons-lock',
			'security'             => 'dashicons-shield',
			'media'                => 'dashicons-format-image',
			'admin'                => 'dashicons-admin-appearance',
			'performance'          => 'dashicons-performance',
			'content'              => 'dashicons-admin-page',
			'duplicates'           => 'dashicons-admin-page',
			'custom_code'          => 'dashicons-editor-code',
			'content_types'        => 'dashicons-admin-post',
			'emails'               => 'dashicons-email-alt',
			'woocommerce'          => 'dashicons-cart',
			// The Woo Add-on's tabs, each its own icon so they stay apart
			// on the collapsed rail.
			'woo_cart_rules'       => 'dashicons-cart',
			'woo_display'          => 'dashicons-store',
			'woo_product_page'     => 'dashicons-products',
			'woo_checkout_fields'  => 'dashicons-feedback',
			'woo_registration'     => 'dashicons-id-alt',
			'woo_product_reviews'  => 'dashicons-star-filled',
			'woo_states'           => 'dashicons-location',
			'woo_orders'           => 'dashicons-clipboard',
			'woo_payments'         => 'dashicons-money-alt',
			'woo_shipping'         => 'dashicons-car',
			'woo_emails'           => 'dashicons-email-alt',
			'woo_related_products' => 'dashicons-networking',
			'woo_cart_fragments'   => 'dashicons-performance',
			'woo_recaptcha'        => 'dashicons-shield',
			'woo_rewards'          => 'dashicons-awards',
			'woo_cart_recovery'    => 'dashicons-backup',
			'woo_stock_alerts'     => 'dashicons-bell',
			'woo_customers'        => 'dashicons-groups',
		);

		$icon = $icons[ $tab_id ] ?? ( 0 === strpos( $tab_id, 'woo' ) ? 'dashicons-cart' : 'dashicons-admin-generic' );

		/**
		 * Filters the dashicon shown beside a settings tab in the Settings
		 * screen's left column.
		 *
		 * @param string $icon   Dashicons class, e.g. 'dashicons-admin-users'.
		 * @param string $tab_id Tab id.
		 */
		return (string) apply_filters( 'aiou_settings_tab_icon', $icon, $tab_id );
	}

	/**
	 * Dashicon for a settings section's title tile. Covers Free's sections
	 * and the ones Pro and the Woo Add-on add; anything else falls back to
	 * its tab's icon.
	 *
	 * @param string $tab_id     Tab id.
	 * @param string $section_id Section id.
	 * @return string Dashicons class.
	 */
	public static function section_icon( string $tab_id, string $section_id ): string {

		$icons = array(
			// Users.
			'username_updater'       => 'dashicons-id',
			'user_roles'             => 'dashicons-groups',
			'user_avatar'            => 'dashicons-format-image',
			'user_switching'         => 'dashicons-randomize',
			'users_screen'           => 'dashicons-list-view',
			'sessions'               => 'dashicons-clock',
			'temporary_access'       => 'dashicons-backup',
			// Login.
			'login_preview'          => 'dashicons-visibility',
			'login_logo'             => 'dashicons-wordpress-alt',
			'login_background'       => 'dashicons-format-gallery',
			'login_elements'         => 'dashicons-forms',
			'login_design'           => 'dashicons-art',
			'login_texts'            => 'dashicons-editor-textcolor',
			'register_texts'         => 'dashicons-welcome-add-page',
			'lostpassword_texts'     => 'dashicons-sos',
			'resetpass_texts'        => 'dashicons-update',
			'shared_texts'           => 'dashicons-text',
			'custom_login_url'       => 'dashicons-admin-links',
			'login_redirects'        => 'dashicons-migrate',
			// Security.
			'security_access'        => 'dashicons-shield',
			'login_attempts'         => 'dashicons-dismiss',
			'author_pages'           => 'dashicons-businessperson',
			'ip_address'             => 'dashicons-location',
			'ip_rules'               => 'dashicons-location-alt',
			'two_factor'             => 'dashicons-smartphone',
			'password_policy'        => 'dashicons-privacy',
			'login_notifications'    => 'dashicons-bell',
			'login_log'              => 'dashicons-list-view',
			'recaptcha'              => 'dashicons-yes-alt',
			// Media.
			'default_featured_image' => 'dashicons-format-image',
			'require_featured_image' => 'dashicons-warning',
			'svg_uploads'            => 'dashicons-media-code',
			'filename_cleanup'       => 'dashicons-editor-removeformatting',
			'media_tools'            => 'dashicons-admin-media',
			// Admin.
			'show_ids'               => 'dashicons-tag',
			'dashboard'              => 'dashicons-dashboard',
			'dashboard_layout'       => 'dashicons-layout',
			'custom_widgets'         => 'dashicons-welcome-widgets-menus',
			'admin_footer'           => 'dashicons-editor-insertmore',
			'wp_version'             => 'dashicons-wordpress',
			'admin_bar'              => 'dashicons-menu-alt3',
			'admin_menu'             => 'dashicons-menu',
			'admin_notices'          => 'dashicons-megaphone',
			'color_scheme'           => 'dashicons-admin-appearance',
			'white_label'            => 'dashicons-flag',
			'chat_launcher'          => 'dashicons-format-chat',
			// Performance.
			'frontend_performance'   => 'dashicons-performance',
			'head_cleanup'           => 'dashicons-editor-code',
			'admin_experience'       => 'dashicons-admin-generic',
			'comments'               => 'dashicons-admin-comments',
			'maintenance'            => 'dashicons-hammer',
			'feeds'                  => 'dashicons-rss',
			'editor'                 => 'dashicons-edit-page',
			'updates'                => 'dashicons-update',
			'accessibility'          => 'dashicons-universal-access',
			'script_loading'         => 'dashicons-media-code',
			'cleanup_schedule'       => 'dashicons-calendar-alt',
			'revisions'              => 'dashicons-backup',
			'cart_fragments'         => 'dashicons-cart',
			// Content.
			'duplicate_post'         => 'dashicons-admin-page',
			'post_expiration'        => 'dashicons-calendar',
			'custom_sorting'         => 'dashicons-sort',
			'redirects'              => 'dashicons-randomize',
			'matching'               => 'dashicons-search',
			'exclusions'             => 'dashicons-hidden',
			'automation'             => 'dashicons-controls-repeat',
			'notifications'          => 'dashicons-bell',
			// Custom code.
			'code'                   => 'dashicons-editor-code',
			'snippets'               => 'dashicons-editor-code',
			// Post types (Pro).
			'post_types'             => 'dashicons-admin-post',
			'taxonomies'             => 'dashicons-tag',
			// Emails.
			'sender'                 => 'dashicons-businessman',
			'test_email'             => 'dashicons-email',
			'admin_emails'           => 'dashicons-admin-users',
			'user_emails'            => 'dashicons-groups',
			'logging'                => 'dashicons-list-view',
			'smtp'                   => 'dashicons-email-alt2',
			'email_queue'            => 'dashicons-database',
			'email_retry'            => 'dashicons-controls-repeat',
			'notification_rules'     => 'dashicons-filter',
			'admin_alerts'           => 'dashicons-warning',
			// WooCommerce.
			'country_states'         => 'dashicons-admin-site-alt3',
			'rewards'                => 'dashicons-awards',
			'purchase'               => 'dashicons-money-alt',
			'related_products'       => 'dashicons-products',
			'product_reviews'        => 'dashicons-star-filled',
			// Licenses.
			'license'                => 'dashicons-admin-network',
		);

		$icon = $icons[ $section_id ] ?? self::tab_icon( $tab_id );

		/**
		 * Filters the dashicon shown in a settings section's title tile.
		 *
		 * @param string $icon       Dashicons class, e.g. 'dashicons-shield'.
		 * @param string $tab_id     Tab id.
		 * @param string $section_id Section id.
		 */
		return (string) apply_filters( 'aiou_settings_section_icon', $icon, $tab_id, $section_id );
	}

	/**
	 * Render the right column's promotion cards, contributed by any plugin
	 * via the `aiou_settings_promo_cards` filter. A provider should check
	 * `$page` itself (the second filter argument) and only add cards
	 * relevant to the screen being rendered.
	 *
	 * @param string $page The settings `registry_page`, or 'tools' on the Tools screen.
	 * @return void
	 */
	public static function promo_cards( string $page ): void {

		/**
		 * Filters the list of promotion cards shown in the Settings and
		 * Tools screens' right-hand column.
		 *
		 * @param array<int,array<string,mixed>> $cards Cards so far, each with
		 *                                               'icon' (a dashicons class
		 *                                               suffix), 'title', 'body',
		 *                                               'cta_label', and 'cta_url' --
		 *                                               or 'render' (a callable that
		 *                                               prints the card's inside) and
		 *                                               an optional 'class'.
		 * @param string                           $page  The `registry_page` being rendered, or 'tools'.
		 */
		$cards = apply_filters( 'aiou_settings_promo_cards', array(), $page );

		if ( ! $cards ) {
			return;
		}

		echo '<aside class="aiou-settings-promo">';

		foreach ( $cards as $card ) {

			// A card can draw its own body instead of icon/title/body/CTA.
			if ( isset( $card['render'] ) && is_callable( $card['render'] ) ) {
				echo '<div class="aiou-promo-card ' . esc_attr( (string) ( $card['class'] ?? '' ) ) . '">';
				call_user_func( $card['render'] );
				echo '</div>';
				continue;
			}

			$url   = (string) ( $card['cta_url'] ?? '' );
			$label = (string) ( $card['cta_label'] ?? '' );
			?>
			<div class="aiou-promo-card">
				<?php if ( ! empty( $card['icon'] ) ) : ?>
					<span class="aiou-promo-card__icon dashicons <?php echo esc_attr( (string) $card['icon'] ); ?>" aria-hidden="true"></span>
				<?php endif; ?>
				<h3 class="aiou-promo-card__title"><?php echo esc_html( (string) ( $card['title'] ?? '' ) ); ?></h3>
				<p class="aiou-promo-card__body"><?php echo esc_html( (string) ( $card['body'] ?? '' ) ); ?></p>
				<?php if ( '' !== $url && '' !== $label ) : ?>
					<a class="aiou-promo-card__cta" href="<?php echo esc_url( $url ); ?>"<?php echo self::link_attrs( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal string. ?>><?php echo esc_html( $label ); ?> <span aria-hidden="true">&rarr;</span></a>
				<?php endif; ?>
			</div>
			<?php
		}

		echo '</aside>';
	}

	/**
	 * Render the wide banners under the content card, from the
	 * `aiou_settings_bottom_banners` filter, one after another. Nothing when
	 * no plugin offers one.
	 *
	 * @param string $page The settings `registry_page`, or 'tools' on the Tools screen.
	 * @return void
	 */
	public static function bottom_banners( string $page ): void {

		/**
		 * Filters the wide promotion banners under the Settings and Tools
		 * screens' content card.
		 *
		 * @param array<int,array<string,mixed>> $banners Banners so far, each with 'title', and optionally
		 *                                                'owner' ('pro', 'woo' or 'tools', for its accent),
		 *                                                'body', 'tags' (string[]), 'features' (string[]),
		 *                                                'cta_label' and 'cta_url'.
		 * @param string                         $page    The `registry_page` being rendered, or 'tools'.
		 */
		$banners = (array) apply_filters( 'aiou_settings_bottom_banners', array(), $page );

		foreach ( $banners as $banner ) {

			if ( ! is_array( $banner ) || empty( $banner['title'] ) ) {
				continue;
			}

			$url = (string) ( $banner['cta_url'] ?? '' );
			?>
			<aside class="aiou-banner aiou-banner--<?php echo esc_attr( (string) ( $banner['owner'] ?? 'pro' ) ); ?>" aria-label="<?php echo esc_attr( (string) $banner['title'] ); ?>">
				<h2 class="aiou-banner__title"><?php echo esc_html( (string) $banner['title'] ); ?></h2>
				<?php if ( ! empty( $banner['body'] ) ) : ?>
					<p class="aiou-banner__body"><?php echo esc_html( (string) $banner['body'] ); ?></p>
				<?php endif; ?>
				<?php if ( ! empty( $banner['tags'] ) ) : ?>
					<p class="aiou-banner__tags">
						<?php foreach ( (array) $banner['tags'] as $tag ) : ?>
							<span class="aiou-banner__tag"><?php echo esc_html( (string) $tag ); ?></span>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $banner['features'] ) ) : ?>
					<ul class="aiou-banner__features">
						<?php foreach ( (array) $banner['features'] as $feature ) : ?>
							<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php echo esc_html( (string) $feature ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( '' !== $url && ! empty( $banner['cta_label'] ) ) : ?>
					<a class="aiou-banner__cta" href="<?php echo esc_url( $url ); ?>"<?php echo self::link_attrs( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal string. ?>><?php echo esc_html( (string) $banner['cta_label'] ); ?> <span aria-hidden="true">&rarr;</span></a>
				<?php endif; ?>
			</aside>
			<?php
		}
	}

	/**
	 * Extra attributes for a link leaving wp-admin.
	 *
	 * @param string $url Link URL.
	 * @return string
	 */
	private static function link_attrs( string $url ): string {
		return 0 !== strpos( $url, admin_url() ) ? ' target="_blank" rel="noopener noreferrer"' : '';
	}
}
