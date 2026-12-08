<?php
/**
 * One-time import of the Substack export .zip: extract, queue, batch-process,
 * and the TopoSEO Importer for Substack → Import admin screen.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Filesystem helpers ---------- */

if ( ! function_exists( 'toposub_estimate_images' ) ) {
	/**
	 * Estimate total images in the export by sampling HTML files and extrapolating.
	 *
	 * @param array $queue The built import queue (each item has a 'file' path).
	 * @return int Estimated total <img> count across all posts.
	 */
	function toposub_estimate_images( $queue ) {
		$count  = count( $queue );
		if ( ! $count ) {
			return 0;
		}
		$sample = array_slice( $queue, 0, min( 25, $count ) );
		$imgs   = 0;
		$seen   = 0;
		foreach ( $sample as $item ) {
			if ( empty( $item['file'] ) || ! is_readable( $item['file'] ) ) {
				continue;
			}
			$html  = (string) file_get_contents( $item['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$imgs += toposub_count_images_in_html( $html );
			$seen++;
		}
		$avg = $seen ? ( $imgs / $seen ) : 0;
		return (int) round( $avg * $count );
	}
}

if ( ! function_exists( 'toposub_find_file' ) ) {
	/**
	 * Recursively locate a file by name under $dir.
	 *
	 * @param string $dir  Directory to search.
	 * @param string $name Filename to find.
	 * @return string Full path, or ''.
	 */
	function toposub_find_file( $dir, $name ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->getFilename() === $name ) {
				return $f->getPathname();
			}
		}
		return '';
	}
}

if ( ! function_exists( 'toposub_rrmdir' ) ) {
	/**
	 * Recursively delete a directory.
	 *
	 * @param string $dir Directory.
	 */
	function toposub_rrmdir( $dir ) {
		if ( ! $dir || ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $f ) {
			$f->isDir() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() ); // phpcs:ignore
		}
		@rmdir( $dir ); // phpcs:ignore
	}
}

if ( ! function_exists( 'toposub_zip_has_traversal' ) ) {
	/**
	 * Reject zip archives whose entries try to escape the extraction dir (zip-slip).
	 *
	 * @param ZipArchive $zip Opened archive.
	 * @return bool True if any entry is unsafe.
	 */
	function toposub_zip_has_traversal( $zip ) {
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			if ( '' === $name ) {
				continue;
			}
			// Absolute paths or any ".." segment are unsafe.
			if ( 0 === strpos( $name, '/' ) || preg_match( '#(^|[/\\\\])\.\.([/\\\\]|$)#', $name ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'toposub_store_manifest' ) ) {
	/**
	 * Save a lightweight manifest of every importable post in the uploaded export
	 * (slug, title, date, audience), so the Status tab can show what is imported and
	 * what is not — even across separate chunked runs.
	 *
	 * @param array $queue Full importable queue (before audience/date/chunk filters).
	 */
	function toposub_store_manifest( $queue ) {
		$m = array();
		foreach ( $queue as $it ) {
			$m[] = array(
				'slug'     => (string) $it['slug'],
				'title'    => (string) $it['title'],
				'date'     => substr( (string) $it['date'], 0, 10 ),
				'audience' => isset( $it['audience'] ) ? (string) $it['audience'] : '',
			);
		}
		update_option( 'toposub_export_manifest', $m, false );
		update_option( 'toposub_export_manifest_time', time(), false );
	}
}

if ( ! function_exists( 'toposub_status_list' ) ) {
	/**
	 * Render a collapsible card listing manifest rows (date, title, audience). When
	 * $done_map is passed, titles link to the WP post and a "Filed into" column shows.
	 *
	 * @param string     $title      Section heading.
	 * @param array      $rows       Manifest rows.
	 * @param bool       $open       Open by default.
	 * @param string     $pill_class Extra class for the count pill.
	 * @param array|null $done_map   slug => post ID (imported list), or null.
	 */
	function toposub_status_list( $title, $rows, $open, $pill_class = '', $done_map = null ) {
		$n     = count( $rows );
		$limit = (int) apply_filters( 'toposub_status_list_limit', 20 );
		printf(
			'<details class="tsi-card tsi-card--clip"%1$s><summary class="tsi-collapse">%2$s<span>%3$s</span> <span class="tsi-pill %4$s">%5$d</span></summary>',
			$open ? ' open' : '',
			toposub_icon( 'chevron', 16 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $title ),
			esc_attr( $pill_class ),
			(int) $n
		);
		if ( ! $n ) {
			echo '<div class="tsi-table-foot">' . esc_html__( 'None.', 'toposeo-importer-for-substack' ) . '</div></details>';
			return;
		}
		$linked = ( null !== $done_map );
		echo '<div class="tsi-table-wrap"><table class="tsi-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Date', 'toposeo-importer-for-substack' ) . '</th><th>' . esc_html__( 'Title', 'toposeo-importer-for-substack' ) . '</th>';
		if ( $linked ) {
			echo '<th>' . esc_html__( 'Filed into', 'toposeo-importer-for-substack' ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Audience', 'toposeo-importer-for-substack' ) . '</th></tr></thead><tbody>';
		$shown = 0;
		foreach ( $rows as $r ) {
			if ( $shown >= $limit ) {
				break;
			}
			$shown++;
			$paid       = ( 'only_paid' === ( isset( $r['audience'] ) ? $r['audience'] : '' ) );
			$badge      = $paid
				? '<span class="tsi-pill tsi-pill--paid">' . esc_html__( 'Paid', 'toposeo-importer-for-substack' ) . '</span>'
				: '<span class="tsi-pill">' . esc_html__( 'Free', 'toposeo-importer-for-substack' ) . '</span>';
			$title_cell = esc_html( isset( $r['title'] ) ? $r['title'] : '' );
			$filed      = '';
			if ( $linked ) {
				$pid = isset( $done_map[ $r['slug'] ] ) ? (int) $done_map[ $r['slug'] ] : 0;
				if ( $pid ) {
					$link = get_edit_post_link( $pid );
					if ( $link ) {
						$title_cell = '<a href="' . esc_url( $link ) . '">' . $title_cell . '</a>';
					}
					$cats  = get_the_category( $pid );
					$filed = $cats ? esc_html( $cats[0]->name ) : '';
				}
			}
			echo '<tr><td class="tsi-date">' . esc_html( isset( $r['date'] ) ? $r['date'] : '' ) . '</td>';
			echo '<td>' . $title_cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $linked ) {
				echo '<td style="color:#565044;font-size:13px">' . $filed . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '<td class="tsi-shrink">' . $badge . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';
		if ( $n > $shown ) {
			printf( '<div class="tsi-table-foot">%s</div>', esc_html( sprintf( /* translators: 1: shown, 2: total. */ __( 'Showing the %1$d newest of %2$d.', 'toposeo-importer-for-substack' ), (int) $shown, (int) $n ) ) );
		}
		echo '</details>';
	}
}

if ( ! function_exists( 'toposub_render_status_tab' ) ) {
	/**
	 * The Status tab: imported vs not-yet-imported, from the last uploaded export.
	 */
	function toposub_render_status_tab() {
		$manifest   = (array) get_option( 'toposub_export_manifest', array() );
		$when       = (int) get_option( 'toposub_export_manifest_time', 0 );
		$done       = toposub_imported_slugs();
		$site_count = count( $done );
		$import_url = admin_url( 'admin.php?page=toposub-import' );

		if ( ! $manifest ) {
			?>
			<div class="tsi-card"><div class="tsi-card-body">
				<div class="tsi-eyebrow"><?php esc_html_e( 'Import status', 'toposeo-importer-for-substack' ); ?></div>
				<p class="tsi-p" style="margin-top:10px"><?php esc_html_e( 'Upload your Substack export on the Import screen to see which posts are imported and which are still to come — the list is read from the export you upload.', 'toposeo-importer-for-substack' ); ?></p>
				<?php if ( $site_count ) : ?>
					<p class="tsi-hint"><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( '%d Substack post is currently on this site.', '%d Substack posts are currently on this site.', $site_count, 'toposeo-importer-for-substack' ), $site_count ) ); ?></p>
				<?php endif; ?>
				<p style="margin-top:14px"><a class="tsi-btn tsi-btn--primary" href="<?php echo esc_url( $import_url ); ?>"><?php echo toposub_icon( 'arrow-right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Go to Import', 'toposeo-importer-for-substack' ); ?></a></p>
			</div></div>
			<?php
			return;
		}

		$imported = array();
		$pending  = array();
		foreach ( $manifest as $m ) {
			if ( isset( $m['slug'] ) && isset( $done[ $m['slug'] ] ) ) {
				$imported[] = $m;
			} else {
				$pending[] = $m;
			}
		}
		$total = count( $manifest );
		$impn  = count( $imported );
		$pend  = count( $pending );
		$pct   = $total ? (int) round( $impn / $total * 100 ) : 0;
		?>
		<div class="tsi-card"><div class="tsi-card-body">
			<div class="tsi-action" style="padding:0;align-items:flex-end">
				<div>
					<div class="tsi-eyebrow"><?php esc_html_e( 'Import status', 'toposeo-importer-for-substack' ); ?></div>
					<div class="tsi-stat"><span class="tsi-stat-num"><?php echo (int) $impn; ?> <small><?php /* translators: %d: total. */ printf( esc_html__( 'of %d', 'toposeo-importer-for-substack' ), (int) $total ); ?></small></span></div>
					<p class="tsi-stat-desc" style="margin:6px 0 0"><?php /* translators: %d: pending. */ printf( wp_kses( __( 'imported from your last export &middot; <strong>%d</strong> still to import', 'toposeo-importer-for-substack' ), array( 'strong' => array() ) ), (int) $pend ); ?></p>
				</div>
				<?php if ( $pend ) : ?>
					<a class="tsi-btn tsi-btn--primary" href="<?php echo esc_url( $import_url ); ?>"><?php echo toposub_icon( 'download', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Import the next batch', 'toposeo-importer-for-substack' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="tsi-progress"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
			<div class="tsi-progress-meta">
				<span><?php echo $when ? esc_html( sprintf( /* translators: %s: time diff. */ __( 'Export list read %s ago.', 'toposeo-importer-for-substack' ), human_time_diff( $when ) ) ) : ''; ?></span>
				<span><?php /* translators: %d: percent. */ printf( esc_html__( '%d%% done', 'toposeo-importer-for-substack' ), (int) $pct ); ?></span>
			</div>
		</div></div>
		<?php
		if ( ! $pend ) {
			echo '<div class="tsi-notice tsi-notice--success">' . toposub_icon( 'check', 18 ) . '<span>' . esc_html__( 'Everything in this export is imported.', 'toposeo-importer-for-substack' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		toposub_status_list( __( 'Not yet imported', 'toposeo-importer-for-substack' ), $pending, true, '', null );
		toposub_status_list( __( 'Imported', 'toposeo-importer-for-substack' ), $imported, false, 'tsi-pill--success', $done );
	}
}

if ( ! function_exists( 'toposub_gentle_import' ) ) {
	/**
	 * Gentle mode spreads the import's work out so it stays under the CPU/IO limits
	 * of resource-capped shared hosts (e.g. HostGator / CloudLinux LVE), at the cost
	 * of a slower run. On by default; filter to false on a capable host for speed.
	 *
	 * @return bool
	 */
	function toposub_gentle_import() {
		return (bool) apply_filters( 'toposub_gentle_import', true );
	}
}

if ( ! function_exists( 'toposub_gentle_throttle_value' ) ) {
	/**
	 * Microseconds to pause after each image download in gentle mode. Filterable.
	 *
	 * @return int
	 */
	function toposub_gentle_throttle_value() {
		return (int) apply_filters( 'toposub_gentle_throttle_us', 200000 ); // 0.2s.
	}
}

if ( ! function_exists( 'toposub_gentle_image_sizes' ) ) {
	/**
	 * In gentle mode, generate only the thumbnail sizes the imported markup needs,
	 * instead of every registered size — the single biggest CPU/memory cost per
	 * image. Filter toposub_gentle_keep_sizes to change which are kept.
	 *
	 * @param array $sizes Registered intermediate sizes.
	 * @return array
	 */
	function toposub_gentle_image_sizes( $sizes ) {
		$keep = (array) apply_filters( 'toposub_gentle_keep_sizes', array( 'thumbnail', 'medium', 'large' ) );
		return array_intersect_key( (array) $sizes, array_flip( $keep ) );
	}
}

if ( ! function_exists( 'toposub_suggest_categories' ) ) {
	/**
	 * Suggest categories from the parsed archive so a brand-new site isn't left
	 * with everything in Uncategorized. Uses recurring proper nouns (place/topic
	 * names) from titles and subtitles.
	 *
	 * @param array $queue Parsed queue (items have title, subtitle).
	 * @return array List of { name, count }.
	 */
	function toposub_suggest_categories( $queue ) {
		// Frequency of capitalised terms (proper nouns) across title+subtitle.
		$stop = array_flip(
			array(
				'the', 'and', 'but', 'for', 'with', 'from', 'this', 'that', 'what', 'when', 'where', 'why', 'how',
				'you', 'your', 'our', 'their', 'his', 'her', 'its', 'are', 'was', 'were', 'has', 'have', 'had',
				'new', 'old', 'day', 'days', 'week', 'part', 'why', 'into', 'out', 'off', 'about', 'back',
				'substack', 'newsletter', 'post', 'wander', 'wednesday',
			)
		);
		$counts = array();
		foreach ( $queue as $item ) {
			$text = (string) ( $item['title'] . ' ' . $item['subtitle'] );
			if ( ! preg_match_all( '/\b([A-Z][a-zA-Z]{2,})\b/', $text, $m ) ) {
				continue;
			}
			$seen = array();
			foreach ( $m[1] as $w ) {
				$lw = strtolower( $w );
				if ( isset( $stop[ $lw ] ) || isset( $seen[ $lw ] ) ) {
					continue;
				}
				$seen[ $lw ]      = 1;
				$counts[ $w ]     = isset( $counts[ $w ] ) ? $counts[ $w ] + 1 : 1;
			}
		}
		arsort( $counts );
		$out = array();
		foreach ( $counts as $name => $n ) {
			if ( $n < 2 ) {
				continue; // Only terms that recur across posts.
			}
			$out[] = array(
				'name'  => $name,
				'count' => (int) $n,
			);
			if ( count( $out ) >= 12 ) {
				break;
			}
		}
		return $out;
	}
}

/* ---------- Zip-streaming helpers (low I/O) ---------- */

if ( ! function_exists( 'toposub_parse_csv_rows' ) ) {
	/**
	 * Parse CSV text (e.g. posts.csv read from the zip) into rows, via an in-memory
	 * stream so quoted fields and embedded newlines are handled correctly.
	 *
	 * @param string $raw CSV content.
	 * @return array Rows (each an array of cells).
	 */
	function toposub_parse_csv_rows( $raw ) {
		$rows = array();
		$fp   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fp ) {
			return $rows;
		}
		fwrite( $fp, (string) $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		rewind( $fp );
		while ( false !== ( $row = fgetcsv( $fp ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$rows[] = $row;
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $rows;
	}
}

if ( ! function_exists( 'toposub_item_html' ) ) {
	/**
	 * Read a queue item's post HTML — straight from the stored export zip in memory
	 * (low I/O) when available, else from an extracted file (fallback). Keeps one
	 * zip handle open across the batch.
	 *
	 * @param array  $item Queue item (has 'entry' or 'file').
	 * @param string $zip  Path to the stored export zip, or ''.
	 * @return string|false
	 */
	function toposub_item_html( $item, $zip ) {
		if ( ! empty( $item['entry'] ) && $zip && class_exists( 'ZipArchive' ) ) {
			static $open = null;
			static $path = '';
			if ( $path !== $zip ) {
				if ( $open instanceof ZipArchive ) {
					$open->close();
				}
				$open = new ZipArchive();
				$path = $zip;
				if ( true !== $open->open( $zip ) ) {
					$open = null;
					$path = '';
					return false;
				}
			}
			if ( ! $open ) {
				return false;
			}
			$c = $open->getFromName( $item['entry'] );
			return false === $c ? false : $c;
		}
		if ( ! empty( $item['file'] ) && file_exists( $item['file'] ) ) {
			return file_get_contents( $item['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return false;
	}
}

/* ---------- Prepare (read queue from the zip, no mass extraction) ---------- */

if ( ! function_exists( 'toposub_prepare_import' ) ) {
	/**
	 * Extract the export and build the import queue in options.
	 *
	 * @param string $zip_file Path to the uploaded .zip.
	 * @return true|WP_Error
	 */
	function toposub_prepare_import( $zip_file, $filters = array() ) {
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'toposub-import/' . time();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dir', __( 'Could not create a folder inside wp-content/uploads.', 'toposeo-importer-for-substack' ) );
		}

		$queue      = array();
		$img_avg    = 0.0;
		$stored_zip = '';

		if ( class_exists( 'ZipArchive' ) ) {
			// Low-I/O path: read posts.csv and each post's HTML straight from the zip
			// instead of extracting hundreds of files to disk (which can spike disk
			// I/O and knock over a fragile shared-hosting MySQL). Keep a copy of the
			// zip so the batched import can read from it across requests.
			$stored_zip = $dir . '/source.zip';
			if ( ! @copy( $zip_file, $stored_zip ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				$stored_zip = $zip_file;
			}
			$z = new ZipArchive();
			if ( true !== $z->open( $stored_zip ) ) {
				toposub_rrmdir( $dir );
				return new WP_Error( 'zip', __( 'That file does not look like a Substack export .zip.', 'toposeo-importer-for-substack' ) );
			}
			if ( toposub_zip_has_traversal( $z ) ) {
				$z->close();
				toposub_rrmdir( $dir );
				return new WP_Error( 'zip_slip', __( 'That .zip contains unsafe file paths and was rejected.', 'toposeo-importer-for-substack' ) );
			}

			$prefix  = '';
			$csv_raw = false;
			for ( $i = 0; $i < $z->numFiles; $i++ ) {
				$name = (string) $z->getNameIndex( $i );
				if ( 'posts.csv' === basename( $name ) ) {
					$prefix  = ( false !== strpos( $name, '/' ) ) ? substr( $name, 0, strrpos( $name, '/' ) + 1 ) : '';
					$csv_raw = $z->getFromIndex( $i );
					break;
				}
			}
			if ( false === $csv_raw ) {
				$z->close();
				toposub_rrmdir( $dir );
				return new WP_Error( 'csv', __( 'Could not find posts.csv inside the export.', 'toposeo-importer-for-substack' ) );
			}

			$rows = toposub_parse_csv_rows( $csv_raw );
			$head = $rows ? array_shift( $rows ) : array();
			foreach ( $rows as $row ) {
				if ( count( $row ) !== count( $head ) ) {
					continue;
				}
				$r = array_combine( $head, $row );
				if ( empty( $r['post_id'] ) ) {
					continue;
				}
				if ( isset( $r['is_published'] ) && 'true' !== strtolower( trim( $r['is_published'] ) ) ) {
					continue;
				}
				if ( isset( $r['type'] ) ) {
					$type = strtolower( trim( $r['type'] ) );
					if ( ! in_array( $type, array( 'newsletter', 'podcast', '' ), true ) ) {
						continue;
					}
				}
				$entry = $prefix . 'posts/' . $r['post_id'] . '.html';
				if ( false === $z->locateName( $entry ) ) {
					continue;
				}
				$queue[] = array(
					'slug'     => toposub_slug_from_post_id( $r['post_id'] ),
					'title'    => ! empty( $r['title'] ) ? $r['title'] : toposub_slug_from_post_id( $r['post_id'] ),
					'subtitle' => isset( $r['subtitle'] ) ? $r['subtitle'] : '',
					'date'     => ! empty( $r['post_date'] ) ? $r['post_date'] : 'now',
					'audience' => isset( $r['audience'] ) ? sanitize_key( $r['audience'] ) : '',
					'entry'    => $entry,
				);
			}

			// Average images/post from a small sample read straight from the zip.
			$imgs = 0;
			$seen = 0;
			foreach ( array_slice( $queue, 0, 25 ) as $it ) {
				$c = $z->getFromName( $it['entry'] );
				if ( false === $c ) {
					continue;
				}
				$imgs += toposub_count_images_in_html( $c );
				$seen++;
			}
			$img_avg = $seen ? ( $imgs / $seen ) : 0;
			$z->close();
		} else {
			// Fallback (no ZipArchive): extract to disk and read files.
			toposub_media_includes();
			WP_Filesystem();
			$res = unzip_file( $zip_file, $dir );
			if ( is_wp_error( $res ) ) {
				toposub_rrmdir( $dir );
				return $res;
			}
			$csv = toposub_find_file( $dir, 'posts.csv' );
			if ( ! $csv ) {
				toposub_rrmdir( $dir );
				return new WP_Error( 'csv', __( 'Could not find posts.csv inside the export.', 'toposeo-importer-for-substack' ) );
			}
			$base = dirname( $csv );
			$fh   = fopen( $csv, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $fh ) {
				toposub_rrmdir( $dir );
				return new WP_Error( 'csv_open', __( 'Could not read posts.csv.', 'toposeo-importer-for-substack' ) );
			}
			$head = fgetcsv( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $head ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				toposub_rrmdir( $dir );
				return new WP_Error( 'csv_head', __( 'posts.csv has no header row.', 'toposeo-importer-for-substack' ) );
			}
			while ( false !== ( $row = fgetcsv( $fh ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( count( $row ) !== count( $head ) ) {
					continue;
				}
				$r = array_combine( $head, $row );
				if ( empty( $r['post_id'] ) ) {
					continue;
				}
				if ( isset( $r['is_published'] ) && 'true' !== strtolower( trim( $r['is_published'] ) ) ) {
					continue;
				}
				if ( isset( $r['type'] ) ) {
					$type = strtolower( trim( $r['type'] ) );
					if ( ! in_array( $type, array( 'newsletter', 'podcast', '' ), true ) ) {
						continue;
					}
				}
				$html_file = $base . '/posts/' . $r['post_id'] . '.html';
				if ( ! file_exists( $html_file ) ) {
					continue;
				}
				$queue[] = array(
					'slug'     => toposub_slug_from_post_id( $r['post_id'] ),
					'title'    => ! empty( $r['title'] ) ? $r['title'] : toposub_slug_from_post_id( $r['post_id'] ),
					'subtitle' => isset( $r['subtitle'] ) ? $r['subtitle'] : '',
					'date'     => ! empty( $r['post_date'] ) ? $r['post_date'] : 'now',
					'audience' => isset( $r['audience'] ) ? sanitize_key( $r['audience'] ) : '',
					'file'     => $html_file,
				);
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$img_avg = count( $queue ) ? ( toposub_estimate_images( $queue ) / count( $queue ) ) : 0;
		}

		if ( ! $queue ) {
			toposub_rrmdir( $dir );
			return new WP_Error( 'empty', __( 'No published posts were found in that export.', 'toposeo-importer-for-substack' ) );
		}

		// Record the full set of importable posts in this export, for the Status
		// tab's "imported vs not yet imported" view.
		toposub_store_manifest( $queue );

		// Skip posts already fully imported, so a re-run (or "N at a time") brings in
		// only NEW posts instead of reprocessing the whole export.
		$done = toposub_imported_slugs();
		if ( $done ) {
			$queue = array_values(
				array_filter(
					$queue,
					function ( $it ) use ( $done ) {
						return empty( $done[ $it['slug'] ] );
					}
				)
			);
		}
		if ( ! $queue ) {
			toposub_rrmdir( $dir );
			return new WP_Error( 'all_done', __( 'Everything in this export (matching your current filters) is already imported. See the Status tab for what is on the site.', 'toposeo-importer-for-substack' ) );
		}

		$remaining   = count( $queue );
		$capped_from = 0;

		$posts      = count( $queue );
		$est_images = (int) round( $img_avg * $posts );
		$oversize   = false;

		update_option( 'toposub_import_queue', $queue, false );
		delete_option( 'toposub_link_queue' ); // A fresh run rebuilds the link phase at completion.
		update_option( 'toposub_import_total', $posts, false );
		update_option(
			'toposub_import_meta',
			array(
				'posts'       => $posts,
				'est_images'  => $est_images,
				'oversize'    => $oversize ? 1 : 0,
				'capped_from' => (int) $capped_from,
				'remaining'   => (int) $remaining,
			),
			false
		);
		// Always land on the wizard review step first (category suggestions, summary);
		// the "Start import" button confirms and begins the run.
		update_option( 'toposub_import_confirmed', 0, false );
		delete_option( 'toposub_import_suggestions' );
		delete_option( 'toposub_import_ai_filing' );
		update_option(
			'toposub_import_stats',
			array(
				'added'   => 0,
				'updated' => 0,
				'skipped' => 0,
				'dir'     => $dir,
				'zip'     => $stored_zip,
			),
			false
		);
		return true;
	}
}

/* ---------- Batch processing ---------- */

if ( ! function_exists( 'toposub_import_log_error' ) ) {
	/**
	 * Append a human-readable import problem to the stats log. The visible list is
	 * capped so the option never grows unbounded, while err_count keeps the true
	 * total. Returns the updated stats array.
	 *
	 * @param array  $stats Import stats.
	 * @param string $title Post title the problem relates to.
	 * @param string $msg   What went wrong.
	 * @return array
	 */
	function toposub_import_log_error( $stats, $title, $msg ) {
		if ( ! isset( $stats['errors'] ) || ! is_array( $stats['errors'] ) ) {
			$stats['errors'] = array();
		}
		$stats['err_count'] = ( isset( $stats['err_count'] ) ? (int) $stats['err_count'] : 0 ) + 1;
		if ( count( $stats['errors'] ) < 100 ) {
			$stats['errors'][] = sprintf( '%s — %s', wp_strip_all_tags( (string) $title ), (string) $msg );
		}
		return $stats;
	}
}

if ( ! function_exists( 'toposub_import_log_skip' ) ) {
	/**
	 * Record why a post was skipped (already here, missing HTML, could not be
	 * created). The visible list is capped; skip_logged keeps the true total.
	 *
	 * @param array  $stats  Import stats.
	 * @param string $title  Post title.
	 * @param string $reason Why it was skipped.
	 * @return array
	 */
	function toposub_import_log_skip( $stats, $title, $reason ) {
		if ( ! isset( $stats['skips'] ) || ! is_array( $stats['skips'] ) ) {
			$stats['skips'] = array();
		}
		$stats['skip_logged'] = ( isset( $stats['skip_logged'] ) ? (int) $stats['skip_logged'] : 0 ) + 1;
		if ( count( $stats['skips'] ) < 100 ) {
			$stats['skips'][] = sprintf( '%s — %s', wp_strip_all_tags( (string) $title ), (string) $reason );
		}
		return $stats;
	}
}

if ( ! function_exists( 'toposub_pending_link_post_ids' ) ) {
	/**
	 * IDs of imported posts still waiting for the internal-link rewrite phase
	 * (flagged with _substack_pending_links during import).
	 *
	 * @return int[]
	 */
	function toposub_pending_link_post_ids() {
		return array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'   => 'post',
					'post_status' => 'any',
					'meta_key'    => '_substack_pending_links', // phpcs:ignore WordPress.DB.SlowDBQuery
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}
}

if ( ! function_exists( 'toposub_import_working' ) ) {
	/**
	 * Whether an import is still in progress — either the main post queue or the
	 * follow-up internal-link rewrite queue still has work.
	 *
	 * @return bool
	 */
	function toposub_import_working() {
		return (bool) get_option( 'toposub_import_queue', array() ) || (bool) get_option( 'toposub_link_queue', array() );
	}
}

if ( ! function_exists( 'toposub_run_import_batch' ) ) {
	/**
	 * Process the queue for roughly $seconds, then return (the page re-requests).
	 *
	 * @param int $seconds Soft time budget per request.
	 */
	function toposub_run_import_batch( $seconds = 20 ) {
		@set_time_limit( 300 ); // phpcs:ignore

		// Gentle mode: throttle downloads, generate fewer thumbnail sizes, and run a
		// shorter burst per request so resource-limited shared hosts do not 503.
		if ( toposub_gentle_import() ) {
			add_filter( 'toposub_image_throttle_us', 'toposub_gentle_throttle_value' );
			add_filter( 'intermediate_image_sizes_advanced', 'toposub_gentle_image_sizes' );
			$seconds = min( $seconds, (int) apply_filters( 'toposub_gentle_batch_seconds', 8 ) );
		}

		$queue = get_option( 'toposub_import_queue', array() );
		$stats = get_option(
			'toposub_import_stats',
			array(
				'added'   => 0,
				'updated' => 0,
				'skipped' => 0,
				'dir'     => '',
			)
		);
		$s     = toposub_settings();
		$start = time();

		// Optional hard cap on posts per cycle (user-chosen pace). 0 = time budget only.
		$max_posts = (int) get_option( 'toposub_import_max_per_cycle', 0 );
		$processed = 0;

		while ( $queue && ( time() - $start ) < $seconds && ( ! $max_posts || $processed < $max_posts ) ) {
			$item = array_shift( $queue );
			$processed++;

			$existing = toposub_find_imported( $item['slug'] );
			if ( ! $existing ) {
				$page = get_page_by_path( $item['slug'], OBJECT, 'post' );
				$existing = $page ? (int) $page->ID : 0;
			}

			$html = toposub_item_html( $item, isset( $stats['zip'] ) ? $stats['zip'] : '' );
			if ( false === $html ) {
				$stats['skipped']++;
				$stats = toposub_import_log_skip( $stats, $item['title'], __( 'post HTML missing from the export', 'toposeo-importer-for-substack' ) );
			} elseif ( $existing ) {
				// The export can fill in the full text of a paid post we only had a preview of.
				if ( get_post_meta( $existing, '_substack_needs_full_text', true ) ) {
					toposub_update_full_text( $existing, $html );
					$stats['updated']++;
				} else {
					$stats['skipped']++;
					$stats = toposub_import_log_skip( $stats, $item['title'], __( 'already on the site', 'toposeo-importer-for-substack' ) );
				}
			} else {
				$ts = strtotime( $item['date'] );
				$id = toposub_create_post(
					array(
						'slug'     => $item['slug'],
						'title'    => $item['title'],
						'subtitle' => $item['subtitle'],
						'date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ? $ts : time() ),
						'html'     => $html,
						'cover'    => '',
						'source'   => trailingslashit( $s['substack_url'] ) . 'p/' . $item['slug'],
						'audience' => $item['audience'],
					)
				);
				if ( $id ) {
					$stats['added']++;
				} else {
					$stats['skipped']++;
					$stats = toposub_import_log_skip( $stats, $item['title'], __( 'could not be created', 'toposeo-importer-for-substack' ) );
				}
			}

			// Fold in this post's image outcomes (how many came in, which failed).
			$tally            = toposub_sideload_tally( 'reset' );
			$stats['images']  = ( isset( $stats['images'] ) ? (int) $stats['images'] : 0 ) + (int) $tally['ok'];
			if ( ! empty( $tally['fail'] ) ) {
				$stats['img_failed'] = ( isset( $stats['img_failed'] ) ? (int) $stats['img_failed'] : 0 ) + count( $tally['fail'] );
				foreach ( $tally['fail'] as $f ) {
					$stats = toposub_import_log_error(
						$stats,
						$item['title'],
						sprintf(
							/* translators: 1: failure reason, 2: image URL. */
							__( 'image failed (%1$s): %2$s', 'toposeo-importer-for-substack' ),
							$f['reason'],
							$f['src']
						)
					);
				}
			}
			if ( ! empty( $tally['skip'] ) ) {
				$stats['img_skipped'] = ( isset( $stats['img_skipped'] ) ? (int) $stats['img_skipped'] : 0 ) + count( $tally['skip'] );
				if ( ! isset( $stats['img_skips'] ) || ! is_array( $stats['img_skips'] ) ) {
					$stats['img_skips'] = array();
				}
				foreach ( $tally['skip'] as $sk ) {
					if ( count( $stats['img_skips'] ) < 100 ) {
						$stats['img_skips'][] = sprintf( '%s — %s', wp_strip_all_tags( (string) $item['title'] ), (string) $sk['src'] );
					}
				}
			}
			$stats['last'] = $item['title'];

			update_option( 'toposub_import_queue', $queue, false );
			update_option( 'toposub_import_stats', $stats, false );
		}

		if ( ! $queue ) {
			// Main import done. Phase 2: gently rewrite same-publication internal
			// links to the new WordPress permalinks, now that the posts they point to
			// exist. Resumable and paced like the main loop so it never trips a host.
			$link_queue = get_option( 'toposub_link_queue', null );
			if ( null === $link_queue ) {
				$link_queue = toposub_pending_link_post_ids();
				update_option( 'toposub_link_queue', $link_queue, false );
			}

			if ( $link_queue ) {
				$map       = toposub_imported_slugs();
				$l_start   = time();
				$l_budget  = max( 2, (int) $seconds - ( time() - $start ) );
				$l_max     = $max_posts ? $max_posts * 5 : 0; // link rewrites are far lighter than imports.
				$l_done    = 0;
				$throttle  = (int) apply_filters( 'toposub_image_throttle_us', 0 );
				while ( $link_queue && ( time() - $l_start ) < $l_budget && ( ! $l_max || $l_done < $l_max ) ) {
					$pid = (int) array_shift( $link_queue );
					$l_done++;
					$n   = toposub_rewrite_post_internal_links( $pid, $map );
					if ( $n > 0 ) {
						$stats['links_rewritten'] = ( isset( $stats['links_rewritten'] ) ? (int) $stats['links_rewritten'] : 0 ) + $n;
						$stats['links_posts']     = ( isset( $stats['links_posts'] ) ? (int) $stats['links_posts'] : 0 ) + 1;
					}
					update_option( 'toposub_link_queue', $link_queue, false );
					if ( $throttle > 0 ) {
						usleep( $throttle );
					}
				}
				update_option( 'toposub_import_stats', $stats, false );
			}

			if ( ! $link_queue ) {
				// Both phases complete — final cleanup.
				toposub_rrmdir( isset( $stats['dir'] ) ? $stats['dir'] : '' );
				delete_option( 'toposub_import_queue' );
				delete_option( 'toposub_link_queue' );
			}
		}
	}
}

/* ---------- Admin screen: TopoSEO Importer for Substack → Import ---------- */

if ( ! function_exists( 'toposub_import_step_url' ) ) {
	/**
	 * Nonce-protected URL that runs one import batch.
	 *
	 * @return string
	 */
	function toposub_import_step_url() {
		return add_query_arg(
			array(
				'action'   => 'toposub_import_step',
				'_wpnonce' => wp_create_nonce( 'toposub_import_step' ),
			),
			admin_url( 'admin-post.php' )
		);
	}
}

if ( ! function_exists( 'toposub_render_log_details' ) ) {
	/**
	 * A collapsible card showing a monospace log (import problems or skip reasons).
	 *
	 * @param string $summary Summary line.
	 * @param array  $rows    Log lines.
	 * @param int    $total   True total (rows may be capped).
	 * @param bool   $danger  Style as a problem log (red, open).
	 */
	function toposub_render_log_details( $summary, $rows, $total, $danger = false ) {
		printf(
			'<details class="tsi-card tsi-card--clip"%1$s><summary class="tsi-collapse"%2$s>%3$s<span>%4$s</span></summary>',
			$danger ? ' open' : '',
			$danger ? ' style="color:#b3261e"' : '',
			toposub_icon( 'chevron', 16 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $summary )
		);
		echo '<pre class="tsi-code" style="border:0;border-top:1px solid var(--divider);border-radius:0;max-height:260px">';
		foreach ( array_reverse( $rows ) as $r ) {
			echo esc_html( $r ) . "\n";
		}
		echo '</pre>';
		if ( $total > count( $rows ) ) {
			printf( '<div class="tsi-table-foot">%s</div>', esc_html( sprintf( /* translators: %d: count. */ __( '…and %d more not shown.', 'toposeo-importer-for-substack' ), (int) ( $total - count( $rows ) ) ) ) );
		}
		echo '</details>';
	}
}

if ( ! function_exists( 'toposub_import_page' ) ) {
	/**
	 * Render the Import wizard (TopoSEO Importer for Substack → Import): upload, review,
	 * progress, or done.
	 */
	function toposub_import_page() {
		$queue     = get_option( 'toposub_import_queue', array() );
		$confirmed = (int) get_option( 'toposub_import_confirmed', 1 );
		$set_url   = admin_url( 'admin.php?page=toposeo-importer-for-substack' );

		echo '<div class="wrap toposeo-admin">';
		toposub_brand_strip();
		?>
		<div class="tsi-head">
			<a class="tsi-backlink" href="<?php echo esc_url( $set_url ); ?>"><?php echo toposub_icon( 'arrow-left', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'TopoSEO Importer for Substack settings', 'toposeo-importer-for-substack' ); ?></a>
			<h1 class="tsi-title" style="margin-top:8px"><?php esc_html_e( 'Import from Substack', 'toposeo-importer-for-substack' ); ?></h1>
			<p class="tsi-sub"><?php esc_html_e( 'Upload your Substack export and bring your posts into WordPress.', 'toposeo-importer-for-substack' ); ?></p>
		</div>
		<div class="tsi-body">
		<?php
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['toposub_error'] ) ) {
			echo '<div class="tsi-notice tsi-notice--error">' . toposub_icon( 'info', 18 ) . '<span>' . esc_html( sanitize_text_field( wp_unslash( $_GET['toposub_error'] ) ) ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( isset( $_GET['toposub_stopped'] ) ) {
			$st = get_option( 'toposub_import_stats', array() );
			$toposub_msg = sprintf(
				/* translators: 1: posts, 2: images. */
				__( 'Import stopped. %1$d post(s) and %2$d image(s) were imported and kept. Upload the same export again to resume — anything already here is skipped.', 'toposeo-importer-for-substack' ),
				(int) ( isset( $st['added'] ) ? $st['added'] : 0 ),
				(int) ( isset( $st['images'] ) ? $st['images'] : 0 )
			);
			echo '<div class="tsi-notice tsi-notice--info">' . toposub_icon( 'info', 18 ) . '<span>' . esc_html( $toposub_msg ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( isset( $_GET['toposub_done'] ) ) {
			toposub_render_import_done();
		}
		// phpcs:enable

		if ( ! toposub_terms_accepted() ) {
			// Ownership gate: the importer does nothing until the owner confirms
			// they own the rights to the content, on the Settings tab.
			echo '<div class="tsi-card"><div class="tsi-card-body">';
			echo '<div class="tsi-notice tsi-notice--warning">' . toposub_icon( 'lock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span>' . esc_html__( 'Before you can import, confirm that you own or control the rights to your content. Tick the confirmation box on the Settings tab and save — then return here to import.', 'toposeo-importer-for-substack' ) . '</span></div>';
			echo '<p style="margin-top:16px"><a class="tsi-btn tsi-btn--primary" href="' . esc_url( admin_url( 'admin.php?page=toposeo-importer-for-substack&tab=settings' ) ) . '">' . esc_html__( 'Go to Settings to confirm', 'toposeo-importer-for-substack' ) . ' ' . toposub_icon( 'arrow-right', 18 ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div></div>';
		} elseif ( $queue && ! $confirmed ) {
			toposub_render_review();
		} elseif ( toposub_import_working() ) {
			toposub_render_import_progress();
		} else {
			toposub_render_import_upload();
		}
		echo '</div></div>';
	}
}

if ( ! function_exists( 'toposub_render_import_done' ) ) {
	/**
	 * The "import finished" notices (success + optional problems / skips).
	 */
	function toposub_render_import_done() {
		$stats   = get_option( 'toposub_import_stats', array() );
		$added   = (int) ( isset( $stats['added'] ) ? $stats['added'] : 0 );
		$updated = (int) ( isset( $stats['updated'] ) ? $stats['updated'] : 0 );
		$skipped = (int) ( isset( $stats['skipped'] ) ? $stats['skipped'] : 0 );
		$images  = (int) ( isset( $stats['images'] ) ? $stats['images'] : 0 );
		$imgfail = (int) ( isset( $stats['img_failed'] ) ? $stats['img_failed'] : 0 );
		$errcnt  = (int) ( isset( $stats['err_count'] ) ? $stats['err_count'] : 0 );
		$errlog  = ( isset( $stats['errors'] ) && is_array( $stats['errors'] ) ) ? $stats['errors'] : array();
		$skipcnt = (int) ( isset( $stats['skip_logged'] ) ? $stats['skip_logged'] : 0 );
		$skiplog = ( isset( $stats['skips'] ) && is_array( $stats['skips'] ) ) ? $stats['skips'] : array();
		$imgskip = (int) ( isset( $stats['img_skipped'] ) ? $stats['img_skipped'] : 0 );
		$imgskiplog = ( isset( $stats['img_skips'] ) && is_array( $stats['img_skips'] ) ) ? $stats['img_skips'] : array();
		$links   = (int) ( isset( $stats['links_rewritten'] ) ? $stats['links_rewritten'] : 0 );
		$linkpos = (int) ( isset( $stats['links_posts'] ) ? $stats['links_posts'] : 0 );

		printf(
			'<div class="tsi-notice tsi-notice--success">%1$s<span>%2$s <a href="%3$s">%4$s</a></span></div>',
			toposub_icon( 'check', 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( sprintf(
				/* translators: 1: added, 2: updated, 3: skipped, 4: images. */
				__( 'Import finished: %1$d post(s) added, %2$d updated with full text, %3$d skipped, %4$d image(s) imported.', 'toposeo-importer-for-substack' ),
				$added,
				$updated,
				$skipped,
				$images
			) ),
			esc_url( admin_url( 'edit.php' ) ),
			esc_html__( 'See them', 'toposeo-importer-for-substack' )
		);
		if ( 'draft' === toposub_import_post_status() && $added ) {
			printf(
				'<div class="tsi-notice tsi-notice--info">%1$s<span>%2$s <a href="%3$s">%4$s</a></span></div>',
				toposub_icon( 'info', 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html__( 'These posts came in as drafts — nothing is public yet. Review them and publish when you are ready; 301 redirects and canonical tags take effect as each post goes live.', 'toposeo-importer-for-substack' ),
				esc_url( admin_url( 'edit.php?post_status=draft' ) ),
				esc_html__( 'Review drafts', 'toposeo-importer-for-substack' )
			);
		}
		if ( $errcnt ) {
			/* translators: 1: number of problems, 2: number of images that could not be downloaded. */
			$toposub_msg = sprintf( _n( 'Finished with %1$d problem (%2$d image(s) could not be downloaded).', 'Finished with %1$d problems (%2$d image(s) could not be downloaded).', $errcnt, 'toposeo-importer-for-substack' ), $errcnt, $imgfail );
			echo '<div class="tsi-notice tsi-notice--info">' . toposub_icon( 'info', 18 ) . '<span>' . esc_html( $toposub_msg ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $errlog ) {
				toposub_render_log_details( __( 'Show problem details', 'toposeo-importer-for-substack' ), $errlog, $errcnt, true );
			}
		}
		if ( $skiplog ) {
			/* translators: %d: number of posts skipped. */
			$toposub_msg = sprintf( _n( '%d post skipped.', '%d posts skipped.', $skipcnt, 'toposeo-importer-for-substack' ), $skipcnt );
			echo '<div class="tsi-notice tsi-notice--info">' . toposub_icon( 'info', 18 ) . '<span>' . esc_html( $toposub_msg ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			toposub_render_log_details( __( 'Show why posts were skipped', 'toposeo-importer-for-substack' ), $skiplog, $skipcnt, false );
		}
		if ( $imgskip ) {
			/* translators: %d: number of external images left linked to their original source. */
			$toposub_msg = sprintf( _n( '%d external image was left linked to its original source (not on Substack, so not copied in). Turn on "External images" in Settings to include these.', '%d external images were left linked to their original source (not on Substack, so not copied in). Turn on "External images" in Settings to include these.', $imgskip, 'toposeo-importer-for-substack' ), $imgskip );
			echo '<div class="tsi-notice tsi-notice--info">' . toposub_icon( 'info', 18 ) . '<span>' . esc_html( $toposub_msg ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $imgskiplog ) {
				toposub_render_log_details( __( 'Show external images', 'toposeo-importer-for-substack' ), $imgskiplog, $imgskip, false );
			}
		}
		if ( $links ) {
			echo '<div class="tsi-notice tsi-notice--info">' . toposub_icon( 'check', 18 ) . '<span>' . esc_html( sprintf( /* translators: 1: links, 2: posts. */ _n( '%1$d internal link across %2$d post was rewritten to point to your WordPress posts instead of Substack.', '%1$d internal links across %2$d posts were rewritten to point to your WordPress posts instead of Substack.', $links, 'toposeo-importer-for-substack' ), $links, $linkpos ) ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

if ( ! function_exists( 'toposub_render_import_progress' ) ) {
	/**
	 * The live progress screen (card with bar, breakdown, logs and controls).
	 */
	function toposub_render_import_progress() {
		$queue   = get_option( 'toposub_import_queue', array() );
		$next    = toposub_import_step_url();

		// Phase 2: posts are all in; now rewriting internal links. Show a simple
		// "finishing up" card that keeps refreshing until the link queue drains.
		if ( empty( $queue ) ) {
			$link_left = count( (array) get_option( 'toposub_link_queue', array() ) );
			$stats     = get_option( 'toposub_import_stats', array() );
			$refresh   = toposub_gentle_import() ? (int) apply_filters( 'toposub_import_refresh_delay', 3 ) : 1;
			printf( '<meta http-equiv="refresh" content="%d;url=%s">', (int) $refresh, esc_url( $next ) );
			?>
			<div class="tsi-card"><div class="tsi-card-body">
				<h2 class="tsi-h2"><?php esc_html_e( 'Finishing up — rewriting internal links', 'toposeo-importer-for-substack' ); ?></h2>
				<p class="tsi-hint" style="margin:6px 0 0"><?php echo esc_html( sprintf( /* translators: %d: posts remaining. */ _n( 'Updating links between your posts so they point to WordPress, not Substack. %d post to go.', 'Updating links between your posts so they point to WordPress, not Substack. %d posts to go.', $link_left, 'toposeo-importer-for-substack' ), $link_left ) ); ?></p>
				<div class="tsi-progress tsi-progress--lg" style="margin-top:14px"><span style="width:100%"></span></div>
				<p style="margin-top:12px"><a class="tsi-btn tsi-btn--secondary tsi-btn--block-sm" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Continue now', 'toposeo-importer-for-substack' ); ?></a></p>
			</div></div>
			<?php
			return;
		}

		$total   = (int) get_option( 'toposub_import_total', count( $queue ) );
		$done    = $total - count( $queue );
		$pct     = $total ? (int) round( $done / $total * 100 ) : 0;
		$stats   = get_option( 'toposub_import_stats', array() );
		$added   = (int) ( isset( $stats['added'] ) ? $stats['added'] : 0 );
		$updated = (int) ( isset( $stats['updated'] ) ? $stats['updated'] : 0 );
		$skipped = (int) ( isset( $stats['skipped'] ) ? $stats['skipped'] : 0 );
		$images  = (int) ( isset( $stats['images'] ) ? $stats['images'] : 0 );
		$imgfail = (int) ( isset( $stats['img_failed'] ) ? $stats['img_failed'] : 0 );
		$errcnt  = (int) ( isset( $stats['err_count'] ) ? $stats['err_count'] : 0 );
		$errlog  = ( isset( $stats['errors'] ) && is_array( $stats['errors'] ) ) ? $stats['errors'] : array();
		$skipcnt = (int) ( isset( $stats['skip_logged'] ) ? $stats['skip_logged'] : 0 );
		$skiplog = ( isset( $stats['skips'] ) && is_array( $stats['skips'] ) ) ? $stats['skips'] : array();
		$last    = isset( $stats['last'] ) ? (string) $stats['last'] : '';
		$pace    = (int) get_option( 'toposub_import_max_per_cycle', 0 );
		$refresh = toposub_gentle_import() ? (int) apply_filters( 'toposub_import_refresh_delay', 3 ) : 1;
		$stop_url = wp_nonce_url( add_query_arg( 'toposub_import_stop', 1, admin_url( 'admin.php?page=toposub-import' ) ), 'toposub_import_stop' );
		printf( '<meta http-equiv="refresh" content="%d;url=%s">', (int) $refresh, esc_url( $next ) );
		?>
		<div class="tsi-card"><div class="tsi-card-body">
			<h2 class="tsi-h2"><?php esc_html_e( 'Importing posts and photos', 'toposeo-importer-for-substack' ); ?></h2>
			<p class="tsi-hint" style="margin:0 0 4px"><?php echo esc_html( sprintf( /* translators: 1: done, 2: total. */ __( '%1$d of %2$d done. Keep this page open; it carries on by itself.', 'toposeo-importer-for-substack' ), (int) $done, (int) $total ) ); ?></p>
			<div class="tsi-progress tsi-progress--lg"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
			<div class="tsi-progress-meta">
				<span><?php echo '' !== $last ? esc_html( sprintf( /* translators: %s: title. */ __( 'Last: %s', 'toposeo-importer-for-substack' ), $last ) ) : ''; ?></span>
				<span><?php /* translators: %d: percent. */ printf( esc_html__( '%d%% done', 'toposeo-importer-for-substack' ), (int) $pct ); ?></span>
			</div>
			<p style="font-size:14px;margin:16px 0 0;display:flex;flex-wrap:wrap;gap:6px 18px">
				<span><strong><?php esc_html_e( 'Added', 'toposeo-importer-for-substack' ); ?></strong> <?php echo (int) $added; ?></span>
				<span><strong><?php esc_html_e( 'Updated', 'toposeo-importer-for-substack' ); ?></strong> <?php echo (int) $updated; ?></span>
				<span><strong><?php esc_html_e( 'Skipped', 'toposeo-importer-for-substack' ); ?></strong> <?php echo (int) $skipped; ?></span>
				<span><strong><?php esc_html_e( 'Images', 'toposeo-importer-for-substack' ); ?></strong> <?php echo (int) $images; ?></span>
				<span style="<?php echo $imgfail ? 'color:#b3261e' : ''; ?>"><strong><?php esc_html_e( 'Images failed', 'toposeo-importer-for-substack' ); ?></strong> <?php echo (int) $imgfail; ?></span>
			</p>
			<div class="tsi-row-gap" style="margin-top:16px">
				<a class="tsi-btn tsi-btn--secondary tsi-btn--block-sm" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Continue now', 'toposeo-importer-for-substack' ); ?></a>
				<a class="tsi-btn tsi-btn--danger tsi-btn--block-sm" href="<?php echo esc_url( $stop_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Stop the import? Posts already imported are kept, and you can resume later — it skips anything already here.', 'toposeo-importer-for-substack' ) ); ?>')"><?php esc_html_e( 'Stop import', 'toposeo-importer-for-substack' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tsi-row-gap" style="gap:8px">
					<input type="hidden" name="action" value="toposub_import_pace">
					<?php wp_nonce_field( 'toposub_import_pace' ); ?>
					<label class="tsi-hint" style="margin:0"><?php esc_html_e( 'Posts per cycle', 'toposeo-importer-for-substack' ); ?></label>
					<input class="tsi-input tsi-input--sm" style="width:72px;max-width:72px" type="number" name="per_cycle" min="0" max="50" value="<?php echo (int) $pace; ?>">
					<button type="submit" class="tsi-btn tsi-btn--secondary tsi-btn--block-sm"><?php esc_html_e( 'Update', 'toposeo-importer-for-substack' ); ?></button>
				</form>
			</div>
			<p class="tsi-hint" style="margin:8px 0 0"><?php esc_html_e( '0 = automatic. Lower it (e.g. 1–2) if your host hits resource limits.', 'toposeo-importer-for-substack' ); ?></p>
		</div></div>
		<?php
		if ( $errlog ) {
			toposub_render_log_details( sprintf( /* translators: %d: count. */ _n( '%d problem so far', '%d problems so far', $errcnt, 'toposeo-importer-for-substack' ), $errcnt ), $errlog, $errcnt, true );
		}
		if ( $skiplog ) {
			toposub_render_log_details( sprintf( /* translators: %d: count. */ _n( '%d post skipped — why?', '%d posts skipped — why?', $skipcnt, 'toposeo-importer-for-substack' ), $skipcnt ), $skiplog, $skipcnt, false );
		}
	}
}

if ( ! function_exists( 'toposub_render_import_upload' ) ) {
	/**
	 * The upload screen: how-it-works steps + the upload form (with Pro options).
	 */
	function toposub_render_import_upload() {
		?>
		<div class="tsi-card"><div class="tsi-card-body">
			<h2 class="tsi-h2"><?php esc_html_e( 'How it works', 'toposeo-importer-for-substack' ); ?></h2>
			<ol class="tsi-steps" style="margin-top:14px">
				<li><span><?php echo wp_kses( __( 'On Substack, go to <strong>Settings → Import/Export → Export</strong>, create a new export, then download the .zip file.', 'toposeo-importer-for-substack' ), array( 'strong' => array() ) ); ?></span></li>
				<li><span><?php esc_html_e( 'Upload that .zip below. Every published post comes in with its photos, dates and titles.', 'toposeo-importer-for-substack' ); ?></span></li>
				<li><span><?php echo wp_kses( __( 'Posts are filed into categories automatically — set up rules on <strong>Category Setup</strong>, or file them by hand afterwards.', 'toposeo-importer-for-substack' ), array( 'strong' => array() ) ); ?></span></li>
			</ol>
		</div></div>

		<div class="tsi-notice tsi-notice--info"><?php echo toposub_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php
		printf(
			/* translators: %s: Upgrade tab URL. */
			wp_kses( __( 'Every published post in your export is imported — no limit. <a href="%s">TopoSEO Pro</a> adds AI category suggestions, alt text, SEO descriptions and a 301 redirect map on top.', 'toposeo-importer-for-substack' ), array( 'a' => array( 'href' => array() ) ) ),
			esc_url( admin_url( 'admin.php?page=toposeo-importer-for-substack&tab=pro' ) )
		);
		?></span></div>

		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="toposub_import_upload">
			<?php wp_nonce_field( 'toposub_import_upload' ); ?>
			<div class="tsi-card tsi-card--clip">
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'Substack export', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<span class="tsi-file"><input type="file" name="toposub_zip" accept=".zip" required></span>
						<p class="tsi-hint"><?php esc_html_e( 'The .zip you downloaded from Substack.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
					<div class="tsi-field">
						<label class="tsi-label" for="toposub_post_status"><?php esc_html_e( 'Publish status', 'toposeo-importer-for-substack' ); ?></label>
						<div class="tsi-control tsi-control--wide">
							<select class="tsi-select" id="toposub_post_status" name="toposub_post_status">
								<option value="publish"><?php esc_html_e( 'Publish immediately', 'toposeo-importer-for-substack' ); ?></option>
								<option value="draft"><?php esc_html_e( 'Import as drafts — review before publishing', 'toposeo-importer-for-substack' ); ?></option>
							</select>
							<p class="tsi-hint"><?php esc_html_e( 'Choose drafts to look over each post in WordPress before it goes live. Dates, photos and categories are all kept; nothing is public until you publish. 301 redirects and canonical tags only take effect once a post is published.', 'toposeo-importer-for-substack' ); ?></p>
						</div>
					</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'Confirmation', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<label class="tsi-option" style="align-items:flex-start">
							<input type="checkbox" name="toposub_agree" value="1" required>
							<span class="tsi-check-text">
								<span class="tsi-check-title"><?php esc_html_e( 'I own or control the rights to this content.', 'toposeo-importer-for-substack' ); ?></span>
								<span class="tsi-check-desc"><?php esc_html_e( 'This is my own Substack export, and I am authorized to publish these posts and images on this site. This tool migrates an export you provide — you are responsible for having the rights to the content you import.', 'toposeo-importer-for-substack' ); ?></span>
							</span>
						</label>
					</div>
				</div>
				<div class="tsi-card-foot">
					<button type="submit" class="tsi-btn tsi-btn--primary"><?php echo toposub_icon( 'upload', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Upload and import', 'toposeo-importer-for-substack' ); ?></button>
				</div>
			</div>
		</form>
		<?php
	}
}

add_action(
	'admin_post_toposub_import_upload',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_import_upload' );
		$back = admin_url( 'admin.php?page=toposub-import' );

		// Global ownership gate: nothing imports until the owner has confirmed and
		// saved the ownership agreement on the Settings tab.
		if ( ! toposub_terms_accepted() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=toposeo-importer-for-substack&tab=settings' ) );
			exit;
		}

		if ( empty( $_FILES['toposub_zip']['tmp_name'] ) || ! is_uploaded_file( $_FILES['toposub_zip']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path, validated here by is_uploaded_file().
			wp_safe_redirect( add_query_arg( 'toposub_error', rawurlencode( __( 'Please choose the Substack export .zip file.', 'toposeo-importer-for-substack' ) ), $back ) );
			exit;
		}

		// Ownership gate: the import cannot run unless the user has affirmed they
		// own/control the rights to this content. Enforced here as well as in the
		// UI, so it cannot be bypassed by posting the form directly.
		if ( empty( $_POST['toposub_agree'] ) ) {
			wp_safe_redirect( add_query_arg( 'toposub_error', rawurlencode( __( 'Please confirm you own the rights to this content before importing.', 'toposeo-importer-for-substack' ) ), $back ) );
			exit;
		}
		// Record the acceptance as a lightweight audit trail (who / when / version).
		update_option(
			'toposub_import_terms_accepted',
			array(
				'time'    => time(),
				'user'    => get_current_user_id(),
				'version' => TOPOSUB_VERSION,
			),
			false
		);

		// Publish status for this import: live immediately, or staged as drafts for
		// review. Applies to both tiers. Held in an option so it survives a chunked,
		// resumable run; read by toposub_import_post_status() in toposub_create_post().
		$post_status = ( isset( $_POST['toposub_post_status'] ) && 'draft' === $_POST['toposub_post_status'] ) ? 'draft' : 'publish';
		update_option( 'toposub_import_post_status', $post_status, false );

		// Selective import (keyword / date range / chunk size) is a Pro feature and is
		// not part of the free build, so no filters are applied here.
		$filters = array();

		$result = toposub_prepare_import( $_FILES['toposub_zip']['tmp_name'], $filters ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'toposub_error', rawurlencode( $result->get_error_message() ), $back ) );
			exit;
		}
		// Oversize archives land on the warning screen; comfortable ones start at once.
		wp_safe_redirect( get_option( 'toposub_import_confirmed', 1 ) ? toposub_import_step_url() : $back );
		exit;
	}
);

if ( ! function_exists( 'toposub_render_review' ) ) {
	/**
	 * Wizard review step (after the file is parsed, before any import runs): a
	 * summary and suggested categories to create. The "Start import" button
	 * creates the chosen categories and begins.
	 */
	function toposub_render_review() {
		$meta        = get_option( 'toposub_import_meta', array() );
		$posts       = (int) ( isset( $meta['posts'] ) ? $meta['posts'] : 0 );
		$images      = (int) ( isset( $meta['est_images'] ) ? $meta['est_images'] : 0 );
		$capped_from = (int) ( isset( $meta['capped_from'] ) ? $meta['capped_from'] : 0 );
		$remaining   = (int) ( isset( $meta['remaining'] ) ? $meta['remaining'] : $posts );
		$minutes     = (int) max( 1, ceil( $images / 2 / 60 ) );

		$suggestions = get_option( 'toposub_import_suggestions', null );
		if ( null === $suggestions ) {
			$suggestions = toposub_suggest_categories( get_option( 'toposub_import_queue', array() ) );
			update_option( 'toposub_import_suggestions', $suggestions, false );
		}
		?>
		<div class="tsi-card"><div class="tsi-card-body">
			<div class="tsi-eyebrow"><?php esc_html_e( 'Review & import', 'toposeo-importer-for-substack' ); ?></div>
			<div class="tsi-stat"><span class="tsi-stat-num"><?php echo (int) $posts; ?> <small><?php echo esc_html( _n( 'post', 'posts', $posts, 'toposeo-importer-for-substack' ) ); ?></small></span></div>
			<p class="tsi-stat-desc" style="margin:6px 0 0"><?php echo esc_html( sprintf( /* translators: 1: images, 2: minutes. */ __( 'about %1$d image(s) — roughly %2$d minute(s) with this tab open (images download at ~2 per second).', 'toposeo-importer-for-substack' ), $images, $minutes ) ); ?></p>
		</div></div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="toposub_import_start">
			<?php wp_nonce_field( 'toposub_import_start' ); ?>
			<div class="tsi-card tsi-card--clip">
				<div class="tsi-card-body">
					<h2 class="tsi-h2"><?php esc_html_e( 'Suggested categories', 'toposeo-importer-for-substack' ); ?></h2>
					<p class="tsi-hint"><?php esc_html_e( 'Based on recurring topics in your posts. Tick the ones to create — each imported post is filed into a matching category automatically. (Pro uses AI for a tidier set.)', 'toposeo-importer-for-substack' ); ?></p>
					<?php if ( $suggestions ) : ?>
						<div class="tsi-cats" style="margin-top:12px">
							<?php foreach ( $suggestions as $sg ) : ?>
								<label class="tsi-cat"><input type="checkbox" name="toposub_categories[]" value="<?php echo esc_attr( $sg['name'] ); ?>" checked> <span><?php echo esc_html( $sg['name'] ); ?></span> <span class="tsi-count"><?php echo (int) $sg['count']; ?></span></label>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<p class="tsi-hint"><?php esc_html_e( 'No obvious categories detected — add your own below, or just import and file later.', 'toposeo-importer-for-substack' ); ?></p>
					<?php endif; ?>
					<div style="margin-top:18px;max-width:560px">
						<label class="tsi-label" for="toposub_new_categories" style="display:block;margin-bottom:6px"><?php esc_html_e( 'Add your own', 'toposeo-importer-for-substack' ); ?></label>
						<input class="tsi-input" type="text" id="toposub_new_categories" name="toposub_new_categories" placeholder="<?php esc_attr_e( 'Comma-separated, e.g. Travel, Food, Reviews', 'toposeo-importer-for-substack' ); ?>">
					</div>
				</div>
				<div class="tsi-card-foot">
					<button type="submit" class="tsi-btn tsi-btn--primary"><?php esc_html_e( 'Create categories & start import', 'toposeo-importer-for-substack' ); ?></button>
				</div>
			</div>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:4px">
			<input type="hidden" name="action" value="toposub_import_cancel">
			<?php wp_nonce_field( 'toposub_import_cancel' ); ?>
			<button type="submit" class="tsi-btn tsi-btn--secondary"><?php esc_html_e( 'Cancel', 'toposeo-importer-for-substack' ); ?></button>
		</form>
		<?php
	}
}

add_action(
	'admin_post_toposub_import_start',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_import_start' );

		// Create the chosen categories (ticked suggestions + any typed in). Smart-match
		// filing then routes each imported post into a category whose name it matches.
		$names = array();
		if ( isset( $_POST['toposub_categories'] ) && is_array( $_POST['toposub_categories'] ) ) {
			foreach ( wp_unslash( $_POST['toposub_categories'] ) as $n ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$names[] = sanitize_text_field( $n );
			}
		}
		if ( ! empty( $_POST['toposub_new_categories'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['toposub_new_categories'] ) ) ) as $n ) {
				$names[] = trim( $n );
			}
		}
		foreach ( array_filter( array_unique( $names ) ) as $name ) {
			if ( ! term_exists( $name, 'category' ) ) {
				wp_insert_term( $name, 'category' );
			}
		}

		update_option( 'toposub_import_confirmed', 1, false );
		wp_safe_redirect( toposub_import_step_url() );
		exit;
	}
);

add_action(
	'admin_post_toposub_import_cancel',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_import_cancel' );
		$stats = get_option( 'toposub_import_stats', array() );
		toposub_rrmdir( isset( $stats['dir'] ) ? $stats['dir'] : '' );
		delete_option( 'toposub_import_queue' );
		delete_option( 'toposub_link_queue' );
		delete_option( 'toposub_import_total' );
		delete_option( 'toposub_import_meta' );
		delete_option( 'toposub_import_confirmed' );
		delete_option( 'toposub_import_suggestions' );
		delete_option( 'toposub_import_ai_filing' );
		wp_safe_redirect( admin_url( 'admin.php?page=toposub-import' ) );
		exit;
	}
);

add_action(
	'admin_post_toposub_import_step',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_import_step' );
		if ( ! toposub_terms_accepted() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=toposeo-importer-for-substack&tab=settings' ) );
			exit;
		}
		// Don't advance an oversize archive that hasn't been explicitly confirmed.
		if ( ! get_option( 'toposub_import_confirmed', 1 ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=toposub-import' ) );
			exit;
		}
		toposub_run_import_batch( 20 );
		wp_safe_redirect( admin_url( 'admin.php?page=toposub-import' . ( toposub_import_working() ? '' : '&toposub_done=1' ) ) );
		exit;
	}
);

add_action(
	'admin_init',
	function () {
		if ( ! isset( $_GET['toposub_import_stop'] ) || ! current_user_can( 'import' ) ) {
			return;
		}
		check_admin_referer( 'toposub_import_stop' );
		// Halt the run: drop the remaining queue (imported posts are kept) and clean
		// up the staged source zip.
		$stats = get_option( 'toposub_import_stats', array() );
		toposub_rrmdir( isset( $stats['dir'] ) ? $stats['dir'] : '' );
		delete_option( 'toposub_import_queue' );
		delete_option( 'toposub_link_queue' );
		wp_safe_redirect( admin_url( 'admin.php?page=toposub-import&toposub_stopped=1' ) );
		exit;
	}
);

add_action(
	'admin_post_toposub_import_pace',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_import_pace' );
		$per = isset( $_POST['per_cycle'] ) ? max( 0, min( 50, (int) $_POST['per_cycle'] ) ) : 0;
		update_option( 'toposub_import_max_per_cycle', $per, false );
		wp_safe_redirect( admin_url( 'admin.php?page=toposub-import' ) );
		exit;
	}
);

/* ---------- Admin notice: posts awaiting full text ---------- */

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'import' ) ) {
			return;
		}
		$pending = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'any',
				'meta_key'    => '_substack_needs_full_text', // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => 20,
				'fields'      => 'ids',
			)
		);
		$count = count( $pending );
		if ( ! $count ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of paid posts. */
					_n(
						'%d paid post only has a preview. Run the export import to bring in the full text.',
						'%d paid posts only have a preview. Run the export import to bring in the full text.',
						$count,
						'toposeo-importer-for-substack'
					),
					$count
				)
			)
		);
	}
);
