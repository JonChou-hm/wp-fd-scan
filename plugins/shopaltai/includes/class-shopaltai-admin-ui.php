<?php
/**
 * Shared admin screen shell (banner, panel, review UI).
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared UI shell for all three generator screens — a right-side slide-in
 * panel that shows live per-item progress during a batch and doubles as
 * the review/Accept surface, instead of dumping results in a long block
 * at the bottom of the page. Rendered once per screen, right before the
 * closing </div> of .wrap; admin.js populates its contents.
 */
class ShopAltAI_Admin_UI {

	// Set on the corresponding WordPress post (product/attachment/page)
	// once its generated fields have been Accepted — distinguishes "this
	// went through ShopAltAI and was accepted" from "this item merely has
	// some existing content", which a boolean flag alone can't tell apart.
	// A local marker rather than a live re-check against the ShopAltAI
	// dashboard's current product_generations.review_status — if that
	// record is later rejected/deleted there, this badge doesn't
	// automatically revert (no sync endpoint for that in v1).
	const GENERATED_META_KEY = '_shopaltai_generated';

	// Mirrors lib/engine/config.ts's MAX_IMAGE_BYTES on the ShopAltAI side —
	// kept in sync by hand since this plugin has no build step to share the
	// source of truth across repos.
	const MAX_IMAGE_BYTES = 10485760;

	/**
	 * Flags a post/attachment as having gone through ShopAltAI and been
	 * Accepted.
	 *
	 * @param int $post_id Post, product, or attachment ID.
	 * @return void
	 */
	public static function mark_generated( $post_id ) {
		update_post_meta( $post_id, self::GENERATED_META_KEY, current_time( 'mysql' ) );
	}

	/**
	 * Whether mark_generated() has been called for this post/attachment.
	 *
	 * @param int $post_id Post, product, or attachment ID.
	 * @return bool
	 */
	public static function is_generated( $post_id ) {
		return (bool) get_post_meta( $post_id, self::GENERATED_META_KEY, true );
	}

	/**
	 * Reads an attachment's file directly off local disk and returns it as
	 * base64, so a generate call can send the actual bytes instead of
	 * making ShopAltAI's servers fetch the image back over the network.
	 * Many hosts put wp-content/uploads behind bot/WAF protection
	 * (Cloudflare's managed challenge, Wordfence, Sucuri, etc.) that blocks
	 * exactly that kind of server-to-server fetch outright, regardless of
	 * User-Agent — confirmed against a real affected site, where every
	 * generation was failing because of it.
	 *
	 * Returns null (not an error) if the file isn't locally readable — e.g.
	 * a media-offload plugin that stores attachments on S3/similar — the
	 * caller should fall back to the imageUrl-only path in that case,
	 * exactly as it did before this existed.
	 *
	 * @param int $attachment_id Media Library attachment ID.
	 * @return array{base64: string, mimeType: string}|null
	 */
	public static function read_attachment_base64( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) || ! is_readable( $file ) ) {
			return null;
		}

		$size = filesize( $file );
		if ( ! $size || $size > self::MAX_IMAGE_BYTES ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local file already resolved via get_attached_file(), not a remote URL; wp_remote_get() doesn't apply here.
		$contents = file_get_contents( $file );
		if ( false === $contents ) {
			return null;
		}

		$mime_type = get_post_mime_type( $attachment_id );
		if ( ! $mime_type ) {
			$filetype  = wp_check_filetype( $file );
			$mime_type = $filetype['type'];
		}
		if ( ! $mime_type ) {
			return null;
		}

		return array(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- not obfuscation: base64-encoding this image's actual bytes for transport as JSON in the API request body sent to ShopAltAI (generate_product()/generate_alt_text() in class-shopaltai-api-client.php), the standard way to send binary data over JSON.
			'base64'   => base64_encode( $contents ),
			'mimeType' => $mime_type,
		);
	}

	/**
	 * Branded header banner shown at the top of every ShopAltAI admin
	 * screen — one shared component rather than a one-off per screen, so
	 * the visual treatment (and the icon/wordmark asset it uses) stays in
	 * exactly one place. $tagline is the only thing that varies per screen.
	 *
	 * The credit/plan badge (top right) is populated by admin.js's
	 * loadCreditBalance(), which already runs unconditionally on every
	 * ShopAltAI screen and targets #shopaltai-credit-strip by id — putting
	 * that id here means every screen using this banner gets it for free,
	 * with no extra per-screen JS.
	 *
	 * @param string $tagline Short description shown under the wordmark.
	 * @return void
	 */
	public static function render_banner( $tagline ) {
		?>
		<div class="shopaltai-banner">
			<div class="shopaltai-banner-row">
				<div class="shopaltai-banner-brand">
					<img
						src="<?php echo esc_url( SHOPALTAI_PLUGIN_URL . 'assets/icon.svg' ); ?>"
						alt=""
						class="shopaltai-banner-icon"
					/>
					<div class="shopaltai-banner-text">
						<div class="shopaltai-banner-wordmark">
							<span class="shopaltai-banner-name">ShopAlt<span class="shopaltai-banner-ai">AI</span></span>
							<span class="shopaltai-banner-version">v<?php echo esc_html( SHOPALTAI_VERSION ); ?></span>
						</div>
						<?php if ( $tagline ) : ?>
							<p class="shopaltai-banner-tagline"><?php echo esc_html( $tagline ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<span id="shopaltai-credit-strip" class="shopaltai-credit-strip"></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Opens the shared shell (banner + content card) every screen wraps
	 * its actual page content in — one visual unit (shadow spans both),
	 * with a small gap between the dark banner and the white content card
	 * rather than the two reading as separate floating pieces.
	 *
	 * @param string $tagline Passed straight through to render_banner().
	 * @return void
	 */
	public static function render_screen_start( $tagline ) {
		?>
		<div class="shopaltai-screen-shell">
			<?php self::render_banner( $tagline ); ?>
			<div class="shopaltai-content-card">
		<?php
	}

	/**
	 * Closes the shell opened by render_screen_start().
	 *
	 * @return void
	 */
	public static function render_screen_end() {
		?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the slide-in review panel's empty shell — admin.js populates
	 * its contents at runtime.
	 *
	 * @return void
	 */
	public static function render_panel_shell() {
		?>
		<div id="shopaltai-panel-overlay" class="shopaltai-panel-overlay"></div>
		<div id="shopaltai-panel" class="shopaltai-panel" aria-hidden="true">
			<div class="shopaltai-panel-header">
				<button type="button" id="shopaltai-panel-back" class="shopaltai-panel-back" style="display:none;">
					&larr; <?php esc_html_e( 'Back to list', 'shopaltai' ); ?>
				</button>
				<span class="shopaltai-panel-title" id="shopaltai-panel-title"></span>
				<button type="button" id="shopaltai-panel-close" class="shopaltai-panel-close" aria-label="<?php esc_attr_e( 'Close', 'shopaltai' ); ?>">&times;</button>
			</div>
			<div id="shopaltai-panel-body" class="shopaltai-panel-body"></div>
		</div>
		<?php
	}
}
