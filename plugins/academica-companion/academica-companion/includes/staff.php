<?php
/**
 * School Kit: Staff directory.
 *
 * Staff post type, departments, contact meta and the grouped, searchable
 * directory used by the /staff/ archive and the Staff Directory block.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff meta fields and their sanitizers.
 *
 * @return array Meta key => sanitize callback or meta arguments.
 */
function academica_school_kit_staff_fields() {
	$fields = array(
		'_academica_staff_role'         => 'sanitize_text_field',
		'_academica_staff_email'        => 'sanitize_email',
		'_academica_staff_phone'        => 'academica_school_kit_sanitize_phone',
		'_academica_staff_office_hours' => 'sanitize_text_field',
	);

	/**
	 * Filters the person (staff) meta fields.
	 *
	 * Fields added here are registered as post meta (shown in REST, editable by
	 * users who can edit the person) and saved from the Contact details form as
	 * `academica_person[<key without the _academica_staff_ prefix>]`. A field the
	 * form doesn't post keeps its value.
	 *
	 * Meta is registered on `init` at priority 60, so add the filter before
	 * then: at file load, on `plugins_loaded` or on academica_companion_loaded.
	 *
	 * @since 1.1.0
	 *
	 * Each value is a sanitize callback (registered as a string) or an array
	 * of register_post_meta() arguments: type (string, boolean, integer or
	 * number), sanitize_callback and default.
	 *
	 * @param array $fields Meta key => sanitize callback or meta arguments.
	 */
	return (array) apply_filters( 'academica_school_kit_staff_fields', $fields );
}

/**
 * Post types that share the Department taxonomy.
 *
 * People always come first: the theme's and Companion's breadcrumbs link a
 * department to the archive of the taxonomy's first post type.
 *
 * @return string[]
 */
function academica_school_kit_department_object_types() {
	/**
	 * Filters the post types that share the Department taxonomy
	 * (`academica_department`), so other post types use the same list of
	 * departments as people. `/department/<slug>/` stays the people
	 * directory; filter another post type's archive with
	 * `?academica_department=<slug>`.
	 *
	 * @since 1.1.0
	 *
	 * @param string[] $post_types Post type names. Default array( 'academica_person' ).
	 */
	$post_types = (array) apply_filters( 'academica_school_kit_department_object_types', array( 'academica_person' ) );

	return array_values( array_unique( array_merge( array( 'academica_person' ), array_filter( $post_types, 'is_string' ) ) ) );
}

/**
 * Keep digits, spaces and common phone punctuation.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function academica_school_kit_sanitize_phone( $value ) {
	return trim( preg_replace( '/[^0-9+()\-.\s]/', '', sanitize_text_field( (string) $value ) ) );
}

/**
 * Register the Staff post type and Department taxonomy.
 */
function academica_school_kit_register_staff() {
	register_post_type(
		'academica_person',
		array(
			'labels'        => array(
				'name'                  => __( 'People', 'academica-companion' ),
				'singular_name'         => __( 'Person', 'academica-companion' ),
				'add_new'               => __( 'Add Person', 'academica-companion' ),
				'add_new_item'          => __( 'Add New Person', 'academica-companion' ),
				'edit_item'             => __( 'Edit Person', 'academica-companion' ),
				'new_item'              => __( 'New Person', 'academica-companion' ),
				'view_item'             => __( 'View Person', 'academica-companion' ),
				'search_items'          => __( 'Search People', 'academica-companion' ),
				'not_found'             => __( 'No people found.', 'academica-companion' ),
				'not_found_in_trash'    => __( 'No people found in Trash.', 'academica-companion' ),
				'all_items'             => __( 'All People', 'academica-companion' ),
				'archives'              => __( 'People Directory', 'academica-companion' ),
				'featured_image'        => __( 'Photo', 'academica-companion' ),
				'set_featured_image'    => __( 'Set photo', 'academica-companion' ),
				'remove_featured_image' => __( 'Remove photo', 'academica-companion' ),
				'use_featured_image'    => __( 'Use as photo', 'academica-companion' ),
				'menu_name'             => __( 'People', 'academica-companion' ),
			),
			'public'        => true,
			'has_archive'   => 'people',
			'rewrite'       => array( 'slug' => 'people', 'with_front' => false ),
			'show_in_rest'  => true,
			'menu_icon'     => 'dashicons-groups',
			'menu_position' => 22,
			'supports'      => array( 'title', 'editor', 'thumbnail', 'page-attributes', 'custom-fields', 'revisions' ),
		)
	);

	register_taxonomy(
		'academica_department',
		academica_school_kit_department_object_types(),
		array(
			'labels'            => array(
				'name'          => __( 'Departments', 'academica-companion' ),
				'singular_name' => __( 'Department', 'academica-companion' ),
				'search_items'  => __( 'Search Departments', 'academica-companion' ),
				'all_items'     => __( 'All Departments', 'academica-companion' ),
				'edit_item'     => __( 'Edit Department', 'academica-companion' ),
				'add_new_item'  => __( 'Add New Department', 'academica-companion' ),
				'menu_name'     => __( 'Departments', 'academica-companion' ),
			),
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'department', 'with_front' => false ),
		)
	);
}
add_action( 'init', 'academica_school_kit_register_staff' );

/**
 * Register the person meta fields.
 *
 * Runs after academica_companion_loaded (init 50), so fields that plugins add
 * to academica_school_kit_staff_fields from that action are registered too.
 */
function academica_school_kit_register_staff_meta() {
	foreach ( academica_school_kit_staff_fields() as $key => $field ) {
		register_post_meta(
			'academica_person',
			$key,
			array_merge(
				academica_school_kit_meta_field_args( $field ),
				array(
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => 'academica_school_kit_meta_auth',
				)
			)
		);
	}
}
add_action( 'init', 'academica_school_kit_register_staff_meta', 60 );

/**
 * Better title placeholder for staff.
 *
 * @param string  $text Placeholder.
 * @param WP_Post $post Post.
 * @return string
 */
function academica_school_kit_staff_title_placeholder( $text, $post ) {
	return 'academica_person' === $post->post_type ? __( 'Full name, e.g. Dr. Maria Lopez', 'academica-companion' ) : $text;
}
add_filter( 'enter_title_here', 'academica_school_kit_staff_title_placeholder', 10, 2 );

/**
 * Staff details meta box.
 */
function academica_school_kit_add_staff_meta_box() {
	add_meta_box( 'academica-staff-details', __( 'Contact details', 'academica-companion' ), 'academica_school_kit_staff_meta_box', 'academica_person', 'normal', 'high' );
}
add_action( 'add_meta_boxes_academica_person', 'academica_school_kit_add_staff_meta_box' );

/**
 * Render the staff details meta box.
 *
 * @param WP_Post $post Post.
 */
function academica_school_kit_staff_meta_box( $post ) {
	wp_nonce_field( 'academica_save_staff', 'academica_staff_nonce' );
	$fields = array(
		'role'         => array( __( 'Role / job title', 'academica-companion' ), 'text', __( 'e.g. Head of Science', 'academica-companion' ) ),
		'email'        => array( __( 'Email', 'academica-companion' ), 'email', 'name@example.org' ),
		'phone'        => array( __( 'Phone', 'academica-companion' ), 'tel', '' ),
		'office_hours' => array( __( 'Office hours', 'academica-companion' ), 'text', __( 'e.g. Mon & Wed, 3:30 – 4:30 pm', 'academica-companion' ) ),
	);
	echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px 20px;margin:8px 0">';
	foreach ( $fields as $field => $config ) {
		$id = 'ask-staff-' . $field;
		printf(
			'<p><label for="%1$s" style="display:block;font-weight:600;margin-bottom:4px">%2$s</label><input type="%3$s" id="%1$s" name="academica_person[%4$s]" value="%5$s" placeholder="%6$s" style="width:100%%" /></p>',
			esc_attr( $id ),
			esc_html( $config[0] ),
			esc_attr( $config[1] ),
			esc_attr( $field ),
			esc_attr( get_post_meta( $post->ID, '_academica_staff_' . $field, true ) ),
			esc_attr( $config[2] )
		);
	}
	echo '</div>';
	echo '<p class="description">' . esc_html__( 'Add a photo with the Featured Image panel. Without one, a coloured initials avatar is shown. Use "Order" (Page Attributes) to control who appears first.', 'academica-companion' ) . '</p>';
}

/**
 * Save the staff meta box.
 *
 * @param int $post_id Post ID.
 */
function academica_school_kit_save_staff( $post_id ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( ! isset( $_POST['academica_staff_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['academica_staff_nonce'] ) ), 'academica_save_staff' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$input = isset( $_POST['academica_person'] ) && is_array( $_POST['academica_person'] ) ? wp_unslash( $_POST['academica_person'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.

	foreach ( academica_school_kit_staff_fields() as $key => $args ) {
		$field = str_replace( '_academica_staff_', '', $key );
		if ( ! isset( $input[ $field ] ) ) {
			continue;
		}
		$args  = academica_school_kit_meta_field_args( $args );
		$value = call_user_func( $args['sanitize_callback'], $input[ $field ] );
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
add_action( 'save_post_academica_person', 'academica_school_kit_save_staff' );

/**
 * Admin columns: photo + role.
 *
 * @param array $columns Columns.
 * @return array
 */
function academica_school_kit_staff_columns( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		if ( 'title' === $key ) {
			$new['ask_photo'] = '<span class="screen-reader-text">' . esc_html__( 'Photo', 'academica-companion' ) . '</span>';
		}
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['ask_role'] = __( 'Role', 'academica-companion' );
		}
	}
	unset( $new['date'] );
	return $new;
}
add_filter( 'manage_academica_person_posts_columns', 'academica_school_kit_staff_columns' );

/**
 * Admin column content for staff.
 *
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function academica_school_kit_staff_column_content( $column, $post_id ) {
	if ( 'ask_photo' === $column ) {
		echo '<span class="ask-admin-avatar">' . academica_school_kit_staff_avatar( $post_id, array( 40, 40 ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
	} elseif ( 'ask_role' === $column ) {
		echo esc_html( get_post_meta( $post_id, '_academica_staff_role', true ) );
	}
}
add_action( 'manage_academica_person_posts_custom_column', 'academica_school_kit_staff_column_content', 10, 2 );


/**
 * Whether a query is a department of the people directory: `/department/<slug>/`
 * or the people archive filtered by department. Archives of other post types
 * that share the taxonomy, such as `/courses/?academica_department=<slug>`,
 * are not.
 *
 * @param WP_Query|null $query Query. Default: the main query.
 * @return bool
 */
function academica_school_kit_is_department_archive( $query = null ) {
	if ( null === $query ) {
		$query = $GLOBALS['wp_query'];
	}
	return $query->is_tax( 'academica_department' ) && ( ! $query->is_post_type_archive() || $query->is_post_type_archive( 'academica_person' ) );
}

/**
 * The staff archive lists everyone (no paging), in the chosen order.
 * Department archives list people only, also when other post types share
 * the taxonomy.
 *
 * @param WP_Query $query Query.
 */
function academica_school_kit_staff_archive_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( academica_school_kit_is_department_archive( $query ) ) {
		$query->set( 'post_type', 'academica_person' );
	}
	if ( $query->is_post_type_archive( 'academica_person' ) || academica_school_kit_is_department_archive( $query ) ) {
		$query->set( 'posts_per_page', 200 );
		$query->set(
			'orderby',
			array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			)
		);
	}
}
add_action( 'pre_get_posts', 'academica_school_kit_staff_archive_query' );

/**
 * Lowercase helper that is multibyte-safe when possible.
 *
 * @param string $text Text.
 * @return string
 */
function academica_school_kit_lower( $text ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
}

/**
 * Render one staff card.
 *
 * @param int $post_id Staff ID.
 * @return string
 */
function academica_school_kit_render_staff_card( $post_id ) {
	$role   = get_post_meta( $post_id, '_academica_staff_role', true );
	$email  = get_post_meta( $post_id, '_academica_staff_email', true );
	$phone  = get_post_meta( $post_id, '_academica_staff_phone', true );
	$hours  = get_post_meta( $post_id, '_academica_staff_office_hours', true );
	$terms  = get_the_terms( $post_id, 'academica_department' );
	$terms  = ( $terms && ! is_wp_error( $terms ) ) ? $terms : array();
	$name   = get_the_title( $post_id );
	$search = academica_school_kit_lower( wp_strip_all_tags( $name . ' ' . $role . ' ' . implode( ' ', wp_list_pluck( $terms, 'name' ) ) ) );

	ob_start();
	?>
	<article class="ask-staff-card" data-id="<?php echo esc_attr( $post_id ); ?>" data-departments="<?php echo esc_attr( implode( ' ', wp_list_pluck( $terms, 'slug' ) ) ); ?>" data-search="<?php echo esc_attr( $search ); ?>">
		<a class="ask-staff-card__photo" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" tabindex="-1" aria-hidden="true"><?php echo academica_school_kit_staff_avatar( $post_id, 'medium' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function. ?></a>
		<div class="ask-staff-card__body">
			<h3 class="ask-staff-card__name"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( $name ); ?></a></h3>
			<?php if ( $role ) : ?>
				<p class="ask-staff-card__role"><?php echo esc_html( $role ); ?></p>
			<?php endif; ?>
			<ul class="ask-staff-card__contact">
				<?php if ( $email && is_email( $email ) ) : ?>
					<li><?php echo academica_school_kit_icon( 'email-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><a href="<?php echo esc_url( 'mailto:' . antispambot( $email ) ); ?>"><?php echo esc_html( antispambot( $email ) ); ?></a></li>
				<?php endif; ?>
				<?php if ( $phone ) : ?>
					<li><?php echo academica_school_kit_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a></li>
				<?php endif; ?>
				<?php if ( $hours ) : ?>
					<li><?php echo academica_school_kit_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span><span class="screen-reader-text"><?php esc_html_e( 'Office hours:', 'academica-companion' ); ?> </span><?php echo esc_html( $hours ); ?></span></li>
				<?php endif; ?>
			</ul>
		</div>
	</article>
	<?php
	/**
	 * Filters the HTML of one person card (People Directory block and the
	 * people archives). Keep the ask-staff-card class and the data-id and
	 * data-search attributes: the directory's search uses them.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html    Card HTML. Escape anything you add.
	 * @param int    $post_id Person ID.
	 */
	return (string) apply_filters( 'academica_school_kit_staff_card_html', ob_get_clean(), $post_id );
}

/**
 * Render the staff directory (used by the archive and the block).
 *
 * @param array         $atts  { department: slug, columns: 2-4, showSearch: bool, showFilter: bool }.
 * @param WP_Post[]|null $posts Optional pre-queried staff posts.
 * @return string
 */
function academica_school_kit_render_staff_directory( $atts = array(), $posts = null ) {
	$atts = wp_parse_args(
		$atts,
		array(
			'department' => '',
			'columns'    => 3,
			'showSearch' => true,
			'showFilter' => true,
		)
	);

	$columns    = max( 1, min( 4, (int) $atts['columns'] ) );
	$department = sanitize_title( (string) $atts['department'] );

	if ( null === $posts ) {
		$query = array(
			'post_type'      => 'academica_person',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'no_found_rows'  => true,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		);
		if ( $department ) {
			$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'academica_department',
					'field'    => 'slug',
					'terms'    => $department,
				),
			);
		}
		$posts = get_posts( $query );
	}

	if ( empty( $posts ) ) {
		$msg = current_user_can( 'edit_posts' )
			? sprintf(
				/* translators: %s: link to add a staff member. */
				__( 'No people added yet. <a href="%s">Add the first person</a>.', 'academica-companion' ),
				esc_url( admin_url( 'post-new.php?post_type=academica_person' ) )
			)
			: __( 'The people directory is being updated. Please check back soon.', 'academica-companion' );
		return '<div class="ask-staff-directory ask-empty"><p>' . wp_kses_post( $msg ) . '</p></div>';
	}

	// Group by department. Departments appear in the order of their first member, then by name.
	$groups = array();
	foreach ( $posts as $index => $post ) {
		$terms = get_the_terms( $post->ID, 'academica_department' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			$terms = array( (object) array( 'slug' => '_other', 'name' => __( 'Other people', 'academica-companion' ) ) );
		}
		foreach ( $terms as $term ) {
			if ( $department && $term->slug !== $department ) {
				continue;
			}
			if ( ! isset( $groups[ $term->slug ] ) ) {
				$groups[ $term->slug ] = array(
					'name'  => $term->name,
					'first' => $index,
					'posts' => array(),
				);
			}
			$groups[ $term->slug ]['posts'][] = $post->ID;
		}
	}
	if ( empty( $groups ) ) {
		foreach ( $posts as $post ) {
			$groups['_all']['name']    = '';
			$groups['_all']['first']   = 0;
			$groups['_all']['posts'][] = $post->ID;
		}
	}
	uasort(
		$groups,
		function ( $a, $b ) {
			return $a['first'] === $b['first'] ? strcmp( $a['name'], $b['name'] ) : $a['first'] - $b['first'];
		}
	);

	$show_filter = $atts['showFilter'] && ! $department && count( $groups ) > 1;
	$show_search = (bool) $atts['showSearch'];
	$uid         = wp_unique_id( 'ask-staff-' );

	if ( ( $show_filter || $show_search ) && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		wp_enqueue_script( 'academica-school-kit-staff' );
	}

	ob_start();
	?>
	<?php
	/* translators: %d: number of staff members shown. */
	$status_many = __( '%d people shown', 'academica-companion' );
	?>
	<div class="ask-staff-directory ask-cols-<?php echo esc_attr( $columns ); ?>" id="<?php echo esc_attr( $uid ); ?>" data-status-one="<?php esc_attr_e( '1 person shown', 'academica-companion' ); ?>" data-status-many="<?php echo esc_attr( $status_many ); ?>">
		<?php if ( $show_filter || $show_search ) : ?>
			<div class="ask-staff-tools" hidden>
				<?php if ( $show_search ) : ?>
					<div class="ask-staff-search">
						<label for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Search people', 'academica-companion' ); ?></label>
						<input type="search" id="<?php echo esc_attr( $uid ); ?>-search" class="ask-staff-search__input" placeholder="<?php esc_attr_e( 'Name, role or department', 'academica-companion' ); ?>" autocomplete="off" />
					</div>
				<?php endif; ?>
				<?php if ( $show_filter ) : ?>
					<div class="ask-staff-filter" role="group" aria-label="<?php esc_attr_e( 'Filter by department', 'academica-companion' ); ?>">
						<button type="button" class="ask-staff-filter__btn" data-department="" aria-pressed="true"><?php esc_html_e( 'All', 'academica-companion' ); ?></button>
						<?php foreach ( $groups as $slug => $group ) : ?>
							<button type="button" class="ask-staff-filter__btn" data-department="<?php echo esc_attr( $slug ); ?>" aria-pressed="false"><?php echo esc_html( $group['name'] ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<p class="ask-staff-status screen-reader-text" role="status" aria-live="polite"></p>
			</div>
		<?php endif; ?>

		<?php foreach ( $groups as $slug => $group ) : ?>
			<section class="ask-staff-group" data-department="<?php echo esc_attr( $slug ); ?>">
				<?php if ( $group['name'] && ( count( $groups ) > 1 || ! $department ) ) : ?>
					<h2 class="ask-staff-group__title"><?php echo esc_html( $group['name'] ); ?></h2>
				<?php endif; ?>
				<div class="ask-staff-grid">
					<?php
					foreach ( $group['posts'] as $post_id ) {
						echo academica_school_kit_render_staff_card( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
					}
					?>
				</div>
			</section>
		<?php endforeach; ?>
		<p class="ask-staff-empty" hidden><?php esc_html_e( 'No people match your search.', 'academica-companion' ); ?></p>
	</div>
	<?php
	return ob_get_clean();
}
