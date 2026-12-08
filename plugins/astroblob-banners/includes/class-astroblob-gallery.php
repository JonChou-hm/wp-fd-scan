<?php
/**
 * Gallery data: fetches the association's gallery list from the AstroBlob API,
 * keeps local copies of the images in the uploads folder and refreshes them in
 * WP-Cron.
 *
 * Visitors never contact AstroBlob: pages are rendered from the cached list and
 * from the local copies. The API is only called server-side, by WP-Cron or, the
 * very first time a gallery is shown, once inline.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetch, cache, download, refresh and prune gallery images.
 */
final class Astroblob_Gallery {

	/**
	 * Hourly cron hook: refresh every known list and prune local files.
	 */
	const CRON_HOOK = 'astroblob_gallery_cron';

	/**
	 * Single cron event hook: refresh one stale list. Argument: the list key hash.
	 */
	const REFRESH_HOOK = 'astroblob_gallery_refresh';

	/**
	 * Lifetime of the fresh copy of a list (transient).
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Wait this long before retrying an inline fetch that failed or is running.
	 */
	const RETRY_DELAY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Lists not rendered for this long are forgotten (and their files pruned).
	 */
	const UNUSED_TTL = 30 * DAY_IN_SECONDS;

	/**
	 * HTTP timeout in seconds.
	 */
	const TIMEOUT = 5;

	/**
	 * Maximum size of a downloaded image in bytes.
	 */
	const MAX_BYTES = 5242880;

	/**
	 * Maximum width or height of a downloaded image in pixels.
	 */
	const MAX_PIXELS = 10000;

	/**
	 * Time budget in seconds for image downloads during an inline fetch.
	 */
	const INLINE_BUDGET = 10;

	/**
	 * Time budget in seconds for image downloads during one cron refresh.
	 */
	const CRON_BUDGET = 60;

	/**
	 * Maximum number of images per list (API limit).
	 */
	const MAX_LIMIT = 30;

	/**
	 * Spare images requested from the API, used when a download fails.
	 */
	const SPARE = 3;

	/**
	 * Get the images to render for the configured association.
	 *
	 * Order: fresh transient -> last good copy (and schedule a refresh in
	 * WP-Cron) -> one inline fetch when there is no copy at all.
	 *
	 * @param string $sort   Sort (latest|popular).
	 * @param string $period Period (30|90|365|all).
	 * @param int    $limit  Number of images (1-30).
	 * @return array[] Images with local URLs: id, title, target, author, thumb, full.
	 */
	public static function get_images( $sort, $period, $limit ) {
		$club  = self::current_club();
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );
		$hash  = self::key_hash( $club, $sort, $period, $limit );

		self::ensure_cron();

		$entry = get_transient( self::transient_name( $hash ) );
		if ( ! self::is_entry( $entry ) ) {
			$lists = self::get_lists();
			$entry = isset( $lists[ $hash ] ) ? $lists[ $hash ] : null;

			if ( self::is_entry( $entry ) && ! empty( $entry['fetched_at'] ) ) {
				// Stale: serve the last good copy and refresh in the background.
				self::schedule_refresh( $hash );
			} else {
				$entry = self::inline_fetch( $hash, $club, $sort, $period, $limit, $entry );
			}
		}

		if ( ! self::is_entry( $entry ) ) {
			return array();
		}

		self::touch( $hash, $entry );

		return self::to_public( $entry['images'] );
	}

	/**
	 * Hourly cron: refresh every known list of the current association,
	 * forget unused or foreign ones, then delete local files no list needs.
	 *
	 * @return void
	 */
	public static function cron_refresh_all() {
		$club  = self::current_club();
		$lists = self::get_lists();
		$now   = time();
		$start = microtime( true );

		foreach ( $lists as $hash => $entry ) {
			$used_at = isset( $entry['used_at'] ) ? (int) $entry['used_at'] : 0;
			if ( ! self::is_entry( $entry ) || $entry['club'] !== $club || $used_at < $now - self::UNUSED_TTL ) {
				self::forget( $hash );
				continue;
			}
			$budget = self::CRON_BUDGET - ( microtime( true ) - $start );
			if ( $budget <= 0 ) {
				break;
			}
			self::refresh( $hash, $entry, $budget );
		}

		self::prune_files();
	}

	/**
	 * Single cron event: refresh one list, then prune.
	 *
	 * @param string $hash List key hash.
	 * @return void
	 */
	public static function cron_refresh_one( $hash ) {
		$hash  = is_string( $hash ) ? $hash : '';
		$lists = self::get_lists();
		if ( ! isset( $lists[ $hash ] ) || ! self::is_entry( $lists[ $hash ] ) ) {
			return;
		}
		if ( self::current_club() !== $lists[ $hash ]['club'] ) {
			self::forget( $hash );
		} else {
			self::refresh( $hash, $lists[ $hash ], self::CRON_BUDGET );
		}

		self::prune_files();
	}

	/**
	 * Activation: schedule the hourly refresh.
	 *
	 * @return void
	 */
	public static function activate() {
		self::ensure_cron();
	}

	/**
	 * Deactivation: remove every scheduled gallery event.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_unschedule_hook( self::REFRESH_HOOK );
	}

	/**
	 * Schedule the hourly event if it is missing (e.g. after an update, which
	 * does not run the activation hook).
	 *
	 * @return void
	 */
	public static function ensure_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Path and URL of the local image folder.
	 *
	 * @return array{path:string,url:string}|null Null when uploads are unavailable.
	 */
	public static function upload_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return null;
		}

		return array(
			'path' => trailingslashit( $uploads['basedir'] ) . Astroblob_Options::GALLERY_DIR,
			'url'  => trailingslashit( $uploads['baseurl'] ) . Astroblob_Options::GALLERY_DIR,
		);
	}

	/**
	 * Cache key hash for one list.
	 *
	 * @param string $club   Club subdomain or "default".
	 * @param string $sort   Sort.
	 * @param string $period Period.
	 * @param int    $limit  Limit.
	 * @return string
	 */
	public static function key_hash( $club, $sort, $period, $limit ) {
		return substr( md5( $club . '|' . $sort . '|' . $period . '|' . (int) $limit ), 0, 16 );
	}

	/**
	 * Transient name of a list's fresh copy.
	 *
	 * @param string $hash List key hash.
	 * @return string
	 */
	public static function transient_name( $hash ) {
		return Astroblob_Options::GALLERY_TRANSIENT_PREFIX . $hash;
	}

	/**
	 * Every stored list (last good copies), keyed by hash.
	 *
	 * @return array<string,array>
	 */
	public static function get_lists() {
		$lists = get_option( Astroblob_Options::GALLERY_LISTS_OPTION, array() );

		return is_array( $lists ) ? $lists : array();
	}

	/**
	 * Fetch a list for the first time, once, while rendering.
	 *
	 * @param string     $hash   List key hash.
	 * @param string     $club   Club.
	 * @param string     $sort   Sort.
	 * @param string     $period Period.
	 * @param int        $limit  Limit.
	 * @param array|null $entry  Stored entry of a previous failed attempt, if any.
	 * @return array|null Entry, or null when nothing is available yet.
	 */
	private static function inline_fetch( $hash, $club, $sort, $period, $limit, $entry ) {
		if ( is_array( $entry ) && isset( $entry['retry_at'] ) && (int) $entry['retry_at'] > time() ) {
			return null;
		}

		// Record the key first: acts as a lock and as a back-off if the API is down.
		$pending = array(
			'club'       => $club,
			'sort'       => $sort,
			'period'     => $period,
			'limit'      => $limit,
			'images'     => array(),
			'fetched_at' => 0,
			'retry_at'   => time() + self::RETRY_DELAY,
			'used_at'    => time(),
		);
		self::save_entry( $hash, $pending );

		$entry = self::refresh( $hash, $pending, self::INLINE_BUDGET );

		return ! empty( $entry['fetched_at'] ) ? $entry : null;
	}

	/**
	 * Query the API for one list, download missing images and store the result.
	 *
	 * On API failure the stored entry is left untouched (last good copy).
	 *
	 * @param string $hash   List key hash.
	 * @param array  $entry  Stored entry (club, sort, period, limit).
	 * @param float  $budget Seconds available for image downloads.
	 * @return array Entry after the refresh.
	 */
	private static function refresh( $hash, array $entry, $budget ) {
		$limit  = (int) $entry['limit'];
		$remote = self::fetch_list( $entry['club'], $entry['sort'], $entry['period'], min( self::MAX_LIMIT, $limit + self::SPARE ) );
		if ( null === $remote ) {
			if ( ! empty( $entry['fetched_at'] ) ) {
				// Avoid queueing a retry on every page view while the API is down.
				set_transient( self::transient_name( $hash ), $entry, self::RETRY_DELAY );
			}
			return $entry;
		}

		$start    = microtime( true );
		$images   = array();
		$complete = true;
		foreach ( $remote as $image ) {
			if ( count( $images ) >= $limit ) {
				break;
			}
			if ( microtime( true ) - $start > $budget ) {
				$complete = false;
				break;
			}
			$local = self::ensure_local_files( $image );
			if ( null === $local ) {
				continue;
			}
			$images[] = $local;
		}

		$entry['images']     = $images;
		$entry['fetched_at'] = time();
		unset( $entry['retry_at'] );
		if ( empty( $entry['used_at'] ) ) {
			$entry['used_at'] = time();
		}

		self::save_entry( $hash, $entry );
		if ( $complete ) {
			set_transient( self::transient_name( $hash ), $entry, self::CACHE_TTL );
		} else {
			// Out of time: show what we have and finish the downloads in WP-Cron.
			delete_transient( self::transient_name( $hash ) );
			self::schedule_refresh( $hash );
		}

		return $entry;
	}

	/**
	 * GET {api_base}/api/public/clubs/<club>/gallery.
	 *
	 * @param string $club   Club subdomain or "default".
	 * @param string $sort   Sort.
	 * @param string $period Period.
	 * @param int    $limit  Limit.
	 * @return array[]|null Normalised images, an empty array for 404 (unknown or
	 *                      unlisted association), or null on any other failure.
	 */
	private static function fetch_list( $club, $sort, $period, $limit ) {
		if ( Astroblob_Options::DEFAULT_CLUB !== $club && ! preg_match( '/^[a-z0-9-]{1,63}$/', $club ) ) {
			return null;
		}

		$url = add_query_arg(
			array(
				'sort'   => rawurlencode( $sort ),
				'period' => rawurlencode( $period ),
				'limit'  => (int) $limit,
			),
			Astroblob_Api::get_api_base() . '/api/public/clubs/' . rawurlencode( $club ) . '/gallery'
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
				'user-agent'  => 'AstroBlobBanners/' . ASTROBLOB_BANNERS_VERSION . '; WordPress',
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			// The association is unknown or no longer listed: show nothing.
			return array();
		}
		if ( 200 !== $code ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['images'] ) || ! is_array( $data['images'] ) ) {
			return null;
		}

		$images = array();
		foreach ( $data['images'] as $raw ) {
			if ( count( $images ) >= $limit ) {
				break;
			}
			$image = is_array( $raw ) ? self::normalize_image( $raw ) : null;
			if ( null !== $image && ! isset( $images[ $image['id'] ] ) ) {
				$images[ $image['id'] ] = $image;
			}
		}

		return array_values( $images );
	}

	/**
	 * Validate and sanitize one image entry from the API.
	 *
	 * @param array $raw Raw entry.
	 * @return array|null
	 */
	private static function normalize_image( array $raw ) {
		$id = isset( $raw['id'] ) && ( is_int( $raw['id'] ) || ( is_string( $raw['id'] ) && ctype_digit( $raw['id'] ) ) ) ? (int) $raw['id'] : 0;
		if ( $id <= 0 ) {
			return null;
		}

		$image_path = self::clean_path( isset( $raw['image_path'] ) ? $raw['image_path'] : '' );
		$thumb_path = self::clean_path( isset( $raw['thumb_path'] ) ? $raw['thumb_path'] : '' );
		if ( '' === $image_path || '' === $thumb_path ) {
			return null;
		}

		$captured = isset( $raw['captured_at'] ) && is_string( $raw['captured_at'] ) ? strtotime( $raw['captured_at'] ) : false;

		return array(
			'id'          => $id,
			'title'       => self::clean_text( isset( $raw['title'] ) ? $raw['title'] : '', 200 ),
			'target'      => self::clean_text( isset( $raw['target_name'] ) ? $raw['target_name'] : '', 120 ),
			'author'      => self::clean_text( isset( $raw['author'] ) ? $raw['author'] : '', 60 ),
			'captured_at' => false !== $captured && $captured > 0 ? (int) $captured : 0,
			'telescope'   => self::normalize_telescope( isset( $raw['telescope'] ) ? $raw['telescope'] : null ),
			'observatory' => self::normalize_observatory( isset( $raw['observatory'] ) ? $raw['observatory'] : null ),
			'image_path'  => $image_path,
			'thumb_path'  => $thumb_path,
		);
	}

	/**
	 * Validate the telescope details of an image.
	 *
	 * @param mixed $raw Raw value: {name, type, aperture_mm, focal_length_mm, focal_ratio} or null.
	 * @return array{name:string,type:string,aperture_mm:float,focal_length_mm:float,focal_ratio:float}
	 */
	private static function normalize_telescope( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		return array(
			'name'            => self::clean_text( isset( $raw['name'] ) ? $raw['name'] : '', 80 ),
			'type'            => self::clean_text( isset( $raw['type'] ) ? $raw['type'] : '', 40 ),
			'aperture_mm'     => self::clean_number( isset( $raw['aperture_mm'] ) ? $raw['aperture_mm'] : null, 5000 ),
			'focal_length_mm' => self::clean_number( isset( $raw['focal_length_mm'] ) ? $raw['focal_length_mm'] : null, 50000 ),
			'focal_ratio'     => self::clean_number( isset( $raw['focal_ratio'] ) ? $raw['focal_ratio'] : null, 100 ),
		);
	}

	/**
	 * Validate the observatory details of an image (never coordinates or an address).
	 *
	 * @param mixed $raw Raw value: {name, country_code} or null.
	 * @return array{name:string,country_code:string}
	 */
	private static function normalize_observatory( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$country = isset( $raw['country_code'] ) && is_string( $raw['country_code'] ) ? strtoupper( trim( $raw['country_code'] ) ) : '';

		return array(
			'name'         => self::clean_text( isset( $raw['name'] ) ? $raw['name'] : '', 80 ),
			'country_code' => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
		);
	}

	/**
	 * A positive number up to $max, or 0.
	 *
	 * @param mixed $value Raw value.
	 * @param float $max   Maximum.
	 * @return float
	 */
	private static function clean_number( $value, $max ) {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return 0.0;
		}
		$value = (float) $value;

		return $value > 0 && $value <= $max ? round( $value, 2 ) : 0.0;
	}

	/**
	 * Accept only a plain absolute path on the API host (no scheme, host or "..").
	 *
	 * @param mixed $path Raw path.
	 * @return string Path, or empty string when invalid.
	 */
	private static function clean_path( $path ) {
		if ( ! is_string( $path ) || strlen( $path ) > 300 ) {
			return '';
		}
		if ( ! preg_match( '#^/[A-Za-z0-9._~%/?=&-]*$#', $path ) || 0 === strpos( $path, '//' ) || false !== strpos( $path, '..' ) ) {
			return '';
		}

		return $path;
	}

	/**
	 * Sanitize a text value from the API.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum characters.
	 * @return string
	 */
	private static function clean_text( $value, $max ) {
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * Make sure both local files of an image exist, downloading missing ones.
	 *
	 * @param array $image Normalised API image.
	 * @return array|null Stored image with local file sizes, or null if a file is missing.
	 */
	private static function ensure_local_files( array $image ) {
		$dir = self::upload_dir();
		if ( null === $dir || ! wp_mkdir_p( $dir['path'] ) ) {
			return null;
		}

		$stored = array(
			'id'          => $image['id'],
			'title'       => $image['title'],
			'target'      => $image['target'],
			'author'      => $image['author'],
			'captured_at' => $image['captured_at'],
			'telescope'   => $image['telescope'],
			'observatory' => $image['observatory'],
		);

		foreach ( array(
			'thumb' => $image['thumb_path'],
			'full'  => $image['image_path'],
		) as $variant => $path ) {
			$file = $dir['path'] . '/' . self::file_name( $image['id'], $variant );
			if ( ! file_exists( $file ) ) {
				if ( ! self::download( $path, $file, $image, $variant ) ) {
					return null;
				}
			} elseif ( ! Astroblob_Image_Marker::has_xmp( $file ) ) {
				// Copies downloaded before 1.2.0.
				Astroblob_Image_Marker::mark( $file, $image, $variant );
			}
			$size = wp_getimagesize( $file );
			if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
				wp_delete_file( $file );
				return null;
			}
			$stored[ $variant ] = array( (int) $size[0], (int) $size[1] );
		}

		return $stored;
	}

	/**
	 * Download one JPEG from the API into $file, validating and marking it first.
	 *
	 * @param string $path    Path relative to the API base.
	 * @param string $file    Destination file.
	 * @param array  $image   Normalised API image, for the XMP packet.
	 * @param string $variant thumb|full.
	 * @return bool
	 */
	private static function download( $path, $file, array $image, $variant ) {
		$part = $file . '.part';

		$response = wp_remote_get(
			Astroblob_Api::get_api_base() . $path,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'headers'             => array( 'Accept' => 'image/jpeg' ),
				'user-agent'          => 'AstroBlobBanners/' . ASTROBLOB_BANNERS_VERSION . '; WordPress',
				'stream'              => true,
				'filename'            => $part,
				'limit_response_size' => self::MAX_BYTES + 1,
			)
		);

		$valid = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );

		if ( $valid ) {
			$type  = strtolower( trim( strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' ) ) );
			$valid = 'image/jpeg' === $type;
		}
		if ( $valid ) {
			$length = (int) wp_remote_retrieve_header( $response, 'content-length' );
			clearstatcache( true, $part );
			$bytes = file_exists( $part ) ? (int) filesize( $part ) : 0;
			$valid = $length <= self::MAX_BYTES && $bytes > 0 && $bytes <= self::MAX_BYTES;
		}
		if ( $valid ) {
			$size  = wp_getimagesize( $part );
			$valid = is_array( $size ) && IMAGETYPE_JPEG === $size[2]
				&& $size[0] > 0 && $size[1] > 0 && $size[0] <= self::MAX_PIXELS && $size[1] <= self::MAX_PIXELS;
		}

		if ( $valid ) {
			// A missing packet never blocks the image.
			Astroblob_Image_Marker::mark( $part, $image, $variant );
		}

		$filesystem = $valid ? self::filesystem() : null;
		if ( null === $filesystem || ! $filesystem->move( $part, $file, true ) ) {
			wp_delete_file( $part );
			return false;
		}

		$stat = stat( dirname( $file ) );
		$filesystem->chmod( $file, is_array( $stat ) ? ( $stat['mode'] & 0000666 ) : 0644 );

		return true;
	}

	/**
	 * Delete local files whose image is in no stored list (withdrawn consent,
	 * changed association, forgotten lists) and leftovers of failed downloads.
	 *
	 * @return void
	 */
	public static function prune_files() {
		$dir = self::upload_dir();
		if ( null === $dir || ! is_dir( $dir['path'] ) ) {
			return;
		}

		$keep = array();
		foreach ( self::get_lists() as $entry ) {
			if ( ! self::is_entry( $entry ) ) {
				continue;
			}
			foreach ( $entry['images'] as $image ) {
				$keep[ (int) $image['id'] ] = true;
			}
		}

		$files = glob( $dir['path'] . '/*' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$name = wp_basename( $file );
			if ( preg_match( '/^(\d+)-(?:thumb|full)\.jpg$/', $name, $m ) ) {
				if ( ! isset( $keep[ (int) $m[1] ] ) ) {
					wp_delete_file( $file );
				}
			} elseif ( preg_match( '/^\d+-(?:thumb|full)\.jpg(?:\.part|\.part\.xmp|\.xmp)$/', $name ) && filemtime( $file ) < time() - HOUR_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Map stored images to what the renderer needs, with local URLs.
	 *
	 * @param array[] $images Stored images.
	 * @return array[]
	 */
	private static function to_public( array $images ) {
		$dir = self::upload_dir();
		if ( null === $dir ) {
			return array();
		}

		$out = array();
		foreach ( $images as $image ) {
			if ( ! isset( $image['id'], $image['thumb'], $image['full'] ) ) {
				continue;
			}
			$id    = (int) $image['id'];
			$out[] = array(
				'id'          => $id,
				'title'       => (string) $image['title'],
				'target'      => (string) $image['target'],
				'author'      => (string) $image['author'],
				'captured_at' => isset( $image['captured_at'] ) ? (int) $image['captured_at'] : 0,
				'telescope'   => self::normalize_telescope( isset( $image['telescope'] ) ? $image['telescope'] : null ),
				'observatory' => self::normalize_observatory( isset( $image['observatory'] ) ? $image['observatory'] : null ),
				'thumb'       => array(
					'url'    => $dir['url'] . '/' . self::file_name( $id, 'thumb' ),
					'width'  => (int) $image['thumb'][0],
					'height' => (int) $image['thumb'][1],
				),
				'full'        => array(
					'url'    => $dir['url'] . '/' . self::file_name( $id, 'full' ),
					'width'  => (int) $image['full'][0],
					'height' => (int) $image['full'][1],
				),
			);
		}

		return $out;
	}

	/**
	 * Local file name. Never derived from remote data other than the numeric id.
	 *
	 * @param int    $id      Image id.
	 * @param string $variant thumb|full.
	 * @return string
	 */
	private static function file_name( $id, $variant ) {
		return absint( $id ) . '-' . ( 'thumb' === $variant ? 'thumb' : 'full' ) . '.jpg';
	}

	/**
	 * Mark a list as used (at most once a day, to avoid writes on every view).
	 *
	 * @param string $hash  List key hash.
	 * @param array  $entry Entry.
	 * @return void
	 */
	private static function touch( $hash, array $entry ) {
		$lists   = self::get_lists();
		$current = isset( $lists[ $hash ] ) ? $lists[ $hash ] : $entry;
		if ( empty( $current['used_at'] ) || (int) $current['used_at'] < time() - DAY_IN_SECONDS ) {
			$current['used_at'] = time();
			self::save_entry( $hash, $current );
		}
	}

	/**
	 * Store one entry in the lists option.
	 *
	 * @param string $hash  List key hash.
	 * @param array  $entry Entry.
	 * @return void
	 */
	private static function save_entry( $hash, array $entry ) {
		$lists          = self::get_lists();
		$lists[ $hash ] = $entry;
		update_option( Astroblob_Options::GALLERY_LISTS_OPTION, $lists, false );
	}

	/**
	 * Forget a list: its stored copy, its transient and its pending event.
	 *
	 * @param string $hash List key hash.
	 * @return void
	 */
	private static function forget( $hash ) {
		$lists = self::get_lists();
		unset( $lists[ $hash ] );
		update_option( Astroblob_Options::GALLERY_LISTS_OPTION, $lists, false );
		delete_transient( self::transient_name( $hash ) );
		wp_clear_scheduled_hook( self::REFRESH_HOOK, array( $hash ) );
	}

	/**
	 * Queue a background refresh of one list, once.
	 *
	 * @param string $hash List key hash.
	 * @return void
	 */
	private static function schedule_refresh( $hash ) {
		if ( ! wp_next_scheduled( self::REFRESH_HOOK, array( $hash ) ) ) {
			wp_schedule_single_event( time(), self::REFRESH_HOOK, array( $hash ) );
		}
	}

	/**
	 * Whether a value looks like a stored list entry.
	 *
	 * @param mixed $entry Value.
	 * @return bool
	 */
	private static function is_entry( $entry ) {
		return is_array( $entry ) && isset( $entry['club'], $entry['sort'], $entry['period'], $entry['limit'] ) && isset( $entry['images'] ) && is_array( $entry['images'] );
	}

	/**
	 * Configured association (subdomain or "default").
	 *
	 * @return string
	 */
	private static function current_club() {
		$settings = Astroblob_Options::get();

		return is_string( $settings['club'] ) && '' !== $settings['club'] ? $settings['club'] : Astroblob_Options::DEFAULT_CLUB;
	}

	/**
	 * Direct filesystem access for moving files inside the uploads folder.
	 *
	 * @return WP_Filesystem_Direct
	 */
	private static function filesystem() {
		static $filesystem = null;
		if ( null === $filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$filesystem = new WP_Filesystem_Direct( null );
		}

		return $filesystem;
	}
}
