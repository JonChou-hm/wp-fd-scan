<?php
/**
 * Bulk SEO editor.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inline bulk metadata editing.
 */
final class Bulk_Editor {
	/**
	 * Save posted rows.
	 *
	 * @return void
	 */
	public static function handle_save(): void {
		if ( empty( $_POST['rank_pro_seo_bulk_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit SEO data.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_bulk_editor' );
		$rows = (array) ( $_POST['rank_pro_seo_rows'] ?? array() );

		foreach ( $rows as $post_id => $row ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$row      = (array) $row;
			$keywords = sanitize_text_field( wp_unslash( $row['keyword'] ?? '' ) );
			update_post_meta( $post_id, '_rank_pro_seo_title', sanitize_text_field( wp_unslash( $row['title'] ?? '' ) ) );
			update_post_meta( $post_id, '_rank_pro_seo_description', sanitize_textarea_field( wp_unslash( $row['description'] ?? '' ) ) );
			update_post_meta( $post_id, '_rank_pro_seo_canonical', esc_url_raw( wp_unslash( $row['canonical'] ?? '' ) ) );
			update_post_meta( $post_id, '_rank_pro_seo_keywords', array_values( array_filter( array_map( 'trim', explode( ',', $keywords ) ) ) ) );
			update_post_meta( $post_id, '_rank_pro_seo_robots', array( sanitize_key( $row['robots'] ?? 'index' ), 'follow' ) );
		}

		wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-bulk-editor' ) ) );
		exit;
	}

	/**
	 * Render editor.
	 *
	 * @return void
	 */
	public static function render(): void {
		$post_type = sanitize_key( wp_unslash( $_GET['post_type_filter'] ?? 'post' ) );
		$posts     = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
				'numberposts'    => 30,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		?>
		<form method="get" class="rank-pro-seo-panel">
			<input type="hidden" name="page" value="rank-pro-seo-bulk-editor" />
			<label><?php esc_html_e( 'Post Type', 'rank-pro-seo' ); ?>
				<select name="post_type_filter">
					<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : ?>
						<option value="<?php echo esc_attr( $type->name ); ?>" <?php selected( $post_type, $type->name ); ?>><?php echo esc_html( $type->label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php submit_button( __( 'Filter', 'rank-pro-seo' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" class="rank-pro-seo-panel rank-pro-seo-table-scroll">
			<?php wp_nonce_field( 'rank_pro_seo_bulk_editor' ); ?>
			<input type="hidden" name="rank_pro_seo_bulk_action" value="save" />
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Page', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'SEO Title', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Meta Description', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Focus Keywords', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Robots', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Canonical', 'rank-pro-seo' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $posts as $post ) : ?>
					<?php $keywords = (array) get_post_meta( $post->ID, '_rank_pro_seo_keywords', true ); ?>
					<tr>
						<td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></td>
						<td><input type="text" name="rank_pro_seo_rows[<?php echo esc_attr( (string) $post->ID ); ?>][title]" value="<?php echo esc_attr( get_post_meta( $post->ID, '_rank_pro_seo_title', true ) ); ?>" /></td>
						<td><textarea rows="2" name="rank_pro_seo_rows[<?php echo esc_attr( (string) $post->ID ); ?>][description]"><?php echo esc_textarea( get_post_meta( $post->ID, '_rank_pro_seo_description', true ) ); ?></textarea></td>
						<td><input type="text" name="rank_pro_seo_rows[<?php echo esc_attr( (string) $post->ID ); ?>][keyword]" value="<?php echo esc_attr( implode( ', ', $keywords ) ); ?>" /></td>
						<td><select name="rank_pro_seo_rows[<?php echo esc_attr( (string) $post->ID ); ?>][robots]"><option value="index"><?php esc_html_e( 'Index', 'rank-pro-seo' ); ?></option><option value="noindex"><?php esc_html_e( 'Noindex', 'rank-pro-seo' ); ?></option></select></td>
						<td><input type="url" name="rank_pro_seo_rows[<?php echo esc_attr( (string) $post->ID ); ?>][canonical]" value="<?php echo esc_attr( get_post_meta( $post->ID, '_rank_pro_seo_canonical', true ) ); ?>" /></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Save Bulk SEO Data', 'rank-pro-seo' ) ); ?>
		</form>
		<?php
	}
}
