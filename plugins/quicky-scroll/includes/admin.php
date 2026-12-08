<?php
/**
 * Dashboard menu: Quicky Scroll > Getting Started (includes/guide.php) and Video to Frames.
 * The converter runs in the browser (assets/converter.js), so the video itself is
 * never uploaded; only the finished JPG frames go to the Media Library.
 */

namespace Quicky_Scroll;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	$guide = add_menu_page(
		__( 'Quicky Scroll', 'quicky-scroll' ),
		__( 'Quicky Scroll', 'quicky-scroll' ),
		'edit_posts',
		PAGE,
		__NAMESPACE__ . '\render_guide_page',
		'data:image/svg+xml;base64,' . base64_encode( icon_svg( 'black' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- menu icon
		58
	);
	// Names the first submenu item instead of repeating the menu title.
	add_submenu_page(
		PAGE,
		__( 'Getting Started with Quicky Scroll', 'quicky-scroll' ),
		__( 'Getting Started', 'quicky-scroll' ),
		'edit_posts',
		PAGE,
		__NAMESPACE__ . '\render_guide_page'
	);
	$converter = add_submenu_page(
		PAGE,
		__( 'Video to Frames', 'quicky-scroll' ),
		__( 'Video to Frames', 'quicky-scroll' ),
		'upload_files',
		CONVERTER_PAGE,
		__NAMESPACE__ . '\render_converter_page'
	);
	add_action( 'load-' . $guide, __NAMESPACE__ . '\enqueue_guide' );
	add_action( 'load-' . $converter, __NAMESPACE__ . '\enqueue_converter' );
} );

/** "Guide" and "Video to Frames" links under the plugin's name on the Plugins screen. */
add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/quicky-scroll.php' ), function ( $links ) {
	$extra = [
		sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . PAGE ) ), esc_html__( 'Guide', 'quicky-scroll' ) ),
	];
	if ( current_user_can( 'upload_files' ) ) {
		$extra[] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . CONVERTER_PAGE ) ), esc_html__( 'Video to Frames', 'quicky-scroll' ) );
	}
	return array_merge( $extra, $links );
} );

/** Shown once after activation, on the Dashboard or Plugins screen: where to start. */
add_action( 'admin_notices', function () {
	if ( ! get_transient( 'quicky_scroll_welcome' ) || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( $screen && false !== strpos( $screen->id, PAGE ) ) {
		delete_transient( 'quicky_scroll_welcome' );
		return; // already on a Quicky Scroll page
	}
	if ( ! $screen || ! in_array( $screen->id, [ 'dashboard', 'plugins' ], true ) ) {
		return;
	}
	delete_transient( 'quicky_scroll_welcome' );
	printf(
		'<div class="notice notice-success is-dismissible"><p><strong>%s</strong> %s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
		esc_html__( 'Quicky Scroll is ready.', 'quicky-scroll' ),
		esc_html__( 'Turn a video into a full-screen animation that plays as visitors scroll. The guide takes about three minutes.', 'quicky-scroll' ),
		esc_url( admin_url( 'admin.php?page=' . PAGE ) ),
		esc_html__( 'Open the guide', 'quicky-scroll' ),
		esc_url( admin_url( 'admin.php?page=' . CONVERTER_PAGE ) ),
		esc_html__( 'Convert a video', 'quicky-scroll' )
	);
} );

/** Plugin version plus the file's modified time, so browsers fetch an asset again after it changes. */
function asset_version( $file ) {
	$path = dirname( __DIR__ ) . '/assets/' . $file;
	return VERSION . ( is_readable( $path ) ? '.' . filemtime( $path ) : '' );
}

function enqueue_guide() {
	add_action( 'admin_enqueue_scripts', function () {
		wp_enqueue_style( 'quicky-scroll-guide', plugin_dir_url( __DIR__ ) . 'assets/guide.css', [], asset_version( 'guide.css' ) );
	} );
}

function enqueue_converter() {
	add_action( 'admin_enqueue_scripts', function () {
		$base = plugin_dir_url( __DIR__ );
		wp_enqueue_style( 'quicky-scroll-converter', $base . 'assets/converter.css', [], asset_version( 'converter.css' ) );
		wp_enqueue_script( 'quicky-scroll-converter', $base . 'assets/converter.js', [ 'wp-api-fetch', 'wp-i18n' ], asset_version( 'converter.js' ), true );
		wp_set_script_translations( 'quicky-scroll-converter', 'quicky-scroll' );
		wp_add_inline_script( 'quicky-scroll-converter', 'window.quickyScrollConverter = ' . wp_json_encode( [
			'maxVideoMb' => MAX_VIDEO_MB,
			'maxFrames'  => MAX_FRAMES,
			'restPath'   => '/' . REST_NAMESPACE . '/frame-sets',
			'mediaUrl'   => admin_url( 'upload.php' ),
			'newPageUrl' => new_hero_url(),
			'newIsPost'  => ! current_user_can( 'edit_pages' ),
			'guideUrl'   => admin_url( 'admin.php?page=' . PAGE ),
		] ) . ';', 'before' );
	} );
}

function render_converter_page() {
	?>
	<div class="wrap mf">
		<h1><?php esc_html_e( 'Video to Frames', 'quicky-scroll' ); ?></h1>
		<p class="mf-lead">
			<?php esc_html_e( 'Turn a short video into a numbered sequence of JPG frames for a Quicky Scroll Block. The video is processed in your browser and is never uploaded; only the finished frames are added to the Media Library.', 'quicky-scroll' ); ?>
		</p>

		<noscript><div class="notice notice-error"><p><?php esc_html_e( 'The converter needs JavaScript.', 'quicky-scroll' ); ?></p></div></noscript>

		<div class="mf-grid">
			<section class="mf-card" aria-labelledby="mf-step-1">
				<h2 id="mf-step-1"><span class="mf-step">1</span><?php esc_html_e( 'Choose a video', 'quicky-scroll' ); ?></h2>
				<label class="mf-drop" id="mf-drop">
					<input type="file" id="mf-file" accept="video/mp4,video/webm,.mp4,.m4v,.webm">
					<span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>
					<strong><?php esc_html_e( 'Drop a video here or click to choose', 'quicky-scroll' ); ?></strong>
					<span class="mf-muted">
						<?php
						/* translators: %d: maximum file size in MB */
						echo esc_html( sprintf( __( 'MP4 (H.264) or WebM, up to %d MB.', 'quicky-scroll' ), MAX_VIDEO_MB ) );
						?>
					</span>
				</label>
				<p class="mf-error" id="mf-file-error" role="alert" hidden></p>
				<div class="mf-video" id="mf-video-wrap" hidden>
					<div class="mf-crop-stage" id="mf-crop-stage">
						<video id="mf-video" muted playsinline preload="auto"></video>
						<div class="mf-crop" id="mf-crop" hidden>
							<div class="mf-crop__box" id="mf-crop-box" tabindex="0" role="group" aria-label="<?php esc_attr_e( 'Crop area. Drag to move it, drag a corner to resize. Arrow keys move it; hold Shift for bigger steps.', 'quicky-scroll' ); ?>">
								<span class="mf-crop__handle" data-handle="nw"></span>
								<span class="mf-crop__handle" data-handle="ne"></span>
								<span class="mf-crop__handle" data-handle="sw"></span>
								<span class="mf-crop__handle" data-handle="se"></span>
							</div>
						</div>
					</div>
					<div class="mf-transport">
						<button type="button" class="button mf-icon-button" id="mf-play" aria-label="<?php esc_attr_e( 'Play', 'quicky-scroll' ); ?>"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span></button>
						<input type="range" id="mf-seek" min="0" max="1000" step="1" value="0" aria-label="<?php esc_attr_e( 'Position in the video', 'quicky-scroll' ); ?>">
						<output id="mf-time" for="mf-seek">0.0 s</output>
					</div>
					<fieldset class="mf-trim" id="mf-trim" aria-labelledby="mf-trim-title">
						<div class="mf-trim__head">
							<strong class="mf-trim__title" id="mf-trim-title"><?php esc_html_e( 'Trim', 'quicky-scroll' ); ?></strong>
							<span class="mf-trim__summary" id="mf-trim-summary" aria-live="polite"></span>
							<button type="button" class="button-link mf-trim__reset" id="mf-trim-reset"><?php esc_html_e( 'Keep the whole video', 'quicky-scroll' ); ?></button>
						</div>
						<div class="mf-trim__bar" id="mf-trim-bar">
							<canvas class="mf-trim__strip" id="mf-trim-strip" aria-hidden="true"></canvas>
							<div class="mf-trim__shade mf-trim__shade--before" id="mf-trim-before"></div>
							<div class="mf-trim__shade mf-trim__shade--after" id="mf-trim-after"></div>
							<div class="mf-trim__range" id="mf-trim-range" data-trim="range" title="<?php esc_attr_e( 'Drag to move the kept part', 'quicky-scroll' ); ?>"></div>
							<div class="mf-trim__playhead" id="mf-trim-playhead"></div>
							<div class="mf-trim__handle" id="mf-trim-start" data-trim="start" role="slider" tabindex="0" aria-label="<?php esc_attr_e( 'Start of the kept part', 'quicky-scroll' ); ?>" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0"></div>
							<div class="mf-trim__handle" id="mf-trim-end" data-trim="end" role="slider" tabindex="0" aria-label="<?php esc_attr_e( 'End of the kept part', 'quicky-scroll' ); ?>" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0"></div>
						</div>
						<div class="mf-trim__fields">
							<p class="mf-field">
								<label for="mf-start"><?php esc_html_e( 'Start (seconds)', 'quicky-scroll' ); ?></label>
								<input type="number" id="mf-start" min="0" step="0.1" value="0">
								<button type="button" class="button-link mf-mark" id="mf-mark-start"><?php esc_html_e( 'Set start here', 'quicky-scroll' ); ?></button>
							</p>
							<p class="mf-field">
								<label for="mf-end"><?php esc_html_e( 'End (seconds)', 'quicky-scroll' ); ?></label>
								<input type="number" id="mf-end" min="0" step="0.1" value="0">
								<button type="button" class="button-link mf-mark" id="mf-mark-end"><?php esc_html_e( 'Set end here', 'quicky-scroll' ); ?></button>
							</p>
						</div>
						<span class="mf-help"><?php esc_html_e( 'Drag the handles to keep only the part you want, or drag the highlighted part to move it along. “Set start here” and “Set end here” use the player’s position. Play stays inside the kept part. Arrow keys move a selected handle by 0.1 s, or 1 s with Shift.', 'quicky-scroll' ); ?></span>
					</fieldset>
					<p class="mf-meta" id="mf-video-meta"></p>
				</div>
			</section>

			<section class="mf-card" aria-labelledby="mf-step-2">
				<h2 id="mf-step-2"><span class="mf-step">2</span><?php esc_html_e( 'Frame settings', 'quicky-scroll' ); ?></h2>
				<fieldset id="mf-settings" disabled>
					<p class="mf-field">
						<label for="mf-name"><?php esc_html_e( 'Name', 'quicky-scroll' ); ?></label>
						<input type="text" id="mf-name" class="regular-text" maxlength="60">
						<span class="mf-help"><?php esc_html_e( 'Used for the set and the file names, e.g. sunrise-frame-001.jpg.', 'quicky-scroll' ); ?></span>
					</p>
					<div class="mf-field">
						<label for="mf-crop-ratio"><?php esc_html_e( 'Crop', 'quicky-scroll' ); ?></label>
						<div class="mf-inline">
							<select id="mf-crop-ratio">
								<option value="original"><?php esc_html_e( 'Full frame (no crop)', 'quicky-scroll' ); ?></option>
								<option value="16:9"><?php esc_html_e( '16:9 (widescreen)', 'quicky-scroll' ); ?></option>
								<option value="4:3"><?php esc_html_e( '4:3', 'quicky-scroll' ); ?></option>
								<option value="1:1"><?php esc_html_e( '1:1 (square)', 'quicky-scroll' ); ?></option>
								<option value="4:5"><?php esc_html_e( '4:5 (portrait)', 'quicky-scroll' ); ?></option>
								<option value="9:16"><?php esc_html_e( '9:16 (phones)', 'quicky-scroll' ); ?></option>
								<option value="free"><?php esc_html_e( 'Free (any shape)', 'quicky-scroll' ); ?></option>
							</select>
							<button type="button" class="button" id="mf-crop-center"><?php esc_html_e( 'Centre', 'quicky-scroll' ); ?></button>
						</div>
						<span class="mf-help" id="mf-crop-help"><?php esc_html_e( 'Drag the box on the video to choose what to keep. Make a 9:16 set for phones and add it under Phones & tablets in the block.', 'quicky-scroll' ); ?></span>
					</div>
					<p class="mf-field">
						<label for="mf-count"><?php esc_html_e( 'Number of frames', 'quicky-scroll' ); ?></label>
						<input type="number" id="mf-count" min="10" max="<?php echo (int) MAX_FRAMES; ?>" step="1" value="120">
						<span class="mf-help" id="mf-count-help"></span>
					</p>
					<p class="mf-field">
						<label for="mf-size"><?php esc_html_e( 'Frame size', 'quicky-scroll' ); ?></label>
						<select id="mf-size">
							<option value="1280"><?php esc_html_e( '1280 px (lightest, good for phone sets)', 'quicky-scroll' ); ?></option>
							<option value="1600"><?php esc_html_e( '1600 px', 'quicky-scroll' ); ?></option>
							<option value="1920" selected><?php esc_html_e( '1920 px (recommended)', 'quicky-scroll' ); ?></option>
							<option value="0"><?php esc_html_e( 'Full resolution', 'quicky-scroll' ); ?></option>
						</select>
						<span class="mf-help"><?php esc_html_e( 'The longest side of each frame. Never larger than the video.', 'quicky-scroll' ); ?></span>
					</p>
					<p class="mf-field">
						<label for="mf-quality"><?php esc_html_e( 'JPG quality', 'quicky-scroll' ); ?> <output id="mf-quality-out" for="mf-quality">80</output></label>
						<input type="range" id="mf-quality" min="50" max="95" step="5" value="80">
						<span class="mf-help"><?php esc_html_e( '75–85 looks good on screen and keeps the files small.', 'quicky-scroll' ); ?></span>
					</p>
					<p class="mf-estimate" id="mf-estimate" aria-live="polite"></p>
					<p class="mf-actions">
						<button type="button" class="button button-primary button-hero" id="mf-convert"><?php esc_html_e( 'Make frames', 'quicky-scroll' ); ?></button>
					</p>
				</fieldset>
			</section>
		</div>

		<section class="mf-card" id="mf-result-card" aria-labelledby="mf-step-3" hidden>
			<h2 id="mf-step-3"><span class="mf-step">3</span><?php esc_html_e( 'Check and save', 'quicky-scroll' ); ?></h2>
			<div class="mf-progress" id="mf-progress" hidden>
				<progress id="mf-progress-bar" max="100" value="0"></progress>
				<button type="button" class="button" id="mf-cancel"><?php esc_html_e( 'Cancel', 'quicky-scroll' ); ?></button>
			</div>
			<p class="mf-status" id="mf-status" role="status" aria-live="polite"></p>
			<div class="mf-preview" id="mf-preview" hidden>
				<img id="mf-preview-img" alt="">
				<label for="mf-scrub"><?php esc_html_e( 'Drag to preview the sequence', 'quicky-scroll' ); ?></label>
				<input type="range" id="mf-scrub" min="0" max="0" value="0">
				<p class="mf-actions">
					<button type="button" class="button button-primary" id="mf-upload"><?php esc_html_e( 'Add to Media Library', 'quicky-scroll' ); ?></button>
					<button type="button" class="button" id="mf-zip"><?php esc_html_e( 'Download ZIP', 'quicky-scroll' ); ?></button>
					<a class="button" id="mf-use" href="#" hidden><?php echo esc_html( current_user_can( 'edit_pages' ) ? __( 'Use in a new page', 'quicky-scroll' ) : __( 'Use in a new post', 'quicky-scroll' ) ); ?></a>
				</p>
			</div>
		</section>

		<section class="mf-card" aria-labelledby="mf-sets-title">
			<h2 id="mf-sets-title"><?php esc_html_e( 'Your frame sets', 'quicky-scroll' ); ?></h2>
			<p class="mf-muted"><?php esc_html_e( 'In the editor, select a Quicky Scroll Block and pick a set under Frames → Use a frame set, or start a new page from a set here.', 'quicky-scroll' ); ?></p>
			<div id="mf-sets" aria-live="polite"><p class="mf-muted"><?php esc_html_e( 'Loading…', 'quicky-scroll' ); ?></p></div>
		</section>
	</div>
	<?php
}
