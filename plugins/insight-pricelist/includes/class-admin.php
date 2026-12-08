<?php
/**
 * Editor for lists, sections, and products.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {
	public static function hooks() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'save_post_' . Data::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_' . Data::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Data::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_iplst_duplicate', array( __CLASS__, 'duplicate' ) );
	}

	public static function boxes() {
		add_meta_box(
			'iplst-editor',
			__( 'Price list', 'insight-pricelist' ),
			array( __CLASS__, 'render' ),
			Data::POST_TYPE,
			'normal',
			'high'
		);
		add_meta_box(
			'iplst-shortcode',
			__( 'Insight Pricelist', 'insight-pricelist' ),
			array( __CLASS__, 'render_shortcode' ),
			Data::POST_TYPE,
			'side',
			'high'
		);
	}

	public static function assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || Data::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style(
			'insight-pricelist-admin',
			IPLST_URL . 'assets/css/admin.css',
			array(),
			IPLST_VERSION
		);
		wp_enqueue_script(
			'insight-pricelist-admin',
			IPLST_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			IPLST_VERSION,
			true
		);
	}

	public static function render( $post ) {
		wp_nonce_field( 'iplst_save_list', 'iplst_nonce' );
		$data     = Data::get( $post->ID );
		$sections = Data::sections_for_editor( $data );
		?>
		<div id="iplst-builder">
			<div class="iplst-tabs" role="tablist">
				<button type="button" class="iplst-tab is-active" role="tab" aria-selected="true" data-tab="lists"><?php esc_html_e( 'Pricelists', 'insight-pricelist' ); ?></button>
				<button type="button" class="iplst-tab" role="tab" aria-selected="false" data-tab="settings"><?php esc_html_e( 'Settings', 'insight-pricelist' ); ?></button>
			</div>

			<div class="iplst-panel" data-panel="lists">
			<p class="description"><?php esc_html_e( 'Drag a section, or a product inside its section. Products stay in their own section. The arrow buttons do the same.', 'insight-pricelist' ); ?></p>
			<div class="iplst-sections">
				<?php foreach ( $sections as $section_index => $section ) : ?>
					<?php echo self::section_html( $section, (int) $section_index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the builder. ?>
				<?php endforeach; ?>
			</div>
			<p>
				<button type="button" class="button button-secondary iplst-add-section"><?php esc_html_e( 'Add section', 'insight-pricelist' ); ?></button>
			</p>
			</div>

			<div class="iplst-panel" data-panel="settings" hidden>
			<p class="description">
				<?php esc_html_e( 'Each text style is used for every line of that kind. Fonts are the ones this site already loads. Inherit uses the theme font. This plugin does not add font files.', 'insight-pricelist' ); ?>
			</p>

			<div class="iplst-options">
				<label class="iplst-field">
					<?php esc_html_e( 'Price list title', 'insight-pricelist' ); ?>
					<select name="iplst[show_title]">
						<option value="0" <?php selected( empty( $data['show_title'] ) ); ?>><?php esc_html_e( 'Hide', 'insight-pricelist' ); ?></option>
						<option value="1" <?php selected( ! empty( $data['show_title'] ) ); ?>><?php esc_html_e( 'Show', 'insight-pricelist' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'Uses the name at the top of this screen. Hide when the page already has a heading.', 'insight-pricelist' ); ?></span>
				</label>
				<label class="iplst-field">
					<?php esc_html_e( 'CSS class on the list', 'insight-pricelist' ); ?>
					<input type="text" name="iplst[wrapper_class]" value="<?php echo esc_attr( $data['wrapper_class'] ); ?>" placeholder="notranslate" autocomplete="off">
				</label>
				<label class="iplst-field">
					<?php esc_html_e( 'Layout', 'insight-pricelist' ); ?>
					<select name="iplst[layout]">
						<option value="one" <?php selected( $data['layout'], 'one' ); ?>><?php esc_html_e( 'One column', 'insight-pricelist' ); ?></option>
						<option value="two" <?php selected( $data['layout'], 'two' ); ?>><?php esc_html_e( 'Two columns', 'insight-pricelist' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'Two columns place products side by side. Section titles stay full width. On small screens the products stack.', 'insight-pricelist' ); ?></span>
				</label>
				<label class="iplst-field">
					<?php esc_html_e( 'Width', 'insight-pricelist' ); ?>
					<select name="iplst[width]">
						<option value="container" <?php selected( $data['width'], 'container' ); ?>><?php esc_html_e( 'Container', 'insight-pricelist' ); ?></option>
						<option value="wide" <?php selected( $data['width'], 'wide' ); ?>><?php esc_html_e( 'Wide', 'insight-pricelist' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'Container follows the width of the block the shortcode sits in, such as a Group set to None, Wide, or Full. Wide uses the theme wide width.', 'insight-pricelist' ); ?></span>
				</label>
				<label class="iplst-field">
					<?php esc_html_e( 'Line', 'insight-pricelist' ); ?>
					<select name="iplst[line]">
						<option value="under" <?php selected( $data['line'], 'under' ); ?>><?php esc_html_e( 'Under each product', 'insight-pricelist' ); ?></option>
						<option value="between" <?php selected( $data['line'], 'between' ); ?>><?php esc_html_e( 'Between the name and the price', 'insight-pricelist' ); ?></option>
						<option value="none" <?php selected( $data['line'], 'none' ); ?>><?php esc_html_e( 'No line', 'insight-pricelist' ); ?></option>
					</select>
				</label>
				<div class="iplst-field">
					<span class="iplst-label"><?php esc_html_e( 'Line color', 'insight-pricelist' ); ?></span>
					<?php self::color_field( 'iplst[line_color]', $data['line_color'], __( 'Line color', 'insight-pricelist' ) ); ?>
				</div>
				<label class="iplst-field">
					<?php esc_html_e( 'Currency symbol', 'insight-pricelist' ); ?>
					<input type="text" name="iplst[currency]" value="<?php echo esc_attr( $data['currency'] ); ?>" placeholder="€" maxlength="12" autocomplete="off">
					<span class="description"><?php esc_html_e( 'Leave empty to show 15,50. With € and Before, the price is shown as € 15,50.', 'insight-pricelist' ); ?></span>
				</label>
				<label class="iplst-field">
					<?php esc_html_e( 'Symbol position', 'insight-pricelist' ); ?>
					<select name="iplst[currency_position]">
						<option value="before" <?php selected( $data['currency_position'], 'before' ); ?>><?php esc_html_e( 'Before the amount', 'insight-pricelist' ); ?></option>
						<option value="after" <?php selected( $data['currency_position'], 'after' ); ?>><?php esc_html_e( 'After the amount', 'insight-pricelist' ); ?></option>
					</select>
				</label>
			</div>

			<h3><?php esc_html_e( 'Text styles', 'insight-pricelist' ); ?></h3>
			<div class="iplst-style-grid">
				<?php foreach ( Data::roles() as $role => $label ) : ?>
					<?php $style = $data['styles'][ $role ]; ?>
					<fieldset class="iplst-style-card">
						<legend><?php echo esc_html( $label ); ?></legend>
						<label>
							<?php esc_html_e( 'Color', 'insight-pricelist' ); ?>
							<?php self::color_field( 'iplst[styles][' . $role . '][color]', $style['color'], $label . ' ' . __( 'color', 'insight-pricelist' ) ); ?>
						</label>
						<label>
							<?php esc_html_e( 'Size (px)', 'insight-pricelist' ); ?>
							<input class="iplst-size" type="number" min="8" max="96" step="1" name="iplst[styles][<?php echo esc_attr( $role ); ?>][size]" value="<?php echo esc_attr( (string) $style['size'] ); ?>">
						</label>
						<label>
							<?php esc_html_e( 'Font family', 'insight-pricelist' ); ?>
							<?php echo self::font_select( $role, $style['font'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
						</label>
						<label>
							<?php esc_html_e( 'CSS class', 'insight-pricelist' ); ?>
							<input type="text" name="iplst[styles][<?php echo esc_attr( $role ); ?>][class]" value="<?php echo esc_attr( $style['class'] ); ?>" placeholder="notranslate" autocomplete="off">
						</label>
					</fieldset>
				<?php endforeach; ?>
			</div>
			</div>
			<template id="iplst-section-template">
				<?php echo self::section_html( array( 'name' => '', 'slogan' => '', 'items' => array( array( 'name' => '', 'description' => '', 'price' => '' ) ) ), 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</template>
			<template id="iplst-item-template">
				<?php echo self::item_html( array( 'name' => '', 'description' => '', 'price' => '' ), 0, 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</template>
		</div>
		<?php
	}

	public static function render_shortcode( $post ) {
		if ( 'auto-draft' !== $post->post_status && '' !== $post->post_name ) {
			$code = '[insight_pricelist id="' . $post->post_name . '"]';
			echo '<p>' . esc_html__( 'Paste the shortcode on a page. It works after the list is published.', 'insight-pricelist' ) . '</p>';
			echo '<input type="text" class="large-text" readonly value="' . esc_attr( $code ) . '" onclick="this.select();">';
		} else {
			echo '<p>' . esc_html__( 'Save the list once. The shortcode id is the slug under the title.', 'insight-pricelist' ) . '</p>';
		}
		if ( 'auto-draft' !== $post->post_status ) {
			$url = wp_nonce_url(
				admin_url( 'admin.php?action=iplst_duplicate&post=' . (int) $post->ID ),
				'iplst_duplicate_' . (int) $post->ID
			);
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'insight-pricelist' ) . '</a></p>';
		}
		echo '<p class="iplst-pro-note">' . esc_html__( 'Pro adds tab-style, centered headings, a class on each section name, product links, product images and icons, administrator-only settings, import and export, and text import of sections and products.', 'insight-pricelist' ) . ' <a href="' . esc_url( IPLST_PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'insight-pricelist' ) . '</a></p>';
	}

	public static function save( $post_id, $post ) {
		if ( ! $post instanceof \WP_Post || Data::POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['iplst_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['iplst_nonce'] ) ) : '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'iplst_save_list' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$input = isset( $_POST['iplst'] ) && is_array( $_POST['iplst'] ) ? map_deep( wp_unslash( $_POST['iplst'] ), 'wp_kses_post' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- map_deep() runs wp_kses_post(), then Data::sanitize() checks every field.
		update_post_meta( $post_id, Data::META, Data::sanitize( $input ) );
	}

	public static function columns( $columns ) {
		$next = array();
		foreach ( $columns as $key => $label ) {
			$next[ $key ] = $label;
			if ( 'title' === $key ) {
				$next['iplst_shortcode'] = __( 'Shortcode', 'insight-pricelist' );
			}
		}
		return $next;
	}

	public static function column( $column, $post_id ) {
		if ( 'iplst_shortcode' !== $column ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || '' === $post->post_name ) {
			esc_html_e( 'Save to get a shortcode', 'insight-pricelist' );
			return;
		}
		echo '<code>[insight_pricelist id="' . esc_attr( $post->post_name ) . '"]</code>';
	}

	public static function row_actions( $actions, $post ) {
		if ( $post instanceof \WP_Post && Data::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'], $actions['view'] );
			$url                        = wp_nonce_url(
				admin_url( 'admin.php?action=iplst_duplicate&post=' . (int) $post->ID ),
				'iplst_duplicate_' . (int) $post->ID
			);
			$actions['iplst_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'insight-pricelist' ) . '</a>';
		}
		return $actions;
	}

	public static function duplicate() {
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( 'iplst_duplicate_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You cannot duplicate this price list.', 'insight-pricelist' ) );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || Data::POST_TYPE !== $post->post_type ) {
			wp_die( esc_html__( 'Price list not found.', 'insight-pricelist' ) );
		}
		$title  = '' !== $post->post_title ? $post->post_title . ' copy' : __( 'Price list copy', 'insight-pricelist' );
		$new_id = wp_insert_post(
			array(
				'post_type'   => Data::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			wp_die( esc_html__( 'The copy could not be created.', 'insight-pricelist' ) );
		}
		$stored = get_post_meta( $post_id, Data::META, true );
		if ( ! is_array( $stored ) ) {
			$stored = Data::get( $post_id );
		}
		update_post_meta( $new_id, Data::META, $stored );
		wp_safe_redirect( get_edit_post_link( $new_id, 'raw' ) );
		exit;
	}

	private static function color_field( $name, $value, $label ) {
		$value  = (string) $value;
		$picker = self::color_input_value( $value );
		?>
		<span class="iplst-color-row">
			<input type="color" class="iplst-color-mini" value="<?php echo esc_attr( $picker ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-iplst-color-picker>
			<input type="text" class="iplst-color-text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" data-iplst-color-text autocomplete="off" spellcheck="false">
		</span>
		<?php
	}

	private static function color_input_value( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( preg_match( '/^#([0-9a-f]{6})$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $match ) ) {
			return '#' . $match[1] . $match[1] . $match[2] . $match[2] . $match[3] . $match[3];
		}
		return '#000000';
	}

	private static function font_select( $role, $current ) {
		$current = (string) $current;
		$known   = array();
		$html    = '<select name="iplst[styles][' . esc_attr( $role ) . '][font]">';
		$html   .= '<option value="">' . esc_html__( 'Inherit', 'insight-pricelist' ) . '</option>';
		foreach ( Fonts::choices() as $choice ) {
			$known[ $choice['value'] ] = true;
			$html                     .= '<option value="' . esc_attr( $choice['value'] ) . '" ' . selected( $current, $choice['value'], false ) . '>' . esc_html( $choice['label'] ) . '</option>';
		}
		if ( '' !== $current && empty( $known[ $current ] ) ) {
			$html .= '<option value="' . esc_attr( $current ) . '" selected>' . esc_html( $current ) . '</option>';
		}
		$html .= '</select>';
		return $html;
	}

	private static function section_html( array $section, $section_index ) {
		$items = isset( $section['items'] ) && is_array( $section['items'] ) ? $section['items'] : array();
		ob_start();
		?>
		<div class="iplst-section" data-role="section">
			<div class="iplst-section-top">
				<div class="iplst-tools">
					<span class="iplst-handle" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Drag section', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-menu"></span></span>
					<button type="button" class="button-link iplst-up" aria-label="<?php esc_attr_e( 'Move section up', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
					<button type="button" class="button-link iplst-down" aria-label="<?php esc_attr_e( 'Move section down', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
				</div>
				<div class="iplst-section-fields">
					<label class="iplst-field">
						<?php esc_html_e( 'Section name', 'insight-pricelist' ); ?>
						<input type="text" data-field="section-name" name="iplst[sections][<?php echo (int) $section_index; ?>][name]" value="<?php echo esc_attr( $section['name'] ); ?>" autocomplete="off">
					</label>
					<label class="iplst-field">
						<?php esc_html_e( 'Slogan (optional)', 'insight-pricelist' ); ?>
						<input type="text" data-field="slogan" name="iplst[sections][<?php echo (int) $section_index; ?>][slogan]" value="<?php echo esc_attr( $section['slogan'] ); ?>" autocomplete="off">
					</label>
					<button type="button" class="button-link-delete iplst-remove-section"><?php esc_html_e( 'Remove section', 'insight-pricelist' ); ?></button>
				</div>
			</div>
			<div class="iplst-items">
				<?php foreach ( $items as $item_index => $item ) : ?>
					<?php echo self::item_html( $item, (int) $section_index, (int) $item_index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endforeach; ?>
			</div>
			<p class="iplst-add-row">
				<button type="button" class="button button-secondary iplst-add-item"><?php esc_html_e( 'Add product', 'insight-pricelist' ); ?></button>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function item_html( array $item, $section_index, $item_index ) {
		ob_start();
		?>
		<div class="iplst-item" data-role="item">
			<div class="iplst-tools">
				<span class="iplst-handle" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Drag product', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-menu"></span></span>
				<button type="button" class="button-link iplst-up" aria-label="<?php esc_attr_e( 'Move product up', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
				<button type="button" class="button-link iplst-down" aria-label="<?php esc_attr_e( 'Move product down', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
				<button type="button" class="button-link iplst-toggle" aria-expanded="false" aria-label="<?php esc_attr_e( 'Show description', 'insight-pricelist' ); ?>"><span class="dashicons dashicons-arrow-right-alt2"></span></button>
			</div>
			<label class="iplst-field">
				<?php esc_html_e( 'Product name', 'insight-pricelist' ); ?>
				<input type="text" data-field="name" name="iplst[sections][<?php echo (int) $section_index; ?>][items][<?php echo (int) $item_index; ?>][name]" value="<?php echo esc_attr( $item['name'] ); ?>" autocomplete="off">
			</label>
			<label class="iplst-field iplst-field-price">
				<?php esc_html_e( 'Price', 'insight-pricelist' ); ?>
				<input type="text" data-field="price" name="iplst[sections][<?php echo (int) $section_index; ?>][items][<?php echo (int) $item_index; ?>][price]" value="<?php echo esc_attr( $item['price'] ); ?>" placeholder="15,50" autocomplete="off">
			</label>
			<label class="iplst-field iplst-field-desc">
				<?php esc_html_e( 'Description (optional)', 'insight-pricelist' ); ?>
				<textarea data-field="description" rows="2" name="iplst[sections][<?php echo (int) $section_index; ?>][items][<?php echo (int) $item_index; ?>][description]"><?php echo esc_textarea( $item['description'] ); ?></textarea>
			</label>
			<button type="button" class="button-link-delete iplst-remove-item"><?php esc_html_e( 'Remove', 'insight-pricelist' ); ?></button>
		</div>
		<?php
		return ob_get_clean();
	}
}
