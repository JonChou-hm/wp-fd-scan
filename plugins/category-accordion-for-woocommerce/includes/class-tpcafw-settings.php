<?php
/**
 * Global default settings page (WooCommerce > Category Accordion).
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Settings {

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hook the settings page.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TPCAFW_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Category Accordion', 'category-accordion-for-woocommerce' ),
			__( 'Category Accordion', 'category-accordion-for-woocommerce' ),
			'manage_options',
			'tpcafw-settings',
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'tpcafw',
			Tpcafw_Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Tpcafw_Options', 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Load admin assets on our page only. The front-end assets are loaded too
	 * so the live preview uses the real accordion CSS and behavior.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'tpcafw-frontend' );
		wp_enqueue_script( 'tpcafw-frontend' );
		wp_enqueue_style( 'tpcafw-admin', TPCAFW_URL . 'assets/css/admin.css', array( 'dashicons' ), TPCAFW_VERSION );
		wp_enqueue_script( 'tpcafw-admin', TPCAFW_URL . 'assets/js/admin.js', array(), TPCAFW_VERSION, true );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=tpcafw-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'category-accordion-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Short explanations shown under each setting.
	 *
	 * @return array
	 */
	private static function descriptions() {
		return array(
			'hide_empty'         => __( 'Skip categories without products. A parent stays visible if one of its children has products.', 'category-accordion-for-woocommerce' ),
			'hide_uncategorized' => __( 'Remove the default WooCommerce "Uncategorized" category from the list.', 'category-accordion-for-woocommerce' ),
			'show_count'         => __( 'Display the number of products next to each category name.', 'category-accordion-for-woocommerce' ),
			'show_image'         => __( 'Show each category thumbnail next to its name.', 'category-accordion-for-woocommerce' ),
			'show_view_all'      => __( 'Add a link to the parent category at the top of every subcategory list.', 'category-accordion-for-woocommerce' ),
			'orderby'            => __( 'Custom order follows the drag-and-drop order in Products > Categories.', 'category-accordion-for-woocommerce' ),
			'order'              => __( 'Sort direction for the option above.', 'category-accordion-for-woocommerce' ),
			'max_depth'          => __( 'How many levels to show. Use 0 to show every level.', 'category-accordion-for-woocommerce' ),
			'default_open'       => __( 'Which sections are open when the page loads.', 'category-accordion-for-woocommerce' ),
			'multiple'           => __( 'Let visitors keep several sections open at the same time.', 'category-accordion-for-woocommerce' ),
			'speed'              => __( 'Duration of the open/close animation. Set 0 to turn it off.', 'category-accordion-for-woocommerce' ),
			'icon'               => __( 'The expand/collapse indicator.', 'category-accordion-for-woocommerce' ),
			'font_size'          => __( 'Size of top-level category names. Subcategories are slightly smaller.', 'category-accordion-for-woocommerce' ),
			'text_color'         => __( 'Color of category names and icons.', 'category-accordion-for-woocommerce' ),
			'hover_color'        => __( 'Color when hovering or focusing a link.', 'category-accordion-for-woocommerce' ),
			'active_color'       => __( 'Color of the open section and the current category.', 'category-accordion-for-woocommerce' ),
			'border_color'       => __( 'Color of the lines between top-level categories.', 'category-accordion-for-woocommerce' ),
		);
	}

	/**
	 * Echo one setting row in the SaaS-style layout.
	 *
	 * @param string $key   Setting key.
	 * @param array  $field Schema entry.
	 * @param mixed  $value Current value.
	 */
	private static function setting_row( $key, $field, $value ) {
		$id    = 'tpcafw_defaults_' . $key;
		$name  = Tpcafw_Options::OPTION . '[' . $key . ']';
		$descs = self::descriptions();
		$desc  = isset( $descs[ $key ] ) ? $descs[ $key ] : '';

		echo '<div class="tpa-setting">';
		echo '<div class="tpa-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		if ( '' !== $desc ) {
			echo '<p>' . esc_html( $desc ) . '</p>';
		}
		echo '</div><div class="tpa-control">';

		switch ( $field['type'] ) {
			case 'bool':
				echo '<label class="tpa-switch"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" data-default="' . ( $field['default'] ? '1' : '0' ) . '" ' . checked( ! empty( $value ), true, false ) . ' /><span class="tpa-slider"></span></label>';
				break;

			case 'select':
				if ( count( $field['options'] ) <= 3 ) {
					echo '<div class="tpa-seg" role="radiogroup" data-default="' . esc_attr( $field['default'] ) . '">';
					foreach ( $field['options'] as $option_value => $option_label ) {
						echo '<label class="tpa-seg-opt"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $option_value ) . '" ' . checked( (string) $value, (string) $option_value, false ) . ' /><span>' . esc_html( $option_label ) . '</span></label>';
					}
					echo '</div>';
				} else {
					echo '<select class="tpa-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" data-default="' . esc_attr( $field['default'] ) . '">';
					foreach ( $field['options'] as $option_value => $option_label ) {
						echo '<option value="' . esc_attr( $option_value ) . '" ' . selected( (string) $value, (string) $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
					}
					echo '</select>';
				}
				break;

			case 'number':
				if ( ( $field['max'] - $field['min'] ) > 10 ) {
					$unit = ( 'speed' === $key ) ? 'ms' : 'px';
					echo '<div class="tpa-range"><input type="range" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( $field['min'] ) . '" max="' . esc_attr( $field['max'] ) . '" step="' . esc_attr( $field['step'] ) . '" value="' . esc_attr( $value ) . '" data-default="' . esc_attr( $field['default'] ) . '" data-unit="' . esc_attr( $unit ) . '" /><output for="' . esc_attr( $id ) . '">' . esc_html( $value . $unit ) . '</output></div>';
				} else {
					echo '<input class="tpa-number" type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( $field['min'] ) . '" max="' . esc_attr( $field['max'] ) . '" step="' . esc_attr( $field['step'] ) . '" value="' . esc_attr( $value ) . '" data-default="' . esc_attr( $field['default'] ) . '" />';
				}
				break;

			case 'color':
				echo '<label class="tpa-color"><input type="color" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" data-default="' . esc_attr( $field['default'] ) . '" /><code>' . esc_html( $value ) . '</code></label>';
				break;
		}

		echo '</div></div>';
	}

	/**
	 * Static sample accordion used by the live preview (independent of the store's categories).
	 *
	 * @param array $d Current settings.
	 * @return string
	 */
	private static function preview_html( array $d ) {
		$demo = array(
			array( 'Clothing', 12, true, false, array(
				array( 'Men', 5, false, false, array() ),
				array( 'Women', 7, true, false, array(
					array( 'Dresses', 3, false, false, array() ),
					array( 'Tops', 4, false, true, array() ),
				) ),
				array( 'Kids', 2, false, false, array() ),
			) ),
			array( 'Electronics', 8, false, false, array(
				array( 'Phones', 4, false, false, array() ),
				array( 'Laptops', 4, false, false, array() ),
			) ),
			array( 'Home & Garden', 6, false, false, array() ),
			array( 'Sale', 2, false, false, array() ),
		);

		$style = sprintf(
			'--tpcafw-font-size:%dpx;--tpcafw-text:%s;--tpcafw-hover:%s;--tpcafw-active:%s;--tpcafw-border:%s;--tpcafw-speed:%dms;',
			$d['font_size'],
			$d['text_color'],
			$d['hover_color'],
			$d['active_color'],
			$d['border_color'],
			$d['speed']
		);

		$html  = '<div class="tpcafw tpcafw--icon-' . esc_attr( $d['icon'] ) . '" data-speed="' . esc_attr( $d['speed'] ) . '" data-multiple="' . ( $d['multiple'] ? '1' : '0' ) . '" style="' . esc_attr( $style ) . '" data-tpa-preview>';
		$html .= '<ul class="tpcafw-list">';
		$uid   = 0;
		foreach ( $demo as $item ) {
			$html .= self::preview_item( $item, $uid );
		}
		$html .= '</ul></div>';

		return $html;
	}

	/**
	 * One preview item (mirrors the real renderer's markup).
	 *
	 * @param array $item Demo item: name, count, in-current-chain, is-current, children.
	 * @param int   $uid  Counter for unique IDs, by reference.
	 * @return string
	 */
	private static function preview_item( array $item, &$uid ) {
		list( $name, $count, $chain, $current, $kids ) = $item;

		$has   = ! empty( $kids );
		$class = 'tpcafw-item' . ( $has ? ' has-children' : '' ) . ( $current ? ' is-current' : '' );
		++$uid;
		$sub_id = 'tpa-demo-sub-' . $uid;

		$html  = '<li class="' . esc_attr( $class ) . '"' . ( $chain ? ' data-chain="1"' : '' ) . '>';
		$html .= '<div class="tpcafw-row"><a class="tpcafw-link" href="#"><span class="tpcafw-label">' . esc_html( $name ) . '</span><span class="tpcafw-count">(' . (int) $count . ')</span></a>';

		if ( $has ) {
			$html .= '<button type="button" class="tpcafw-toggle" aria-expanded="false" aria-controls="' . esc_attr( $sub_id ) . '" aria-label="' . esc_attr( $name ) . '"><span class="tpcafw-icon" aria-hidden="true"></span></button></div>';
			$html .= '<ul class="tpcafw-sub" id="' . esc_attr( $sub_id ) . '" hidden>';
			$html .= '<li class="tpcafw-item tpcafw-view-all"><div class="tpcafw-row"><a class="tpcafw-link" href="#">' . esc_html__( 'View all', 'category-accordion-for-woocommerce' ) . '</a></div></li>';
			foreach ( $kids as $kid ) {
				$html .= self::preview_item( $kid, $uid );
			}
			$html .= '</ul>';
		} else {
			$html .= '</div>';
		}

		return $html . '</li>';
	}

	/**
	 * Human-readable list of accepted values for the shortcode table.
	 *
	 * @param array $field Schema entry.
	 * @return string
	 */
	private static function accepted_values( array $field ) {
		switch ( $field['type'] ) {
			case 'bool':
				return 'yes, no';
			case 'select':
				return implode( ', ', array_keys( $field['options'] ) );
			case 'number':
				return $field['min'] . ' - ' . $field['max'];
			case 'color':
				return '#rrggbb';
			case 'parent':
				return __( 'category ID', 'category-accordion-for-woocommerce' );
			default:
				return __( 'IDs, e.g. 12,15', 'category-accordion-for-woocommerce' );
		}
	}

	/**
	 * Render the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$defaults = Tpcafw_Options::defaults();
		$schema   = Tpcafw_Options::schema();
		$skip     = Tpcafw_Options::instance_only_keys();

		$tabs = array(
			'content'  => array( __( 'Content', 'category-accordion-for-woocommerce' ), 'dashicons-list-view' ),
			'behavior' => array( __( 'Behavior', 'category-accordion-for-woocommerce' ), 'dashicons-controls-play' ),
			'style'    => array( __( 'Style', 'category-accordion-for-woocommerce' ), 'dashicons-art' ),
			'usage'    => array( __( 'Usage', 'category-accordion-for-woocommerce' ), 'dashicons-book-alt' ),
		);

		$intro = array(
			'content'  => __( 'Choose which categories appear and how they are ordered.', 'category-accordion-for-woocommerce' ),
			'behavior' => __( 'Control how sections open and close.', 'category-accordion-for-woocommerce' ),
			'style'    => __( 'Match the accordion to your theme.', 'category-accordion-for-woocommerce' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$saved = isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) );
		?>
		<div class="wrap tpa-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Category Accordion for WooCommerce', 'category-accordion-for-woocommerce' ); ?></h1>

			<header class="tpa-hero">
				<div class="tpa-hero-main">
					<span class="tpa-logo" aria-hidden="true"><span class="dashicons dashicons-menu-alt3"></span></span>
					<div>
						<h2><?php esc_html_e( 'Category Accordion', 'category-accordion-for-woocommerce' ); ?> <span class="tpa-pill">v<?php echo esc_html( TPCAFW_VERSION ); ?></span></h2>
						<p><?php esc_html_e( 'Turn your WooCommerce category tree into a fast, accessible accordion.', 'category-accordion-for-woocommerce' ); ?></p>
					</div>
				</div>
				<nav class="tpa-hero-links">
					<a href="https://themepoints.com/woo-accordion" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Live demo', 'category-accordion-for-woocommerce' ); ?></a>
					<a href="https://wordpress.org/support/plugin/category-accordion-for-woocommerce/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'category-accordion-for-woocommerce' ); ?></a>
					<a href="https://wordpress.org/support/plugin/category-accordion-for-woocommerce/reviews/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Rate us', 'category-accordion-for-woocommerce' ); ?></a>
				</nav>
			</header>

			<?php if ( $saved ) : ?>
				<div class="tpa-toast" role="status"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Settings saved', 'category-accordion-for-woocommerce' ); ?></div>
			<?php endif; ?>

			<form method="post" action="options.php" class="tpa-form" data-tpa-form>
				<?php settings_fields( 'tpcafw' ); ?>

				<div class="tpa-tabs" role="tablist">
					<?php foreach ( $tabs as $tab_key => $tab ) : ?>
						<button type="button" class="tpa-tab" role="tab" data-tab="<?php echo esc_attr( $tab_key ); ?>" aria-selected="false">
							<span class="dashicons <?php echo esc_attr( $tab[1] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $tab[0] ); ?>
						</button>
					<?php endforeach; ?>
				</div>

				<div class="tpa-layout">
					<div class="tpa-main">

						<?php foreach ( array( 'content', 'behavior', 'style' ) as $group ) : ?>
							<section class="tpa-panel" id="tpa-panel-<?php echo esc_attr( $group ); ?>" role="tabpanel">
								<div class="tpa-card">
									<div class="tpa-card-head">
										<h3><?php echo esc_html( $tabs[ $group ][0] ); ?></h3>
										<p><?php echo esc_html( $intro[ $group ] ); ?></p>
									</div>
									<?php
									foreach ( $schema as $key => $field ) {
										if ( $field['group'] === $group && ! in_array( $key, $skip, true ) ) {
											self::setting_row( $key, $field, $defaults[ $key ] );
										}
									}
									?>
									<?php if ( 'content' === $group ) : ?>
										<p class="tpa-note"><?php esc_html_e( 'Starting category, include and exclude lists are set on each block, shortcode or widget.', 'category-accordion-for-woocommerce' ); ?></p>
									<?php endif; ?>
								</div>
							</section>
						<?php endforeach; ?>

						<section class="tpa-panel" id="tpa-panel-usage" role="tabpanel">
							<div class="tpa-card">
								<div class="tpa-card-head">
									<h3><?php esc_html_e( 'Add it to your site', 'category-accordion-for-woocommerce' ); ?></h3>
									<p><?php esc_html_e( 'Three ways to show the accordion. They all share the defaults on this page.', 'category-accordion-for-woocommerce' ); ?></p>
								</div>
								<div class="tpa-methods">
									<div class="tpa-method">
										<span class="dashicons dashicons-block-default" aria-hidden="true"></span>
										<h4><?php esc_html_e( 'Block', 'category-accordion-for-woocommerce' ); ?></h4>
										<p><?php esc_html_e( 'In the editor, add the "Category Accordion" block.', 'category-accordion-for-woocommerce' ); ?></p>
									</div>
									<div class="tpa-method">
										<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
										<h4><?php esc_html_e( 'Shortcode', 'category-accordion-for-woocommerce' ); ?></h4>
										<p><code>[tp_category_accordion]</code></p>
									</div>
									<div class="tpa-method">
										<span class="dashicons dashicons-welcome-widgets-menus" aria-hidden="true"></span>
										<h4><?php esc_html_e( 'Widget', 'category-accordion-for-woocommerce' ); ?></h4>
										<p><?php esc_html_e( 'Appearance > Widgets > Category Accordion Widget WooCommerce.', 'category-accordion-for-woocommerce' ); ?></p>
									</div>
								</div>
							</div>

							<div class="tpa-card">
								<div class="tpa-card-head">
									<h3><?php esc_html_e( 'Shortcode attributes', 'category-accordion-for-woocommerce' ); ?></h3>
									<p><?php esc_html_e( 'Example:', 'category-accordion-for-woocommerce' ); ?> <code>[tp_category_accordion exclude="15,22" show_count="yes" orderby="name"]</code></p>
								</div>
								<div class="tpa-table-wrap">
									<table class="tpa-table">
										<thead>
											<tr>
												<th><?php esc_html_e( 'Attribute', 'category-accordion-for-woocommerce' ); ?></th>
												<th><?php esc_html_e( 'Accepted values', 'category-accordion-for-woocommerce' ); ?></th>
												<th><?php esc_html_e( 'Default', 'category-accordion-for-woocommerce' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php
											foreach ( $schema as $key => $field ) {
												$default = $defaults[ $key ];
												if ( 'bool' === $field['type'] ) {
													$default = $default ? 'yes' : 'no';
												}
												if ( '' === (string) $default ) {
													$default = '—';
												}
												echo '<tr><td><code>' . esc_html( $key ) . '</code></td><td>' . esc_html( self::accepted_values( $field ) ) . '</td><td>' . esc_html( (string) $default ) . '</td></tr>';
											}
											?>
										</tbody>
									</table>
								</div>
							</div>
						</section>
					</div>

					<aside class="tpa-aside">
						<div class="tpa-card tpa-preview-card">
							<div class="tpa-card-head">
								<h3><?php esc_html_e( 'Live preview', 'category-accordion-for-woocommerce' ); ?></h3>
								<p><?php esc_html_e( 'Sample categories. Click the arrows to try it.', 'category-accordion-for-woocommerce' ); ?></p>
							</div>
							<div class="tpa-preview" data-tpa-preview-wrap>
								<?php echo self::preview_html( $defaults ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building. ?>
							</div>
						</div>

						<div class="tpa-card">
							<div class="tpa-card-head">
								<h3><?php esc_html_e( 'Quick start', 'category-accordion-for-woocommerce' ); ?></h3>
							</div>
							<div class="tpa-copy">
								<code>[tp_category_accordion]</code>
								<button type="button" class="button" data-tpa-copy="[tp_category_accordion]" data-copied="<?php esc_attr_e( 'Copied!', 'category-accordion-for-woocommerce' ); ?>"><?php esc_html_e( 'Copy', 'category-accordion-for-woocommerce' ); ?></button>
							</div>
						</div>
					</aside>
				</div>

				<div class="tpa-savebar">
					<span class="tpa-status" data-tpa-status data-clean="<?php esc_attr_e( 'All changes saved', 'category-accordion-for-woocommerce' ); ?>" data-dirty="<?php esc_attr_e( 'You have unsaved changes', 'category-accordion-for-woocommerce' ); ?>"><?php esc_html_e( 'All changes saved', 'category-accordion-for-woocommerce' ); ?></span>
					<div class="tpa-savebar-actions">
						<button type="button" class="button tpa-reset" data-tpa-reset data-confirm="<?php esc_attr_e( 'Reset every setting on this page to the plugin defaults? You still need to click Save.', 'category-accordion-for-woocommerce' ); ?>"><?php esc_html_e( 'Reset to defaults', 'category-accordion-for-woocommerce' ); ?></button>
						<?php submit_button( __( 'Save changes', 'category-accordion-for-woocommerce' ), 'primary tpa-save', 'submit', false ); ?>
					</div>
				</div>
			</form>
		</div>
		<?php
	}
}
