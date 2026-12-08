<?php
/**
 * The check that works out which images are in use.
 *
 * It runs in short steps so it never times out, however big the site is:
 *   index  - list every image and add up the space its files take
 *   direct - featured images, product galleries, category images, logo, site icon, widgets and other settings
 *   posts  - the content of every page, post, product, template and reusable block
 *   meta   - custom fields that hold image addresses (page builders such as Elementor store their layouts here)
 *   fields - Advanced Custom Fields image and gallery fields
 *   finish - mark each image as in use or not
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/** The uploads folder as it appears in a web address, such as /wp-content/uploads. */
function imgw_upload_path() {
	static $path = null;
	if ( null === $path ) {
		$up   = wp_get_upload_dir();
		$path = untrailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) );
		if ( '' === $path ) {
			$path = untrailingslashit( (string) preg_replace( '#^https?:#i', '', $up['baseurl'] ) );
		}
	}
	return $path;
}

/**
 * The two ways the uploads folder is written in the database (plain, and with escaped slashes), ready for LIKE.
 *
 * @return array
 */
function imgw_like_patterns() {
	global $wpdb;
	$path = imgw_upload_path() . '/';
	return array(
		'%' . $wpdb->esc_like( $path ) . '%',
		'%' . $wpdb->esc_like( str_replace( '/', '\\/', $path ) ) . '%',
	);
}

/**
 * Numbers in a piece of content that could be image IDs.
 *
 * @param string $text Content.
 * @return int[]
 */
function imgw_ids_in_text( $text ) {
	$ids = array();
	/* <img class="wp-image-123"> */
	if ( preg_match_all( '/wp-image-(\d{1,10})/', $text, $m ) ) {
		$ids = $m[1];
	}
	/* Blocks and page builders: "id":123, "mediaId":123 ... */
	if ( preg_match_all( '/"(?:id|mediaId|mediaID|imageId|imageID|image_id|attachment_id|attachmentId|backgroundImageId|logo)"\s*:\s*"?(\d{1,10})"?/', $text, $m ) ) {
		$ids = array_merge( $ids, $m[1] );
	}
	/* "ids":[1,2,3] */
	if ( preg_match_all( '/"(?:ids|images|imageIds)"\s*:\s*\[([\d,\s"]+)\]/', $text, $m ) ) {
		foreach ( $m[1] as $list ) {
			$ids = array_merge( $ids, preg_split( '/\D+/', $list, -1, PREG_SPLIT_NO_EMPTY ) );
		}
	}
	/* Shortcodes and data attributes: [gallery ids="1,2,3"], image="123", data-id="123" */
	if ( preg_match_all( '/\b(?:ids?|images?|image_id|img_id|attachment_id|include)=(?:"|\'|&quot;)([\d,\s]+)/', $text, $m ) ) {
		foreach ( $m[1] as $list ) {
			$ids = array_merge( $ids, preg_split( '/\D+/', $list, -1, PREG_SPLIT_NO_EMPTY ) );
		}
	}
	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * Keys for every uploaded image whose address appears in a piece of content.
 *
 * @param string $text Content.
 * @return string[]
 */
function imgw_keys_in_text( $text ) {
	static $re = null;
	if ( null === $re ) {
		$re = '#' . preg_quote( imgw_upload_path(), '#' ) . '/([^"\'\s<>()\\\\?\#,]+?\.(?:jpe?g|png|gif|webp|avif|svg|bmp|ico|tiff?|heic))#i';
	}
	$keys = array();
	if ( preg_match_all( $re, $text, $m ) ) {
		foreach ( array_unique( $m[1] ) as $rel ) {
			$keys[] = imgw_key( rawurldecode( $rel ) );
		}
	}
	return array_values( array_unique( $keys ) );
}

/**
 * Keeps only the numbers that really are images in the media library.
 *
 * @param int[] $ids Possible IDs.
 * @return int[]
 */
function imgw_valid_ids( $ids ) {
	global $wpdb;
	$out = array();
	foreach ( array_chunk( array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) ), 500 ) as $chunk ) {
		$in = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only a list of %d placeholders, and the values are passed as one array.
		$out = array_merge( $out, $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM %i WHERE attachment_id IN ($in)", array_merge( array( imgw_table( 'images' ) ), $chunk ) ) ) );
	}
	return array_map( 'intval', $out );
}

/**
 * Every image a piece of content refers to, by ID or by address.
 *
 * @param string $text     Content.
 * @param bool   $with_ids Also look for IDs (not only addresses).
 * @return int[] Attachment IDs.
 */
function imgw_refs_in_text( $text, $with_ids = true ) {
	global $wpdb;
	$text = (string) $text;
	if ( '' === $text ) {
		return array();
	}
	$text = str_replace( '\\/', '/', $text );
	$out  = $with_ids ? imgw_valid_ids( imgw_ids_in_text( $text ) ) : array();
	foreach ( array_chunk( imgw_keys_in_text( $text ), 200 ) as $chunk ) {
		$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only a list of %s placeholders, and the values are passed as one array.
		$out = array_merge( $out, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM %i WHERE file_key IN ($in)", array_merge( array( imgw_table( 'images' ) ), $chunk ) ) ) ) );
	}
	return array_values( array_unique( $out ) );
}

/**
 * Records where images were found.
 *
 * @param array $items Each: attachment ID, kind, object ID, note.
 */
function imgw_add_usage( $items ) {
	global $wpdb;
	foreach ( array_chunk( $items, 200 ) as $chunk ) {
		$sql  = array();
		$args = array();
		foreach ( $chunk as $it ) {
			$sql[]  = '(%d, %s, %d, %s)';
			$args[] = (int) $it[0];
			$args[] = (string) $it[1];
			$args[] = isset( $it[2] ) ? (int) $it[2] : 0;
			$args[] = isset( $it[3] ) ? substr( (string) $it[3], 0, 64 ) : '';
		}
		$values = implode( ',', $sql );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $values is only a list of (%d, %s, %d, %s) placeholder groups, and the values are passed as one array.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (attachment_id, kind, object_id, note) VALUES $values", array_merge( array( imgw_table( 'usage' ) ), $args ) ) );
	}
}

/**
 * Runs the check for a few seconds and reports how far it has got.
 *
 * @param bool $restart Start again from the beginning.
 * @return array phase, percent, done.
 */
function imgw_scan_step( $restart = false ) {
	global $wpdb;
	$st = get_option( 'imgw_scan' );
	if ( $restart || ! is_array( $st ) || empty( $st['phase'] ) || 'done' === $st['phase'] ) {
		$st = array(
			'phase'    => 'index',
			'cur'      => 0,
			'count'    => 0,
			'total'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE %s", 'image/%' ) ),
			'max_post' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
			'max_meta' => (int) $wpdb->get_var( "SELECT MAX(meta_id) FROM {$wpdb->postmeta}" ),
			'started'  => gmdate( 'Y-m-d H:i:s' ),
		);
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', imgw_table( 'usage' ) ) );
	}

	$t0 = microtime( true );
	do {
		$fn = 'imgw_scan_' . $st['phase'];
		$st = $fn( $st );
	} while ( 'done' !== $st['phase'] && microtime( true ) - $t0 < 5 );

	update_option( 'imgw_scan', $st, false );

	$pct = 100;
	switch ( $st['phase'] ) {
		case 'index':
			$pct = $st['total'] ? 40 * $st['count'] / $st['total'] : 0;
			break;
		case 'direct':
			$pct = 40;
			break;
		case 'posts':
			$pct = 45 + ( $st['max_post'] ? 30 * $st['cur'] / $st['max_post'] : 0 );
			break;
		case 'meta':
			$pct = 75 + ( $st['max_meta'] ? 17 * $st['cur'] / $st['max_meta'] : 0 );
			break;
		case 'fields':
			$pct = 92 + ( $st['max_meta'] ? 6 * $st['cur'] / $st['max_meta'] : 0 );
			break;
		case 'finish':
			$pct = 99;
			break;
	}
	return array(
		'phase'   => $st['phase'],
		'percent' => (int) min( 100, max( 0, round( $pct ) ) ),
		'done'    => 'done' === $st['phase'],
	);
}

/**
 * Step 1: list the images and measure their files.
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_index( $st ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE %s AND ID > %d ORDER BY ID LIMIT 40", 'image/%', $st['cur'] ) );
	if ( ! $ids ) {
		/* Forget images that have been deleted since the last check. */
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE scanned < %s', imgw_table( 'images' ), $st['started'] ) );
		$st['phase'] = 'direct';
		$st['cur']   = 0;
		return $st;
	}
	foreach ( $ids as $id ) {
		imgw_index_attachment( (int) $id );
		$st['cur'] = (int) $id;
		++$st['count'];
	}
	return $st;
}

/**
 * Step 2: places that point at an image by its ID, and site-wide settings.
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_direct( $st ) {
	global $wpdb;

	/* Featured images (pages, posts, products and product variations). Revisions and the bin do not count. */
	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO %i (attachment_id, kind, object_id, note)
			SELECT i.attachment_id, 'featured', pm.post_id, ''
			FROM {$wpdb->postmeta} pm
			JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			JOIN %i i ON i.attachment_id = CAST(pm.meta_value AS UNSIGNED)
			WHERE pm.meta_key = '_thumbnail_id' AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft')",
			imgw_table( 'usage' ),
			imgw_table( 'images' )
		)
	);

	/* WooCommerce product galleries. */
	$items = array();
	$rows  = $wpdb->get_results( "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_product_image_gallery' AND pm.meta_value <> '' AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft')" );
	foreach ( $rows as $r ) {
		foreach ( wp_parse_id_list( $r->meta_value ) as $aid ) {
			$items[] = array( $aid, 'gallery', $r->post_id );
		}
	}

	/* Category and other term images. */
	$rows = $wpdb->get_results( "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ('thumbnail_id','image_id','image') AND meta_value <> ''" );
	foreach ( $rows as $r ) {
		if ( ctype_digit( (string) $r->meta_value ) ) {
			$items[] = array( (int) $r->meta_value, 'term', $r->term_id );
		}
	}

	/* Settings that hold an image ID. */
	foreach ( array( 'site_icon', 'woocommerce_placeholder_image', 'woocommerce_email_header_image_id' ) as $opt ) {
		$v = get_option( $opt );
		if ( $v && is_numeric( $v ) ) {
			$items[] = array( (int) $v, 'option', 0, $opt );
		}
	}
	if ( get_theme_mod( 'custom_logo' ) ) {
		$items[] = array( (int) get_theme_mod( 'custom_logo' ), 'option', 0, 'custom_logo' );
	}
	$header = get_theme_mod( 'header_image_data' );
	if ( is_object( $header ) && ! empty( $header->attachment_id ) ) {
		$items[] = array( (int) $header->attachment_id, 'option', 0, 'header_image' );
	}

	/* Keep only real images. */
	$valid = array_flip( imgw_valid_ids( wp_list_pluck( $items, 0 ) ) );
	$items = array_filter(
		$items,
		function ( $it ) use ( $valid ) {
			return isset( $valid[ (int) $it[0] ] );
		}
	);

	list( $like, $like_json ) = imgw_like_patterns();

	/* Term descriptions and term fields that contain image addresses. */
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, description AS v FROM {$wpdb->term_taxonomy} WHERE description LIKE %s", $like ) );
	$rows = array_merge( $rows, $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_value AS v FROM {$wpdb->termmeta} WHERE meta_value LIKE %s OR meta_value LIKE %s", $like, $like_json ) ) );
	foreach ( $rows as $r ) {
		foreach ( imgw_refs_in_text( $r->v ) as $aid ) {
			$items[] = array( $aid, 'term', $r->term_id );
		}
	}

	/* Settings that contain image addresses: theme options, the Customiser, widgets, plugin settings. */
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, option_value FROM {$wpdb->options}
			WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s
			AND (option_value LIKE %s OR option_value LIKE %s)",
			$wpdb->esc_like( '_transient' ) . '%',
			$wpdb->esc_like( '_site_transient' ) . '%',
			$wpdb->esc_like( 'imgw_' ) . '%',
			$like,
			$like_json
		)
	);
	foreach ( $rows as $r ) {
		foreach ( imgw_refs_in_text( $r->option_value, 0 === strpos( $r->option_name, 'widget_' ) ) as $aid ) {
			$items[] = array( $aid, 'option', 0, $r->option_name );
		}
	}

	imgw_add_usage( $items );
	$st['phase'] = 'posts';
	$st['cur']   = 0;
	return $st;
}

/**
 * Step 3: the content of pages, posts, products, templates and reusable blocks.
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_posts( $st ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_content, p.post_excerpt FROM {$wpdb->posts} p
			WHERE p.ID > %d AND p.post_type NOT IN ('attachment','revision') AND p.post_status NOT IN ('trash','auto-draft')
			AND (p.post_content <> '' OR p.post_excerpt <> '')
			ORDER BY p.ID LIMIT 40",
			$st['cur']
		)
	);
	if ( ! $rows ) {
		$st['phase'] = 'meta';
		$st['cur']   = 0;
		return $st;
	}
	$items = array();
	foreach ( $rows as $r ) {
		foreach ( imgw_refs_in_text( $r->post_content . "\n" . $r->post_excerpt ) as $aid ) {
			$items[] = array( $aid, 'content', $r->ID );
		}
		$st['cur'] = (int) $r->ID;
	}
	imgw_add_usage( $items );
	return $st;
}

/**
 * Step 4: custom fields that contain image addresses (Elementor and other page builders, sliders, SEO images).
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_meta( $st ) {
	global $wpdb;
	list( $like, $like_json ) = imgw_like_patterns();
	$rows                     = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pm.meta_id, pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm
			JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_id > %d AND p.post_type NOT IN ('attachment','revision') AND p.post_status NOT IN ('trash','auto-draft')
			AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s)
			ORDER BY pm.meta_id LIMIT 20",
			$st['cur'],
			$like,
			$like_json
		)
	);
	if ( ! $rows ) {
		$st['phase'] = class_exists( 'ACF' ) ? 'fields' : 'finish';
		$st['cur']   = 0;
		return $st;
	}
	$items = array();
	foreach ( $rows as $r ) {
		foreach ( imgw_refs_in_text( $r->meta_value ) as $aid ) {
			$items[] = array( $aid, 'meta', $r->post_id );
		}
		$st['cur'] = (int) $r->meta_id;
	}
	imgw_add_usage( $items );
	return $st;
}

/**
 * Step 5: Advanced Custom Fields image and gallery fields, which store image IDs.
 * ACF marks each of its fields with a second row: _name => field_xxx.
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_fields( $st ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.meta_id, m.post_id, m.meta_value FROM {$wpdb->postmeta} m
			JOIN {$wpdb->postmeta} k ON k.post_id = m.post_id AND k.meta_key = CONCAT('_', m.meta_key) AND k.meta_value LIKE %s
			JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_id > %d AND m.meta_value <> '' AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft')
			AND (m.meta_value REGEXP '^[0-9]+$' OR m.meta_value LIKE %s)
			ORDER BY m.meta_id LIMIT 500",
			$wpdb->esc_like( 'field_' ) . '%',
			$st['cur'],
			'a:%'
		)
	);
	if ( ! $rows ) {
		$st['phase'] = 'finish';
		$st['cur']   = 0;
		return $st;
	}
	$found = array();
	foreach ( $rows as $r ) {
		$ids = array();
		if ( ctype_digit( (string) $r->meta_value ) ) {
			$ids[] = (int) $r->meta_value;
		} elseif ( preg_match_all( '/s:\d+:"(\d{1,10})";|;i:(\d{1,10});/', $r->meta_value, $m ) ) {
			$ids = array_merge( $m[1], $m[2] );
		}
		foreach ( $ids as $aid ) {
			if ( (int) $aid ) {
				$found[] = array( (int) $aid, 'field', $r->post_id );
			}
		}
		$st['cur'] = (int) $r->meta_id;
	}
	$valid = array_flip( imgw_valid_ids( wp_list_pluck( $found, 0 ) ) );
	imgw_add_usage(
		array_filter(
			$found,
			function ( $it ) use ( $valid ) {
				return isset( $valid[ $it[0] ] );
			}
		)
	);
	return $st;
}

/**
 * Step 6: mark every image as in use or not.
 *
 * @param array $st State.
 * @return array
 */
function imgw_scan_finish( $st ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET used = 0', imgw_table( 'images' ) ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET used = 1 WHERE attachment_id IN (SELECT attachment_id FROM %i)', imgw_table( 'images' ), imgw_table( 'usage' ) ) );
	update_option( 'imgw_last_scan', time(), false );
	$st['phase'] = 'done';
	return $st;
}

/**
 * A last look before an image is deleted, in case it has been put to use since the check ran.
 *
 * @param int $id Attachment ID.
 * @return bool
 */
function imgw_quick_used( $id ) {
	global $wpdb;
	$id = (int) $id;
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft') LIMIT 1", (string) $id ) ) ) {
		return true;
	}
	$rel = imgw_rel( (string) get_attached_file( $id ) );
	if ( false === $rel ) {
		return false;
	}
	$stem  = preg_replace( '/(?:-scaled|-rotated|-e\d{13}|-\d+x\d+)*\.[a-z0-9]+$/i', '', $rel );
	$posts = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.post_content FROM {$wpdb->posts} p
			WHERE p.post_type NOT IN ('attachment','revision') AND p.post_status NOT IN ('trash','auto-draft')
			AND (p.post_content LIKE %s OR p.post_content LIKE %s) LIMIT 20",
			'%' . $wpdb->esc_like( $stem ) . '%',
			'%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%'
		)
	);
	foreach ( $posts as $content ) {
		if ( in_array( $id, imgw_refs_in_text( $content ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The automatic check: off, every day or every week (Settings).
 * It does the same work as "Check now", a few seconds at a time, until it is finished.
 */
function imgw_schedule_check() {
	$s    = imgw_settings();
	$next = wp_next_scheduled( 'imgw_auto_check' );
	$have = $next ? wp_get_schedule( 'imgw_auto_check' ) : 'off';
	if ( $have === $s['schedule'] ) {
		return;
	}
	wp_clear_scheduled_hook( 'imgw_auto_check' );
	if ( 'off' !== $s['schedule'] ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, $s['schedule'], 'imgw_auto_check' );
	}
}

/**
 * One run of the automatic check. If it does not finish in the time allowed, it carries on a minute later.
 *
 * @param bool $restart Start a new check (true) or carry on with the one in progress (false).
 */
function imgw_auto_check_run( $restart ) {
	$t0 = microtime( true );
	do {
		$step    = imgw_scan_step( $restart );
		$restart = false;
	} while ( empty( $step['done'] ) && microtime( true ) - $t0 < 20 );
	if ( empty( $step['done'] ) && ! wp_next_scheduled( 'imgw_auto_check_more' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'imgw_auto_check_more' );
	}
}
add_action(
	'imgw_auto_check',
	function () {
		imgw_auto_check_run( true );
	}
);
add_action(
	'imgw_auto_check_more',
	function () {
		imgw_auto_check_run( false );
	}
);
