<?php

class Fd_Img_Handler {

	protected static $_instance = null;

	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	public function media_sideload_image( $file, $post_id, $desc = null, $return = 'html' ) {
		$id = false;
		if ( ! empty( $file ) ) {

			// Set variables for storage, fix file filename for query strings.
			preg_match( '/[^\?]+\.(jpe?g|jpe|gif|png)\b/i', $file, $matches );
			if ( ! $matches ) {
				return new WP_Error( 'image_sideload_failed', __( 'Invalid image URL' ) );
			}

			$file_array         = array();
			$file_array['name'] = basename( $matches[0] );

			// Download file to temp location.
			$file_array['tmp_name'] = download_url( $file );
			
			// If error storing temporarily, return the error.
			if ( is_wp_error( $file_array['tmp_name'] ) ) {
				return $file_array['tmp_name'];
			}

			// Do the validation and storage stuff.
			$id = media_handle_sideload( $file_array, $post_id, $desc );

			// Set the image Alt-Text
			update_post_meta( $id, '_wp_attachment_image_alt', $desc ); // FD-Added


			// If error storing permanently, unlink.
			if ( is_wp_error( $id ) ) {
				@unlink( $file_array['tmp_name'] );

				return $id;
			}

			$src = wp_get_attachment_url( $id );
		}

		// Finally, check to make sure the file has been saved, then return the HTML.
		if ( ! empty( $src ) ) {
			if ( $return === 'src' ) {
				return $src;
			}

			if ( $return === 'id' ) {// FD-Added
				return $id;
			}

			$alt  = isset( $desc ) ? esc_attr( $desc ) : '';
			$html = "<img src='$src' alt='$alt' />";

			return $html;
		} else {
			return new WP_Error( 'image_sideload_failed' );
		}
	}

	public function fd_wp_download_and_set_featured_image( $post_id, $img_url, $alt_text = null ) {
		// Uploads Image from api
		// only need these if performing outside of admin environment
		require_once( ABSPATH . 'wp-admin/includes/media.php' );
		require_once( ABSPATH . 'wp-admin/includes/file.php' );
		require_once( ABSPATH . 'wp-admin/includes/image.php' );

		// add file extension to work arround api diffs
		preg_match( '/[^\?]+\.(jpe?g|jpe|gif|png)\b/i', $img_url, $matches );
		if ( ! $matches ) {
			if ( ! strpos( $img_url, '?' ) ) {
				$img_url .= '?';
			}
			$img_url .= '&.png';
		}

		// magic sideload image returns an HTML image, not an ID
		$media_id = $this->media_sideload_image( $img_url, $post_id, $alt_text, 'id' );
		if ( ! is_wp_error( $media_id ) && ! empty( $media_id ) && is_int( $media_id ) ) {
			// set it as thumbnail
			set_post_thumbnail( $post_id, $media_id );
		}
	}
}