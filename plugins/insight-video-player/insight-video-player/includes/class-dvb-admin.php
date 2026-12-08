<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings page and guide.
 *
 * @package Dynamic_Video_Player
 */

if ( ! class_exists( 'DVPLY_Admin', false ) ) {

/**
 * Admin settings for Insight Video Player.
 */
class DVPLY_Admin {

	/**
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DVPLY_PLUGIN_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_settings_link( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=dynamic-video-block' ) ),
				esc_html__( 'Settings', 'insight-video-player' )
			)
		);

		return $links;
	}

	/**
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'Insight Video Player', 'insight-video-player' ),
			__( 'Insight Video Player', 'insight-video-player' ),
			'manage_options',
			'dynamic-video-block',
			array( $this, 'render_page' )
		);
	}

	/**
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_dynamic-video-block' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'dynamic-video-block-admin',
			DVPLY_PLUGIN_URL . 'assets/admin.css',
			array(),
			DVPLY_VERSION
		);
	}

	/**
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap dvb-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p class="dvb-settings__lead">
				<?php esc_html_e( 'Insight Video Player block for direct video URLs, with an optional poster and popup.', 'insight-video-player' ); ?>
			</p>
			<?php $this->render_guide_tab(); ?>
		</div>
		<?php
	}

	private function render_guide_tab() {
		?>
		<div class="dvb-settings__panel dvb-settings__panel--guide">
			<h2><?php esc_html_e( 'About video files and streaming', 'insight-video-player' ); ?></h2>

			<ul class="dvb-settings__guide-list">
				<li><?php esc_html_e( 'Videos in other formats, such as square or portrait MP4 files, are played without black bars.', 'insight-video-player' ); ?></li>
				<li>
					<?php esc_html_e( 'HLS playlist from Bunny Stream: Bunny provides an .m3u8 stream. The disadvantage of .m3u8 is that it is incompatible with many browsers (Chrome, Firefox, Edge, and others) and is natively supported by Safari only.', 'insight-video-player' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Gumlet videos use a consistent workspace + asset ID. Use the HLS URL (for example 1.m3u8) as the video source and fetch the matching thumbnail-1-0.png as the poster. MP4 URLs are supported as an optional fallback when Gumlet provides them separately.', 'insight-video-player' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'A direct MP4 URL plays in every browser. An HLS (.m3u8) URL plays in Safari. You can enable HLS.js to play .m3u8 in Chrome, Firefox, and Edge. HLS.js loads only when a visitor opens the popup.', 'insight-video-player' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'If you do not provide a poster file or URL (or forgot), Insight Video Player shows a neutral default poster in a 16:9 ratio with a video play icon.', 'insight-video-player' ); ?>
				</li>
				<li><?php esc_html_e( 'Poster preview with dynamic preview.webp is supported.', 'insight-video-player' ); ?></li>
				<li>
					<?php esc_html_e( 'Insight Video Player can automatically fetch the video poster from Vimeo, YouTube, Livid, Bunny Stream, and Gumlet and add it as the clickable video poster. Important: the video must be set to public or allowed domain, and “Block direct URL file access” should be turned off; otherwise this will not work. Those settings are necessary anyway to show the video.', 'insight-video-player' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Auto-play on or off. Opening the popup still requires a manual click; only then does auto-start work. With or without sound (muted) depends on the video origin (Bunny, YouTube, Vimeo, etc.) and the browser settings.', 'insight-video-player' ); ?>
				</li>
			</ul>

			<h2><?php esc_html_e( 'Video URL examples', 'insight-video-player' ); ?></h2>

			<div class="dvb-settings__examples">
				<h3><?php esc_html_e( 'Vimeo video example', 'insight-video-player' ); ?></h3>
				<p><code>https://vimeo.com/449787858</code></p>

				<h3><?php esc_html_e( 'YouTube example', 'insight-video-player' ); ?></h3>
				<p><code>https://www.youtube.com/watch?v=wTFAqjxaYOI</code></p>

				<h3><?php esc_html_e( 'Bunny example', 'insight-video-player' ); ?></h3>
				<p><code>https://vz-9dd84dca-a55.b-cdn.net/feb8139c-25fd-4bbd-a37c-9193c643718c/play_720p.mp4</code></p>
				<p><code>https://vz-9dd84dca-a55.b-cdn.net/feb8139c-25fd-4bbd-a37c-9193c643718c/playlist.m3u8</code></p>

				<h3><?php esc_html_e( 'Gumlet example', 'insight-video-player' ); ?></h3>
				<p><?php esc_html_e( 'Canonical asset (HLS + thumbnail share workspace/asset):', 'insight-video-player' ); ?></p>
				<p><code>https://video.gumlet.io/{WORKSPACE_ID}/{ASSET_ID}/1.m3u8</code></p>
				<p><code>https://video.gumlet.io/{WORKSPACE_ID}/{ASSET_ID}/thumbnail-1-0.png</code></p>
				<p><code>https://play.gumlet.io/embed/{ASSET_ID}</code></p>
				<p><?php esc_html_e( 'Optional MP4 fallback (separate URL, when available):', 'insight-video-player' ); ?></p>
				<p><code>https://gumlet.sgp1.digitaloceanspaces.com/video/sample_1.mp4</code></p>
				<p><code>https://votf.gumlet.io/7643454-sd_640_338_25fps.mp4</code></p>

				<h3><?php esc_html_e( 'Local (Media Library) example', 'insight-video-player' ); ?></h3>
				<p><code>your_video.mp4</code></p>

				<h3><?php esc_html_e( 'Video hosted on Dropbox or MEGA', 'insight-video-player' ); ?></h3>
				<p><?php esc_html_e( 'We do not advise doing that.', 'insight-video-player' ); ?></p>
			</div>
		</div>
		<?php
	}

}

}
