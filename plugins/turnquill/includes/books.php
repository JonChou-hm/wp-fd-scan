<?php
/**
 * The "book" post type and its editing screen.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

const CAPABILITIES = array(
	'edit_turnquill_books',
	'edit_others_turnquill_books',
	'publish_turnquill_books',
	'read_private_turnquill_books',
	'delete_turnquill_books',
	'delete_private_turnquill_books',
	'delete_published_turnquill_books',
	'delete_others_turnquill_books',
	'edit_private_turnquill_books',
	'edit_published_turnquill_books',
);

/**
 * Grants book management to editors and administrators on activation and upgrade.
 */
function install_capabilities(): void {
	if ( '1' === get_option( 'turnquill_capabilities_version' ) ) {
		return;
	}
	foreach ( array( 'editor', 'administrator' ) as $name ) {
		$role = get_role( $name );
		if ( ! $role ) {
			continue;
		}
		foreach ( CAPABILITIES as $cap ) {
			$role->add_cap( $cap );
		}
	}
	update_option( 'turnquill_capabilities_version', '1' );
}

function register_post_type(): void {
	/**
	 * Filters the name the plugin goes by in the admin menu, so a white-label
	 * install can call it whatever suits the client.
	 *
	 * @param string $menu_name Menu label. Default "Flipbooks".
	 */
	$menu_name = (string) apply_filters( 'turnquill_menu_name', __( 'Flipbooks', 'turnquill' ) );

	\register_post_type(
		POST_TYPE,
		array(
			'labels'              => array(
				'name'               => __( 'Flipbooks', 'turnquill' ),
				'singular_name'      => __( 'Flipbook', 'turnquill' ),
				'menu_name'          => $menu_name,
				'add_new'            => __( 'Add New', 'turnquill' ),
				'add_new_item'       => __( 'Add New Flipbook', 'turnquill' ),
				'edit_item'          => __( 'Edit Flipbook', 'turnquill' ),
				'new_item'           => __( 'New Flipbook', 'turnquill' ),
				'view_item'          => __( 'View Flipbook', 'turnquill' ),
				'search_items'       => __( 'Search Flipbooks', 'turnquill' ),
				'not_found'          => __( 'No flipbooks found.', 'turnquill' ),
				'not_found_in_trash' => __( 'No flipbooks found in Trash.', 'turnquill' ),
				'all_items'          => __( 'All Flipbooks', 'turnquill' ),
			),
			'capability_type'     => array( 'turnquill_book', 'turnquill_books' ),
			'map_meta_cap'        => true,
			'public'              => true,
			'exclude_from_search' => true,
			'show_in_nav_menus'   => true,
			'show_in_rest'        => true,
			'menu_icon'           => 'dashicons-book-alt',
			'menu_position'       => 21,
			'supports'            => array( 'title', 'author', 'thumbnail', 'editor' ),
			'has_archive'         => false,
			/**
			 * Filters the URL prefix of a book's own page. Re-save Permalinks after changing it.
			 *
			 * @param string $slug URL prefix. Default "flipbook".
			 */
			'rewrite'             => array(
				'slug'       => (string) apply_filters( 'turnquill_slug', 'flipbook' ),
				'with_front' => false,
			),
		)
	);

	register_rest_field(
		POST_TYPE,
		'turnquill_preview',
		array(
			'get_callback' => __NAMESPACE__ . '\\rest_preview',
			'schema'       => array(
				'description' => __( 'File name and page count shown in the editor.', 'turnquill' ),
				'type'        => 'object',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		)
	);
}

/**
 * Editor preview: the source file name and, when the file states it, the page count.
 *
 * @param array<string,mixed> $post REST post array.
 * @return array{file:string,pages:int}
 */
function rest_preview( array $post ): array {
	$config = get_book_config( (int) $post['id'] );
	if ( 'images' === $config['source'] ) {
		$first = $config['image_ids'][0] ?? 0;
		return array(
			'file'  => $first ? (string) get_the_title( $first ) : '',
			'pages' => count( $config['image_ids'] ),
		);
	}
	$path = $config['pdf_id'] ? (string) get_attached_file( $config['pdf_id'] ) : '';
	return array(
		'file'  => '' !== $path ? wp_basename( $path ) : '',
		'pages' => '' !== $path ? pdf_page_count( $path ) : 0,
	);
}

/**
 * Counts uncompressed /Type /Page entries. Object streams return 0, and the editor then shows the file name alone.
 */
function pdf_page_count( string $path ): int {
	if ( ! is_file( $path ) || ! is_readable( $path ) ) {
		return 0;
	}
	$size = filesize( $path );
	if ( ! is_int( $size ) || $size < 1 || $size > 20000000 ) {
		return 0;
	}
	$data = file_get_contents( $path );
	if ( ! is_string( $data ) || ! preg_match_all( '/\/Type\s*\/Page(?![A-Za-z])/', $data, $matches ) ) {
		return 0;
	}
	return count( $matches[0] );
}

function add_meta_boxes(): void {
	add_meta_box( 'turnquill-source', __( 'Pages', 'turnquill' ), __NAMESPACE__ . '\\source_meta_box', POST_TYPE, 'normal', 'high' );
	add_meta_box( 'turnquill-display', __( 'Display', 'turnquill' ), __NAMESPACE__ . '\\display_meta_box', POST_TYPE, 'normal' );
	add_meta_box( 'turnquill-embed', __( 'Embed', 'turnquill' ), __NAMESPACE__ . '\\embed_meta_box', POST_TYPE, 'side' );
}

function source_meta_box( \WP_Post $post ): void {
	$config = get_book_config( $post->ID );
	$pdf    = $config['pdf_id'] ? get_attached_file( $config['pdf_id'] ) : '';
	wp_nonce_field( 'turnquill_save_' . $post->ID, 'turnquill_nonce' );
	?>
	<div class="turnquill-source" data-source="<?php echo esc_attr( $config['source'] ); ?>">
		<p class="turnquill-choice">
			<label><input type="radio" name="turnquill[source]" value="pdf" <?php checked( $config['source'], 'pdf' ); ?>> <?php esc_html_e( 'A PDF file', 'turnquill' ); ?></label>
			<label><input type="radio" name="turnquill[source]" value="images" <?php checked( $config['source'], 'images' ); ?>> <?php esc_html_e( 'One image per page', 'turnquill' ); ?></label>
		</p>

		<div class="turnquill-pane" data-pane="pdf">
			<input type="hidden" name="turnquill[pdf_id]" value="<?php echo esc_attr( (string) $config['pdf_id'] ); ?>">
			<button type="button" class="button button-primary" data-turnquill-pick="pdf"><?php esc_html_e( 'Choose PDF', 'turnquill' ); ?></button>
			<span class="turnquill-file"><?php echo esc_html( $pdf ? wp_basename( $pdf ) : __( 'No file chosen.', 'turnquill' ) ); ?></span>
		</div>

		<div class="turnquill-pane" data-pane="images">
			<input type="hidden" name="turnquill[image_ids]" value="<?php echo esc_attr( implode( ',', $config['image_ids'] ) ); ?>">
			<button type="button" class="button button-primary" data-turnquill-pick="images"><?php esc_html_e( 'Choose images', 'turnquill' ); ?></button>
			<span class="description"><?php esc_html_e( 'Add pages, then use Earlier, Later or Remove to edit their order.', 'turnquill' ); ?></span>
			<ol class="turnquill-thumbs">
				<?php foreach ( $config['image_ids'] as $image_id ) : ?>
					<li data-id="<?php echo (int) $image_id; ?>"><?php echo wp_get_attachment_image( $image_id, 'thumbnail' ); ?></li>
				<?php endforeach; ?>
			</ol>
		</div>
	</div>
	<?php
}

function display_meta_box( \WP_Post $post ): void {
	$config   = get_book_config( $post->ID );
	$settings = get_site_settings();
	$logo     = $config['brand_logo_id'] ? wp_get_attachment_image_url( $config['brand_logo_id'], 'medium' ) : '';
	$views    = (int) get_post_meta( $post->ID, VIEWS_META_KEY, true );
	$layouts  = array(
		'auto'   => __( 'Automatic — spreads on wide screens, single pages on phones', 'turnquill' ),
		'spread' => __( 'Always two-page spreads', 'turnquill' ),
		'single' => __( 'Always single pages', 'turnquill' ),
	);
	$themes   = array(
		''      => __( 'Site default', 'turnquill' ),
		'dark'  => __( 'Dark', 'turnquill' ),
		'light' => __( 'Light', 'turnquill' ),
		'auto'  => __( 'Match the visitor\'s device', 'turnquill' ),
	);
	?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="turnquill-layout"><?php esc_html_e( 'Layout', 'turnquill' ); ?></label></th>
			<td>
				<select id="turnquill-layout" name="turnquill[layout]">
					<?php foreach ( $layouts as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $config['layout'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="turnquill-theme"><?php esc_html_e( 'Theme', 'turnquill' ); ?></label></th>
			<td>
				<select id="turnquill-theme" name="turnquill[theme]">
					<?php foreach ( $themes as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $config['theme'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="turnquill-accent"><?php esc_html_e( 'Accent colour', 'turnquill' ); ?></label></th>
			<td>
				<input id="turnquill-accent" type="text" class="small-text code" style="width:7em" name="turnquill[accent]" value="<?php echo esc_attr( $config['accent'] ); ?>" placeholder="<?php echo esc_attr( $settings['accent'] ?: '#1d4ed8' ); ?>" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})">
				<p class="description"><?php esc_html_e( 'A hex colour. Leave empty to use the site default.', 'turnquill' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="turnquill-height"><?php esc_html_e( 'Height', 'turnquill' ); ?></label></th>
			<td>
				<input id="turnquill-height" type="text" class="small-text code" style="width:7em" name="turnquill[height]" value="<?php echo esc_attr( $config['height'] ); ?>" placeholder="<?php echo esc_attr( $settings['height'] ?: '78vh' ); ?>">
				<p class="description"><?php esc_html_e( 'For example 640px or 80vh. Leave empty to use the site default.', 'turnquill' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Reader options', 'turnquill' ); ?></th>
			<td>
				<fieldset>
					<label><input type="checkbox" name="turnquill[show_title]" value="1" <?php checked( $config['show_title'] ); ?>> <?php esc_html_e( 'Show the title bar (with your brand, if set)', 'turnquill' ); ?></label><br>
					<label><input type="checkbox" name="turnquill[share]" value="1" <?php checked( $config['share'] ); ?>> <?php esc_html_e( 'Let readers share a link', 'turnquill' ); ?></label><br>
					<label class="turnquill-download-option" <?php echo 'images' === $config['source'] ? 'hidden' : ''; ?>><input type="checkbox" name="turnquill[download]" value="1" <?php checked( $config['download'] ); ?>> <?php esc_html_e( 'Let readers download the PDF', 'turnquill' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Reading', 'turnquill' ); ?></th>
			<td>
				<fieldset>
					<label><input type="checkbox" name="turnquill[rtl]" value="1" <?php checked( $config['rtl'] ); ?>> <?php esc_html_e( 'Right-to-left book (pages turn the other way)', 'turnquill' ); ?></label><br>
					<label><input type="checkbox" name="turnquill[turn_sound]" value="1" <?php checked( $config['turn_sound'] ); ?>> <?php esc_html_e( 'Play a soft sound when a page turns', 'turnquill' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Branding for this flipbook', 'turnquill' ); ?></th>
			<td>
				<p class="description"><?php esc_html_e( 'Leave a field empty to use the site-wide setting.', 'turnquill' ); ?></p>
				<p>
					<label for="turnquill-book-brand-name"><?php esc_html_e( 'Brand name', 'turnquill' ); ?></label><br>
					<input id="turnquill-book-brand-name" type="text" class="regular-text" name="turnquill[brand_name]" value="<?php echo esc_attr( $config['brand_name'] ); ?>" placeholder="<?php echo esc_attr( $settings['brand_name'] ); ?>">
				</p>
				<p>
					<label for="turnquill-book-brand-url"><?php esc_html_e( 'Brand link', 'turnquill' ); ?></label><br>
					<input id="turnquill-book-brand-url" type="url" class="regular-text code" name="turnquill[brand_url]" value="<?php echo esc_attr( $config['brand_url'] ); ?>" placeholder="<?php echo esc_attr( $settings['brand_url'] ?: 'https://' ); ?>">
				</p>
				<div class="turnquill-logo">
					<input type="hidden" name="turnquill[brand_logo_id]" value="<?php echo esc_attr( (string) $config['brand_logo_id'] ); ?>">
					<img src="<?php echo esc_url( (string) $logo ); ?>" alt="" <?php echo $logo ? '' : 'hidden'; ?>>
					<button type="button" class="button" data-turnquill-pick="logo"><?php esc_html_e( 'Choose logo', 'turnquill' ); ?></button>
					<button type="button" class="button-link" data-turnquill-clear="logo" <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Use the site logo', 'turnquill' ); ?></button>
				</div>
			</td>
		</tr>
		<tr class="turnquill-hotspots-row" <?php echo 'images' === $config['source'] ? '' : 'hidden'; ?>>
			<th scope="row"><label for="turnquill-hotspots"><?php esc_html_e( 'Links and videos on pages', 'turnquill' ); ?></label></th>
			<td>
				<textarea id="turnquill-hotspots" class="large-text code" rows="4" name="turnquill[hotspots]"><?php echo esc_textarea( (string) wp_json_encode( (object) $config['hotspots'] ) ); ?></textarea>
				<p class="description">
					<?php esc_html_e( 'For image pages. JSON keyed by page, counting from 0. Each region has a "rect" of [left, top, width, height] as fractions of the page, and one of "url" (a link), "video" (the address of a video file) or "page" (a page to jump to, counting from 0). PDF links work without this.', 'turnquill' ); ?><br>
					<code>{"0":[{"rect":[0.1,0.1,0.3,0.2],"url":"https://example.com"}],"1":[{"rect":[0.2,0.3,0.6,0.4],"video":"https://example.com/clip.mp4"}]}</code>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Views', 'turnquill' ); ?></th>
			<td>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of times the flipbook has been opened. */
						_n( '%s reader open', '%s reader opens', $views, 'turnquill' ),
						number_format_i18n( $views )
					)
				);
				?>
				<p class="description">
					<?php
					echo esc_html(
						counts_views( $post->ID )
							? __( 'Approximate. A returning reader can count again after 30 minutes.', 'turnquill' )
							: __( 'View counting is off. Enable it under Flipbooks → Settings → Privacy.', 'turnquill' )
					);
					?>
				</p>
			</td>
		</tr>
	</table>
	<?php
}

function embed_meta_box( \WP_Post $post ): void {
	if ( 'auto-draft' === $post->post_status ) {
		echo '<p>' . esc_html__( 'Save the flipbook to get its embed codes.', 'turnquill' ) . '</p>';
		return;
	}
	$iframe = sprintf(
		'<iframe src="%s" title="%s" style="width:100%%;height:640px;border:0" allow="fullscreen" loading="lazy"></iframe>',
		esc_url( embed_url( $post->ID ) ),
		esc_attr( get_the_title( $post ) )
	);
	?>
	<p><label for="turnquill-shortcode"><strong><?php esc_html_e( 'Shortcode', 'turnquill' ); ?></strong></label>
	<input id="turnquill-shortcode" type="text" class="widefat code turnquill-copy" readonly value="<?php echo esc_attr( sprintf( '[turnquill id="%d"]', $post->ID ) ); ?>"></p>
	<p><label for="turnquill-iframe"><strong><?php esc_html_e( 'Embed on another site', 'turnquill' ); ?></strong></label>
	<textarea id="turnquill-iframe" class="widefat code turnquill-copy" rows="4" readonly><?php echo esc_textarea( $iframe ); ?></textarea></p>
	<p class="description"><?php esc_html_e( 'In the block editor, add the “Flipbook” block.', 'turnquill' ); ?></p>
	<?php
}

function save_book( int $post_id, \WP_Post $post ): void {
	$nonce = isset( $_POST['turnquill_nonce'] ) ? sanitize_key( wp_unslash( $_POST['turnquill_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'turnquill_save_' . $post_id ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised field by field in sanitize_book_config().
	$input = isset( $_POST['turnquill'] ) && is_array( $_POST['turnquill'] ) ? wp_unslash( $_POST['turnquill'] ) : array();
	// Unticked checkboxes are simply absent from the form, which must read as "off" here.
	foreach ( array( 'download', 'share', 'show_title', 'rtl', 'turn_sound' ) as $toggle ) {
		$input[ $toggle ] = ! empty( $input[ $toggle ] );
	}
	$config = sanitize_book_config( $input );

	if ( ! wp_attachment_is_image( $config['brand_logo_id'] ) || ! current_user_can( 'read_post', $config['brand_logo_id'] ) ) {
		$config['brand_logo_id'] = 0;
	}
	// There is no single file to offer for a book made of images.
	if ( 'images' === $config['source'] ) {
		$config['download'] = false;
	}

	// Only attachments of the right kind may be used as a source.
	if ( 'application/pdf' !== get_post_mime_type( $config['pdf_id'] ) || ! current_user_can( 'read_post', $config['pdf_id'] ) ) {
		$config['pdf_id'] = 0;
	}
	$config['image_ids'] = array_values(
		array_filter(
			$config['image_ids'],
			static function ( $id ) {
				return wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id );
			}
		)
	);

	update_post_meta( $post_id, META_KEY, $config );
	if ( 'images' === $config['source'] ? ! $config['image_ids'] : ! $config['pdf_id'] ) {
		set_transient( 'turnquill_missing_file_' . get_current_user_id(), $post_id, 60 );
	} else {
		delete_transient( 'turnquill_missing_file_' . get_current_user_id() );
	}
}

function admin_assets( string $hook ): void {
	$screen = get_current_screen();
	if ( ! $screen || POST_TYPE !== $screen->post_type ) {
		return;
	}
	$is_editor   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
	$is_settings = POST_TYPE . '_page_turnquill-settings' === $hook;
	if ( ! $is_editor && ! $is_settings ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'turnquill-admin', plugins_url( 'assets/admin.css', TURNQUILL_FILE ), array(), VERSION );
	wp_enqueue_script( 'turnquill-admin', plugins_url( 'assets/admin.js', TURNQUILL_FILE ), array( 'media-editor' ), VERSION, true );
	wp_localize_script(
		'turnquill-admin',
		'turnquillAdmin',
		array(
			'choosePdf'    => __( 'Choose a PDF', 'turnquill' ),
			'chooseImages' => __( 'Choose page images', 'turnquill' ),
			'chooseLogo'   => __( 'Choose a logo', 'turnquill' ),
			'use'          => __( 'Use selection', 'turnquill' ),
			'none'         => __( 'No file chosen.', 'turnquill' ),
			'earlier'      => __( 'Earlier', 'turnquill' ),
			'later'        => __( 'Later', 'turnquill' ),
			'remove'       => __( 'Remove', 'turnquill' ),
		)
	);
}

/**
 * Adds a shortcode column to the list of flipbooks.
 *
 * @param array<string,string> $columns List table columns.
 * @return array<string,string>
 */
function list_columns( array $columns ): array {
	$date = $columns['date'] ?? null;
	unset( $columns['date'] );
	$columns['turnquill_shortcode'] = __( 'Shortcode', 'turnquill' );
	if ( null !== $date ) {
		$columns['date'] = $date;
	}
	return $columns;
}

function list_column( string $column, int $post_id ): void {
	if ( 'turnquill_shortcode' === $column ) {
		printf( '<code>[turnquill id="%d"]</code>', (int) $post_id );
	}
}

/** Explain missing or rejected sources after the editor redirects. */
function missing_file_notice(): void {
	$id = get_transient( 'turnquill_missing_file_' . get_current_user_id() );
	if ( ! $id ) {
		return;
	}
	delete_transient( 'turnquill_missing_file_' . get_current_user_id() );
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Flipbook saved without a readable source. Choose a PDF or page images you can access.', 'turnquill' ) . '</p></div>';
}
