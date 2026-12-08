<?php
/**
 * Admin: "Været Widget" page (top-level menu) with a live preview,
 * a shortcode builder and quick-start guides, plus links on the Plugins screen.
 *
 * @package Været
 * @since   2.0.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'VAERET_ADMIN_SLUG', 'vaeret-settings' );

/**
 * Register the page under Settings.
 */
function vaeret_admin_menu() {
	add_menu_page(
		'Været Widget',
		'Været Widget',
		'edit_posts',
		VAERET_ADMIN_SLUG,
		'vaeret_render_admin_page',
		'dashicons-cloud'
	);
}
add_action( 'admin_menu', 'vaeret_admin_menu' );

/**
 * URL of the admin page.
 *
 * @return string
 */
function vaeret_admin_page_url() {
	return admin_url( 'admin.php?page=' . VAERET_ADMIN_SLUG );
}

/**
 * Whether the current screen is the Været admin page.
 *
 * @return bool
 */
function vaeret_is_admin_page() {
	return is_admin() && isset( $_GET['page'] ) && VAERET_ADMIN_SLUG === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification
}

/**
 * "Settings" link next to Deactivate on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function vaeret_plugin_action_links( $links ) {
	array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( vaeret_admin_page_url() ), esc_html__( 'Settings', 'vaeret' ) ) );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( dirname( dirname( __FILE__ ) ) . '/vaeret.php' ), 'vaeret_plugin_action_links' );

/**
 * Extra links under the plugin description on the Plugins screen.
 *
 * @param array  $links Existing links.
 * @param string $file  Plugin file.
 * @return array
 */
function vaeret_plugin_row_meta( $links, $file ) {
	if ( plugin_basename( dirname( dirname( __FILE__ ) ) . '/vaeret.php' ) === $file ) {
		$links[] = sprintf( '<a href="%s">%s</a>', esc_url( vaeret_admin_page_url() ), esc_html__( 'Shortcode builder', 'vaeret' ) );
		$links[] = '<a href="https://wordpress.org/support/plugin/vaeret/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'vaeret' ) . '</a>';
		$links[] = '<a href="https://wordpress.org/support/plugin/vaeret/reviews/#new-post" target="_blank" rel="noopener" aria-label="' . esc_attr__( 'Rate Været Widget on WordPress.org', 'vaeret' ) . '" style="color:#e2a400">&#9733;&#9733;&#9733;&#9733;&#9733;</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'vaeret_plugin_row_meta', 10, 2 );

/**
 * Send people to the page right after activation (single activation only).
 *
 * @param string $plugin       Activated plugin.
 * @param bool   $network_wide Network activation.
 */
function vaeret_activation_redirect( $plugin, $network_wide ) {
	if ( $network_wide || plugin_basename( dirname( dirname( __FILE__ ) ) . '/vaeret.php' ) !== $plugin ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification
	if ( isset( $_GET['activate-multi'] ) || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_ajax() ) {
		return;
	}
	set_transient( 'vaeret_activation_redirect', 1, 60 );
}
add_action( 'activated_plugin', 'vaeret_activation_redirect', 10, 2 );

/**
 * Perform the one-time redirect.
 */
function vaeret_maybe_redirect_after_activation() {
	if ( ! get_transient( 'vaeret_activation_redirect' ) ) {
		return;
	}
	delete_transient( 'vaeret_activation_redirect' );
	if ( current_user_can( 'edit_posts' ) && ! is_network_admin() ) {
		wp_safe_redirect( add_query_arg( 'welcome', '1', vaeret_admin_page_url() ) );
		exit;
	}
}
add_action( 'admin_init', 'vaeret_maybe_redirect_after_activation' );

/**
 * Admin page assets.
 *
 * @param string $hook Current admin page hook.
 */
function vaeret_admin_page_assets( $hook ) {
	if ( 'toplevel_page_' . VAERET_ADMIN_SLUG !== $hook ) {
		return;
	}
	vaeret_enqueue_assets();
	$base = plugin_dir_url( dirname( __FILE__ ) ) . 'admin/';
	wp_enqueue_style( 'vaeret-admin-page', $base . 'css/vaeret-admin-page.css', array( 'vaeret-widget' ), VAERET_VERSION );
	wp_enqueue_script( 'vaeret-admin-page', $base . 'js/vaeret-admin-page.js', array( 'vaeret-widget' ), VAERET_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'vaeret_admin_page_assets' );

/**
 * Print one builder field.
 *
 * @param string $key   Shortcode attribute.
 * @param string $label Label.
 * @param string $type  text|select|toggle|range|color.
 * @param mixed  $value Default value.
 * @param array  $extra Options (select) or min/max (range) or placeholder (text).
 */
function vaeret_admin_field( $key, $label, $type, $value, $extra = array() ) {
	$id = 'vaeret-f-' . $key;
	echo '<div class="vaeret-field vaeret-field--' . esc_attr( $type ) . '" data-field="' . esc_attr( $key ) . '">';

	if ( 'toggle' === $type ) {
		printf(
			'<label class="vaeret-toggle" for="%1$s"><input type="checkbox" id="%1$s" data-key="%2$s" data-default="%3$s"%4$s><span class="vaeret-toggle__track" aria-hidden="true"></span><span class="vaeret-toggle__label">%5$s</span></label>',
			esc_attr( $id ),
			esc_attr( $key ),
			$value ? 'yes' : 'no',
			checked( $value, true, false ),
			esc_html( $label )
		);
		echo '</div>';
		return;
	}

	printf( '<label class="vaeret-field__label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );

	switch ( $type ) {
		case 'select':
			printf( '<select id="%1$s" data-key="%2$s" data-default="%3$s">', esc_attr( $id ), esc_attr( $key ), esc_attr( $value ) );
			foreach ( $extra as $opt => $text ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $opt ), selected( $value, $opt, false ), esc_html( $text ) );
			}
			echo '</select>';
			break;
		case 'range':
			printf(
				'<div class="vaeret-range"><input type="range" id="%1$s" data-key="%2$s" data-default="%3$s" min="%4$d" max="%5$d" value="%3$s"><output for="%1$s">%3$s</output></div>',
				esc_attr( $id ),
				esc_attr( $key ),
				esc_attr( $value ),
				(int) $extra['min'],
				(int) $extra['max']
			);
			break;
		case 'color':
			printf( '<input type="color" id="%1$s" data-key="%2$s" data-default="" value="%3$s">', esc_attr( $id ), esc_attr( $key ), esc_attr( $value ) );
			break;
		default:
			printf(
				'<input type="text" id="%1$s" data-key="%2$s" data-default="%3$s" value="%3$s" placeholder="%4$s" autocomplete="off">',
				esc_attr( $id ),
				esc_attr( $key ),
				esc_attr( $value ),
				esc_attr( isset( $extra['placeholder'] ) ? $extra['placeholder'] : '' )
			);
	}
	echo '</div>';
}

/**
 * Render the admin page.
 */
function vaeret_render_admin_page() {
	$welcome  = isset( $_GET['welcome'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$icon     = plugin_dir_url( dirname( __FILE__ ) ) . 'admin/images/icon.svg';
	$widgets  = current_theme_supports( 'widgets' ) && ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() );
	$has_block = function_exists( 'register_block_type' ) && version_compare( get_bloginfo( 'version' ), '5.8', '>=' );
	?>
	<div class="wrap vaeret-admin">
		<h1 class="screen-reader-text">Været Widget</h1>

		<header class="vaeret-hero">
			<img class="vaeret-hero__icon" src="<?php echo esc_url( $icon ); ?>" alt="" width="64" height="64">
			<div class="vaeret-hero__text">
				<h2>Været Widget <span class="vaeret-hero__version">v<?php echo esc_html( VAERET_VERSION ); ?></span></h2>
				<p><?php esc_html_e( 'A beautiful weather forecast for any city - as a block, a widget or a shortcode.', 'vaeret' ); ?></p>
			</div>
			<div class="vaeret-hero__actions">
				<a class="vaeret-btn vaeret-btn--ghost" href="https://wordpress.org/support/plugin/vaeret/" target="_blank" rel="noopener"><?php esc_html_e( 'Get help', 'vaeret' ); ?></a>
				<a class="vaeret-btn vaeret-btn--light" href="https://wordpress.org/support/plugin/vaeret/reviews/#new-post" target="_blank" rel="noopener">&#9733; <?php esc_html_e( 'Rate the plugin', 'vaeret' ); ?></a>
			</div>
		</header>

		<?php if ( $welcome ) : ?>
			<div class="vaeret-notice">
				<strong><?php esc_html_e( 'Thanks for installing Været Widget!', 'vaeret' ); ?></strong>
				<?php esc_html_e( 'Design your widget below, then add it with the block, the widget or the shortcode.', 'vaeret' ); ?>
			</div>
		<?php endif; ?>

		<section class="vaeret-ways" aria-label="<?php esc_attr_e( 'Ways to add the weather', 'vaeret' ); ?>">
			<div class="vaeret-way">
				<span class="vaeret-way__badge dashicons dashicons-screenoptions" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Block', 'vaeret' ); ?></h3>
				<p><?php esc_html_e( 'In the block editor or Site Editor, click + and search for "Været". All options are in the block sidebar.', 'vaeret' ); ?></p>
				<?php if ( $has_block ) : ?>
					<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Create a page', 'vaeret' ); ?> &rarr;</a>
				<?php endif; ?>
			</div>
			<div class="vaeret-way">
				<span class="vaeret-way__badge dashicons dashicons-welcome-widgets-menus" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Widget', 'vaeret' ); ?></h3>
				<p><?php esc_html_e( 'Add "Været Widget" (or the Været block) to a sidebar or footer under Appearance > Widgets.', 'vaeret' ); ?></p>
				<?php if ( $widgets ) : ?>
					<a href="<?php echo esc_url( admin_url( 'widgets.php' ) ); ?>"><?php esc_html_e( 'Open widgets', 'vaeret' ); ?> &rarr;</a>
				<?php elseif ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) : ?>
					<a href="<?php echo esc_url( admin_url( 'site-editor.php' ) ); ?>"><?php esc_html_e( 'Open the Site Editor', 'vaeret' ); ?> &rarr;</a>
				<?php endif; ?>
			</div>
			<div class="vaeret-way">
				<span class="vaeret-way__badge dashicons dashicons-shortcode" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Shortcode', 'vaeret' ); ?></h3>
				<p><?php esc_html_e( 'For Elementor, Divi, Beaver Builder, the classic editor and text widgets. Build it below and paste it.', 'vaeret' ); ?></p>
				<a href="#vaeret-builder"><?php esc_html_e( 'Build a shortcode', 'vaeret' ); ?> &darr;</a>
			</div>
		</section>

		<section class="vaeret-builder" id="vaeret-builder">
			<div class="vaeret-panel vaeret-panel--form">
				<h3><?php esc_html_e( 'Design your widget', 'vaeret' ); ?></h3>

				<fieldset>
					<legend><?php esc_html_e( 'Location', 'vaeret' ); ?></legend>
					<div class="vaeret-grid-2">
						<?php
						vaeret_admin_field( 'city', __( 'City', 'vaeret' ), 'text', 'Oslo', array( 'placeholder' => 'Oslo' ) );
						vaeret_admin_field( 'country', __( 'Country', 'vaeret' ), 'text', 'Norway', array( 'placeholder' => 'Norway' ) );
						?>
					</div>
					<?php vaeret_admin_field( 'title', __( 'Title (optional)', 'vaeret' ), 'text', '', array( 'placeholder' => 'Været i Oslo' ) ); ?>
				</fieldset>

				<fieldset>
					<legend><?php esc_html_e( 'Content', 'vaeret' ); ?></legend>
					<div class="vaeret-grid-2">
						<?php
						vaeret_admin_field( 'language', __( 'Language', 'vaeret' ), 'select', 'norwegian', array( 'norwegian' => 'Norwegian', 'english' => 'English' ) );
						vaeret_admin_field( 'unit', __( 'Temperature', 'vaeret' ), 'select', 'c', array( 'c' => 'Celsius (°C)', 'f' => 'Fahrenheit (°F)' ) );
						?>
					</div>
					<?php
					vaeret_admin_field( 'days', __( 'Forecast days', 'vaeret' ), 'range', 5, array( 'min' => 0, 'max' => 7 ) );
					vaeret_admin_field( 'current', __( 'Current weather', 'vaeret' ), 'toggle', true );
					vaeret_admin_field( 'details', __( 'Humidity, wind and chance of rain', 'vaeret' ), 'toggle', true );
					vaeret_admin_field( 'sun', __( 'Sunrise and sunset', 'vaeret' ), 'toggle', true );
					?>
				</fieldset>

				<fieldset>
					<legend><?php esc_html_e( 'Look & feel', 'vaeret' ); ?></legend>
					<div class="vaeret-themes" role="radiogroup" aria-label="<?php esc_attr_e( 'Style', 'vaeret' ); ?>">
						<?php
						$themes = array(
							'auto'   => __( 'Auto', 'vaeret' ),
							'dark'   => __( 'Dark', 'vaeret' ),
							'light'  => __( 'Light', 'vaeret' ),
							'custom' => __( 'Custom', 'vaeret' ),
						);
						foreach ( $themes as $value => $label ) {
							printf(
								'<label class="vaeret-theme vaeret-theme--%1$s"><input type="radio" name="vaeret-theme" value="%1$s" data-key="theme" data-default="auto"%2$s><span class="vaeret-theme__swatch" aria-hidden="true"></span><span>%3$s</span></label>',
								esc_attr( $value ),
								checked( 'auto', $value, false ),
								esc_html( $label )
							);
						}
						?>
					</div>
					<div class="vaeret-grid-2 vaeret-custom-colors" hidden>
						<?php
						vaeret_admin_field( 'bg', __( 'Background', 'vaeret' ), 'color', '#a21caf' );
						vaeret_admin_field( 'color', __( 'Text', 'vaeret' ), 'color', '#ffffff' );
						?>
					</div>
					<?php vaeret_admin_field( 'width', __( 'Width', 'vaeret' ), 'select', 'full', array( 'full' => __( 'Fill the available space', 'vaeret' ), 'tight' => __( 'Compact, centred', 'vaeret' ) ) ); ?>
				</fieldset>
			</div>

			<div class="vaeret-panel vaeret-panel--preview">
				<div class="vaeret-preview-head">
					<h3><?php esc_html_e( 'Live preview', 'vaeret' ); ?></h3>
					<div class="vaeret-sizes" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'vaeret' ); ?>">
						<button type="button" class="vaeret-size" data-size="240"><?php esc_html_e( 'Narrow', 'vaeret' ); ?></button>
						<button type="button" class="vaeret-size is-active" data-size="340"><?php esc_html_e( 'Sidebar', 'vaeret' ); ?></button>
						<button type="button" class="vaeret-size" data-size="680"><?php esc_html_e( 'Content', 'vaeret' ); ?></button>
					</div>
				</div>
				<div class="vaeret-stage">
					<div class="vaeret-stage__frame" style="width:340px">
						<div class="vaeret-w vaeret-w--full vaeret-w--theme-auto" id="vaeret-preview" data-city="Oslo" data-country="Norway" data-language="norwegian" data-days="5" data-current="1" data-details="1" data-sun="1" data-theme="auto" data-unit="c" data-title="" data-bg="" data-text=""></div>
					</div>
				</div>

				<div class="vaeret-code">
					<div class="vaeret-code__head">
						<span><?php esc_html_e( 'Your shortcode', 'vaeret' ); ?></span>
						<button type="button" class="vaeret-btn vaeret-btn--primary" id="vaeret-copy" data-copied="<?php esc_attr_e( 'Copied!', 'vaeret' ); ?>"><?php esc_html_e( 'Copy', 'vaeret' ); ?></button>
					</div>
					<code id="vaeret-shortcode">[vaeret city="Oslo"]</code>
					<p class="vaeret-code__hint"><?php esc_html_e( 'Paste it into a Shortcode block, a text widget or a page builder element.', 'vaeret' ); ?></p>
				</div>
			</div>
		</section>

		<footer class="vaeret-foot">
			<?php
			printf(
				/* translators: %s: link to the reviews page */
				esc_html__( 'Enjoying Været Widget? A %s helps other site owners find it.', 'vaeret' ),
				'<a href="https://wordpress.org/support/plugin/vaeret/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( '5-star review', 'vaeret' ) . '</a>'
			);
			?>
			&middot; <a href="mailto:contact@vaeret1.com"><?php esc_html_e( 'Mail us', 'vaeret' ); ?></a>
		</footer>
	</div>
	<?php
}
