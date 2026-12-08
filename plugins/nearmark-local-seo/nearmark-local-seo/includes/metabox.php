<?php
/**
 * Per-page box: title, description, share image, hide from Google.
 * Works in the block editor (as a panel under the content) and the classic editor.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post types that get the box.
 *
 * @return string[]
 */
function nearmark_metabox_types() {
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	return apply_filters( 'nearmark_metabox_post_types', array_values( $types ) );
}

add_action( 'add_meta_boxes', 'nearmark_add_metabox' );

/**
 * Register the box.
 */
function nearmark_add_metabox() {
	add_meta_box( 'nearmark_seo', __( 'Nearmark SEO — how this page looks on Google', 'nearmark-local-seo' ), 'nearmark_metabox_render', nearmark_metabox_types(), 'normal', 'high' );
}

/**
 * Print the box.
 *
 * @param WP_Post $post Post.
 */
function nearmark_metabox_render( $post ) {
	wp_nonce_field( 'nearmark_save_' . $post->ID, 'nearmark_nonce' );
	$title = nearmark_post_meta( $post->ID, 'title' );
	$desc  = nearmark_post_meta( $post->ID, 'desc' );
	$img   = absint( nearmark_post_meta( $post->ID, 'image' ) );
	$hide  = nearmark_post_meta( $post->ID, 'noindex' );
	$front = (int) get_option( 'page_on_front' ) === $post->ID;
	$auto  = nearmark_auto_description( $post->post_content );
	?>
	<div class="nearmark-box">
		<?php if ( $front ) : ?>
			<p class="nearmark-note">
				<?php esc_html_e( 'This is the homepage: its Google title, description and heading are set in', 'nearmark-local-seo' ); ?>
				<a href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=nearmark_home' ) ); ?>"><?php esc_html_e( 'Customize → Nearmark SEO → Homepage & titles', 'nearmark-local-seo' ); ?></a>.
			</p>
		<?php else : ?>
			<p>
				<label for="nearmark_title"><strong><?php esc_html_e( 'Search engine title', 'nearmark-local-seo' ); ?></strong></label>
				<input type="text" id="nearmark_title" name="nearmark_title" class="widefat" value="<?php echo esc_attr( $title ); ?>" data-nearmark-count="60" placeholder="<?php echo esc_attr( get_the_title( $post ) . ' ' . nearmark_opt( 'title_sep' ) . ' ' . nearmark_name() ); ?>">
				<span class="description"><?php esc_html_e( 'Leave blank to use the page title. Include what it is and the town, e.g. "Water Heater Repair in Oxford, CT".', 'nearmark-local-seo' ); ?></span>
			</p>
			<p>
				<label for="nearmark_desc"><strong><?php esc_html_e( 'Search engine description', 'nearmark-local-seo' ); ?></strong></label>
				<textarea id="nearmark_desc" name="nearmark_desc" class="widefat" rows="3" data-nearmark-count="160" placeholder="<?php echo esc_attr( $auto ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One or two sentences, 120–160 characters. Blank = the excerpt or the first lines of the page.', 'nearmark-local-seo' ); ?></span>
			</p>
		<?php endif; ?>
		<p>
			<label for="nearmark_image"><strong><?php esc_html_e( 'Share image (optional)', 'nearmark-local-seo' ); ?></strong></label><br>
			<input type="number" min="0" id="nearmark_image" name="nearmark_image" value="<?php echo esc_attr( $img ? $img : '' ); ?>" class="small-text nearmark-image-id">
			<button type="button" class="button nearmark-pick-image" data-target="nearmark_image"><?php esc_html_e( 'Choose image', 'nearmark-local-seo' ); ?></button>
			<span class="nearmark-image-preview" data-for="nearmark_image">
				<?php
				if ( $img ) {
					echo wp_kses_post( wp_get_attachment_image( $img, array( 60, 60 ) ) );
				}
				?>
			</span>
			<span class="description"><?php esc_html_e( 'Shown when the page is shared on Facebook, texts, etc. Blank = featured image, then the main business photo.', 'nearmark-local-seo' ); ?></span>
		</p>
		<p>
			<label><input type="checkbox" name="nearmark_noindex" value="1" <?php checked( $hide, '1' ); ?>> <?php esc_html_e( 'Hide this page from Google (thank-you pages, old pages, test pages)', 'nearmark-local-seo' ); ?></label>
		</p>
	</div>
	<?php
}

add_action( 'save_post', 'nearmark_save_metabox', 10, 2 );

/**
 * Save the box.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function nearmark_save_metabox( $post_id, $post ) {
	if ( ! isset( $_POST['nearmark_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nearmark_nonce'] ) ), 'nearmark_save_' . $post_id ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! in_array( $post->post_type, nearmark_metabox_types(), true ) ) {
		return;
	}
	$image = isset( $_POST['nearmark_image'] ) ? absint( $_POST['nearmark_image'] ) : 0;
	if ( $image && 'attachment' !== get_post_type( $image ) ) {
		$image = 0;
	}
	$vals = array(
		'title'   => isset( $_POST['nearmark_title'] ) ? sanitize_text_field( wp_unslash( $_POST['nearmark_title'] ) ) : null,
		'desc'    => isset( $_POST['nearmark_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['nearmark_desc'] ) ) : null,
		'image'   => $image,
		'noindex' => ! empty( $_POST['nearmark_noindex'] ) ? '1' : '',
	);
	foreach ( $vals as $k => $v ) {
		if ( null === $v ) {
			continue; // Field not on the form (homepage).
		}
		if ( '' === $v || 0 === $v ) {
			delete_post_meta( $post_id, '_nearmark_' . $k );
		} else {
			update_post_meta( $post_id, '_nearmark_' . $k, $v );
		}
	}
}

add_action( 'admin_enqueue_scripts', 'nearmark_metabox_assets' );

/**
 * Page-box CSS/JS on the edit screens.
 *
 * @param string $hook Screen hook.
 */
function nearmark_metabox_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'nearmark-admin', NEARMARK_URL . 'assets/css/admin.css', array(), NEARMARK_VERSION );
	wp_enqueue_script( 'nearmark-metabox', NEARMARK_URL . 'assets/js/metabox.js', array( 'jquery' ), NEARMARK_VERSION, true );
	wp_localize_script( 'nearmark-metabox', 'nearmarkMetabox', array( 'choose' => __( 'Choose share image', 'nearmark-local-seo' ) ) );
}

add_action( 'init', 'nearmark_register_post_meta' );

/**
 * Register the page fields so they are protected (underscore keys) and typed.
 */
function nearmark_register_post_meta() {
	$auth = function ( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	};
	foreach ( array( 'title', 'desc', 'noindex' ) as $k ) {
		register_post_meta(
			'',
			'_nearmark_' . $k,
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => $auth,
			)
		);
	}
	register_post_meta(
		'',
		'_nearmark_image',
		array(
			'type'          => 'integer',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => $auth,
		)
	);
}
