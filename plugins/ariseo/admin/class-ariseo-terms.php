<?php
/**
 * SEO fields on category, tag and custom taxonomy edit screens.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Term fields.
 */
class AriSEO_Terms {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Hook every public taxonomy.
	 */
	public static function register() {
		foreach ( array_keys( AriSEO_Options::taxonomies() ) as $tax ) {
			add_action( $tax . '_edit_form', array( __CLASS__, 'render' ), 10, 2 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'save' ) );
		}
	}

	/**
	 * Media library for the image picker.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'term.php' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'ariseo-admin', ARISEO_URL . 'assets/css/admin.css', array(), ARISEO_VERSION );
		wp_enqueue_script( 'ariseo-admin', ARISEO_URL . 'assets/js/admin.js', array( 'wp-i18n' ), ARISEO_VERSION, true );
		wp_set_script_translations( 'ariseo-admin', 'ariseo', ARISEO_DIR . 'languages' );
	}

	/**
	 * Render the fields.
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 */
	public static function render( $term, $taxonomy ) {
		$v       = function ( $key ) use ( $term ) {
			return AriSEO_Meta::term( $term->term_id, $key );
		};
		$tax_obj = get_taxonomy( $taxonomy );
		$seo     = AriSEO_Context::for_term( $term );
		$img     = (int) $v( 'og_image_id' );
		$src     = $img ? wp_get_attachment_image_url( $img, 'medium' ) : '';
		wp_nonce_field( 'ariseo_term_' . $term->term_id, 'ariseo_term_nonce' );
		?>
		<div class="ariseo-wrap ariseo-term">
			<h2><?php esc_html_e( 'AriSEO', 'ariseo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ariseo-term-title"><?php esc_html_e( 'SEO title', 'ariseo' ); ?></label></th>
					<td>
						<input type="text" id="ariseo-term-title" name="ariseo[title]" value="<?php echo esc_attr( $v( 'title' ) ); ?>" class="large-text" placeholder="<?php echo esc_attr( $seo['title'] ); ?>" />
						<div class="ariseo-vars" data-target="ariseo-term-title">
							<?php foreach ( array( '%term%', '%sep%', '%sitename%', '%page%' ) as $var ) : ?>
								<button type="button" class="ariseo-var"><?php echo esc_html( $var ); ?></button>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-desc"><?php esc_html_e( 'Meta description', 'ariseo' ); ?></label></th>
					<td><textarea id="ariseo-term-desc" name="ariseo[desc]" rows="3" class="large-text" placeholder="<?php echo esc_attr( $seo['desc'] ); ?>"><?php echo esc_textarea( $v( 'desc' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Leave empty to use the description above.', 'ariseo' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-focus"><?php esc_html_e( 'Focus keyphrase', 'ariseo' ); ?></label></th>
					<td><input type="text" id="ariseo-term-focus" name="ariseo[focus]" value="<?php echo esc_attr( $v( 'focus' ) ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-noindex"><?php esc_html_e( 'Show in search results?', 'ariseo' ); ?></label></th>
					<td>
						<select id="ariseo-term-noindex" name="ariseo[noindex]">
							<option value="">
							<?php
							echo esc_html(
								AriSEO_Options::get( 'tax_' . $taxonomy . '_noindex' )
									? __( 'Default for this taxonomy (no)', 'ariseo' )
									: __( 'Default for this taxonomy (yes)', 'ariseo' )
							);
							?>
							</option>
							<option value="2" <?php selected( $v( 'noindex' ), '2' ); ?>><?php esc_html_e( 'Yes (index)', 'ariseo' ); ?></option>
							<option value="1" <?php selected( $v( 'noindex' ), '1' ); ?>><?php esc_html_e( 'No (noindex)', 'ariseo' ); ?></option>
						</select>
						<label class="ariseo-inline"><input type="checkbox" name="ariseo[nofollow]" value="1" <?php checked( $v( 'nofollow' ), '1' ); ?> /> <?php esc_html_e( 'nofollow', 'ariseo' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-canonical"><?php esc_html_e( 'Canonical URL', 'ariseo' ); ?></label></th>
					<td><input type="url" id="ariseo-term-canonical" name="ariseo[canonical]" value="<?php echo esc_attr( $v( 'canonical' ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-og-title"><?php esc_html_e( 'Social title', 'ariseo' ); ?></label></th>
					<td><input type="text" id="ariseo-term-og-title" name="ariseo[og_title]" value="<?php echo esc_attr( $v( 'og_title' ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-og-desc"><?php esc_html_e( 'Social description', 'ariseo' ); ?></label></th>
					<td><textarea id="ariseo-term-og-desc" name="ariseo[og_desc]" rows="2" class="large-text"><?php echo esc_textarea( $v( 'og_desc' ) ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Social image', 'ariseo' ); ?></th>
					<td>
						<div class="ariseo-image" data-ariseo-image="1">
							<input type="hidden" name="ariseo[og_image_id]" value="<?php echo esc_attr( (string) $img ); ?>" />
							<div class="ariseo-image-preview"><?php echo $src ? '<img src="' . esc_url( $src ) . '" alt="" />' : ''; ?></div>
							<button type="button" class="button ariseo-image-pick"><?php esc_html_e( 'Choose image', 'ariseo' ); ?></button>
							<button type="button" class="button-link ariseo-image-clear"<?php echo $img ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'ariseo' ); ?></button>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ariseo-term-bc"><?php esc_html_e( 'Breadcrumb title', 'ariseo' ); ?></label></th>
					<td><input type="text" id="ariseo-term-bc" name="ariseo[bc_title]" value="<?php echo esc_attr( $v( 'bc_title' ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $term->name ); ?>" /></td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Save the fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save( $term_id ) {
		if ( ! isset( $_POST['ariseo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ariseo_term_nonce'] ) ), 'ariseo_term_' . $term_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) || ! current_user_can( 'ariseo_edit_seo' ) ) {
			return;
		}
		$data = isset( $_POST['ariseo'] ) && is_array( $_POST['ariseo'] ) ? wp_unslash( $_POST['ariseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field.
		foreach ( AriSEO_Meta::term_fields() as $field ) {
			AriSEO_Meta::save_term_field( $term_id, $field, isset( $data[ $field ] ) ? $data[ $field ] : '' );
		}
	}
}
