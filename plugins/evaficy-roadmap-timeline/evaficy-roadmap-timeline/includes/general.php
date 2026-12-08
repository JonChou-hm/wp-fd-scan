<?php
/**
 * Top-level Timelines admin menu and the General usage page.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parent menu slug shared by the General, Timeline Items, Timelines and Settings pages.
 */
const EVRT_MENU_SLUG = 'evrt-general';

// Priority 9 so the parent menu exists before the post type and settings submenus are added.
add_action( 'admin_menu', 'evrt_add_main_menu', 9 );

/**
 * Adds the top-level Timelines menu and renames its first submenu to General.
 *
 * @return void
 */
function evrt_add_main_menu() {
	add_menu_page(
		__( 'Timelines', 'evaficy-roadmap-timeline' ),
		__( 'Timelines', 'evaficy-roadmap-timeline' ),
		'edit_posts',
		EVRT_MENU_SLUG,
		'evrt_render_general_page',
		'dashicons-calendar-alt',
		26
	);

	// Same slug as the parent, so this entry replaces the default first submenu item.
	add_submenu_page(
		EVRT_MENU_SLUG,
		__( 'General', 'evaficy-roadmap-timeline' ),
		__( 'General', 'evaficy-roadmap-timeline' ),
		'edit_posts',
		EVRT_MENU_SLUG,
		'evrt_render_general_page'
	);

	// Added explicitly so it sits right after General.
	add_submenu_page(
		EVRT_MENU_SLUG,
		__( 'Timelines', 'evaficy-roadmap-timeline' ),
		__( 'Timelines', 'evaficy-roadmap-timeline' ),
		'manage_categories',
		'edit-tags.php?taxonomy=evrt_timeline&post_type=evrt_item'
	);
}

/**
 * Renders the General page with usage notes and examples.
 *
 * @return void
 */
function evrt_render_general_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$settings_url = admin_url( 'admin.php?page=evrt-settings' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Timelines', 'evaficy-roadmap-timeline' ); ?></h1>
		<p><?php esc_html_e( 'Timelines are made of Timeline Items. Each item has a date range, a status and optional details, and the Roadmap Timeline block displays them on a page.', 'evaficy-roadmap-timeline' ); ?></p>

		<h2><?php esc_html_e( 'How to use', 'evaficy-roadmap-timeline' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'Optionally create groups under Timelines > Timelines, for example one per project.', 'evaficy-roadmap-timeline' ); ?></li>
			<li><?php esc_html_e( 'Add items under Timelines > Timeline Items. Set the title, description, featured image and, in the Item Details box, the start date, end date, status, colour and icon.', 'evaficy-roadmap-timeline' ); ?></li>
			<li><?php esc_html_e( 'On a page or post, insert the Roadmap Timeline block, then choose the Timeline, Layout and Style in the block settings.', 'evaficy-roadmap-timeline' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: link to the plugin settings page. */
					esc_html__( 'Optionally change the global defaults on the %s page. Blocks use these defaults for any option they do not set.', 'evaficy-roadmap-timeline' ),
					'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'evaficy-roadmap-timeline' ) . '</a>'
				);
				?>
			</li>
		</ol>

		<h2><?php esc_html_e( 'Examples', 'evaficy-roadmap-timeline' ); ?></h2>
		<h3><?php esc_html_e( 'Example 1: Product roadmap', 'evaficy-roadmap-timeline' ); ?></h3>
		<p><?php esc_html_e( 'Add several items with start dates across the year and status Planned or In progress. Insert the block with All timelines, Horizontal layout and Default style. Visitors scroll through the cards with the arrows or the dots below.', 'evaficy-roadmap-timeline' ); ?></p>
		<h3><?php esc_html_e( 'Example 2: Project schedule', 'evaficy-roadmap-timeline' ); ?></h3>
		<p><?php esc_html_e( 'Assign the items of one project to a Timeline, then insert the block with that Timeline, Roadmap (bars) layout and Minimal style. Each item is a bar positioned by its start and end dates, and hovering over a bar shows its details.', 'evaficy-roadmap-timeline' ); ?></p>
		<h3><?php esc_html_e( 'Example 3: Vertical milestones', 'evaficy-roadmap-timeline' ); ?></h3>
		<p><?php esc_html_e( 'Use the Vertical layout in a narrow column. Adjust Viewport height and Maximum card width in the block settings to fit the page.', 'evaficy-roadmap-timeline' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: link to the Evaficy website. */
				esc_html__( 'Powered by %s', 'evaficy-roadmap-timeline' ),
				'<a href="https://evaficy.com" target="_blank" rel="noopener noreferrer">Evaficy</a>'
			);
			?>
		</p>

	</div>
	<?php
}
