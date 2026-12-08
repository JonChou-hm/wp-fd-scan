<?php
/**
 * Classic meta box for timeline item fields.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes', 'evrt_add_meta_box' );
add_action( 'save_post_evrt_item', 'evrt_save_meta_box', 10, 2 );

/**
 * Registers the item details meta box.
 *
 * @return void
 */
function evrt_add_meta_box() {
	add_meta_box(
		'evrt_item_details',
		__( 'Item Details', 'evaficy-roadmap-timeline' ),
		'evrt_render_meta_box',
		'evrt_item',
		'normal',
		'high'
	);
}

/**
 * Outputs the meta box fields.
 *
 * @param WP_Post $post Current post.
 * @return void
 */
function evrt_render_meta_box( $post ) {
	wp_nonce_field( 'evrt_save_item', 'evrt_item_nonce' );

	$start  = get_post_meta( $post->ID, '_evrt_start_date', true );
	$end    = get_post_meta( $post->ID, '_evrt_end_date', true );
	$status = get_post_meta( $post->ID, '_evrt_status', true );
	$color  = get_post_meta( $post->ID, '_evrt_color', true );
	$icon   = get_post_meta( $post->ID, '_evrt_icon', true );
	?>
	<p>
		<label for="evrt_start_date"><strong><?php esc_html_e( 'Start date', 'evaficy-roadmap-timeline' ); ?></strong></label><br>
		<input type="date" id="evrt_start_date" name="evrt_start_date" value="<?php echo esc_attr( $start ); ?>" required>
	</p>
	<p>
		<label for="evrt_end_date"><strong><?php esc_html_e( 'End date (optional)', 'evaficy-roadmap-timeline' ); ?></strong></label><br>
		<input type="date" id="evrt_end_date" name="evrt_end_date" value="<?php echo esc_attr( $end ); ?>">
	</p>
	<p>
		<label for="evrt_status"><strong><?php esc_html_e( 'Status', 'evaficy-roadmap-timeline' ); ?></strong></label><br>
		<select id="evrt_status" name="evrt_status">
			<?php foreach ( evrt_get_statuses() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="evrt_color"><strong><?php esc_html_e( 'Color', 'evaficy-roadmap-timeline' ); ?></strong></label><br>
		<input type="color" id="evrt_color" name="evrt_color" value="<?php echo esc_attr( $color ? $color : '#1976d2' ); ?>">
	</p>
	<p>
		<label for="evrt_icon"><strong><?php esc_html_e( 'Icon (emoji or short text, optional)', 'evaficy-roadmap-timeline' ); ?></strong></label><br>
		<input type="text" id="evrt_icon" name="evrt_icon" value="<?php echo esc_attr( $icon ); ?>" maxlength="8">
	</p>
	<?php
}

/**
 * Validates and saves the meta box fields.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function evrt_save_meta_box( $post_id ) {
	if ( ! isset( $_POST['evrt_item_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['evrt_item_nonce'] ) ), 'evrt_save_item' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$date_pattern = '/^\d{4}-\d{2}-\d{2}$/';

	$start = isset( $_POST['evrt_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['evrt_start_date'] ) ) : '';
	$end   = isset( $_POST['evrt_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['evrt_end_date'] ) ) : '';

	update_post_meta( $post_id, '_evrt_start_date', preg_match( $date_pattern, $start ) ? $start : '' );
	update_post_meta( $post_id, '_evrt_end_date', preg_match( $date_pattern, $end ) ? $end : '' );

	$status   = isset( $_POST['evrt_status'] ) ? sanitize_key( wp_unslash( $_POST['evrt_status'] ) ) : '';
	$statuses = array_keys( evrt_get_statuses() );
	update_post_meta( $post_id, '_evrt_status', in_array( $status, $statuses, true ) ? $status : 'planned' );

	$color = isset( $_POST['evrt_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['evrt_color'] ) ) : '';
	update_post_meta( $post_id, '_evrt_color', $color ? $color : '' );

	$icon = isset( $_POST['evrt_icon'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['evrt_icon'] ) ), 0, 8 ) : '';
	update_post_meta( $post_id, '_evrt_icon', $icon );
}
