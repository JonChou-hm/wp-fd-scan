<?php
/**
 * Move projects in from another post type (for example a theme's or Twentig's
 * Portfolio), and move them back again if needed.
 *
 * Moving keeps each entry's ID, address, content, image, comments and dates. Its
 * categories and tags are copied to Project categories and Project tags, and periods
 * set with the Work Period plugin come along.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add Projects > Import.
 */
function benchnote_import_menu() {
	add_submenu_page(
		'edit.php?post_type=' . BENCHNOTE_POST_TYPE,
		__( 'Import projects', 'benchnote' ),
		__( 'Import', 'benchnote' ),
		'manage_options',
		'benchnote-import',
		'benchnote_render_import_page'
	);
}
add_action( 'admin_menu', 'benchnote_import_menu' );

/**
 * Post types that could hold projects: public, not built in, with entries.
 *
 * @return array<string,array{label:string,count:int}>
 */
function benchnote_import_sources() {
	$sources = array();
	foreach ( get_post_types( array( '_builtin' => false ), 'objects' ) as $name => $object ) {
		if ( BENCHNOTE_POST_TYPE === $name || ! $object->public ) {
			continue;
		}
		$counts = wp_count_posts( $name );
		$total  = 0;
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
			$total += isset( $counts->$status ) ? (int) $counts->$status : 0;
		}
		if ( $total ) {
			$sources[ $name ] = array(
				'label' => $object->labels->name,
				'count' => $total,
			);
		}
	}
	return $sources;
}

/**
 * Other post types that use the same address as projects (for example /work/).
 *
 * @return string[] Labels of the conflicting post types.
 */
function benchnote_slug_conflicts() {
	$conflicts = array();
	foreach ( get_post_types( array( '_builtin' => false ), 'objects' ) as $name => $object ) {
		if ( BENCHNOTE_POST_TYPE === $name || ! is_array( $object->rewrite ) || empty( $object->rewrite['slug'] ) ) {
			continue;
		}
		if ( trim( $object->rewrite['slug'], '/' ) === benchnote_slug() ) {
			$conflicts[] = $object->labels->name;
		}
	}
	return $conflicts;
}

/**
 * How many projects were moved in and can be moved back.
 *
 * @return int
 */
function benchnote_imported_count() {
	return count(
		get_posts(
			array(
				'post_type'      => BENCHNOTE_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screen only.
				'meta_key'       => '_benchnote_imported_from',
			)
		)
	);
}

/**
 * The Import screen.
 */
function benchnote_render_import_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$sources   = benchnote_import_sources();
	$imported  = benchnote_imported_count();
	$conflicts = benchnote_slug_conflicts();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which message to show.
	$done = isset( $_GET['benchnote-done'] ) ? sanitize_key( wp_unslash( $_GET['benchnote-done'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads a number to show.
	$moved = isset( $_GET['benchnote-moved'] ) ? absint( $_GET['benchnote-moved'] ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads a number to show.
	$skipped = isset( $_GET['benchnote-skipped'] ) ? absint( $_GET['benchnote-skipped'] ) : 0;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Import projects', 'benchnote' ); ?></h1>

		<?php if ( 'import' === $done ) : ?>
			<div class="notice notice-success"><p>
				<?php
				/* translators: %d: number of projects. */
				echo esc_html( sprintf( _n( '%d entry is now a project.', '%d entries are now projects.', $moved, 'benchnote' ), $moved ) );
				?>
			</p></div>
		<?php elseif ( 'undo' === $done ) : ?>
			<?php if ( $moved || ! $skipped ) : ?>
			<div class="notice notice-success"><p>
				<?php
				/* translators: %d: number of entries. */
				echo esc_html( sprintf( _n( '%d project was moved back.', '%d projects were moved back.', $moved, 'benchnote' ), $moved ) );
				?>
			</p></div>
			<?php endif; ?>
			<?php if ( $skipped ) : ?>
				<div class="notice notice-warning"><p>
					<?php
					/* translators: %d: number of projects. */
					echo esc_html( sprintf( _n( '%d project stayed here because the post type it came from is not active. Switch the other portfolio on again, then try once more.', '%d projects stayed here because the post type they came from is not active. Switch the other portfolio on again, then try once more.', $skipped, 'benchnote' ), $skipped ) );
					?>
				</p></div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $conflicts ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: post type names, 2: URL base such as "work". */
						__( '%1$s also uses the address /%2$s/. After importing, switch that post type off (for Twentig: Twentig > Settings > Portfolio), so project links open the right page.', 'benchnote' ),
						implode( ', ', $conflicts ),
						benchnote_slug()
					)
				);
				?>
			</p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Move entries into Projects', 'benchnote' ); ?></h2>
		<p><?php esc_html_e( 'Each entry keeps its address, content, image, comments and dates. Its categories and tags are copied to Project categories and Project tags, and periods from the Work Period plugin come along. You can move them back below.', 'benchnote' ); ?></p>

		<?php if ( ! $sources ) : ?>
			<p><em><?php esc_html_e( 'There is no other post type with entries to import.', 'benchnote' ); ?></em></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="benchnote_import">
				<?php wp_nonce_field( 'benchnote_import' ); ?>
				<fieldset>
					<?php foreach ( $sources as $name => $source ) : ?>
						<p><label>
							<input type="radio" name="benchnote_source" value="<?php echo esc_attr( $name ); ?>" <?php checked( array_key_first( $sources ), $name ); ?>>
							<?php
							/* translators: 1: post type name, 2: number of entries. */
							echo esc_html( sprintf( _n( '%1$s (%2$d entry)', '%1$s (%2$d entries)', $source['count'], 'benchnote' ), $source['label'], $source['count'] ) );
							?>
							<code><?php echo esc_html( $name ); ?></code>
						</label></p>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Move into Projects', 'benchnote' ), 'primary', 'submit', false ); ?>
			</form>
		<?php endif; ?>

		<?php if ( $imported ) : ?>
			<h2><?php esc_html_e( 'Move back', 'benchnote' ); ?></h2>
			<p>
				<?php
				/* translators: %d: number of projects. */
				echo esc_html( sprintf( _n( '%d project came from another post type and can be moved back there.', '%d projects came from another post type and can be moved back there.', $imported, 'benchnote' ), $imported ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="benchnote_undo_import">
				<?php wp_nonce_field( 'benchnote_undo_import' ); ?>
				<?php submit_button( __( 'Move them back', 'benchnote' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Move every entry of the chosen post type into Projects.
 */
function benchnote_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'benchnote' ) );
	}
	check_admin_referer( 'benchnote_import' );
	$source = isset( $_POST['benchnote_source'] ) ? sanitize_key( wp_unslash( $_POST['benchnote_source'] ) ) : '';
	if ( ! isset( benchnote_import_sources()[ $source ] ) ) {
		wp_die( esc_html__( 'Please choose a post type to import.', 'benchnote' ) );
	}

	$taxonomies = get_object_taxonomies( $source, 'objects' );
	$ids        = get_posts(
		array(
			'post_type'      => $source,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- A one-time import of all projects.
			'fields'         => 'ids',
		)
	);

	foreach ( $ids as $id ) {
		foreach ( $taxonomies as $taxonomy => $object ) {
			if ( 'post_format' === $taxonomy ) {
				continue;
			}
			$target = $object->hierarchical ? 'benchnote_category' : 'benchnote_tag';
			$names  = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'names' ) );
			if ( $names && ! is_wp_error( $names ) ) {
				$term_ids = array();
				foreach ( $names as $name ) {
					$term = term_exists( $name, $target );
					if ( ! $term ) {
						$term = wp_insert_term( $name, $target );
					}
					if ( ! is_wp_error( $term ) ) {
						$term_ids[] = (int) $term['term_id'];
					}
				}
				wp_add_object_terms( $id, $term_ids, $target );
			}
		}

		// Periods set with the Work Period plugin.
		foreach ( array( 'start', 'end', 'ongoing' ) as $key ) {
			$value = get_post_meta( $id, 'work_period_' . $key, true );
			if ( '' !== $value && ! metadata_exists( 'post', $id, 'benchnote_' . $key ) ) {
				update_post_meta( $id, 'benchnote_' . $key, $value );
			}
		}

		update_post_meta( $id, '_benchnote_imported_from', $source );
		set_post_type( $id, BENCHNOTE_POST_TYPE );
	}

	flush_rewrite_rules();
	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type'       => BENCHNOTE_POST_TYPE,
				'page'            => 'benchnote-import',
				'benchnote-done'  => 'import',
				'benchnote-moved' => count( $ids ),
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_benchnote_import', 'benchnote_handle_import' );

/**
 * Move imported projects back to the post type they came from.
 */
function benchnote_handle_undo_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'benchnote' ) );
	}
	check_admin_referer( 'benchnote_undo_import' );

	$ids     = get_posts(
		array(
			'post_type'      => BENCHNOTE_POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin action only.
			'meta_key'       => '_benchnote_imported_from',
		)
	);
	$moved   = 0;
	$skipped = 0;
	foreach ( $ids as $id ) {
		$source = (string) get_post_meta( $id, '_benchnote_imported_from', true );
		if ( '' === $source || ! post_type_exists( $source ) ) {
			++$skipped;
			continue;
		}
		++$moved;
		set_post_type( $id, $source );
		wp_delete_object_term_relationships( $id, array( 'benchnote_category', 'benchnote_tag' ) );
		delete_post_meta( $id, '_benchnote_imported_from' );
	}

	flush_rewrite_rules();
	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type'         => BENCHNOTE_POST_TYPE,
				'page'              => 'benchnote-import',
				'benchnote-done'    => 'undo',
				'benchnote-moved'   => $moved,
				'benchnote-skipped' => $skipped,
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_benchnote_undo_import', 'benchnote_handle_undo_import' );
