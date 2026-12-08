<?php
/**
 * Editor meta box and list column: the FAQ of a page or a custom post type item.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the meta box on the editor of pages and custom post types.
 */
function simple_llmo_add_meta_box() {
	add_meta_box(
		'simple-llmo',
		__( 'Simple LLMO', 'astrowave-simple-llmo' ),
		'simple_llmo_render_meta_box',
		simple_llmo_faq_post_types(),
		'normal',
		'default'
	);
}
add_action( 'add_meta_boxes', 'simple_llmo_add_meta_box' );

/**
 * Loads the small script that adds and removes FAQ rows.
 *
 * @param string $hook Current admin page.
 */
function simple_llmo_enqueue_meta_box_script( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, simple_llmo_faq_post_types(), true ) ) {
		return;
	}
	wp_enqueue_script(
		'simple-llmo-metabox',
		plugins_url( 'assets/metabox.js', SIMPLE_LLMO_FILE ),
		array(),
		SIMPLE_LLMO_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'simple_llmo_enqueue_meta_box_script' );

/**
 * Prints one FAQ row.
 *
 * @param string $question Question text.
 * @param string $answer   Answer text.
 */
function simple_llmo_render_faq_row( $question = '', $answer = '' ) {
	?>
	<div class="simple-llmo-faq-row" style="margin: 0 0 16px; padding: 12px; border: 1px solid #c3c4c7;">
		<p style="margin-top: 0;">
			<label>
				<?php esc_html_e( 'Question', 'astrowave-simple-llmo' ); ?><br>
				<input type="text" name="simple_llmo_faq[q][]" value="<?php echo esc_attr( $question ); ?>" class="widefat">
			</label>
		</p>
		<p>
			<label>
				<?php esc_html_e( 'Answer', 'astrowave-simple-llmo' ); ?><br>
				<textarea name="simple_llmo_faq[a][]" rows="3" class="widefat"><?php echo esc_textarea( $answer ); ?></textarea>
			</label>
		</p>
		<p style="margin-bottom: 0;">
			<button type="button" class="button-link button-link-delete simple-llmo-faq-remove"><?php esc_html_e( 'Remove this question', 'astrowave-simple-llmo' ); ?></button>
		</p>
	</div>
	<?php
}

/**
 * Renders the meta box.
 *
 * @param WP_Post $post Page being edited.
 */
function simple_llmo_render_meta_box( $post ) {
	$hidden = simple_llmo_is_faq_hidden( $post->ID );
	$items  = simple_llmo_get_faq( $post->ID );
	$title  = simple_llmo_get_faq_title( $post->ID );

	wp_nonce_field( 'simple_llmo_save_meta_' . $post->ID, 'simple_llmo_meta_nonce' );
	?>
	<h3 style="margin-bottom: 4px;"><?php esc_html_e( 'FAQ', 'astrowave-simple-llmo' ); ?></h3>
	<p class="description" style="margin-bottom: 12px;">
		<?php esc_html_e( 'The questions and answers are shown at the end of the page automatically. To show them somewhere else, put the shortcode [simple_llmo_faq] there. Plain text only.', 'astrowave-simple-llmo' ); ?>
	</p>

	<p>
		<label>
			<input type="checkbox" name="simple_llmo_faq_hidden" value="1" <?php checked( $hidden ); ?>>
			<?php esc_html_e( 'Hide the FAQ for now (on the page and in the structured data)', 'astrowave-simple-llmo' ); ?>
		</label>
	</p>

	<p>
		<label for="simple-llmo-faq-title"><?php esc_html_e( 'FAQ title', 'astrowave-simple-llmo' ); ?></label><br>
		<input type="text" id="simple-llmo-faq-title" name="simple_llmo_faq_title" value="<?php echo esc_attr( $title ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'e.g. Frequently asked questions', 'astrowave-simple-llmo' ); ?>">
		<span class="description"><?php esc_html_e( 'Shown as a heading above the questions. If empty, no heading is shown.', 'astrowave-simple-llmo' ); ?></span>
	</p>

	<div id="simple-llmo-faq-rows">
		<?php
		foreach ( $items as $item ) {
			simple_llmo_render_faq_row( $item['q'], $item['a'] );
		}
		// One empty row so a question can be added without JavaScript.
		simple_llmo_render_faq_row();
		?>
	</div>

	<template id="simple-llmo-faq-template">
		<?php simple_llmo_render_faq_row(); ?>
	</template>

	<p>
		<button type="button" class="button" id="simple-llmo-faq-add"><?php esc_html_e( 'Add a question', 'astrowave-simple-llmo' ); ?></button>
	</p>
	<?php
}

/**
 * Saves the meta box.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post being saved.
 */
function simple_llmo_save_meta_box( $post_id, $post ) {
	if ( ! in_array( $post->post_type, simple_llmo_faq_post_types(), true ) ) {
		return;
	}
	if ( ! isset( $_POST['simple_llmo_meta_nonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['simple_llmo_meta_nonce'] ) ), 'simple_llmo_save_meta_' . $post_id ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( ! empty( $_POST['simple_llmo_faq_hidden'] ) ) {
		update_post_meta( $post_id, '_simple_llmo_faq_hidden', '1' );
	} else {
		delete_post_meta( $post_id, '_simple_llmo_faq_hidden' );
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized in the loop below.
	$raw       = isset( $_POST['simple_llmo_faq'] ) && is_array( $_POST['simple_llmo_faq'] ) ? wp_unslash( $_POST['simple_llmo_faq'] ) : array();
	$questions = isset( $raw['q'] ) && is_array( $raw['q'] ) ? array_values( $raw['q'] ) : array();
	$answers   = isset( $raw['a'] ) && is_array( $raw['a'] ) ? array_values( $raw['a'] ) : array();

	$items = array();
	foreach ( $questions as $index => $question ) {
		if ( ! is_string( $question ) || ! isset( $answers[ $index ] ) || ! is_string( $answers[ $index ] ) ) {
			continue;
		}
		$question = sanitize_text_field( $question );
		$answer   = trim( sanitize_textarea_field( $answers[ $index ] ) );
		if ( '' === $question || '' === $answer ) {
			continue;
		}
		$items[] = array(
			'q' => $question,
			'a' => $answer,
		);
	}

	if ( $items ) {
		update_post_meta( $post_id, '_simple_llmo_faq', wp_slash( $items ) );
	} else {
		delete_post_meta( $post_id, '_simple_llmo_faq' );
	}

	$title = isset( $_POST['simple_llmo_faq_title'] ) ? sanitize_text_field( wp_unslash( $_POST['simple_llmo_faq_title'] ) ) : '';
	if ( '' !== $title ) {
		update_post_meta( $post_id, '_simple_llmo_faq_title', wp_slash( $title ) );
	} else {
		delete_post_meta( $post_id, '_simple_llmo_faq_title' );
	}
}
add_action( 'save_post', 'simple_llmo_save_meta_box', 10, 2 );

/**
 * Prints the FAQ summary of a post: "2 questions", "(hidden)" when hidden, or a dash.
 * Used in the Pages tab and in the FAQ column of the list screens.
 *
 * @param int $post_id Post ID.
 */
function simple_llmo_print_faq_summary( $post_id ) {
	$count = count( simple_llmo_get_faq( $post_id ) );
	if ( ! $count ) {
		echo '<span aria-hidden="true">—</span>';
		return;
	}
	/* translators: %d: number of questions. */
	echo esc_html( sprintf( _n( '%d question', '%d questions', $count, 'astrowave-simple-llmo' ), $count ) );
	if ( simple_llmo_is_faq_hidden( $post_id ) ) {
		echo ' <span class="post-state">' . esc_html__( '(hidden)', 'astrowave-simple-llmo' ) . '</span>';
	}
}

/**
 * Adds the FAQ column to the list screens of pages and custom post types.
 * Uses the list screen WordPress already has, so paging and search work as usual.
 */
function simple_llmo_add_faq_columns() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, simple_llmo_faq_post_types(), true ) ) {
		return;
	}
	add_filter( 'manage_' . $screen->post_type . '_posts_columns', 'simple_llmo_faq_column' );
	add_action( 'manage_' . $screen->post_type . '_posts_custom_column', 'simple_llmo_faq_column_content', 10, 2 );
}
add_action( 'load-edit.php', 'simple_llmo_add_faq_columns' );

/**
 * Inserts the FAQ column before the date column.
 *
 * @param array<string, string> $columns List columns.
 * @return array<string, string>
 */
function simple_llmo_faq_column( $columns ) {
	$result = array();
	foreach ( $columns as $key => $label ) {
		if ( 'date' === $key ) {
			$result['simple_llmo_faq'] = __( 'FAQ', 'astrowave-simple-llmo' );
		}
		$result[ $key ] = $label;
	}
	if ( ! isset( $result['simple_llmo_faq'] ) ) {
		$result['simple_llmo_faq'] = __( 'FAQ', 'astrowave-simple-llmo' );
	}
	return $result;
}

/**
 * Prints the FAQ column cell.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function simple_llmo_faq_column_content( $column, $post_id ) {
	if ( 'simple_llmo_faq' === $column ) {
		simple_llmo_print_faq_summary( (int) $post_id );
	}
}
