<?php
/**
 * List edit screen built with native WordPress meta boxes.
 *
 * One meta box per section (Posts, Columns, Images, Content, Meta, More
 * settings). Values are saved to the same `wpsp_` post meta keys that WP Show
 * Posts used. When the original plugin is active, its own edit screen is used
 * instead and these boxes are not added (so the two never save over each other).
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Public post types that a list can show (meta key => label).
 *
 * @return array
 */
function postshelf_post_type_choices() {
	$choices = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
		if ( ! in_array( $type->name, array( 'wp_show_posts', 'attachment' ), true ) ) {
			$choices[ $type->name ] = $type->labels->singular_name . ' (' . $type->name . ')';
		}
	}
	return $choices;
}

/**
 * Description of every field, grouped by section. Used to draw and to save.
 *
 * @return array
 */
function postshelf_get_fields() {
	$locations = array(
		'below-title' => __( 'Below title', 'postshelf' ),
		'below-post'  => __( 'Below post', 'postshelf' ),
	);

	return array(
		'posts'   => array(
			'title'  => __( 'Posts', 'postshelf' ),
			'fields' => array(
				'wpsp_post_type'      => array( 'type' => 'select', 'label' => __( 'Post type', 'postshelf' ), 'choices' => postshelf_post_type_choices() ),
				'wpsp_taxonomy'       => array( 'type' => 'taxonomy', 'label' => __( 'Taxonomy', 'postshelf' ) ),
				'wpsp_tax_term'       => array( 'type' => 'terms', 'label' => __( 'Terms', 'postshelf' ) ),
				'wpsp_posts_per_page' => array( 'type' => 'number', 'label' => __( 'Posts per page', 'postshelf' ), 'min' => null, 'desc' => __( 'Use -1 to show all posts.', 'postshelf' ) ),
				'wpsp_pagination'     => array( 'type' => 'checkbox', 'label' => __( 'Pagination', 'postshelf' ), 'desc' => __( 'Only use pagination if this list is the only thing in the content area, to avoid duplicate content.', 'postshelf' ) ),
			),
		),
		'columns' => array(
			'title'  => __( 'Columns', 'postshelf' ),
			'fields' => array(
				'wpsp_columns'        => array(
					'type'    => 'select',
					'label'   => __( 'Columns', 'postshelf' ),
					'choices' => array( 'col-12' => '1', 'col-6' => '2', 'col-4' => '3', 'col-3' => '4', 'col-20' => '5' ),
				),
				'wpsp_columns_gutter' => array( 'type' => 'text', 'label' => __( 'Columns gutter', 'postshelf' ), 'desc' => __( 'Any CSS length, e.g. 2em or 20px.', 'postshelf' ) ),
			),
		),
		'images'  => array(
			'title'  => __( 'Images', 'postshelf' ),
			'fields' => array(
				'wpsp_image'           => array( 'type' => 'checkbox', 'label' => __( 'Show featured images', 'postshelf' ) ),
				'wpsp_image_width'     => array( 'type' => 'number', 'label' => __( 'Image width (px)', 'postshelf' ), 'min' => 0 ),
				'wpsp_image_height'    => array( 'type' => 'number', 'label' => __( 'Image height (px)', 'postshelf' ), 'min' => 0 ),
				'wpsp_image_alignment' => array(
					'type'    => 'select',
					'label'   => __( 'Image alignment', 'postshelf' ),
					'choices' => array( 'left' => __( 'Left', 'postshelf' ), 'center' => __( 'Center', 'postshelf' ), 'right' => __( 'Right', 'postshelf' ) ),
				),
				'wpsp_image_location'  => array(
					'type'    => 'select',
					'label'   => __( 'Image location', 'postshelf' ),
					'choices' => array( 'below-title' => __( 'Below title', 'postshelf' ), 'above-title' => __( 'Above title', 'postshelf' ) ),
				),
			),
		),
		'content' => array(
			'title'  => __( 'Content', 'postshelf' ),
			'fields' => array(
				'wpsp_content_type'    => array(
					'type'    => 'select',
					'label'   => __( 'Content type', 'postshelf' ),
					'choices' => array( 'excerpt' => __( 'Excerpt', 'postshelf' ), 'full' => __( 'Full', 'postshelf' ), 'none' => __( 'None', 'postshelf' ) ),
				),
				'wpsp_excerpt_length'  => array( 'type' => 'number', 'label' => __( 'Excerpt length (words)', 'postshelf' ), 'min' => 0 ),
				'wpsp_include_title'   => array( 'type' => 'checkbox', 'label' => __( 'Include title', 'postshelf' ) ),
				'wpsp_title_element'   => array(
					'type'    => 'select',
					'label'   => __( 'Title element', 'postshelf' ),
					'choices' => array( 'p' => 'p', 'span' => 'span', 'h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5' ),
				),
				'wpsp_read_more_text'  => array( 'type' => 'text', 'html' => true, 'label' => __( 'Read more text', 'postshelf' ), 'desc' => __( 'Leave empty to hide the button.', 'postshelf' ) ),
				'wpsp_read_more_class' => array( 'type' => 'text', 'classes' => true, 'label' => __( 'Read more button class', 'postshelf' ) ),
			),
		),
		'meta'    => array(
			'title'  => __( 'Meta', 'postshelf' ),
			'fields' => array(
				'wpsp_include_author'    => array( 'type' => 'checkbox', 'label' => __( 'Include author', 'postshelf' ) ),
				'wpsp_author_location'   => array( 'type' => 'select', 'label' => __( 'Author location', 'postshelf' ), 'choices' => $locations ),
				'wpsp_include_date'      => array( 'type' => 'checkbox', 'label' => __( 'Include date', 'postshelf' ) ),
				'wpsp_date_location'     => array( 'type' => 'select', 'label' => __( 'Date location', 'postshelf' ), 'choices' => $locations ),
				'wpsp_include_terms'     => array( 'type' => 'checkbox', 'label' => __( 'Include terms', 'postshelf' ) ),
				'wpsp_terms_location'    => array( 'type' => 'select', 'label' => __( 'Terms location', 'postshelf' ), 'choices' => $locations ),
				'wpsp_include_comments'  => array( 'type' => 'checkbox', 'label' => __( 'Include comments link', 'postshelf' ) ),
				'wpsp_comments_location' => array( 'type' => 'select', 'label' => __( 'Comments link location', 'postshelf' ), 'choices' => $locations ),
			),
		),
		'more'    => array(
			'title'  => __( 'More settings', 'postshelf' ),
			'fields' => array(
				'wpsp_author'              => array( 'type' => 'number', 'label' => __( 'Author ID', 'postshelf' ), 'min' => 0 ),
				'wpsp_exclude_current'     => array( 'type' => 'checkbox', 'label' => __( 'Exclude current post', 'postshelf' ) ),
				'wpsp_post_id'             => array( 'type' => 'text', 'ids' => true, 'label' => __( 'Post IDs', 'postshelf' ), 'desc' => __( 'Comma separated, e.g. 12, 34', 'postshelf' ) ),
				'wpsp_exclude_post_id'     => array( 'type' => 'text', 'ids' => true, 'label' => __( 'Exclude post IDs', 'postshelf' ), 'desc' => __( 'Comma separated.', 'postshelf' ) ),
				'wpsp_ignore_sticky_posts' => array( 'type' => 'checkbox', 'label' => __( 'Ignore sticky posts', 'postshelf' ) ),
				'wpsp_offset'              => array( 'type' => 'number', 'label' => __( 'Offset', 'postshelf' ), 'min' => 0 ),
				'wpsp_order'               => array(
					'type'    => 'select',
					'label'   => __( 'Order', 'postshelf' ),
					'choices' => array( 'DESC' => __( 'Descending', 'postshelf' ), 'ASC' => __( 'Ascending', 'postshelf' ) ),
				),
				'wpsp_orderby'             => array(
					'type'    => 'select',
					'label'   => __( 'Order by', 'postshelf' ),
					'choices' => array(
						'none'          => __( 'No order', 'postshelf' ),
						'ID'            => __( 'ID', 'postshelf' ),
						'author'        => __( 'Author', 'postshelf' ),
						'title'         => __( 'Title', 'postshelf' ),
						'name'          => __( 'Slug', 'postshelf' ),
						'type'          => __( 'Post type', 'postshelf' ),
						'date'          => __( 'Date', 'postshelf' ),
						'modified'      => __( 'Modified', 'postshelf' ),
						'parent'        => __( 'Parent', 'postshelf' ),
						'rand'          => __( 'Random', 'postshelf' ),
						'comment_count' => __( 'Comment count', 'postshelf' ),
					),
				),
				'wpsp_post_status'         => array(
					'type'    => 'select',
					'label'   => __( 'Status', 'postshelf' ),
					'choices' => array(
						'publish'    => __( 'Published', 'postshelf' ),
						'pending'    => __( 'Pending', 'postshelf' ),
						'draft'      => __( 'Draft', 'postshelf' ),
						'auto-draft' => __( 'Auto draft', 'postshelf' ),
						'future'     => __( 'Future', 'postshelf' ),
						'private'    => __( 'Private', 'postshelf' ),
						'inherit'    => __( 'Inherit', 'postshelf' ),
						'trash'      => __( 'Trash', 'postshelf' ),
						'any'        => __( 'Any', 'postshelf' ),
					),
					'desc'    => __( 'Visitors who cannot read private posts always see published posts only.', 'postshelf' ),
				),
				'wpsp_meta_key'            => array( 'type' => 'text', 'label' => __( 'Meta key', 'postshelf' ) ),
				'wpsp_meta_value'          => array( 'type' => 'text', 'label' => __( 'Meta value', 'postshelf' ) ),
				'wpsp_tax_operator'        => array(
					'type'    => 'select',
					'label'   => __( 'Tax operator', 'postshelf' ),
					'choices' => array( 'IN' => 'IN', 'NOT IN' => 'NOT IN', 'AND' => 'AND' ),
				),
				'wpsp_no_results'          => array( 'type' => 'text', 'html' => true, 'label' => __( 'No results message', 'postshelf' ) ),
			),
		),
	);
}

add_action( 'add_meta_boxes_wp_show_posts', 'postshelf_add_meta_boxes' );
/**
 * Add the section meta boxes and the "Usage" box to the list edit screen.
 */
function postshelf_add_meta_boxes() {
	if ( postshelf_original_active() ) {
		return;
	}

	foreach ( postshelf_get_fields() as $section_id => $section ) {
		add_meta_box( 'postshelf_' . $section_id, $section['title'], 'postshelf_render_section', 'wp_show_posts', 'normal', 'high', array( 'section' => $section_id ) );
	}
	add_meta_box( 'postshelf_usage', __( 'Usage', 'postshelf' ), 'postshelf_render_usage_box', 'wp_show_posts', 'side', 'default' );
}

/**
 * Current value of a field for the edit screen. New lists show the defaults.
 *
 * @param WP_Post $post     List post.
 * @param string  $meta_key Meta key.
 * @return mixed
 */
function postshelf_field_value( $post, $meta_key ) {
	if ( 'auto-draft' === $post->post_status ) {
		$defaults = postshelf_get_defaults();
		return isset( $defaults[ $meta_key ] ) ? $defaults[ $meta_key ] : '';
	}

	// Same "raw meta, no default" rule as the front end for these four keys.
	if ( in_array( $meta_key, array( 'wpsp_include_title', 'wpsp_image', 'wpsp_include_date', 'wpsp_include_comments' ), true ) ) {
		return get_post_meta( $post->ID, $meta_key, true );
	}

	return postshelf_get_setting( $post->ID, $meta_key );
}

/**
 * Draw one section meta box as a standard WordPress form table.
 *
 * @param WP_Post $post List post.
 * @param array   $box  Meta box arguments.
 */
function postshelf_render_section( $post, $box ) {
	$fields = postshelf_get_fields();
	$id     = $box['args']['section'];

	if ( 'posts' === $id ) {
		wp_nonce_field( 'postshelf_save_list', 'postshelf_nonce' );
	}

	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $fields[ $id ]['fields'] as $meta_key => $field ) {
		$value = postshelf_field_value( $post, $meta_key );
		$html  = 'postshelf-' . str_replace( '_', '-', $meta_key );

		echo '<tr><th scope="row"><label for="' . esc_attr( $html ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
		postshelf_render_field( $post, $meta_key, $field, $value, $html );
		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * Draw one form control.
 *
 * @param WP_Post $post     List post.
 * @param string  $meta_key Meta key (also the input name).
 * @param array   $field    Field description.
 * @param mixed   $value    Current value.
 * @param string  $html_id  HTML id.
 */
function postshelf_render_field( $post, $meta_key, $field, $value, $html_id ) {
	$name = 'postshelf[' . $meta_key . ']';

	switch ( $field['type'] ) {
		case 'checkbox':
			printf( '<input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s>', esc_attr( $html_id ), esc_attr( $name ), checked( wp_validate_boolean( $value ), true, false ) );
			break;

		case 'number':
			// Unsigned fields show what the list really uses (the original applied absint), so the form never blocks saving.
			if ( null !== $field['min'] && is_numeric( $value ) ) {
				$value = absint( $value );
			}
			printf(
				'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s"%4$s step="1">',
				esc_attr( $html_id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				null !== $field['min'] ? ' min="' . (int) $field['min'] . '"' : ''
			);
			break;

		case 'text':
			printf( '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $html_id ), esc_attr( $name ), esc_attr( (string) $value ) );
			break;

		case 'select':
			$choices = $field['choices'];
			if ( '' === (string) $value && ! isset( $choices[''] ) ) {
				// An empty saved value is shown (and rendered) as the default, so pre-select that.
				$defaults = postshelf_get_defaults();
				$value    = isset( $defaults[ $meta_key ] ) ? $defaults[ $meta_key ] : '';
			}
			if ( '' !== (string) $value && ! isset( $choices[ $value ] ) ) {
				$choices[ $value ] = $value; // Keep a saved value we do not know about.
			}
			postshelf_render_select( $html_id, $name, $choices, $value );
			break;

		case 'taxonomy':
			$post_type = postshelf_field_value( $post, 'wpsp_post_type' );
			$choices   = array( '' => __( '— None —', 'postshelf' ) );
			foreach ( get_object_taxonomies( (string) $post_type, 'objects' ) as $tax ) {
				$choices[ $tax->name ] = $tax->labels->singular_name . ' (' . $tax->name . ')';
			}
			if ( '' !== (string) $value && ! isset( $choices[ $value ] ) ) {
				$choices[ $value ] = $value;
			}
			postshelf_render_select( $html_id, $name, $choices, $value );
			echo '<p class="description">' . esc_html__( 'After changing the post type, save the list to refresh this choice.', 'postshelf' ) . '</p>';
			break;

		case 'terms':
			postshelf_render_terms( $post, $name, $value );
			break;
	}
}

/**
 * Draw a <select>.
 *
 * @param string $html_id HTML id.
 * @param string $name    Input name.
 * @param array  $choices Value => label.
 * @param mixed  $value   Selected value.
 */
function postshelf_render_select( $html_id, $name, $choices, $value ) {
	printf( '<select id="%1$s" name="%2$s">', esc_attr( $html_id ), esc_attr( $name ) );
	foreach ( $choices as $key => $label ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( (string) $value, (string) $key, false ), esc_html( $label ) );
	}
	echo '</select>';
}

/**
 * Draw the term checkboxes for the saved taxonomy, keeping saved terms that
 * are not in the list (for example empty terms).
 *
 * @param WP_Post      $post  List post.
 * @param string       $name  Input name.
 * @param array|string $value Saved terms.
 */
function postshelf_render_terms( $post, $name, $value ) {
	$taxonomy = (string) postshelf_field_value( $post, 'wpsp_taxonomy' );
	$saved    = is_array( $value ) ? $value : array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );

	if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
		// Keep saved terms when their taxonomy is not registered right now (e.g. its plugin is off),
		// so saving the list does not change what it shows.
		foreach ( $saved as $slug ) {
			printf( '<input type="hidden" name="%1$s[]" value="%2$s">', esc_attr( $name ), esc_attr( $slug ) );
		}
		echo '<p class="description">' . esc_html__( 'Choose a taxonomy and save the list to pick terms.', 'postshelf' ) . '</p>';
		return;
	}

	$choices = array( 'current' => __( 'Terms of the post being viewed (current)', 'postshelf' ) );
	$terms   = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 300,
		)
	);
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$choices[ $term->slug ] = $term->name . ' (' . $term->slug . ')';
		}
	}
	foreach ( $saved as $slug ) {
		if ( ! isset( $choices[ $slug ] ) ) {
			$choices[ $slug ] = $slug;
		}
	}

	echo '<fieldset style="max-height:16em;overflow:auto">';
	foreach ( $choices as $slug => $label ) {
		printf(
			'<label style="display:block"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
			esc_attr( $name ),
			esc_attr( $slug ),
			checked( in_array( (string) $slug, $saved, true ), true, false ),
			esc_html( $label )
		);
	}
	echo '</fieldset><p class="description">' . esc_html__( 'Leave all unchecked to show posts from every term.', 'postshelf' ) . '</p>';
}

/**
 * Side box with the shortcode, block and PHP usage.
 *
 * @param WP_Post $post List post.
 */
function postshelf_render_usage_box( $post ) {
	if ( 'auto-draft' === $post->post_status ) {
		echo '<p>' . esc_html__( 'Publish the list to get its shortcode.', 'postshelf' ) . '</p>';
		return;
	}
	$id = (int) $post->ID;
	echo '<p><strong>' . esc_html__( 'Shortcode', 'postshelf' ) . '</strong></p>';
	echo '<input type="text" class="widefat" readonly onfocus="this.select()" value="' . esc_attr( '[postshelf id="' . $id . '"]' ) . '">';
	echo '<p class="description">' . esc_html( sprintf( /* translators: %s: legacy shortcode. */ __( 'The old shortcode %s keeps working too.', 'postshelf' ), '[wp_show_posts id="' . $id . '"]' ) ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Block', 'postshelf' ) . '</strong><br>' . esc_html__( 'Add the "PostShelf list" block and choose this list.', 'postshelf' ) . '</p>';
	echo '<p><strong>' . esc_html__( 'PHP', 'postshelf' ) . '</strong></p>';
	echo '<input type="text" class="widefat" readonly onfocus="this.select()" value="' . esc_attr( "<?php if ( function_exists( 'postshelf_display' ) ) { postshelf_display( {$id} ); } ?>" ) . '">';
}

add_action( 'save_post_wp_show_posts', 'postshelf_save_list', 10, 2 );
/**
 * Save the list settings to `wpsp_` post meta.
 *
 * Same storage rules as the original: an empty/unchecked value deletes the
 * meta row (so the default applies), terms are stored as one array.
 *
 * @param int     $post_id List ID.
 * @param WP_Post $post    List post.
 */
function postshelf_save_list( $post_id, $post ) {
	if ( postshelf_original_active() || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['postshelf_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['postshelf_nonce'] ) ), 'postshelf_save_list' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
	$input = isset( $_POST['postshelf'] ) && is_array( $_POST['postshelf'] ) ? wp_unslash( $_POST['postshelf'] ) : array();

	foreach ( postshelf_get_fields() as $section ) {
		foreach ( $section['fields'] as $meta_key => $field ) {
			$raw   = isset( $input[ $meta_key ] ) ? $input[ $meta_key ] : '';
			$value = postshelf_sanitize_field( $field, $raw, get_post_meta( $post_id, $meta_key, true ) );

			if ( '' === $value || array() === $value ) {
				// Keep an existing empty row (e.g. excerpt length 0, empty "no results" text, taxonomy "none"):
				// for those settings an empty saved value means something else than the default.
				if ( ! metadata_exists( 'post', $post_id, $meta_key ) || ! postshelf_is_empty_value( get_post_meta( $post_id, $meta_key, true ) ) ) {
					delete_post_meta( $post_id, $meta_key );
				}
			} else {
				update_post_meta( $post_id, $meta_key, $value );
			}
		}
	}
}

/**
 * Is a saved setting value "empty" ('' , '0', 0, false, an empty array or `array( '' )`)?
 *
 * @param mixed $value Saved value.
 * @return bool
 */
function postshelf_is_empty_value( $value ) {
	if ( is_array( $value ) ) {
		return ! array_filter(
			$value,
			function ( $item ) {
				return ! is_scalar( $item ) || '' !== (string) $item;
			}
		);
	}
	return in_array( (string) $value, array( '', '0' ), true );
}

/**
 * Sanitize one posted field. Returns '' (or an empty array) for "no value".
 *
 * @param array $field   Field description.
 * @param mixed $raw     Posted value.
 * @param mixed $current Value saved now (a saved select value stays allowed).
 * @return string|int|array
 */
function postshelf_sanitize_field( $field, $raw, $current = '' ) {
	switch ( $field['type'] ) {
		case 'checkbox':
			return '' !== $raw ? '1' : '';

		case 'number':
			if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
				return '';
			}
			// Posts per page is signed like in the original (-1 = all; WordPress treats other negatives as positive).
			$number = null === $field['min'] ? intval( $raw ) : absint( $raw );
			return 0 === $number ? '' : $number;

		case 'text':
			if ( ! is_scalar( $raw ) ) {
				return '';
			}
			if ( ! empty( $field['html'] ) ) {
				return trim( wp_kses_post( (string) $raw ) );
			}
			if ( ! empty( $field['classes'] ) ) {
				return implode( ' ', postshelf_sanitize_classes( (string) $raw ) );
			}
			if ( ! empty( $field['ids'] ) ) {
				$ids = implode( ', ', array_filter( array_map( 'absint', explode( ',', (string) $raw ) ) ) );
				// Text without any valid ID is kept as typed: the list keeps showing what it showed before.
				return '' !== $ids ? $ids : sanitize_text_field( (string) $raw );
			}
			return sanitize_text_field( (string) $raw );

		case 'select':
			$raw = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
			return ( isset( $field['choices'][ $raw ] ) || ( is_scalar( $current ) && $raw === (string) $current ) ) ? $raw : '';

		case 'taxonomy':
			$raw = is_scalar( $raw ) ? sanitize_key( $raw ) : '';
			return ( '' === $raw || taxonomy_exists( $raw ) || ( is_scalar( $current ) && $raw === (string) $current ) ) ? $raw : '';

		case 'terms':
			return is_array( $raw ) ? array_values( array_unique( array_filter( array_map( 'sanitize_title', $raw ) ) ) ) : array();
	}

	return '';
}

add_filter( 'manage_wp_show_posts_posts_columns', 'postshelf_admin_columns' );
/**
 * Add a "Shortcode" column to the list of lists.
 *
 * @param array $columns Columns.
 * @return array
 */
function postshelf_admin_columns( $columns ) {
	$columns['postshelf_shortcode'] = __( 'Shortcode', 'postshelf' );
	return $columns;
}

add_action( 'manage_wp_show_posts_posts_custom_column', 'postshelf_admin_column_content', 10, 2 );
/**
 * Print the "Shortcode" column.
 *
 * @param string $column  Column key.
 * @param int    $post_id List ID.
 */
function postshelf_admin_column_content( $column, $post_id ) {
	if ( 'postshelf_shortcode' === $column ) {
		echo '<code>' . esc_html( '[postshelf id="' . absint( $post_id ) . '"]' ) . '</code>';
	}
}
