<?php
/**
 * Auto OG Image Generator — sets a relevant featured image for posts
 * that are missing one.
 *
 * Strategy:
 *   1. Fetch a relevant photo from Loremflickr (free, no API key, topic-matched from Flickr)
 *   2. Fall back to GD-generated branded gradient if image fetch fails
 *
 * Purpose: Posts without featured images get blank previews on social media
 * (X, LinkedIn, Facebook), are excluded from Google Discover, and show
 * empty thumbnails on blog index pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_OG_Image_Generator {

	const WIDTH  = 1200;
	const HEIGHT = 630;

	/**
	 * Generate a featured image for a post if it has none.
	 *
	 * @param int  $post_id
	 * @param bool $force Generate even if featured image exists
	 * @return array { generated, attachment_id?, url?, message, source? }
	 */
	public static function maybe_generate( int $post_id, bool $force = false ): array {
		if ( ! $force && has_post_thumbnail( $post_id ) ) {
			return array( 'generated' => false, 'message' => 'Post already has a featured image' );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'generated' => false, 'message' => 'Post not found' );
		}

		// Strategy 1: Relevant photo from Loremflickr
		$photo_result = self::try_photo( $post );
		if ( $photo_result ) {
			return array_merge( $photo_result, array( 'source' => 'photo' ) );
		}

		// Strategy 2: GD gradient fallback
		if ( extension_loaded( 'gd' ) && function_exists( 'imagecreatetruecolor' ) ) {
			$gd_result = self::generate_gradient( $post );
			if ( $gd_result ) {
				return array_merge( $gd_result, array( 'source' => 'generated' ) );
			}
		}

		return array( 'generated' => false, 'message' => 'Could not generate image' );
	}

	/**
	 * Fetch a relevant photo and sideload it as featured image.
	 */
	private static function try_photo( WP_Post $post ): ?array {
		$query = self::build_search_query( $post->post_title );
		if ( strlen( $query ) < 3 ) return null;

		// Loremflickr: free, no API key, returns topic-matched photos from Flickr
		$keywords = str_replace( ' ', ',', $query );
		$url = "https://loremflickr.com/" . self::WIDTH . "/" . self::HEIGHT . "/{$keywords}";

		$result = self::sideload_image( $url, $post->ID, $post->post_title );
		if ( $result ) {
			return array(
				'generated'     => true,
				'attachment_id' => $result['id'],
				'url'           => $result['url'],
				'message'       => 'Featured image set (topic-relevant photo)',
			);
		}
		return null;
	}

	/**
	 * Build a clean search query from a post title.
	 */
	private static function build_search_query( string $title ): string {
		$stopwords = array(
			'the', 'a', 'an', 'is', 'are', 'was', 'were', 'in', 'on', 'at', 'to',
			'for', 'of', 'and', 'or', 'but', 'with', 'by', 'from', 'up', 'out',
			'our', 'your', 'how', 'why', 'what', 'best', 'top', 'review', 'guide',
			'ultimate', 'complete', 'free', 'new', 'offer', 'welcome', 'exclusive',
		);
		$words = preg_split( '/\s+/', strtolower( trim( $title ) ) );
		$filtered = array_filter( $words, function ( $w ) use ( $stopwords ) {
			return strlen( $w ) > 2 && ! in_array( $w, $stopwords, true );
		} );
		return implode( ' ', array_slice( array_values( $filtered ), 0, 3 ) );
	}

	/**
	 * Sideload an image from URL into WP media library and set as featured.
	 */
	private static function sideload_image( string $url, int $post_id, string $title ): ?array {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 15 );
		if ( is_wp_error( $tmp ) ) return null;

		$file_array = array(
			'name'     => sanitize_file_name( 'og-' . sanitize_title( $title ) ) . '.jpg',
			'tmp_name' => $tmp,
		);

		$attach_id = media_handle_sideload( $file_array, $post_id, 'Featured Image - ' . $title );
		if ( is_wp_error( $attach_id ) ) {
			@unlink( $tmp );
			return null;
		}

		set_post_thumbnail( $post_id, $attach_id );

		return array(
			'id'  => $attach_id,
			'url' => wp_get_attachment_url( $attach_id ),
		);
	}

	/**
	 * GD fallback: branded gradient with title text.
	 */
	private static function generate_gradient( WP_Post $post ): ?array {
		$w = self::WIDTH;
		$h = self::HEIGHT;

		$img = imagecreatetruecolor( $w, $h );
		if ( ! $img ) return null;
		imageantialias( $img, true );

		// Gradient: indigo → violet
		for ( $y = 0; $y < $h; $y++ ) {
			$ratio = $y / max( 1, $h - 1 );
			$color = imagecolorallocate( $img,
				intval( 79 + ( 124 - 79 ) * $ratio ),
				intval( 70 + ( 58 - 70 ) * $ratio ),
				intval( 229 + ( 237 - 229 ) * $ratio )
			);
			imageline( $img, 0, $y, $w, $y, $color );
		}

		$pattern = imagecolorallocatealpha( $img, 255, 255, 255, 120 );
		for ( $i = -$h; $i < $w; $i += 40 ) {
			imageline( $img, $i, 0, $i + $h, $h, $pattern );
		}

		$white = imagecolorallocate( $img, 255, 255, 255 );
		$light = imagecolorallocatealpha( $img, 255, 255, 255, 60 );

		$font = self::find_font();
		if ( $font ) {
			$wrapped = wordwrap( $post->post_title, 38, "\n", true );
			$lines = substr_count( $wrapped, "\n" ) + 1;
			$size = $lines <= 2 ? 42 : ( $lines <= 3 ? 36 : 30 );
			$y_start = $lines <= 2 ? 220 : ( $lines <= 3 ? 180 : 150 );
			imagettftext( $img, $size, 0, 60, $y_start, $white, $font, $wrapped );
			imagettftext( $img, 16, 0, 60, $h - 40, $light, $font, strtoupper( get_bloginfo( 'name' ) ) );
		} else {
			$gd_font = 5;
			$char_w = imagefontwidth( $gd_font );
			$lines = str_split( mb_substr( $post->post_title, 0, 80 ), intval( ( $w - 120 ) / $char_w ) );
			$y = 200;
			foreach ( $lines as $line ) { imagestring( $img, $gd_font, 60, $y, $line, $white ); $y += 30; }
			imagestring( $img, 3, 60, $h - 50, strtoupper( get_bloginfo( 'name' ) ), $light );
		}

		$upload_dir = wp_upload_dir();
		$filename = 'autorankme-og-' . $post->post_name . '-' . time() . '.png';
		$filepath = $upload_dir['path'] . '/' . $filename;
		imagepng( $img, $filepath, 8 );
		imagedestroy( $img );

		if ( ! file_exists( $filepath ) ) return null;

		$attach_id = wp_insert_attachment( array(
			'guid'           => $upload_dir['url'] . '/' . $filename,
			'post_mime_type' => 'image/png',
			'post_title'     => 'OG Image - ' . $post->post_title,
			'post_content'   => '',
			'post_status'    => 'inherit',
		), $filepath, $post->ID );

		if ( is_wp_error( $attach_id ) ) { @unlink( $filepath ); return null; }

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $filepath ) );
		set_post_thumbnail( $post->ID, $attach_id );

		return array(
			'generated'     => true,
			'attachment_id' => $attach_id,
			'url'           => wp_get_attachment_url( $attach_id ),
			'message'       => 'Featured image generated (branded fallback)',
		);
	}

	private static function find_font() {
		$candidates = array(
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
			'/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
			'/System/Library/Fonts/Helvetica.ttc',
		);
		foreach ( $candidates as $p ) { if ( file_exists( $p ) ) return $p; }
		return false;
	}
}
