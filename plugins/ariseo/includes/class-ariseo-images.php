<?php
/**
 * Image alt text: filled in on output only, never written to the database.
 *
 * Rules, so the meaning of an image is never guessed wrongly:
 * - alt text written in the content is never changed;
 * - images marked decorative (role="presentation"/"none", aria-hidden="true" or the
 *   ariseo-decorative class) are never changed;
 * - an empty alt is filled only with that image's own Alt Text from the Media Library;
 * - an optional template (off by default) covers images with no alt text at all.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Image helpers.
 */
class AriSEO_Images {

	/**
	 * Hook in (front end only; the editor shows the real stored values).
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'wp_content_img_tag', array( __CLASS__, 'content_img_tag' ), 20, 3 );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'attachment_attributes' ), 20, 2 );
	}

	/**
	 * Whether an image is marked as decorative.
	 *
	 * @param string|null $role        role attribute.
	 * @param string|null $aria_hidden aria-hidden attribute.
	 * @param string|null $class       class attribute.
	 * @return bool
	 */
	public static function is_decorative( $role, $aria_hidden, $class ) {
		$role = strtolower( trim( (string) $role ) );
		if ( 'presentation' === $role || 'none' === $role ) {
			return true;
		}
		if ( 'true' === strtolower( trim( (string) $aria_hidden ) ) ) {
			return true;
		}
		return in_array( 'ariseo-decorative', preg_split( '/\s+/', (string) $class ), true );
	}

	/**
	 * Alt text an image should get, or null to leave it alone.
	 *
	 * @param string|null $current       Current alt: null when the attribute is missing.
	 * @param int         $attachment_id Attachment ID, 0 when unknown.
	 * @param string      $src           Image URL (for %filename%).
	 * @param WP_Post|null $post         Post the image appears in.
	 * @return string|null
	 */
	public static function alt_for( $current, $attachment_id, $src = '', $post = null ) {
		if ( null !== $current && '' !== trim( $current ) ) {
			return null; // Written by the author: never touched.
		}
		if ( $attachment_id && AriSEO_Options::get( 'img_alt_library' ) ) {
			$library = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
			if ( '' !== $library ) {
				return $library;
			}
		}
		// An empty alt may mean "decorative" on purpose: only the image's own text may fill it.
		if ( null !== $current ) {
			return null;
		}
		$template = trim( (string) AriSEO_Options::get( 'img_alt_template' ) );
		if ( '' === $template ) {
			return null;
		}
		$template = str_replace( '%filename%', self::filename_words( $attachment_id ? (string) get_attached_file( $attachment_id ) : $src ), $template );
		$alt      = AriSEO_Vars::replace(
			$template,
			array(
				'post' => $post instanceof WP_Post ? $post : null,
				'kind' => $post instanceof WP_Post ? 'singular' : 'other',
			)
		);
		return '' !== trim( $alt ) ? $alt : null;
	}

	/**
	 * Readable words from a file name: "teeth-whitening_2024-scaled.jpg" → "Teeth whitening 2024".
	 *
	 * @param string $path File path or URL.
	 * @return string
	 */
	public static function filename_words( $path ) {
		$name = (string) wp_parse_url( (string) $path, PHP_URL_PATH );
		$name = pathinfo( '' !== $name ? $name : (string) $path, PATHINFO_FILENAME );
		$name = preg_replace( '/-(scaled|rotated|e\d{10,}|\d+x\d+)$/i', '', $name );
		$name = trim( preg_replace( '/[\s_\-.]+/', ' ', rawurldecode( (string) $name ) ) );
		return '' === $name ? '' : ucfirst( $name );
	}

	/**
	 * Images inside post content.
	 *
	 * @param string $tag           <img> tag.
	 * @param string $context       Filter context.
	 * @param int    $attachment_id Attachment ID (0 when unknown).
	 * @return string
	 */
	public static function content_img_tag( $tag, $context, $attachment_id ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $tag;
		}
		$p = new WP_HTML_Tag_Processor( $tag );
		if ( ! $p->next_tag( 'img' ) ) {
			return $tag;
		}
		if ( self::is_decorative( $p->get_attribute( 'role' ), $p->get_attribute( 'aria-hidden' ), $p->get_attribute( 'class' ) ) ) {
			return $tag;
		}
		$current = $p->get_attribute( 'alt' );
		$current = null === $current ? null : ( true === $current ? '' : (string) $current );
		$alt     = self::alt_for( $current, (int) $attachment_id, (string) $p->get_attribute( 'src' ), get_post() );
		if ( null === $alt ) {
			return $tag;
		}
		$p->set_attribute( 'alt', $alt );
		return $p->get_updated_html();
	}

	/**
	 * Featured images and other images printed with wp_get_attachment_image().
	 * WordPress already uses the Media Library alt there, so only the template applies,
	 * and only when the image has no alt text anywhere.
	 *
	 * @param array   $attr       Attributes.
	 * @param WP_Post $attachment Attachment.
	 * @return array
	 */
	public static function attachment_attributes( $attr, $attachment ) {
		if ( ! is_array( $attr ) || ( isset( $attr['alt'] ) && '' !== trim( (string) $attr['alt'] ) ) ) {
			return $attr;
		}
		$role  = isset( $attr['role'] ) ? $attr['role'] : null;
		$aria  = isset( $attr['aria-hidden'] ) ? $attr['aria-hidden'] : null;
		$class = isset( $attr['class'] ) ? $attr['class'] : null;
		if ( self::is_decorative( $role, $aria, $class ) ) {
			return $attr;
		}
		$id  = $attachment instanceof WP_Post ? (int) $attachment->ID : 0;
		$alt = self::alt_for( null, $id, isset( $attr['src'] ) ? (string) $attr['src'] : '', get_post() );
		if ( null !== $alt ) {
			$attr['alt'] = $alt;
		}
		return $attr;
	}

	/**
	 * Number of images in the Media Library without alt text.
	 *
	 * @return int|null Null when the count could not be read.
	 */
	public static function missing_alt_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one COUNT for the admin overview.
		$count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' )
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' )"
		);
		if ( '' !== $wpdb->last_error || null === $count ) {
			return null;
		}
		return (int) $count;
	}
}
