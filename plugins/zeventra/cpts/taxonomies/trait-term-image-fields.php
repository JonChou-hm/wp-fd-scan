<?php
/**
 * Shared term image field handlers for event taxonomies.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term image meta UI/save helpers.
 */
trait Term_Image_Fields {

	/**
	 * Add image field on term create screen.
	 *
	 * @return void
	 */
	public function zozo_add_term_icon_image_fields() {
		wp_nonce_field( 'zozo_save_term_image', 'zozo_term_image_nonce' );
		?>
		<div class="form-field term-image-wrap">
			<label><?php esc_html_e( 'Image', 'zeventra' ); ?></label>

			<input type="hidden" name="term_image_id" class="term-image-id" value="">
			<div class="term-image-preview"></div>

			<button type="button" class="button zozo-upload-image"><?php esc_html_e( 'Upload Image', 'zeventra' ); ?></button>
			<button type="button" class="button zozo-remove-image" style="display:none;"><?php esc_html_e( 'Remove', 'zeventra' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Edit image field on term edit screen.
	 *
	 * @param \WP_Term $term Term object.
	 * @return void
	 */
	public function zozo_edit_term_icon_image_fields( $term ) {
		$image_id = get_term_meta( $term->term_id, 'term_image_id', true );
		$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		?>
		<tr class="form-field term-image-wrap">
			<th><label><?php esc_html_e( 'Image', 'zeventra' ); ?></label></th>
			<td>
				<?php wp_nonce_field( 'zozo_save_term_image', 'zozo_term_image_nonce' ); ?>
				<input type="hidden" name="term_image_id" class="term-image-id" value="<?php echo esc_attr( $image_id ); ?>">

				<div class="term-image-preview">
					<?php if ( $image ) : ?>
						<img src="<?php echo esc_url( $image ); ?>" style="max-width:100px;">
					<?php endif; ?>
				</div>

				<button type="button" class="button zozo-upload-image"><?php esc_html_e( 'Upload Image', 'zeventra' ); ?></button>
				<button type="button" class="button zozo-remove-image" <?php echo $image ? '' : 'style="display:none;"'; ?>>
					<?php esc_html_e( 'Remove', 'zeventra' ); ?>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save term image meta.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function zozo_save_term_icon_image_fields( $term_id ) {
		if (
			! isset( $_POST['zozo_term_image_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['zozo_term_image_nonce'] ) ),
				'zozo_save_term_image'
			)
		) {
			return;
		}

		if ( isset( $_POST['term_image_id'] ) ) {
			update_term_meta( $term_id, 'term_image_id', absint( wp_unslash( $_POST['term_image_id'] ) ) );
		}
	}
}
