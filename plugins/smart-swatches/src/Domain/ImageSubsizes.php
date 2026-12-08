<?php
/**
 * Swatch image files of the chosen Image Size, whatever the image type.
 *
 * WordPress makes an image's sizes when it is uploaded, so images uploaded before a size existed
 * (before Smart Swatches was active, or imported without their sizes) have no file of it, and
 * WordPress serves the full image instead: choosing an Image Size then changed nothing for them.
 * The renderer takes swatch image URLs from here. An image without the file it should have gets
 * the smallest file it has that still covers the size, and the missing file is made in the
 * background (Action Scheduler, bundled with WooCommerce) for the next page view. Images not larger
 * than the size have no such file on purpose (WordPress never enlarges) and keep the full image.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image subsizes.
 */
final class ImageSubsizes {

	/**
	 * Action Scheduler hook and the queue option: `{attachment id}:{size}` => 0 while queued, or the
	 * time the file could not be made.
	 */
	const HOOK   = 'smart_swatches_make_image_sizes';
	const OPTION = 'smart_swatches_image_size_queue';

	/**
	 * Files made per run.
	 */
	const BATCH = 20;

	/**
	 * Seconds before a file that could not be made is tried again.
	 */
	const RETRY = DAY_IN_SECONDS;

	/**
	 * Files found missing in this request, queued at shutdown.
	 *
	 * @var array
	 */
	private static $missing = array();

	/**
	 * Register the Action Scheduler handler.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * URL of an attachment's image at a size, as wp_get_attachment_image_url() gives it; an image
	 * without the size's file gets the smallest file covering the size, and the file is queued.
	 *
	 * @param int|string $attachment_id Attachment id.
	 * @param string     $size          Image size.
	 * @return string|false
	 */
	public static function url( $attachment_id, $size ) {
		$id = (int) $attachment_id;
		if ( ! $id || ! self::missing( $id, $size ) ) {
			return wp_get_attachment_image_url( $attachment_id, $size );
		}
		if ( empty( self::$missing ) ) {
			add_action( 'shutdown', array( __CLASS__, 'queue' ) );
		}
		self::$missing[ $id . ':' . $size ] = true;
		// Given the dimensions, WordPress picks the smallest file of the same shape that covers them
		// (else the full image).
		$box = wp_get_registered_image_subsizes()[ $size ];
		return wp_get_attachment_image_url( $id, array( (int) $box['width'], (int) $box['height'] ) );
	}

	/**
	 * Whether an image lacks the file WordPress would make for a size.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Image size.
	 * @return bool
	 */
	public static function missing( $id, $size ) {
		$sizes = wp_get_registered_image_subsizes();
		if ( ! isset( $sizes[ $size ] ) || ! wp_attachment_is_image( $id ) ) {
			return false;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! empty( $meta['sizes'][ $size ] ) ) {
			return false;
		}
		// False when the image is not larger than the size: WordPress makes no file then.
		return (bool) image_resize_dimensions( (int) $meta['width'], (int) $meta['height'], (int) $sizes[ $size ]['width'], (int) $sizes[ $size ]['height'], $sizes[ $size ]['crop'] );
	}

	/**
	 * Queue the files this request found missing (shutdown). Files already queued, or that could not
	 * be made less than a day ago, are left as they are.
	 */
	public static function queue() {
		$queue = self::read();
		$added = false;
		foreach ( array_keys( self::$missing ) as $key ) {
			if ( isset( $queue[ $key ] ) && ( 0 === $queue[ $key ] || $queue[ $key ] > time() - self::RETRY ) ) {
				continue;
			}
			$queue[ $key ] = 0;
			$added         = true;
		}
		self::$missing = array();
		if ( ! $added ) {
			return;
		}
		update_option( self::OPTION, $queue, false );
		self::schedule();
	}

	/**
	 * Make the next batch of queued files (Action Scheduler); queue another run while files remain.
	 */
	public static function run() {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$done = array();
		$made = 0;
		foreach ( self::read() as $key => $failed ) {
			if ( 0 !== $failed ) {
				// Could not be made: forgotten after a day, so a later page view queues it again.
				if ( $failed <= time() - self::RETRY ) {
					$done[ $key ] = null;
				}
				continue;
			}
			if ( $made++ >= self::BATCH ) {
				break;
			}
			list( $id, $size ) = explode( ':', $key, 2 );
			$done[ $key ]      = self::make( (int) $id, $size ) ? null : time();
		}
		// Merge into the stored queue: page views may have queued files meanwhile.
		$queue = self::read( true );
		foreach ( $done as $key => $failed ) {
			if ( null === $failed ) {
				unset( $queue[ $key ] );
			} else {
				$queue[ $key ] = $failed;
			}
		}
		if ( $queue ) {
			update_option( self::OPTION, $queue, false );
		} else {
			delete_option( self::OPTION );
		}
		if ( in_array( 0, $queue, true ) ) {
			self::schedule();
		}
	}

	/**
	 * Make an image's file of a size, as WordPress makes it on upload (from the original image,
	 * turned upright), and record it in the image's metadata.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Image size.
	 * @return bool Whether the image now has the file (or needs none).
	 */
	private static function make( $id, $size ) {
		if ( ! self::missing( $id, $size ) ) {
			return true;
		}
		$file = wp_get_original_image_path( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			return false;
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) || ! method_exists( $editor, 'make_subsize' ) ) {
			return false;
		}
		$editor->maybe_exif_rotate();
		$made = $editor->make_subsize( wp_get_registered_image_subsizes()[ $size ] );
		if ( is_wp_error( $made ) ) {
			return false;
		}
		$meta                   = wp_get_attachment_metadata( $id );
		$meta['sizes'][ $size ] = $made;
		wp_update_attachment_metadata( $id, $meta );
		return true;
	}

	/**
	 * The stored queue.
	 *
	 * @param bool $fresh Read past the cache (another request may have changed it).
	 * @return array
	 */
	private static function read( $fresh = false ) {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION, 'options' );
		}
		$queue = get_option( self::OPTION, array() );
		return is_array( $queue ) ? array_map( 'intval', $queue ) : array();
	}

	/**
	 * Hand the queue to Action Scheduler (when WooCommerce provides it), once.
	 */
	private static function schedule() {
		if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( self::HOOK, array(), SwatchJobs::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, array(), SwatchJobs::GROUP );
		}
	}
}
