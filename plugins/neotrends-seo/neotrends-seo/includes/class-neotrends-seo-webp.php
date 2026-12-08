<?php
/**
 * 100% Local WebP Image Optimizer using PHP GD (zero external APIs).
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_WebP {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_neotrends_seo_scan_images', array( $this, 'ajax_scan_images' ) );
		add_action( 'wp_ajax_neotrends_seo_convert_batch', array( $this, 'ajax_convert_batch' ) );

		if ( ! is_admin() ) {
			add_filter( 'the_content', array( $this, 'replace_image_urls_with_webp' ), 999 );
			add_filter( 'post_thumbnail_html', array( $this, 'replace_image_urls_with_webp' ), 999 );
			add_filter( 'render_block', array( $this, 'replace_image_urls_with_webp' ), 999 );
			add_filter( 'wp_get_attachment_image_src', array( $this, 'filter_attachment_image_src' ), 999 );
			add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_image_srcset' ), 999 );
		}

		add_filter( 'wp_generate_attachment_metadata', array( $this, 'auto_convert_new_upload' ), 10, 2 );
	}

	/**
	 * Check whether server PHP GD supports WebP generation.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return function_exists( 'imagewebp' ) && function_exists( 'imagecreatefromjpeg' ) && function_exists( 'imagecreatefrompng' );
	}

	/**
	 * Auto-convert newly uploaded JPEG/PNG images to WebP.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment post ID.
	 * @return array
	 */
	public function auto_convert_new_upload( $metadata, $attachment_id ) {
		if ( ! self::is_supported() ) {
			return $metadata;
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return $metadata;
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return $metadata;
		}

		$result = $this->convert_to_webp( $file, 88 );
		if ( ! $result['success'] ) {
			return $metadata;
		}

		$upload_dir         = wp_upload_dir();
		$base_dir           = $upload_dir['basedir'];
		$webp_file          = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
		$relative_webp_file = str_replace( $base_dir . '/', '', $webp_file );

		update_attached_file( $attachment_id, $webp_file );

		$attachment_post = get_post( $attachment_id );
		if ( $attachment_post ) {
			wp_update_post(
				array(
					'ID'             => $attachment_id,
					'post_mime_type' => 'image/webp',
					'guid'           => preg_replace( '/\.(jpe?g|png)$/i', '.webp', $attachment_post->guid ),
				)
			);
		}

		if ( ! empty( $metadata ) ) {
			if ( isset( $metadata['file'] ) ) {
				$metadata['file'] = $relative_webp_file;
			}

			if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
				$file_dir = dirname( $file );
				foreach ( $metadata['sizes'] as $size_name => &$size_data ) {
					if ( empty( $size_data['file'] ) ) {
						continue;
					}
					$sub_file = $file_dir . '/' . $size_data['file'];
					if ( file_exists( $sub_file ) ) {
						$sub_result = $this->convert_to_webp( $sub_file, 88 );
						if ( $sub_result['success'] ) {
							$size_data['file']      = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $size_data['file'] );
							$size_data['mime-type'] = 'image/webp';
						}
					}
				}
				unset( $size_data );
			}
		}

		return $metadata;
	}

	/**
	 * Convert an uploads JPEG/PNG URL to its WebP equivalent if the .webp file exists on disk.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	private function maybe_get_webp_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || ! preg_match( '/\.(jpe?g|png)$/i', $url ) ) {
			return $url;
		}

		$upload_dir       = wp_upload_dir();
		$upload_url_clean = preg_replace( '#^https?://#i', '', $upload_dir['baseurl'] );
		$url_clean        = preg_replace( '#^https?://#i', '', $url );

		if ( 0 !== strpos( $url_clean, $upload_url_clean ) ) {
			return $url;
		}

		$relative_path = substr( $url_clean, strlen( $upload_url_clean ) );
		$full_path     = $upload_dir['basedir'] . $relative_path;
		$webp_path     = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $full_path );

		if ( file_exists( $webp_path ) ) {
			return preg_replace( '/\.(jpe?g|png)$/i', '.webp', $url );
		}

		return $url;
	}

	/**
	 * Filter attachment image src URL to serve WebP when available on disk.
	 *
	 * @param array|false $image Image data array or false.
	 * @return array|false
	 */
	public function filter_attachment_image_src( $image ) {
		if ( is_array( $image ) && ! empty( $image[0] ) ) {
			$image[0] = $this->maybe_get_webp_url( $image[0] );
		}

		return $image;
	}

	/**
	 * Filter responsive image srcset URLs to serve WebP when available on disk.
	 *
	 * @param array|false $sources Array of image sources or false.
	 * @return array|false
	 */
	public function filter_image_srcset( $sources ) {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}

		foreach ( $sources as &$source ) {
			if ( isset( $source['url'] ) ) {
				$source['url'] = $this->maybe_get_webp_url( $source['url'] );
			}
		}
		unset( $source );

		return $sources;
	}

	/**
	 * Replace upload image URLs in rendered HTML with WebP equivalents when available.
	 *
	 * @param string $content Rendered HTML content.
	 * @return string
	 */
	public function replace_image_urls_with_webp( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		$upload_dir       = wp_upload_dir();
		$upload_url_clean = preg_replace( '#^https?://#i', '', $upload_dir['baseurl'] );
		$pattern          = '/(https?:\/\/' . preg_quote( $upload_url_clean, '/' ) . '[^\s\'"<>()]+)\.(jpe?g|png)/i';

		$new_content = preg_replace_callback(
			$pattern,
			function ( $matches ) {
				return $this->maybe_get_webp_url( $matches[0] );
			},
			$content
		);

		if ( null === $new_content || '' === $new_content ) {
			return $content;
		}

		return $new_content;
	}

	/**
	 * AJAX handler: Scan media library for convertible JPEG/PNG attachments.
	 */
	public function ajax_scan_images() {
		check_ajax_referer( 'neotrends_seo_webp_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'neotrends-seo' ), 403 );
		}

		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ),
				'posts_per_page' => 500,
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$total             = 0;
		$already_webp      = 0;
		$convertible       = array();
		$converted_list    = array();
		$total_saved_bytes = 0;

		foreach ( $attachments as $id ) {
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) ) {
				continue;
			}

			$total++;

			if ( preg_match( '/\.webp$/i', $file ) ) {
				$already_webp++;
				$webp_sz = (int) filesize( $file );
				$orig_sz = $webp_sz;

				foreach ( array( '.jpg', '.jpeg', '.png' ) as $ext ) {
					$orig_candidate = preg_replace( '/\.webp$/i', $ext, $file );
					if ( file_exists( $orig_candidate ) ) {
						$orig_sz = (int) filesize( $orig_candidate );
						break;
					}
				}

				if ( $orig_sz > $webp_sz ) {
					$total_saved_bytes += ( $orig_sz - $webp_sz );
				}

				$converted_list[] = array(
					'id'       => $id,
					'filename' => basename( $file ),
					'size'     => size_format( $webp_sz ),
				);
				continue;
			}

			$webp_file = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
			if ( file_exists( $webp_file ) ) {
				$already_webp++;
				$orig_sz = (int) filesize( $file );
				$webp_sz = (int) filesize( $webp_file );
				if ( $orig_sz > $webp_sz ) {
					$total_saved_bytes += ( $orig_sz - $webp_sz );
				}

				$converted_list[] = array(
					'id'       => $id,
					'filename' => basename( $webp_file ),
					'size'     => size_format( $webp_sz ),
				);
			} else {
				$convertible[] = $id;
			}
		}

		wp_send_json_success(
			array(
				'total'             => $total,
				'already_done'      => $already_webp,
				'remaining'         => count( $convertible ),
				'total_saved_bytes' => $total_saved_bytes,
				'total_saved_human' => size_format( $total_saved_bytes ),
				'converted_list'    => array_slice( $converted_list, 0, 100 ),
				'ids'               => $convertible,
				'supported'         => self::is_supported(),
			)
		);
	}

	/**
	 * AJAX handler: Convert a batch of attachments to WebP.
	 */
	public function ajax_convert_batch() {
		check_ajax_referer( 'neotrends_seo_webp_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'neotrends-seo' ), 403 );
		}

		if ( ! self::is_supported() ) {
			wp_send_json_error( __( 'PHP GD WebP support is not enabled on this server.', 'neotrends-seo' ) );
		}

		$raw_ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		$ids     = array_filter( $raw_ids );
		$quality = isset( $_POST['quality'] ) ? absint( wp_unslash( $_POST['quality'] ) ) : 88;
		$quality = max( 50, min( 100, $quality ) );

		if ( empty( $ids ) ) {
			wp_send_json_error( __( 'No images selected for conversion.', 'neotrends-seo' ) );
		}

		$results     = array();
		$saved_bytes = 0;

		foreach ( $ids as $id ) {
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) ) {
				$results[] = array(
					'id'     => $id,
					'status' => 'skip',
					'reason' => __( 'File not found', 'neotrends-seo' ),
				);
				continue;
			}

			$result = $this->convert_to_webp( $file, $quality );

			if ( $result['success'] ) {
				$saved_bytes       += (int) $result['saved'];
				$upload_dir         = wp_upload_dir();
				$base_dir           = $upload_dir['basedir'];
				$webp_file          = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
				$relative_webp_file = str_replace( $base_dir . '/', '', $webp_file );

				update_attached_file( $id, $webp_file );

				$attachment_post = get_post( $id );
				if ( $attachment_post ) {
					wp_update_post(
						array(
							'ID'             => $id,
							'post_mime_type' => 'image/webp',
							'guid'           => preg_replace( '/\.(jpe?g|png)$/i', '.webp', $attachment_post->guid ),
						)
					);
				}

				$metadata = wp_get_attachment_metadata( $id );
				if ( ! empty( $metadata ) && is_array( $metadata ) ) {
					if ( isset( $metadata['file'] ) ) {
						$metadata['file'] = $relative_webp_file;
					}

					if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
						$file_dir = dirname( $file );
						foreach ( $metadata['sizes'] as $size_name => &$size_data ) {
							if ( empty( $size_data['file'] ) ) {
								continue;
							}
							$sub_file = $file_dir . '/' . $size_data['file'];
							if ( file_exists( $sub_file ) ) {
								$sub_result = $this->convert_to_webp( $sub_file, $quality );
								if ( $sub_result['success'] ) {
									$saved_bytes           += (int) $sub_result['saved'];
									$size_data['file']      = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $size_data['file'] );
									$size_data['mime-type'] = 'image/webp';
								}
							}
						}
						unset( $size_data );
					}

					wp_update_attachment_metadata( $id, $metadata );
				}
			}

			$results[] = array(
				'id'       => $id,
				'filename' => basename( $file ),
				'status'   => $result['success'] ? 'ok' : 'error',
				'saved'    => $result['success'] ? (int) $result['saved'] : 0,
				'reason'   => $result['success'] ? '' : $result['error'],
			);
		}

		wp_send_json_success(
			array(
				'results'     => $results,
				'saved_bytes' => $saved_bytes,
				'saved_human' => size_format( $saved_bytes ),
			)
		);
	}

	/**
	 * Convert a single JPEG/PNG file to WebP locally using PHP GD.
	 *
	 * @param string $file    Absolute path to source image.
	 * @param int    $quality WebP compression quality (50-100).
	 * @return array
	 */
	private function convert_to_webp( $file, $quality = 88 ) {
		if ( ! self::is_supported() ) {
			return array(
				'success' => false,
				'error'   => __( 'PHP GD WebP support is unavailable.', 'neotrends-seo' ),
			);
		}

		$webp_file = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
		if ( file_exists( $webp_file ) ) {
			return array(
				'success' => true,
				'saved'   => 0,
			);
		}

		$filetype      = wp_check_filetype_and_ext( $file, basename( $file ) );
		$mime          = ! empty( $filetype['type'] ) ? $filetype['type'] : '';
		$original_size = (int) filesize( $file );
		$image         = false;

		if ( 'image/jpeg' === $mime ) {
			$image = imagecreatefromjpeg( $file );
		} elseif ( 'image/png' === $mime ) {
			$image = imagecreatefrompng( $file );
			if ( $image ) {
				imagepalettetotruecolor( $image );
				imagealphablending( $image, true );
				imagesavealpha( $image, true );
			}
		} else {
			return array(
				'success' => false,
				'error'   => __( 'Unsupported image format.', 'neotrends-seo' ),
			);
		}

		if ( ! $image ) {
			return array(
				'success' => false,
				'error'   => __( 'Failed to decode image.', 'neotrends-seo' ),
			);
		}

		$success = imagewebp( $image, $webp_file, $quality );
		imagedestroy( $image );

		if ( ! $success || ! file_exists( $webp_file ) ) {
			return array(
				'success' => false,
				'error'   => __( 'WebP conversion failed.', 'neotrends-seo' ),
			);
		}

		$webp_size = (int) filesize( $webp_file );
		$saved     = max( 0, $original_size - $webp_size );

		return array(
			'success'       => true,
			'saved'         => $saved,
			'original_size' => $original_size,
			'webp_size'     => $webp_size,
		);
	}

	/**
	 * Render the WebP Optimizer admin markup (assets loaded cleanly via wp_enqueue_*).
	 */
	public function render_optimizer_section() {
		?>
		<div id="neotrends-seo-webp-section" class="neotrends-seo-webp-wrap">
			<p class="neotrends-seo-subtitle">
				<?php esc_html_e( 'Convert JPEG and PNG images in your Media Library to WebP locally using your server PHP GD library — no external APIs or monthly limits.', 'neotrends-seo' ); ?>
			</p>

			<?php if ( ! self::is_supported() ) : ?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'Your server PHP GD installation does not appear to have imagewebp() enabled. Please contact your hosting provider to enable WebP support in PHP GD.', 'neotrends-seo' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="neotrends-seo-cards">
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-blue" id="neotrends-webp-total">—</div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'Total Images', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-green" id="neotrends-webp-done">—</div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'Already WebP', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-amber" id="neotrends-webp-remaining">—</div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'Remaining', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-purple" id="neotrends-webp-saved">—</div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'Space Saved', 'neotrends-seo' ); ?></div>
				</div>
			</div>

			<div class="neotrends-seo-actions">
				<button type="button" class="button button-secondary button-hero" id="neotrends-webp-scan-btn">
					<?php esc_html_e( 'Scan Images', 'neotrends-seo' ); ?>
				</button>
				<button type="button" class="button button-primary button-hero" id="neotrends-webp-convert-btn" disabled>
					<?php esc_html_e( 'Convert All to WebP', 'neotrends-seo' ); ?>
				</button>
				<span id="neotrends-webp-status" class="neotrends-seo-status-text"></span>
			</div>

			<div class="neotrends-seo-progress-wrap" id="neotrends-webp-progress-wrap" style="display:none;">
				<div class="neotrends-seo-progress-bar" id="neotrends-webp-progress-bar">0%</div>
			</div>

			<div class="neotrends-seo-log" id="neotrends-webp-log" style="display:none;"></div>

			<div id="neotrends-webp-converted-list" class="neotrends-seo-converted-wrap" style="display:none;">
				<h3><?php esc_html_e( 'Recently Converted Images', 'neotrends-seo' ); ?></h3>
				<div class="neotrends-seo-table-scroll">
					<table class="neotrends-seo-admin-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Filename', 'neotrends-seo' ); ?></th>
								<th class="text-right"><?php esc_html_e( 'WebP Size', 'neotrends-seo' ); ?></th>
							</tr>
						</thead>
						<tbody id="neotrends-webp-converted-tbody"></tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}

new NeoTrends_SEO_WebP();
