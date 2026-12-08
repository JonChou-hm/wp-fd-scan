<?php
/**
 * Admin: Media > Uploadwise. The menu, the header, Overview and Settings.
 * The Images and Duplicates screens are in admin-images.php, Alt text and descriptions in admin-text.php.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

add_action(
	'admin_menu',
	function () {
		add_media_page( __( 'Uploadwise', 'uploadwise' ), __( 'Uploadwise', 'uploadwise' ), 'manage_options', 'uploadwise', 'imgw_admin_page' );
	}
);

/** Which screen is showing. */
function imgw_current_tab() {
	$tab = sanitize_key( imgw_get( 'tab' ) );
	return in_array( $tab, array( 'images', 'text', 'dupes', 'settings' ), true ) ? $tab : 'overview';
}

/** How the Images screen is laid out for this person: list or grid. Remembered when they switch. */
function imgw_layout() {
	$pick = sanitize_key( imgw_get( 'layout' ) );
	if ( in_array( $pick, array( 'list', 'grid' ), true ) ) {
		update_user_meta( get_current_user_id(), 'imgw_layout', $pick );
		return $pick;
	}
	return 'grid' === get_user_meta( get_current_user_id(), 'imgw_layout', true ) ? 'grid' : 'list';
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'media_page_uploadwise' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'imgw-admin', IMGW_URL . 'assets/admin.css', array(), IMGW_VERSION );
		wp_enqueue_script( 'imgw-admin', IMGW_URL . 'assets/admin.js', array(), IMGW_VERSION, true );
		$trash = defined( 'MEDIA_TRASH' ) && MEDIA_TRASH;
		$tab   = imgw_current_tab();
		$as    = array(
			'text'  => 'text',
			'dupes' => 'dupe',
		);
		wp_localize_script(
			'imgw-admin',
			'imgwData',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'imgw' ),
				'as'    => isset( $as[ $tab ] ) ? $as[ $tab ] : ( 'grid' === imgw_layout() ? 'card' : 'row' ),
				'i18n'  => array(
					'phases'        => array(
						'index'  => __( 'Measuring your images…', 'uploadwise' ),
						'direct' => __( 'Checking featured images, galleries, logo and widgets…', 'uploadwise' ),
						'posts'  => __( 'Reading pages, posts and products…', 'uploadwise' ),
						'meta'   => __( 'Reading page builder layouts and custom fields…', 'uploadwise' ),
						'fields' => __( 'Reading custom fields…', 'uploadwise' ),
						'finish' => __( 'Finishing…', 'uploadwise' ),
						'done'   => __( 'Done.', 'uploadwise' ),
					),
					'starting'      => __( 'Starting…', 'uploadwise' ),
					/* translators: 1: number of images still to do, 2: space saved so far. */
					'optimising'    => __( '%1$s images to go. Saved so far: %2$s', 'uploadwise' ),
					/* translators: %s: number of images still to do. */
					'filling'       => __( '%s images to go.', 'uploadwise' ),
					/* translators: 1: number done, 2: total. */
					'bulk'          => __( 'Working: %1$s of %2$s', 'uploadwise' ),
					'failed'        => __( 'Something went wrong. Please try again.', 'uploadwise' ),
					'confirmDelete' => $trash
						? __( 'Move this image to the bin?', 'uploadwise' )
						: __( 'Delete this image and all its sizes permanently? This cannot be undone.', 'uploadwise' ),
					'confirmBulk'   => $trash
						/* translators: %s: number of images. */
						? __( 'Move %s images to the bin?', 'uploadwise' )
						/* translators: %s: number of images. */
						: __( 'Delete %s images and all their sizes permanently? This cannot be undone. Make sure you have a backup of your site.', 'uploadwise' ),
					'confirmDrop'   => __( 'Delete every saved original? The optimised images stay as they are, but you will no longer be able to restore them.', 'uploadwise' ),
					'confirmCopies' => __( 'Delete every WebP and AVIF copy? Your images stay exactly as they are; visitors will simply be shown the originals again.', 'uploadwise' ),
					'confirmFolder' => __( 'Delete this folder? The images in it stay in your media library.', 'uploadwise' ),
					/* translators: %s: number of images. */
					'selected'      => __( '%s selected', 'uploadwise' ),
					'none'          => __( 'None of the ticked images can have that done to them.', 'uploadwise' ),
					'needText'      => __( 'Type the text to use first.', 'uploadwise' ),
					'saved'         => __( 'Saved', 'uploadwise' ),
					'saving'        => __( 'Saving…', 'uploadwise' ),
					'copied'        => __( 'Copied', 'uploadwise' ),
					'loading'       => __( 'Loading…', 'uploadwise' ),
					'nothing'       => __( '(nothing: this image would be left as it is)', 'uploadwise' ),
					'modes'         => array(
						'empty' => __( 'Only images that have none yet', 'uploadwise' ),
						'title' => __( 'Only titles that still look like a file name', 'uploadwise' ),
					),
					'defaults'      => array(
						'title'       => '{file}',
						'alt'         => '{best}',
						'caption'     => '{title}',
						'description' => '{title}',
					),
				),
			)
		);
	}
);

/* Save settings. */
add_action(
	'admin_post_imgw_save_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'uploadwise' ) );
		}
		check_admin_referer( 'imgw_settings' );
		$was = imgw_copy_format();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in imgw_sanitize_settings().
		update_option( 'imgw_settings', imgw_sanitize_settings( isset( $_POST['imgw'] ) ? wp_unslash( $_POST['imgw'] ) : array() ) );
		$s   = imgw_settings();
		if ( '' !== $was && $was !== ( 'avif' === $s['copy_format'] && imgw_can_make( 'avif' ) ? 'avif' : 'webp' ) ) {
			/* A different format was chosen: the old copies are removed, ready to be made again in the new one. */
			imgw_remove_all_copies();
		}
		imgw_schedule_check();
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'   => 'settings',
					'saved' => 1,
				),
				imgw_base_url()
			)
		);
		exit;
	}
);

/**
 * Header with tabs.
 *
 * @param string $cur Current tab.
 */
function imgw_nav( $cur ) {
	$base  = imgw_base_url();
	$t     = imgw_totals();
	$dupes = empty( $t['images'] ) ? 0 : imgw_counts()['dupes'];
	$tabs  = array(
		'overview' => array( __( 'Overview', 'uploadwise' ), $base, 'dashboard' ),
		'images'   => array( __( 'Images', 'uploadwise' ), add_query_arg( 'tab', 'images', $base ), 'format-gallery' ),
		'text'     => array( __( 'Alt text & descriptions', 'uploadwise' ), add_query_arg( 'tab', 'text', $base ), 'editor-textcolor' ),
		'dupes'    => array( __( 'Duplicates', 'uploadwise' ), add_query_arg( 'tab', 'dupes', $base ), 'admin-page' ),
		'settings' => array( __( 'Settings', 'uploadwise' ), add_query_arg( 'tab', 'settings', $base ), 'admin-generic' ),
	);
	echo '<div class="imgw-head"><div class="brand"><span class="mark"><span class="dashicons dashicons-format-image"></span></span><h1>' . esc_html__( 'Uploadwise', 'uploadwise' ) . '<small>' . esc_html( get_bloginfo( 'name' ) ) . '</small></h1></div><nav class="imgw-nav">';
	foreach ( $tabs as $k => $tab ) {
		printf(
			'<a class="%s" href="%s"><span class="dashicons dashicons-%s"></span>%s%s</a>',
			$k === $cur ? 'on' : '',
			esc_url( $tab[1] ),
			esc_attr( $tab[2] ),
			esc_html( $tab[0] ),
			'dupes' === $k && $dupes ? '<span class="c">' . esc_html( number_format_i18n( $dupes ) ) . '</span>' : ''
		);
	}
	echo '</nav></div>';
}

/** Chooses which screen to show. */
function imgw_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tab = imgw_current_tab();
	echo '<div class="wrap imgw">';
	imgw_nav( $tab );
	$t = imgw_totals();
	if ( empty( $t['images'] ) && in_array( $tab, array( 'images', 'text', 'dupes' ), true ) ) {
		echo '<div class="box imgw-empty"><span class="dashicons dashicons-format-gallery"></span><h2>' . esc_html__( 'Your images have not been checked yet', 'uploadwise' ) . '</h2><p>' . esc_html__( 'Run the first check from the Overview tab and everything will appear here.', 'uploadwise' ) . '</p><p><a class="iw-btn primary" href="' . esc_url( imgw_base_url() ) . '">' . esc_html__( 'Go to Overview', 'uploadwise' ) . '</a></p></div>';
	} elseif ( 'images' === $tab ) {
		imgw_page_images();
	} elseif ( 'text' === $tab ) {
		imgw_page_text();
	} elseif ( 'dupes' === $tab ) {
		imgw_page_dupes();
	} elseif ( 'settings' === $tab ) {
		imgw_page_settings();
	} else {
		imgw_page_overview();
	}
	/* The details panel, shared by every screen. It is filled in when an image is opened. */
	echo '<div id="imgw-drawer" class="imgw-drawer" hidden><div class="shade" data-close></div><aside role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Image details', 'uploadwise' ) . '"><div class="inner"></div></aside></div>';
	echo '</div>';
}

/** A progress bar, hidden until something is running. */
function imgw_progress() {
	echo '<div class="imgw-prog" hidden><span class="bar"><i></i></span><span class="msg"></span></div>';
}

/** Overview. */
function imgw_page_overview() {
	global $wpdb;
	$t      = imgw_totals();
	$last   = imgw_last_scan();
	$images = imgw_table( 'images' );
	$base   = add_query_arg( 'tab', 'images', imgw_base_url() );
	$s      = imgw_settings();

	if ( empty( $t['images'] ) ) {
		echo '<div class="box imgw-empty"><span class="dashicons dashicons-format-gallery"></span><h2>' . esc_html__( 'Let\'s take a look at your images', 'uploadwise' ) . '</h2>';
		echo '<p>' . esc_html__( 'Uploadwise will measure every image in your media library and read through your pages, posts, products, widgets and settings to see which ones are actually being used. Nothing is changed or deleted.', 'uploadwise' ) . '</p>';
		echo '<p><button type="button" class="iw-btn primary big" id="imgw-scan">' . esc_html__( 'Check my images', 'uploadwise' ) . '</button></p>';
		imgw_progress();
		echo '</div>';
		return;
	}

	$c      = imgw_counts();
	$health = imgw_health();
	$tone   = $health['score'] >= 80 ? 'good' : ( $health['score'] >= 50 ? 'warn' : 'bad' );

	/* Headline figures. */
	$kpis = array(
		array( __( 'Images', 'uploadwise' ), number_format_i18n( $t['images'] ), __( 'in your media library', 'uploadwise' ), $base, 'format-gallery', '' ),
		array( __( 'Space used', 'uploadwise' ), imgw_size( $t['bytes'] ), __( 'including every thumbnail size', 'uploadwise' ), $base, 'database', '' ),
		array(
			__( 'Not in use', 'uploadwise' ),
			number_format_i18n( $t['unused'] ),
			/* translators: %s: size on disk. */
			sprintf( __( 'taking up %s', 'uploadwise' ), imgw_size( $t['unused_bytes'] ) ),
			add_query_arg( 'view', 'unused', $base ),
			'hidden',
			$t['unused'] ? 'bad' : '',
		),
		array(
			__( 'Saved by optimising', 'uploadwise' ),
			imgw_size( $t['saved'] ),
			/* translators: %s: number of images. */
			sprintf( __( '%s images optimised', 'uploadwise' ), number_format_i18n( $t['optimised'] ) ),
			add_query_arg( 'view', 'optimised', $base ),
			'performance',
			$t['saved'] ? 'good' : '',
		),
	);
	echo '<div class="kpis">';
	foreach ( $kpis as $k ) {
		printf( '<a class="box kpi %s" href="%s"><span class="ic dashicons dashicons-%s"></span><div class="l">%s</div><div class="v">%s</div><div class="s">%s</div></a>', esc_attr( $k[5] ), esc_url( $k[3] ), esc_attr( $k[4] ), esc_html( $k[0] ), esc_html( $k[1] ), esc_html( $k[2] ) );
	}
	echo '</div>';

	echo '<div class="hero">';

	/* Library health. */
	echo '<div class="box health tone-' . esc_attr( $tone ) . '"><h2>' . esc_html__( 'Library health', 'uploadwise' ) . '</h2><div class="ring"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52" class="bg"/><circle cx="60" cy="60" r="52" class="fg" stroke-dasharray="' . esc_attr( round( 326.7 * $health['score'] / 100, 1 ) ) . ' 326.7"/></svg><div class="num"><b>' . esc_html( $health['score'] ) . '</b><span>' . esc_html__( 'out of 100', 'uploadwise' ) . '</span></div></div><div class="parts">';
	foreach ( $health['parts'] as $p ) {
		echo '<div class="part"><div class="row"><span>' . esc_html( $p[0] ) . '</span><b>' . esc_html( $p[1] ) . '%</b></div><span class="wbar"><i style="width:' . esc_attr( $p[1] ) . '%"></i></span><small>' . esc_html( $p[2] ) . '</small></div>';
	}
	echo '</div></div>';

	/* The check. */
	echo '<div class="box check"><div class="txt"><h2>' . esc_html__( 'Which images are in use?', 'uploadwise' ) . '</h2><p>';
	if ( $last ) {
		/* translators: %s: how long ago, such as "5 minutes". */
		echo esc_html( sprintf( __( 'Last checked %s ago.', 'uploadwise' ), human_time_diff( $last ) ) ) . ' ';
		if ( $t['unchecked'] ) {
			/* translators: %s: number of images. */
			echo esc_html( sprintf( _n( '%s image has been uploaded since then.', '%s images have been uploaded since then.', (int) $t['unchecked'], 'uploadwise' ), number_format_i18n( $t['unchecked'] ) ) ) . ' ';
		}
	} else {
		esc_html_e( 'Your images have not been checked yet.', 'uploadwise' );
	}
	if ( 'off' !== $s['schedule'] ) {
		echo esc_html( 'daily' === $s['schedule'] ? __( 'A new check runs by itself every day.', 'uploadwise' ) : __( 'A new check runs by itself every week.', 'uploadwise' ) );
	}
	echo '</p><p class="muted">' . esc_html__( 'The check reads your pages, posts, products and their galleries, category images, reusable blocks and templates, widgets, logo and site icon, theme and plugin settings, and page builder layouts. It cannot see images written directly into your theme\'s files, so look through the "Not in use" list before deleting, and mark any image you know is needed as "Keep".', 'uploadwise' ) . '</p>';
	imgw_progress();
	echo '</div><div class="go"><button type="button" class="iw-btn primary" id="imgw-scan"><span class="dashicons dashicons-update"></span>' . esc_html__( 'Check now', 'uploadwise' ) . '</button></div></div>';

	echo '</div>';

	/* Things to tidy. */
	$engine = imgw_engine();
	$text   = add_query_arg( 'tab', 'text', imgw_base_url() );
	$todo   = array(
		array(
			'hidden',
			__( 'Images not in use', 'uploadwise' ),
			(int) $t['unused'],
			/* translators: %s: size on disk. */
			$t['unused'] ? sprintf( __( 'Deleting them would free %s. Look through them first.', 'uploadwise' ), imgw_size( $t['unused_bytes'] ) ) : __( 'Every image is being used somewhere.', 'uploadwise' ),
			'<a class="iw-btn" href="' . esc_url( add_query_arg( 'view', 'unused', $base ) ) . '">' . esc_html__( 'Review', 'uploadwise' ) . '</a>',
		),
		array(
			'performance',
			__( 'Images not optimised', 'uploadwise' ),
			$engine ? (int) $t['todo'] : 0,
			! $engine
				? __( 'Your server has no image library (Imagick or GD), so images cannot be optimised. Your host can switch one on.', 'uploadwise' )
				: sprintf(
					/* translators: 1: quality 40-100, 2: the resize rule, 3: image library name. */
					__( 'Recompressed at quality %1$d%2$s, on this server using %3$s.', 'uploadwise' ),
					$s['quality'],
					/* translators: %d: pixels. */
					$s['max_dim'] ? sprintf( __( ', anything over %d pixels scaled down', 'uploadwise' ), $s['max_dim'] ) : '',
					$engine
				) . ' ' . ( $s['backup'] ? __( 'Originals are kept so any image can be put back.', 'uploadwise' ) : __( 'Originals are not being kept, so this cannot be undone.', 'uploadwise' ) ),
			'<button type="button" class="iw-btn primary" id="imgw-opt-all">' . esc_html__( 'Optimise all', 'uploadwise' ) . '</button>',
		),
		array(
			'editor-textcolor',
			__( 'Images with no alt text', 'uploadwise' ),
			$c['noalt'],
			__( 'Alt text describes an image to people who cannot see it and to search engines.', 'uploadwise' ),
			'<a class="iw-btn" href="' . esc_url( add_query_arg( 'view', 'noalt', $text ) ) . '">' . esc_html__( 'Write alt text', 'uploadwise' ) . '</a>',
		),
		array(
			'admin-page',
			__( 'Duplicate images', 'uploadwise' ),
			$c['dupes'],
			/* translators: %s: size on disk. */
			$c['dupes'] ? sprintf( __( 'The same image uploaded more than once. The extra copies take up %s.', 'uploadwise' ), imgw_size( $c['dupe_bytes'] ) ) : __( 'No image has been uploaded twice.', 'uploadwise' ),
			'<a class="iw-btn" href="' . esc_url( add_query_arg( 'tab', 'dupes', imgw_base_url() ) ) . '">' . esc_html__( 'Review', 'uploadwise' ) . '</a>',
		),
	);
	$fmt = imgw_copy_name();
	array_splice(
		$todo,
		2,
		0,
		array(
			array(
				'images-alt2',
				/* translators: %s: image format, WebP or AVIF. */
				sprintf( __( 'Images with no %s copy', 'uploadwise' ), $fmt ),
				'' === imgw_copy_format() ? 0 : (int) $t['conv_todo'],
				'' === imgw_copy_format()
					? __( 'Your server cannot make WebP images, so smaller copies cannot be made. Your host can switch this on.', 'uploadwise' )
					: sprintf(
						/* translators: %s: image format, WebP or AVIF. */
						__( 'A smaller %s copy is made beside each JPEG and PNG and shown to visitors instead. Your images and their addresses do not change.', 'uploadwise' ),
						$fmt
					) . ( $t['conv'] ? ' ' . sprintf(
						/* translators: 1: number of images, 2: size saved. */
						__( 'So far %1$s images have copies, which are %2$s smaller than the originals.', 'uploadwise' ),
						number_format_i18n( $t['conv'] ),
						imgw_size( $t['conv_saved'] )
					) : '' ),
				'<button type="button" class="iw-btn primary" id="imgw-conv-all">' . esc_html__( 'Convert all', 'uploadwise' ) . '</button>',
			),
		)
	);
	if ( $t['missing'] ) {
		$todo[] = array(
			'warning',
			__( 'Images whose file is missing', 'uploadwise' ),
			(int) $t['missing'],
			__( 'They are listed in the media library but the file is no longer on the server, so they show as broken.', 'uploadwise' ),
			'<a class="iw-btn" href="' . esc_url( add_query_arg( 'view', 'missing', $base ) ) . '">' . esc_html__( 'Review', 'uploadwise' ) . '</a>',
		);
	}
	echo '<div class="box todo"><h2>' . esc_html__( 'Things to tidy', 'uploadwise' ) . '</h2>';
	foreach ( $todo as $row ) {
		echo '<div class="item' . ( $row[2] ? '' : ' done' ) . '"><span class="ic dashicons dashicons-' . esc_attr( $row[2] ? $row[0] : 'yes-alt' ) . '"></span><div class="what"><strong>' . esc_html( $row[1] ) . '</strong><span>' . esc_html( $row[3] ) . '</span>';
		if ( 'performance' === $row[0] || 'images-alt2' === $row[0] ) {
			imgw_progress();
		}
		echo '</div><div class="n">' . esc_html( number_format_i18n( $row[2] ) ) . '</div><div class="act">' . ( $row[2] ? wp_kses_post( $row[4] ) : '<span class="ok">' . esc_html__( 'All done', 'uploadwise' ) . '</span>' ) . '</div></div>';
	}
	if ( $t['backup_bytes'] ) {
		echo '<p class="note">';
		/* translators: %s: size on disk. */
		echo esc_html( sprintf( __( 'Saved originals are taking up %s. Once you are happy with how your site looks, delete them to get the full saving.', 'uploadwise' ), imgw_size( $t['backup_bytes'] ) ) );
		echo ' <button type="button" class="button-link imgw-danger" id="imgw-drop-backups">' . esc_html__( 'Delete saved originals', 'uploadwise' ) . '</button></p>';
	}
	if ( $t['conv_bytes'] ) {
		echo '<p class="note">';
		/* translators: 1: image format, WebP or AVIF, 2: size on disk. */
		echo esc_html( sprintf( __( '%1$s copies are taking up %2$s of their own.', 'uploadwise' ), $fmt, imgw_size( $t['conv_bytes'] ) ) ) . ' ';
		$s['copy_serve'] ? esc_html_e( 'Visitors are being shown them in place of the originals.', 'uploadwise' ) : esc_html_e( 'They are not being shown to visitors: that is switched off in Settings.', 'uploadwise' );
		echo ' <button type="button" class="button-link imgw-danger" id="imgw-drop-copies">' . esc_html__( 'Delete the copies', 'uploadwise' ) . '</button></p>';
	}
	echo '</div>';

	echo '<div class="row2">';

	/* Biggest images. */
	$rows = imgw_query_rows( 'all', '', 'size', 8, 0 );
	echo '<div class="box"><h2>' . esc_html__( 'Biggest images', 'uploadwise' ) . '<a href="' . esc_url( $base ) . '">' . esc_html__( 'See all', 'uploadwise' ) . '</a></h2><table class="mini">';
	foreach ( $rows as $r ) {
		echo '<tr><td class="th"><button type="button" class="imgw-open" data-id="' . (int) $r->attachment_id . '">' . wp_get_attachment_image( $r->attachment_id, array( 40, 40 ), true ) . '</button></td><td><button type="button" class="imgw-open link" data-id="' . (int) $r->attachment_id . '">' . esc_html( '' !== $r->post_title ? $r->post_title : wp_basename( (string) $r->file ) ) . '</button><br><span class="muted">' . esc_html( strtoupper( str_replace( array( 'image/', '+xml' ), '', $r->mime ) ) . ' · ' . $r->width . ' × ' . $r->height ) . '</span></td><td>' . wp_kses_post( imgw_used_badge( $r ) ) . '</td><td class="n">' . esc_html( imgw_size( $r->bytes ) ) . '</td></tr>';
	}
	echo '</table></div>';

	/* By type. */
	$types = $wpdb->get_results( $wpdb->prepare( 'SELECT mime, COUNT(*) AS n, SUM(bytes) AS b FROM %i GROUP BY mime ORDER BY b DESC', $images ) );
	echo '<div class="box"><h2>' . esc_html__( 'Space by image type', 'uploadwise' ) . '</h2><div class="stack">';
	$i = 0;
	foreach ( $types as $ty ) {
		$pc = $t['bytes'] ? 100 * $ty->b / $t['bytes'] : 0;
		echo '<i class="k' . (int) ( $i++ % 6 ) . '" style="width:' . esc_attr( round( $pc, 2 ) ) . '%"></i>';
	}
	echo '</div><table class="mini"><tr><th>' . esc_html__( 'Type', 'uploadwise' ) . '</th><th class="n">' . esc_html__( 'Images', 'uploadwise' ) . '</th><th class="n">' . esc_html__( 'Space', 'uploadwise' ) . '</th><th class="n">' . esc_html__( 'Share', 'uploadwise' ) . '</th></tr>';
	$i = 0;
	foreach ( $types as $ty ) {
		$pc = $t['bytes'] ? 100 * $ty->b / $t['bytes'] : 0;
		echo '<tr><td><i class="dot k' . (int) ( $i++ % 6 ) . '"></i>' . esc_html( strtoupper( str_replace( array( 'image/', '+xml' ), '', $ty->mime ) ) ) . '</td><td class="n">' . esc_html( number_format_i18n( $ty->n ) ) . '</td><td class="n">' . esc_html( imgw_size( $ty->b ) ) . '</td><td class="n">' . esc_html( round( $pc ) ) . '%</td></tr>';
	}
	echo '</table></div></div>';
}

/**
 * One setting: a heading and explanation on the left, the control on the right.
 *
 * @param string $title   Heading.
 * @param string $help    Explanation.
 * @param string $control HTML, already escaped.
 */
function imgw_setting( $title, $help, $control ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $control is built from escaped parts by the caller.
	echo '<div class="set"><div class="about"><strong>' . esc_html( $title ) . '</strong><p>' . esc_html( $help ) . '</p></div><div class="ctl">' . $control . '</div></div>';
}

/**
 * An on/off switch.
 *
 * @param string $name  Setting name.
 * @param int    $on    Current value.
 * @param string $label Label.
 * @return string HTML.
 */
function imgw_switch( $name, $on, $label ) {
	return '<label class="sw"><input type="checkbox" name="imgw[' . esc_attr( $name ) . ']" value="1"' . checked( $on, 1, false ) . '><i></i><span>' . esc_html( $label ) . '</span></label>';
}

/** Settings. */
function imgw_page_settings() {
	$s = imgw_settings();
	if ( '' !== imgw_get( 'saved' ) ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings saved.', 'uploadwise' ) . '</p></div>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="imgw-settings"><input type="hidden" name="action" value="imgw_save_settings">';
	wp_nonce_field( 'imgw_settings' );

	echo '<div class="box"><h2>' . esc_html__( 'Optimising', 'uploadwise' ) . '</h2>';
	$presets = array(
		90 => __( 'Light', 'uploadwise' ),
		80 => __( 'Balanced', 'uploadwise' ),
		68 => __( 'Strong', 'uploadwise' ),
	);
	$ctl     = '<div class="seg" id="imgw-presets">';
	foreach ( $presets as $q => $label ) {
		$ctl .= '<button type="button" data-q="' . (int) $q . '" class="' . ( (int) $s['quality'] === $q ? 'on' : '' ) . '">' . esc_html( $label ) . '</button>';
	}
	$ctl .= '</div> <label class="inline"><input type="number" id="imgw-q" name="imgw[quality]" min="40" max="100" step="1" value="' . esc_attr( $s['quality'] ) . '"> ' . esc_html__( 'quality', 'uploadwise' ) . '</label>';
	imgw_setting( __( 'How much to compress', 'uploadwise' ), __( 'For JPEG and WebP images, from 40 to 100. Lower numbers make smaller files; below about 70 the loss of detail starts to show. Balanced (80) suits most sites. PNG images are always compressed without any loss.', 'uploadwise' ), $ctl );
	imgw_setting(
		__( 'Largest width or height', 'uploadwise' ),
		__( 'Bigger images are scaled down to fit when they are optimised. This is where most of the space is saved: photos straight from a camera or phone are far larger than any screen needs. Enter 0 to leave sizes alone.', 'uploadwise' ),
		'<label class="inline"><input type="number" name="imgw[max_dim]" min="0" max="10000" step="10" value="' . esc_attr( $s['max_dim'] ) . '"> ' . esc_html__( 'pixels', 'uploadwise' ) . '</label>'
	);
	imgw_setting(
		__( 'Originals', 'uploadwise' ),
		__( 'Copies are kept in uploads/uploadwise-backup and use space of their own. Once you are happy with how your site looks, delete them from the Overview tab to get the full saving.', 'uploadwise' ),
		imgw_switch( 'backup', $s['backup'], __( 'Keep a copy of each original so it can be restored', 'uploadwise' ) )
	);
	echo '</div>';

	echo '<div class="box"><h2>' . esc_html__( 'WebP and AVIF copies', 'uploadwise' ) . '</h2>';
	if ( '' === imgw_copy_format() ) {
		echo '<p class="bad">' . esc_html__( 'Your server cannot make WebP images, so smaller copies cannot be made. Your host can switch this on.', 'uploadwise' ) . '</p>';
	}
	$ctl = '<select name="imgw[copy_format]"><option value="webp"' . selected( $s['copy_format'], 'webp', false ) . '>' . esc_html__( 'WebP (works in every current browser)', 'uploadwise' ) . '</option>';
	if ( imgw_can_make( 'avif' ) ) {
		$ctl .= '<option value="avif"' . selected( $s['copy_format'], 'avif', false ) . '>' . esc_html__( 'AVIF (smaller still, slower to make)', 'uploadwise' ) . '</option>';
	}
	$ctl .= '</select>';
	imgw_setting( __( 'Format', 'uploadwise' ), imgw_can_make( 'avif' ) ? __( 'Uploadwise makes a smaller copy of each JPEG and PNG beside the original, and never changes the original or its address. Changing the format removes the copies you have, ready to be made again.', 'uploadwise' ) : __( 'Uploadwise makes a smaller copy of each JPEG and PNG beside the original, and never changes the original or its address. Your server cannot make AVIF images, so only WebP is offered.', 'uploadwise' ), $ctl );
	imgw_setting( __( 'Show them to visitors', 'uploadwise' ), __( 'Where an image on your site has a copy, visitors are sent the copy instead. Emails and feeds keep the originals. If you use a page cache, clear it after changing this.', 'uploadwise' ), imgw_switch( 'copy_serve', $s['copy_serve'], __( 'Show the smaller copies in place of the originals', 'uploadwise' ) ) );
	echo '</div>';

	echo '<div class="box"><h2>' . esc_html__( 'New uploads', 'uploadwise' ) . '</h2>';
	imgw_setting( __( 'Optimise', 'uploadwise' ), __( 'Each new image is made smaller as soon as it is uploaded, using the settings above.', 'uploadwise' ), imgw_switch( 'auto', $s['auto'], __( 'Optimise images automatically when they are uploaded', 'uploadwise' ) ) );
	imgw_setting( __( 'Make a copy', 'uploadwise' ), __( 'Each new JPEG or PNG gets its WebP or AVIF copy as soon as it is uploaded.', 'uploadwise' ), imgw_switch( 'copy_auto', $s['copy_auto'], __( 'Make the smaller copy automatically when an image is uploaded', 'uploadwise' ) ) );
	imgw_setting( __( 'Tidy the title', 'uploadwise' ), __( 'WordPress makes an image\'s title from its file name. With this on, "blue-mug_01" becomes "Blue mug 01".', 'uploadwise' ), imgw_switch( 'auto_title', $s['auto_title'], __( 'Turn file names into readable titles', 'uploadwise' ) ) );
	imgw_setting( __( 'Alt text', 'uploadwise' ), __( 'Gives every new image alt text made from its title, so no image goes onto a page without any. You can always improve it afterwards.', 'uploadwise' ), imgw_switch( 'auto_alt', $s['auto_alt'], __( 'Fill in alt text from the title', 'uploadwise' ) ) );
	echo '</div>';

	echo '<div class="box"><h2>' . esc_html__( 'Automatic check', 'uploadwise' ) . '</h2>';
	$ctl = '<select name="imgw[schedule]">';
	foreach (
		array(
			'off'    => __( 'Only when I press "Check now"', 'uploadwise' ),
			'daily'  => __( 'Every day', 'uploadwise' ),
			'weekly' => __( 'Every week', 'uploadwise' ),
		) as $k => $label
	) {
		$ctl .= '<option value="' . esc_attr( $k ) . '"' . selected( $s['schedule'], $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$ctl .= '</select>';
	imgw_setting( __( 'Check which images are in use', 'uploadwise' ), __( 'Keeps the "In use" and "Not in use" lists up to date by themselves. The check runs in the background in short steps. Nothing is ever deleted automatically.', 'uploadwise' ), $ctl );
	echo '</div>';

	echo '<div class="box"><h2>' . esc_html__( 'Removing the plugin', 'uploadwise' ) . '</h2>';
	imgw_setting( __( 'Data', 'uploadwise' ), __( 'This includes your folders (the labels, not the images) and the WebP and AVIF copies Uploadwise made. Your images, their titles, alt text, captions and descriptions are never touched, and saved originals are left in place.', 'uploadwise' ), imgw_switch( 'delete_on_uninstall', $s['delete_on_uninstall'], __( 'Delete all Uploadwise data and settings when the plugin is deleted', 'uploadwise' ) ) );
	echo '</div>';

	echo '<p><button type="submit" class="iw-btn primary big">' . esc_html__( 'Save settings', 'uploadwise' ) . '</button></p></form>';
}
