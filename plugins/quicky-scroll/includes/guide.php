<?php
/**
 * Quicky Scroll > Getting Started: how to make frames, add the block and tune it.
 * Static help; the only live parts are links into the converter and a new page.
 */

namespace Quicky_Scroll;

defined( 'ABSPATH' ) || exit;

/** The block's sidebar panels and what each setting does, for the reference table. */
function guide_settings() {
	return [
		__( 'Frames', 'quicky-scroll' )           => [
			[ __( 'Choose frames', 'quicky-scroll' ), __( 'Pick images from the Media Library. They play in file-name order, so number them (frame-001, frame-002 …).', 'quicky-scroll' ) ],
			[ __( 'Use a frame set', 'quicky-scroll' ), __( 'Pick a set made with Video to Frames. It is already in order.', 'quicky-scroll' ) ],
			[ __( 'Preview', 'quicky-scroll' ), __( 'Drag the slider or press Play to see the frames in the editor without leaving the page.', 'quicky-scroll' ) ],
		],
		__( 'Phones & tablets', 'quicky-scroll' ) => [
			[ __( 'Phone frames', 'quicky-scroll' ), __( 'A second set used on screens up to 781 px wide, ideally cropped to 9:16. Leave empty to reuse the main frames.', 'quicky-scroll' ) ],
			[ __( 'Focus point', 'quicky-scroll' ), __( 'Tall screens show a slice of a wide frame. 0 keeps the left edge, 50 the middle, 100 the right edge.', 'quicky-scroll' ) ],
			[ __( 'Scroll speed on phones', 'quicky-scroll' ), __( 'Phones usually feel better a step faster than desktop.', 'quicky-scroll' ) ],
			[ __( 'Lighter loading', 'quicky-scroll' ), __( 'Phones load every second frame: half the data, still smooth.', 'quicky-scroll' ) ],
			[ __( 'Caption position on phones', 'quicky-scroll' ), __( 'Bottom, centre or top, full width. Leave on “Same as desktop” to keep the desktop choice.', 'quicky-scroll' ) ],
		],
		__( 'Animation', 'quicky-scroll' )        => [
			[ __( 'Scroll speed', 'quicky-scroll' ), __( 'How much scrolling each caption gets. Slow gives the footage more room.', 'quicky-scroll' ) ],
			[ __( 'Smoothness', 'quicky-scroll' ), __( 'How softly the frames follow the scroll bar. Higher feels like a camera glide, Off follows exactly.', 'quicky-scroll' ) ],
			[ __( 'Play in reverse', 'quicky-scroll' ), __( 'Plays the frames last to first, e.g. to pull back from a close-up.', 'quicky-scroll' ) ],
			[ __( 'Fit', 'quicky-scroll' ), __( '“Fill the screen” crops the edges; “Show the whole frame” keeps all of it and fills the rest with the background colour.', 'quicky-scroll' ) ],
			[ __( 'Fade out at the end', 'quicky-scroll' ), __( 'Fades the last frame into the background colour before the next section.', 'quicky-scroll' ) ],
		],
		__( 'Captions', 'quicky-scroll' )         => [
			[ __( 'Position', 'quicky-scroll' ), __( 'Where captions sit on the screen: five places from bottom left to centre.', 'quicky-scroll' ) ],
			[ __( 'Style', 'quicky-scroll' ), __( 'Plain text over a soft shadow, a solid panel, or frosted glass.', 'quicky-scroll' ) ],
			[ __( 'Entrance effect', 'quicky-scroll' ), __( 'Slide, fade, zoom or blur as each caption comes in.', 'quicky-scroll' ) ],
			[ __( 'Show progress steps', 'quicky-scroll' ), __( 'Lists each caption’s progress label down the right side (desktop only).', 'quicky-scroll' ) ],
		],
		__( 'More options', 'quicky-scroll' )     => [
			[ __( 'Footage description', 'quicky-scroll' ), __( 'Read out by screen readers. Leave empty if the animation is decorative.', 'quicky-scroll' ) ],
			[ __( 'Scroll hint', 'quicky-scroll' ), __( 'A small “Scroll” prompt at the bottom until the visitor starts scrolling.', 'quicky-scroll' ) ],
			[ __( 'Shade behind text', 'quicky-scroll' ), __( 'How strongly the frames are darkened behind captions. Lower it for dark footage.', 'quicky-scroll' ) ],
			[ __( 'Sticky header offset', 'quicky-scroll' ), __( 'The height of a fixed header that covers the top of the block.', 'quicky-scroll' ) ],
		],
		__( 'Colours', 'quicky-scroll' )          => [
			[ __( 'Background and Text', 'quicky-scroll' ), __( 'In the Styles tab, under Color. In WordPress 7 they sit under Background and Typography: open that section’s ⋮ menu and choose Color. The background shows while frames load and around “Show the whole frame”.', 'quicky-scroll' ) ],
			[ __( 'Accent colour', 'quicky-scroll' ), __( 'Progress line, loading bar, scroll hint and panel edge. Empty uses the theme’s accent.', 'quicky-scroll' ) ],
		],
	];
}

/** Common problems and their fixes. */
function guide_faq() {
	return [
		[
			__( 'The block shows only its background colour.', 'quicky-scroll' ),
			__( 'No frames are chosen, or they were deleted from the Media Library. Select the block and pick a set again under Frames.', 'quicky-scroll' ),
		],
		[
			__( 'The converter cannot read my video.', 'quicky-scroll' ),
			__( 'Browsers read MP4 (H.264) and WebM. iPhone videos are often HEVC, which some browsers cannot open: export the clip as MP4 (H.264), or try the converter in Safari.', 'quicky-scroll' ),
		],
		[
			__( 'My video is bigger than 50 MB.', 'quicky-scroll' ),
			__( 'Shorten it in a video editor, or export it at 1080p, before choosing it. Ten seconds of 1080p footage is usually well under the limit. Once a video is loaded, the trim bar picks the part to use.', 'quicky-scroll' ),
		],
		[
			__( 'The frames play in the wrong order.', 'quicky-scroll' ),
			__( 'Frames you pick yourself play in file-name order. Number them with leading zeros: frame-001, frame-002 … frame-120.', 'quicky-scroll' ),
		],
		[
			__( 'The animation looks jumpy.', 'quicky-scroll' ),
			__( 'Use more frames, or raise Smoothness. A slow, steady camera move gives the smoothest result.', 'quicky-scroll' ),
		],
		[
			__( 'My header covers the captions.', 'quicky-scroll' ),
			__( 'Set Sticky header offset to your header’s height in pixels.', 'quicky-scroll' ),
		],
		[
			__( 'Adding frames stopped halfway.', 'quicky-scroll' ),
			__( 'Click “Add to Media Library” again: it carries on from where it stopped instead of starting over.', 'quicky-scroll' ),
		],
	];
}

function render_guide_page() {
	$can_upload = current_user_can( 'upload_files' );
	$converter  = admin_url( 'admin.php?page=' . CONVERTER_PAGE );
	$new_page   = new_hero_url( [ 'quicky_scroll_starter' => 1 ] );
	$sections   = [
		'mf-quick'    => __( 'Quick start', 'quicky-scroll' ),
		'mf-frames'   => __( 'Making good frames', 'quicky-scroll' ),
		'mf-settings' => __( 'Block settings', 'quicky-scroll' ),
		'mf-phones'   => __( 'Phones & tablets', 'quicky-scroll' ),
		'mf-captions' => __( 'Captions', 'quicky-scroll' ),
		'mf-speed'    => __( 'Speed & accessibility', 'quicky-scroll' ),
		'mf-help'     => __( 'Troubleshooting', 'quicky-scroll' ),
	];
	?>
	<div class="wrap mf-guide">
		<header class="mf-guide__hero">
			<span class="mf-guide__mark"><?php echo icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?></span>
			<div>
				<h1><?php esc_html_e( 'Getting Started with Quicky Scroll', 'quicky-scroll' ); ?></h1>
				<p><?php esc_html_e( 'Quicky Scroll turns a short video into a full-screen animation that plays as visitors scroll, with your captions fading in along the way.', 'quicky-scroll' ); ?></p>
				<p class="mf-guide__cta">
					<?php if ( $can_upload ) : ?>
						<a class="button button-primary button-hero" href="<?php echo esc_url( $converter ); ?>"><?php esc_html_e( 'Convert a video', 'quicky-scroll' ); ?></a>
					<?php endif; ?>
					<a class="button button-hero" href="<?php echo esc_url( $new_page ); ?>"><?php echo esc_html( current_user_can( 'edit_pages' ) ? __( 'Create a page with the block', 'quicky-scroll' ) : __( 'Create a post with the block', 'quicky-scroll' ) ); ?></a>
				</p>
			</div>
		</header>

		<ol class="mf-guide__flow" aria-label="<?php esc_attr_e( 'How it works', 'quicky-scroll' ); ?>">
			<li><span class="dashicons dashicons-video-alt3" aria-hidden="true"></span><strong><?php esc_html_e( 'Video', 'quicky-scroll' ); ?></strong><?php esc_html_e( 'A short, steady clip', 'quicky-scroll' ); ?></li>
			<li><span class="dashicons dashicons-images-alt2" aria-hidden="true"></span><strong><?php esc_html_e( 'Frames', 'quicky-scroll' ); ?></strong><?php esc_html_e( 'Made in your browser', 'quicky-scroll' ); ?></li>
			<li><span class="dashicons dashicons-cover-image" aria-hidden="true"></span><strong><?php esc_html_e( 'Block', 'quicky-scroll' ); ?></strong><?php esc_html_e( 'Plays as you scroll', 'quicky-scroll' ); ?></li>
		</ol>

		<div class="mf-guide__layout">
			<nav class="mf-guide__toc" aria-label="<?php esc_attr_e( 'On this page', 'quicky-scroll' ); ?>">
				<ul>
					<?php foreach ( $sections as $id => $title ) : ?>
						<li><a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="mf-guide__body">
				<section class="mf-guide__card" id="mf-quick">
					<h2><?php echo esc_html( $sections['mf-quick'] ); ?></h2>
					<ol class="mf-guide__steps">
						<li>
							<h3><?php esc_html_e( 'Make the frames', 'quicky-scroll' ); ?></h3>
							<p>
								<?php
								printf(
									/* translators: %s: link to the Video to Frames page */
									esc_html__( 'Open %s and choose a video. Drag the handles on the trim bar to keep just the part you want, crop it if you like, then click Make frames. Check the preview and click Add to Media Library.', 'quicky-scroll' ),
									'<a href="' . esc_url( $converter ) . '">' . esc_html__( 'Quicky Scroll → Video to Frames', 'quicky-scroll' ) . '</a>'
								);
								?>
							</p>
						</li>
						<li>
							<h3><?php esc_html_e( 'Add the block', 'quicky-scroll' ); ?></h3>
							<p><?php esc_html_e( 'In any page, post or template, click + and search for “Quicky Scroll”. Or click “Use in a new page” in the converter to start a page with your frames already in place.', 'quicky-scroll' ); ?></p>
						</li>
						<li>
							<h3><?php esc_html_e( 'Pick the frames', 'quicky-scroll' ); ?></h3>
							<p><?php esc_html_e( 'Select the Quicky Scroll Block and open Frames in the sidebar. Choose your set under “Use a frame set”, or click Choose frames to pick images yourself.', 'quicky-scroll' ); ?></p>
						</li>
						<li>
							<h3><?php esc_html_e( 'Write the captions', 'quicky-scroll' ); ?></h3>
							<p><?php esc_html_e( 'Each caption is a heading and some text, and you can add buttons or lists too. Use “Add caption” for more. Each caption gets an equal share of the scroll.', 'quicky-scroll' ); ?></p>
						</li>
						<li>
							<h3><?php esc_html_e( 'Publish and scroll', 'quicky-scroll' ); ?></h3>
							<p><?php esc_html_e( 'View the page and scroll. Check it on a phone too; the Phones & tablets panel has settings just for small screens.', 'quicky-scroll' ); ?></p>
						</li>
					</ol>
				</section>

				<section class="mf-guide__card" id="mf-frames">
					<h2><?php echo esc_html( $sections['mf-frames'] ); ?></h2>
					<div class="mf-guide__tips">
						<div><strong><?php esc_html_e( 'The footage', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( '3–10 seconds of one slow, steady move works best: a drone pass, a walk through a room, a product turning. Avoid quick cuts.', 'quicky-scroll' ); ?></p></div>
						<div><strong><?php esc_html_e( 'Number of frames', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( '60–150. More frames feel smoother but take longer to load. 120 is a good start.', 'quicky-scroll' ); ?></p></div>
						<div><strong><?php esc_html_e( 'Frame size and quality', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( '1920 px at quality 80 for desktop; 1280 px for a phone set. The converter shows the estimated total size; aim for under 25 MB.', 'quicky-scroll' ); ?></p></div>
						<div><strong><?php esc_html_e( 'Trimming', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( 'Drag the two handles under the player to keep only the part you want, or drag the highlighted part to move it along. Play stays inside the kept part so you can check it.', 'quicky-scroll' ); ?></p></div>
						<div><strong><?php esc_html_e( 'Cropping', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( 'Choose a shape under Crop and drag the box over the part to keep. Run the same video twice, once wide and once 9:16, for a desktop and a phone set.', 'quicky-scroll' ); ?></p></div>
						<div><strong><?php esc_html_e( 'Video limit', 'quicky-scroll' ); ?></strong><p>
							<?php
							/* translators: %d: maximum file size in MB */
							echo esc_html( sprintf( __( 'Up to %d MB. The video stays on your computer; only the finished frames are uploaded.', 'quicky-scroll' ), MAX_VIDEO_MB ) );
							?>
						</p></div>
						<div><strong><?php esc_html_e( 'Already have images?', 'quicky-scroll' ); ?></strong><p><?php esc_html_e( 'Upload them to the Media Library with numbered names and use Choose frames. Use images of the same size.', 'quicky-scroll' ); ?></p></div>
					</div>
				</section>

				<section class="mf-guide__card" id="mf-settings">
					<h2><?php echo esc_html( $sections['mf-settings'] ); ?></h2>
					<p><?php esc_html_e( 'Select the block to see these in the block sidebar. Every setting has a sensible default, so change only what you need.', 'quicky-scroll' ); ?></p>
					<?php foreach ( guide_settings() as $panel => $rows ) : ?>
						<h3><?php echo esc_html( $panel ); ?></h3>
						<table class="mf-guide__table">
							<tbody>
								<?php foreach ( $rows as $row ) : ?>
									<tr><th scope="row"><?php echo esc_html( $row[0] ); ?></th><td><?php echo esc_html( $row[1] ); ?></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endforeach; ?>
				</section>

				<section class="mf-guide__card" id="mf-phones">
					<h2><?php echo esc_html( $sections['mf-phones'] ); ?></h2>
					<ul class="mf-guide__list">
						<li><?php esc_html_e( 'Screens up to 781 px wide use the settings in the Phones & tablets panel. Everything else uses the main settings.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'For the best result, make a second set with the 9:16 crop and pick it under Phone frames. Without one, the main frames are cropped to fill the tall screen around the Focus point.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Turn on Lighter loading for big sets: phones then download half the frames. Visitors who have Data Saver on always get the lighter version.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Preview phones in the editor with the device preview button (Desktop / Tablet / Mobile) in the top toolbar.', 'quicky-scroll' ); ?></li>
					</ul>
				</section>

				<section class="mf-guide__card" id="mf-captions">
					<h2><?php echo esc_html( $sections['mf-captions'] ); ?></h2>
					<ul class="mf-guide__list">
						<li><?php esc_html_e( 'A caption can hold any blocks: headings, paragraphs, buttons, lists or images.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'The first caption is on screen as soon as the page loads, so put the main message there. If the block opens the page, make its heading an H1.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Give each caption a short Progress label (select the caption, then look in the sidebar) to show the steps down the right side.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Reorder captions by dragging them in the List View.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Want a head start? Open the + inserter, go to Patterns and choose the Quicky Scroll group for ready-made layouts.', 'quicky-scroll' ); ?></li>
					</ul>
				</section>

				<section class="mf-guide__card" id="mf-speed">
					<h2><?php echo esc_html( $sections['mf-speed'] ); ?></h2>
					<ul class="mf-guide__list">
						<li><?php esc_html_e( 'Frames start loading only when the block is close to the screen, first and last frames first, then filling in. The block works while it loads.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'The first frame shows straight away as a still image, so nothing looks empty on slow connections.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Visitors who ask their device for reduced motion get instant frame changes and simple fades.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'Describe the footage under More options → Footage description so screen reader users know what it shows.', 'quicky-scroll' ); ?></li>
						<li><?php esc_html_e( 'One or two Quicky Scroll Blocks per page is plenty; each one is a set of images to download.', 'quicky-scroll' ); ?></li>
					</ul>
				</section>

				<section class="mf-guide__card" id="mf-help">
					<h2><?php echo esc_html( $sections['mf-help'] ); ?></h2>
					<?php foreach ( guide_faq() as $faq ) : ?>
						<details class="mf-guide__faq">
							<summary><?php echo esc_html( $faq[0] ); ?></summary>
							<p><?php echo esc_html( $faq[1] ); ?></p>
						</details>
					<?php endforeach; ?>
				</section>
			</div>
		</div>
	</div>
	<?php
}
