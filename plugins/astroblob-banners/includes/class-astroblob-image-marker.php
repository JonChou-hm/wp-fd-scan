<?php
/**
 * Invisible identification of the local gallery copies: an XMP packet inside
 * the JPEG that says where the image comes from and which site shows it.
 *
 * The packet is inserted as an APP1 segment, so the image data is not
 * re-encoded and nothing changes visually. Image optimization plugins and CDNs
 * that strip metadata remove it; it identifies images, it does not protect them.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Write and detect the AstroBlob XMP packet.
 */
final class Astroblob_Image_Marker {

	/**
	 * Namespace of the AstroBlob-specific XMP properties. Also used to detect
	 * files that are already marked.
	 */
	const NS = 'https://astroblob.com/ns/xmp/1.0/';

	/**
	 * Header of an XMP APP1 segment.
	 */
	const XMP_HEADER = "http://ns.adobe.com/xap/1.0/\0";

	/**
	 * Bytes read from the start of a file to detect the packet.
	 */
	const SCAN_BYTES = 65536;

	/**
	 * Whether the file already carries an XMP packet (ours or one from AstroBlob).
	 *
	 * @param string $file JPEG file.
	 * @return bool
	 */
	public static function has_xmp( $file ) {
		$data = self::read( $file, self::SCAN_BYTES );

		return '' !== $data && null === self::insert_offset( $data );
	}

	/**
	 * Add the packet to a JPEG, unless it already has XMP.
	 *
	 * @param string $file  JPEG file.
	 * @param array  $image Normalised API image (id, title, target, author).
	 * @param string $variant thumb|full.
	 * @return bool True when the file is marked (now or before).
	 */
	public static function mark( $file, array $image, $variant ) {
		$data = self::read( $file );
		if ( '' === $data ) {
			return false;
		}

		$offset = self::insert_offset( $data );
		if ( null === $offset ) {
			return true;
		}
		if ( false === $offset ) {
			return false;
		}

		$xmp = self::XMP_HEADER . self::packet( $image, $variant );
		if ( strlen( $xmp ) + 2 > 0xFFFF ) {
			return false;
		}

		$segment = "\xFF\xE1" . pack( 'n', strlen( $xmp ) + 2 ) . $xmp;
		$data    = substr( $data, 0, $offset ) . $segment . substr( $data, $offset );

		return self::write( $file, $data );
	}

	/**
	 * Where to insert the APP1 segment: after the JFIF (APP0) and Exif (APP1)
	 * segments, as the XMP specification recommends.
	 *
	 * @param string $data JPEG data (at least the first segments).
	 * @return int|false|null Offset, false if this is not a JPEG, null if it already has XMP.
	 */
	private static function insert_offset( $data ) {
		$length = strlen( $data );
		if ( $length < 4 || "\xFF\xD8" !== substr( $data, 0, 2 ) ) {
			return false;
		}

		$pos    = 2;
		$insert = null;
		while ( $pos + 4 <= $length && "\xFF" === $data[ $pos ] ) {
			$marker = ord( $data[ $pos + 1 ] );
			if ( 0xDA === $marker ) {
				break;
			}
			if ( 0xE1 === $marker && self::XMP_HEADER === substr( $data, $pos + 4, strlen( self::XMP_HEADER ) ) ) {
				return null;
			}
			if ( null === $insert && 0xE0 !== $marker && ! ( 0xE1 === $marker && "Exif\0\0" === substr( $data, $pos + 4, 6 ) ) ) {
				$insert = $pos;
			}
			$pos += 2 + unpack( 'n', substr( $data, $pos + 2, 2 ) )[1];
		}

		return null !== $insert ? $insert : min( $pos, $length );
	}

	/**
	 * The XMP packet.
	 *
	 * @param array  $image   Normalised API image.
	 * @param string $variant thumb|full.
	 * @return string
	 */
	private static function packet( array $image, $variant ) {
		$settings = Astroblob_Options::get();
		$club     = Astroblob_Options::DEFAULT_CLUB !== $settings['club'] ? (string) $settings['club'] : '';
		$go       = isset( $settings['links']['go'] ) ? (string) $settings['links']['go'] : '';
		$scheme   = (string) wp_parse_url( $go, PHP_URL_SCHEME );
		$host     = (string) wp_parse_url( $go, PHP_URL_HOST );
		$club_url = '' !== $scheme && '' !== $host ? $scheme . '://' . $host . '/' : '';
		$title    = '' !== $image['title'] ? $image['title'] : $image['target'];

		$alt = static function ( $value ) {
			return '<rdf:Alt><rdf:li xml:lang="x-default">' . esc_xml( $value ) . '</rdf:li></rdf:Alt>';
		};

		$props = array(
			'<photoshop:Credit>AstroBlob</photoshop:Credit>',
			'<dc:source>https://www.astroblob.com/</dc:source>',
			'<xmp:MetadataDate>' . esc_xml( gmdate( 'Y-m-d\TH:i:s\Z' ) ) . '</xmp:MetadataDate>',
			'<astroblob:ImageId>' . absint( $image['id'] ) . '</astroblob:ImageId>',
			'<astroblob:Variant>' . ( 'thumb' === $variant ? 'thumb' : 'full' ) . '</astroblob:Variant>',
			'<astroblob:Site>' . esc_xml( home_url( '/' ) ) . '</astroblob:Site>',
			'<astroblob:Plugin>astroblob-banners/' . esc_xml( ASTROBLOB_BANNERS_VERSION ) . '</astroblob:Plugin>',
		);
		if ( '' !== $title ) {
			$props[] = '<dc:title>' . $alt( $title ) . '</dc:title>';
		}
		if ( '' !== $image['author'] ) {
			$props[] = '<dc:creator><rdf:Seq><rdf:li>' . esc_xml( $image['author'] ) . '</rdf:li></rdf:Seq></dc:creator>';
		}
		if ( '' !== $club ) {
			$props[] = '<astroblob:Club>' . esc_xml( $club ) . '</astroblob:Club>';
		}
		if ( '' !== $club_url ) {
			$props[] = '<xmpRights:WebStatement>' . esc_xml( $club_url ) . '</xmpRights:WebStatement>';
		}

		return '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about=""'
			. ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
			. ' xmlns:xmp="http://ns.adobe.com/xap/1.0/"'
			. ' xmlns:xmpRights="http://ns.adobe.com/xap/1.0/rights/"'
			. ' xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/"'
			. ' xmlns:astroblob="' . self::NS . '">'
			. implode( '', $props )
			. '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
	}

	/**
	 * Read a local file, or its first $limit bytes.
	 *
	 * @param string $file  File.
	 * @param int    $limit Maximum bytes, 0 for all.
	 * @return string Empty string on failure.
	 */
	private static function read( $file, $limit = 0 ) {
		if ( ! is_readable( $file ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$data = $limit > 0 ? file_get_contents( $file, false, null, 0, $limit ) : file_get_contents( $file );

		return is_string( $data ) ? $data : '';
	}

	/**
	 * Replace a local file through a temporary file, so it is never served half written.
	 *
	 * @param string $file File.
	 * @param string $data Contents.
	 * @return bool
	 */
	private static function write( $file, $data ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$filesystem = new WP_Filesystem_Direct( null );

		// Explicit mode: FS_CHMOD_FILE is not defined on front-end requests.
		$tmp   = $file . '.xmp';
		$perms = fileperms( $file );
		if ( ! $filesystem->put_contents( $tmp, $data, false !== $perms ? $perms & 0666 : 0644 ) || ! $filesystem->move( $tmp, $file, true ) ) {
			wp_delete_file( $tmp );
			return false;
		}

		return true;
	}
}
