<?php
/** Local review record management shared with the commercial data model. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Reviews {
	public const POST_TYPE = 'varm_review';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_cache' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filters' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_filter( 'views_edit-' . self::POST_TYPE, array( __CLASS__, 'source_views' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		add_action( 'all_admin_notices', array( __CLASS__, 'admin_header' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'review_text_label' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu' ) );
	}

	public static function register(): void {
		$admin_cap = defined( 'VBRIL_ADMIN_CAPABILITY' ) ? VBRIL_ADMIN_CAPABILITY : 'manage_options';
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'                     => __( 'Reviews', 'vanblaisa-review-intelligence-lite' ),
					'singular_name'            => __( 'Review', 'vanblaisa-review-intelligence-lite' ),
					'menu_name'                => __( 'Reviews', 'vanblaisa-review-intelligence-lite' ),
					'all_items'                => __( 'All Reviews', 'vanblaisa-review-intelligence-lite' ),
					'add_new'                  => __( 'Add Review', 'vanblaisa-review-intelligence-lite' ),
					'add_new_item'             => __( 'Add New Review', 'vanblaisa-review-intelligence-lite' ),
					'edit_item'                => __( 'Edit Review', 'vanblaisa-review-intelligence-lite' ),
					'new_item'                 => __( 'New Review', 'vanblaisa-review-intelligence-lite' ),
					'view_item'                => __( 'View Review', 'vanblaisa-review-intelligence-lite' ),
					'view_items'               => __( 'View Reviews', 'vanblaisa-review-intelligence-lite' ),
					'search_items'             => __( 'Search Reviews', 'vanblaisa-review-intelligence-lite' ),
					'not_found'                => __( 'No reviews found', 'vanblaisa-review-intelligence-lite' ),
					'not_found_in_trash'       => __( 'No reviews found in Trash', 'vanblaisa-review-intelligence-lite' ),
					'archives'                 => __( 'Review Archives', 'vanblaisa-review-intelligence-lite' ),
					'attributes'               => __( 'Review Attributes', 'vanblaisa-review-intelligence-lite' ),
					'insert_into_item'         => __( 'Insert into review', 'vanblaisa-review-intelligence-lite' ),
					'uploaded_to_this_item'    => __( 'Uploaded to this review', 'vanblaisa-review-intelligence-lite' ),
					'filter_items_list'        => __( 'Filter reviews list', 'vanblaisa-review-intelligence-lite' ),
					'items_list_navigation'    => __( 'Reviews list navigation', 'vanblaisa-review-intelligence-lite' ),
					'items_list'               => __( 'Reviews list', 'vanblaisa-review-intelligence-lite' ),
					'item_published'           => __( 'Review published', 'vanblaisa-review-intelligence-lite' ),
					'item_published_privately' => __( 'Review published privately', 'vanblaisa-review-intelligence-lite' ),
					'item_reverted_to_draft'   => __( 'Review reverted to draft', 'vanblaisa-review-intelligence-lite' ),
					'item_scheduled'           => __( 'Review scheduled', 'vanblaisa-review-intelligence-lite' ),
					'item_updated'             => __( 'Review updated', 'vanblaisa-review-intelligence-lite' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'supports'        => array( 'editor' ),
				'map_meta_cap'    => false,
				'capability_type' => self::POST_TYPE,
				'capabilities'    => array(
					'edit_post'              => $admin_cap,
					'read_post'              => $admin_cap,
					'delete_post'            => $admin_cap,
					'edit_posts'             => $admin_cap,
					'edit_others_posts'      => $admin_cap,
					'publish_posts'          => $admin_cap,
					'read_private_posts'     => $admin_cap,
					'delete_posts'           => $admin_cap,
					'delete_private_posts'   => $admin_cap,
					'delete_published_posts' => $admin_cap,
					'delete_others_posts'    => $admin_cap,
					'edit_private_posts'     => $admin_cap,
					'edit_published_posts'   => $admin_cap,
					'create_posts'           => $admin_cap,
				),
			)
		);
	}

	public static function parent_menu( string $parent_file ): string {
		$screen = get_current_screen();
		return $screen && self::POST_TYPE === $screen->post_type ? 'vbril' : $parent_file;
	}

	public static function submenu( ?string $submenu_file ): ?string {
		$screen = get_current_screen();
		return $screen && self::POST_TYPE === $screen->post_type ? 'edit.php?post_type=' . self::POST_TYPE : $submenu_file;
	}

	public static function meta_box(): void {
		add_meta_box( 'vbril_review', __( 'Review details', 'vanblaisa-review-intelligence-lite' ), array( __CLASS__, 'render_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	public static function review_text_label( WP_Post $post ): void {
		if ( self::POST_TYPE === $post->post_type && current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			echo '<h2 class="vbril-review-text-label">' . esc_html__( 'Review text', 'vanblaisa-review-intelligence-lite' ) . '</h2>';
		}
	}

	public static function render_box( WP_Post $post ): void {
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}
		wp_nonce_field( 'vbril_save_review', 'vbril_review_nonce' );
		$f = self::get_meta( $post->ID );
		?>
		<div class="vbril-review-fields">
			<label><span><?php esc_html_e( 'Reviewer name', 'vanblaisa-review-intelligence-lite' ); ?></span><input class="widefat" name="vbril_reviewer_name" maxlength="120" required value="<?php echo esc_attr( $f['reviewer_name'] ); ?>"></label>
			<label><span><?php esc_html_e( 'Rating', 'vanblaisa-review-intelligence-lite' ); ?></span><select name="vbril_rating">
			<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
				<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $f['rating'], $i ); ?>><?php echo esc_html( sprintf( /* translators: %d: number of stars, 1 to 5. */ _n( '%d star', '%d stars', $i, 'vanblaisa-review-intelligence-lite' ), $i ) ); ?></option>
			<?php endfor; ?>
			</select></label>
			<label><span><?php esc_html_e( 'Review date', 'vanblaisa-review-intelligence-lite' ); ?></span><input name="vbril_review_date" type="date" value="<?php echo esc_attr( $f['review_date'] ); ?>"></label>
			<label><span><?php esc_html_e( 'Source', 'vanblaisa-review-intelligence-lite' ); ?></span><select name="vbril_source"><option value="manual" <?php selected( $f['source'], 'manual' ); ?>><?php esc_html_e( 'Manual', 'vanblaisa-review-intelligence-lite' ); ?></option><option value="website" <?php selected( $f['source'], 'website' ); ?>><?php esc_html_e( 'Website submission', 'vanblaisa-review-intelligence-lite' ); ?></option></select></label>
			<label class="vbril-review-fields__wide"><span><?php esc_html_e( 'Reviewer image URL', 'vanblaisa-review-intelligence-lite' ); ?></span><input class="widefat" name="vbril_reviewer_photo" type="url" maxlength="500" value="<?php echo esc_url( $f['reviewer_photo'] ); ?>"><small><?php esc_html_e( 'Optional HTTPS image URL. Missing images use a branded initial placeholder.', 'vanblaisa-review-intelligence-lite' ); ?></small></label>
			<label class="vbril-review-fields__wide"><span><?php esc_html_e( 'Source URL', 'vanblaisa-review-intelligence-lite' ); ?></span><input class="widefat" name="vbril_source_url" type="url" maxlength="500" value="<?php echo esc_url( $f['source_url'] ); ?>"></label>
			<label class="vbril-review-fields__wide"><span><?php esc_html_e( 'Submitter email (private)', 'vanblaisa-review-intelligence-lite' ); ?></span><input class="widefat" name="vbril_reviewer_email" type="email" maxlength="254" autocomplete="email" value="<?php echo esc_attr( $f['reviewer_email'] ); ?>"><small><?php esc_html_e( 'Visible only to authorised administrators. Never included in public displays or schema.', 'vanblaisa-review-intelligence-lite' ); ?></small></label>
			<label><span><?php esc_html_e( 'Moderation status', 'vanblaisa-review-intelligence-lite' ); ?></span><select name="vbril_review_status"><option value="pending" <?php selected( $post->post_status, 'pending' ); ?>><?php esc_html_e( 'Pending review', 'vanblaisa-review-intelligence-lite' ); ?></option><option value="publish" <?php selected( $post->post_status, 'publish' ); ?>><?php esc_html_e( 'Published', 'vanblaisa-review-intelligence-lite' ); ?></option><option value="draft" <?php selected( $post->post_status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'vanblaisa-review-intelligence-lite' ); ?></option></select></label>
		</div>
		<p class="description"><?php esc_html_e( 'Enter the customer’s review in the Review text editor above. Website submissions remain pending until explicitly published.', 'vanblaisa-review-intelligence-lite' ); ?></p>
		<?php
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['vbril_review_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vbril_review_nonce'] ) ), 'vbril_save_review' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}

		$status = sanitize_key( wp_unslash( $_POST['vbril_review_status'] ?? $post->post_status ) );
		if ( ! in_array( $status, array( 'publish', 'pending', 'draft' ), true ) ) {
			$status = $post->post_status;
		}
		$post_type_object = get_post_type_object( self::POST_TYPE );
		$publish_cap      = $post_type_object && isset( $post_type_object->cap->publish_posts ) ? (string) $post_type_object->cap->publish_posts : VBRIL_ADMIN_CAPABILITY;
		if ( 'publish' === $status && ! current_user_can( $publish_cap ) ) {
			// Fail before changing status, title or metadata.
			return;
		}

		$name   = mb_substr( sanitize_text_field( wp_unslash( $_POST['vbril_reviewer_name'] ?? '' ) ), 0, 120 );
		$values = array(
			'_varm_reviewer_name'     => $name,
			'_varm_rating'            => max( 1, min( 5, absint( $_POST['vbril_rating'] ?? 5 ) ) ),
			'_varm_review_date'       => self::date( sanitize_text_field( wp_unslash( $_POST['vbril_review_date'] ?? '' ) ) ),
			'_varm_source'            => self::local_source( sanitize_key( wp_unslash( $_POST['vbril_source'] ?? 'manual' ) ) ),
			'_varm_review_source_url' => esc_url_raw( wp_unslash( $_POST['vbril_source_url'] ?? '' ), array( 'https' ) ),
			'_varm_reviewer_photo'    => esc_url_raw( wp_unslash( $_POST['vbril_reviewer_photo'] ?? '' ), array( 'https' ) ),
			'_varm_reviewer_email'    => sanitize_email( wp_unslash( $_POST['vbril_reviewer_email'] ?? '' ) ),
			'_varm_original_text'     => sanitize_textarea_field( $post->post_content ),
		);
		foreach ( $values as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}

		$update = array( 'ID' => $post_id );
		if ( $status !== $post->post_status ) {
			$update['post_status'] = $status;
		}
		if ( $name && $post->post_title !== $name ) {
			$update['post_title'] = $name;
		} elseif ( ! $name && '' === $post->post_title ) {
			$update['post_title'] = __( 'Anonymous review', 'vanblaisa-review-intelligence-lite' );
		}
		if ( count( $update ) > 1 ) {
			remove_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10 );
			wp_update_post( $update );
			add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		}
		self::invalidate_cache( $post_id );
	}

	public static function get_meta( int $post_id ): array {
		$rating = (int) get_post_meta( $post_id, '_varm_rating', true );
		return array(
			'reviewer_name'  => (string) get_post_meta( $post_id, '_varm_reviewer_name', true ),
			'rating'         => $rating >= 1 && $rating <= 5 ? $rating : 5,
			'review_date'    => (string) get_post_meta( $post_id, '_varm_review_date', true ),
			'source'         => self::source( (string) get_post_meta( $post_id, '_varm_source', true ) ),
			'source_url'     => (string) get_post_meta( $post_id, '_varm_review_source_url', true ),
			'reviewer_photo' => (string) get_post_meta( $post_id, '_varm_reviewer_photo', true ),
			'reviewer_email' => (string) get_post_meta( $post_id, '_varm_reviewer_email', true ),
		);
	}

	/** Recognize historical Google records for cleanup while never treating them as local. */
	public static function source( string $source ): string {
		return in_array( $source, array( 'manual', 'website', 'google' ), true ) ? $source : 'manual';
	}

	public static function local_source( string $source ): string {
		return in_array( $source, array( 'manual', 'website' ), true ) ? $source : 'manual';
	}

	/** Meta clause that excludes every historical Google-backed record. */
	public static function local_meta_clause(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => '_varm_source',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_varm_source',
				'value'   => 'google',
				'compare' => '!=',
			),
		);
	}

	/** Query local/manual and website-submitted records only. */
	public static function local_posts( array $args = array() ): array {
		$existing_meta = $args['meta_query'] ?? array();
		$args['meta_query'] = empty( $existing_meta )
			? array( self::local_meta_clause() )
			: array(
				'relation' => 'AND',
				self::local_meta_clause(),
				$existing_meta,
			);
		$args['post_type'] = self::POST_TYPE;
		return get_posts( $args );
	}

	public static function local_counts(): array {
		$statuses = array_values( get_post_stati( array(), 'names' ) );
		foreach ( array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' ) as $status ) {
			if ( ! in_array( $status, $statuses, true ) ) {
				$statuses[] = $status;
			}
		}
		$counts = array_fill_keys( $statuses, 0 );
		$posts  = self::local_posts(
			array(
				'post_status'    => $statuses,
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post ) {
				$counts[ $post->post_status ] = (int) ( $counts[ $post->post_status ] ?? 0 ) + 1;
			}
		}
		return $counts;
	}

	public static function invalidate_cache( int $post_id = 0 ): void {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( $post && self::POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( class_exists( 'VBRIL_Insights' ) ) {
			VBRIL_Insights::invalidate();
		}
	}

	private static function date( string $date ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date ) ? $date : gmdate( 'Y-m-d' );
	}

	public static function columns(): array {
		return array(
			'cb'            => '<input type="checkbox">',
			'title'         => __( 'Reviewer name', 'vanblaisa-review-intelligence-lite' ),
			'vbril_excerpt' => __( 'Review excerpt', 'vanblaisa-review-intelligence-lite' ),
			'vbril_rating'  => __( 'Rating', 'vanblaisa-review-intelligence-lite' ),
			'vbril_source'  => __( 'Source', 'vanblaisa-review-intelligence-lite' ),
			'vbril_date'    => __( 'Review date', 'vanblaisa-review-intelligence-lite' ),
			'vbril_status'  => __( 'Status', 'vanblaisa-review-intelligence-lite' ),
		);
	}

	public static function column( string $column, int $post_id ): void {
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}
		$meta = self::get_meta( $post_id );
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		if ( 'vbril_excerpt' === $column ) {
			$original = get_post_meta( $post_id, '_varm_original_text', true );
			echo '<span class="vbril-review-excerpt">' . esc_html( wp_trim_words( (string) ( $original ? $original : $post->post_content ), 18 ) ) . '</span>';
		}
		if ( 'vbril_rating' === $column ) {
			/* translators: %d: review rating, 1 to 5. */
			$rating_label = sprintf( __( '%d out of 5 stars', 'vanblaisa-review-intelligence-lite' ), $meta['rating'] );
			echo '<span class="vbril-rating" aria-label="' . esc_attr( $rating_label ) . '">' . esc_html( str_repeat( '★', $meta['rating'] ) ) . '<span aria-hidden="true" class="vbril-rating__empty">' . esc_html( str_repeat( '★', 5 - $meta['rating'] ) ) . '</span></span>';
		}
		if ( 'vbril_source' === $column ) {
			echo '<span class="vbril-source-badge vbril-source-' . esc_attr( $meta['source'] ) . '">' . esc_html( self::source_label( $meta['source'] ) ) . '</span>';
		}
		if ( 'vbril_date' === $column ) {
			echo $meta['review_date'] ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $meta['review_date'] ) ) ) : '<span aria-label="' . esc_attr__( 'No review date', 'vanblaisa-review-intelligence-lite' ) . '">—</span>';
		}
		if ( 'vbril_status' === $column ) {
			echo '<span class="vbril-status-badge vbril-status-' . esc_attr( $post->post_status ) . '">' . esc_html( self::status_label( $post->post_status ) ) . '</span>';
		}
	}

	private static function source_label( string $source ): string {
		$labels = array(
			'google'  => __( 'Legacy Google record', 'vanblaisa-review-intelligence-lite' ),
			'website' => __( 'Website', 'vanblaisa-review-intelligence-lite' ),
			'manual'  => __( 'Manual', 'vanblaisa-review-intelligence-lite' ),
		);
		return $labels[ $source ] ?? $labels['manual'];
	}

	private static function status_label( string $status ): string {
		$labels = array(
			'publish' => __( 'Published', 'vanblaisa-review-intelligence-lite' ),
			'pending' => __( 'Pending', 'vanblaisa-review-intelligence-lite' ),
			'draft'   => __( 'Draft', 'vanblaisa-review-intelligence-lite' ),
			'trash'   => __( 'Trash', 'vanblaisa-review-intelligence-lite' ),
		);
		return $labels[ $status ] ?? ucfirst( $status );
	}

	public static function filters( string $post_type ): void {
		if ( self::POST_TYPE !== $post_type || ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}
		$current = sanitize_key( wp_unslash( $_GET['vbril_source'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		?>
		<label class="screen-reader-text" for="vbril-source-filter"><?php esc_html_e( 'Filter reviews by source', 'vanblaisa-review-intelligence-lite' ); ?></label>
		<select id="vbril-source-filter" name="vbril_source">
			<option value=""><?php esc_html_e( 'All local sources', 'vanblaisa-review-intelligence-lite' ); ?></option>
			<?php foreach ( array( 'website', 'manual' ) as $source ) : ?>
				<option value="<?php echo esc_attr( $source ); ?>" <?php selected( $current, $source ); ?>><?php echo esc_html( self::source_label( $source ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public static function filter_query( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$source       = sanitize_key( wp_unslash( $_GET['vbril_source'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$local_clause = self::local_meta_clause();
		$meta_query   = $query->get( 'meta_query' );
		$meta_query   = is_array( $meta_query ) ? $meta_query : array();
		$parts        = array( 'relation' => 'AND', $local_clause );
		if ( $meta_query ) {
			$parts[] = $meta_query;
		}
		if ( in_array( $source, array( 'website', 'manual' ), true ) ) {
			$parts[] = array(
				'key'   => '_varm_source',
				'value' => $source,
			);
		}
		$query->set( 'meta_query', $parts );
	}

	public static function source_views( array $views ): array {
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return array();
		}

		$counts         = self::local_counts();
		$current_status = sanitize_key( wp_unslash( $_GET['post_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view.
		$current_source = sanitize_key( wp_unslash( $_GET['vbril_source'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view.
		$all_count      = 0;
		foreach ( $counts as $status => $count ) {
			if ( ! in_array( $status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
				$all_count += (int) $count;
			}
		}

		$out = array();
		$out['all'] = '<a class="' . ( '' === $current_status && '' === $current_source ? 'current' : '' ) . '" href="' . esc_url(
			add_query_arg( array( 'post_type' => self::POST_TYPE ), admin_url( 'edit.php' ) )
		) . '">' . esc_html__( 'All local reviews', 'vanblaisa-review-intelligence-lite' ) . ' <span class="count">(' . esc_html( (string) $all_count ) . ')</span></a>';

		$status_labels = array(
			'publish' => __( 'Published', 'vanblaisa-review-intelligence-lite' ),
			'pending' => __( 'Pending', 'vanblaisa-review-intelligence-lite' ),
			'draft'   => __( 'Draft', 'vanblaisa-review-intelligence-lite' ),
			'private' => __( 'Private', 'vanblaisa-review-intelligence-lite' ),
			'future'  => __( 'Scheduled', 'vanblaisa-review-intelligence-lite' ),
			'trash'   => __( 'Trash', 'vanblaisa-review-intelligence-lite' ),
		);
		foreach ( $status_labels as $status => $label ) {
			$count = (int) ( $counts[ $status ] ?? 0 );
			if ( 0 === $count && 'trash' === $status ) {
				continue;
			}
			$out[ $status ] = '<a class="' . ( $current_status === $status ? 'current' : '' ) . '" href="' . esc_url(
				add_query_arg(
					array(
						'post_type'   => self::POST_TYPE,
						'post_status' => $status,
					),
					admin_url( 'edit.php' )
				)
			) . '">' . esc_html( $label ) . ' <span class="count">(' . esc_html( (string) $count ) . ')</span></a>';
		}

		foreach ( array( 'website', 'manual' ) as $source ) {
			$query = new WP_Query(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'no_found_rows'  => false,
					'meta_query'     => array(
						'relation' => 'AND',
						self::local_meta_clause(),
						array(
							'key'   => '_varm_source',
							'value' => $source,
						),
					),
				)
			);
			$url = add_query_arg(
				array(
					'post_type'    => self::POST_TYPE,
					'vbril_source' => $source,
				),
				admin_url( 'edit.php' )
			);
			$out[ 'vbril_' . $source ] = '<a class="' . ( $current_source === $source ? 'current' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( self::source_label( $source ) ) . ' <span class="count">(' . esc_html( (string) (int) $query->found_posts ) . ')</span></a>';
		}
		return $out;
	}

	public static function messages( array $messages ): array {
		$messages[ self::POST_TYPE ] = array(
			1  => __( 'Review updated.', 'vanblaisa-review-intelligence-lite' ),
			6  => __( 'Review published.', 'vanblaisa-review-intelligence-lite' ),
			7  => __( 'Review saved.', 'vanblaisa-review-intelligence-lite' ),
			10 => __( 'Review submitted for moderation.', 'vanblaisa-review-intelligence-lite' ),
		);
		return $messages;
	}

	public static function admin_header(): void {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}
		?>
		<div class="varm-review-workspace-head"><img src="<?php echo esc_url( VBRIL_URL . 'assets/images/logo.jpg' ); ?>" alt="VanBlaisa"><div><p class="varm-eyebrow"><?php esc_html_e( 'VanBlaisa Review Intelligence Lite', 'vanblaisa-review-intelligence-lite' ); ?></p><h2><?php echo 'post' === $screen->base ? esc_html__( 'Review Workspace', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Customer Review Library', 'vanblaisa-review-intelligence-lite' ); ?></h2><p><?php esc_html_e( 'Capture, moderate and publish locally owned customer feedback.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
		<?php if ( 'edit' === $screen->base ) : ?>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . self::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add Review', 'vanblaisa-review-intelligence-lite' ); ?></a>
		<?php endif; ?></div>
		<?php
	}
}
