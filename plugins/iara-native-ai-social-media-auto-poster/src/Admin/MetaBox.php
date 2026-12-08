<?php
/**
 * Per-post publishing controls.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Admin;

use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MetaBox {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Add the box to eligible public post types.
	 *
	 * @return void
	 */
	public function add() {
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( PostContext::is_eligible_post_type( $type ) ) {
				add_meta_box(
					'inaismap-social-publisher',
					__( 'Iara Native AI Social Media Auto Poster', 'iara-native-ai-social-media-auto-poster' ),
					array( $this, 'render' ),
					$type,
					'side',
					'default'
				);
			}
		}
	}

	/**
	 * Render the metabox.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render( $post ) {
		wp_nonce_field( 'inaismap_post_settings', 'inaismap_post_nonce' );

		$disabled = '1' === (string) get_post_meta( $post->ID, '_inaismap_disable', true );
		$override = '1' === (string) get_post_meta( $post->ID, '_inaismap_networks_override', true );
		$selected = (array) get_post_meta( $post->ID, '_inaismap_networks', true );
		if ( ! $override ) {
			$selected = Settings::enabled_networks();
		}
		?>
		<p>
			<label>
				<input type="checkbox" name="inaismap_disable" value="1" <?php checked( $disabled ); ?>>
				<?php esc_html_e( 'Do not auto-publish this post', 'iara-native-ai-social-media-auto-poster' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="inaismap_networks_override" value="1" <?php checked( $override ); ?>>
				<?php esc_html_e( 'Override global networks', 'iara-native-ai-social-media-auto-poster' ); ?>
			</label>
		</p>
		<p>
		<?php foreach ( $this->network_labels() as $network => $label ) : ?>
			<label style="display:block">
				<input type="checkbox" name="inaismap_networks[]" value="<?php echo esc_attr( $network ); ?>" <?php checked( in_array( $network, $selected, true ) ); ?>>
				<?php echo esc_html( $label ); ?>
			</label>
		<?php endforeach; ?>
		</p>
		<?php if ( 'publish' === $post->post_status && current_user_can( 'edit_post', $post->ID ) ) : ?>
			<?php
			$queue_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=inaismap_queue_post&post_id=' . absint( $post->ID ) ),
				'inaismap_queue_post_' . absint( $post->ID )
			);
			?>
			<p><a class="button" href="<?php echo esc_url( $queue_url ); ?>"><?php esc_html_e( 'Queue now', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save per-post settings.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		$nonce = isset( $_POST['inaismap_post_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['inaismap_post_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'inaismap_post_settings' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) || ! PostContext::is_eligible_post_type( $post->post_type ) ) {
			return;
		}

		update_post_meta( $post_id, '_inaismap_disable', isset( $_POST['inaismap_disable'] ) ? '1' : '0' );

		$override = isset( $_POST['inaismap_networks_override'] ) ? '1' : '0';
		update_post_meta( $post_id, '_inaismap_networks_override', $override );

		$selected = array();
		if ( isset( $_POST['inaismap_networks'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslash the field first, then allow only sanitized scalar values.
			$submitted = wp_unslash( $_POST['inaismap_networks'] );
			if ( ! is_array( $submitted ) ) {
				$submitted = array();
			}
			foreach ( $submitted as $network ) {
				if ( is_string( $network ) ) {
					$selected[] = sanitize_key( $network );
				}
			}
		}

		update_post_meta(
			$post_id,
			'_inaismap_networks',
			array_values( array_intersect( array_keys( $this->network_labels() ), $selected ) )
		);
	}

	/**
	 * Network labels.
	 *
	 * @return array<string,string>
	 */
	private function network_labels() {
		return Settings::networks();
	}
}
