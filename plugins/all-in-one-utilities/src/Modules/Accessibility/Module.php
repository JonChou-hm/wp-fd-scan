<?php
/**
 * Accessibility module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\Accessibility;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after inspecting "WP Accessibility", scoped to four independent,
 * well-understood fixes rather than that reference plugin's full scope
 * (a font-size/contrast/grayscale toolbar widget, alt-text management
 * tools, and ~15 more toggles) -- each of those is a feature in its own
 * right, not a simple toggle, and better left for a future pass if
 * specifically wanted.
 *
 * Adds its own "Accessibility" section to the existing Settings ->
 * Performance tab (owned by the Disable Unnecessary Features module) --
 * this module must therefore boot after that one; see
 * `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'accessibility';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'performance',
			'accessibility',
			__( 'Accessibility', 'all-in-one-utilities' ),
			'',
			100
		);

		$settings->add_field(
			'performance',
			'accessibility',
			new Field(
				'remove_tag_cloud_titles',
				__( 'Remove tag cloud title attributes', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Remove the redundant title="..." attribute WordPress adds to tag/category cloud links', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'performance',
			'accessibility',
			new Field(
				'visible_focus',
				__( 'Visible keyboard focus', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Add a clearly visible outline to links and buttons when they receive keyboard focus', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				20
			)
		);

		$settings->add_field(
			'performance',
			'accessibility',
			new Field(
				'underline_links',
				__( 'Underline links in content', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Force links inside post/page content to be underlined, so they\'re not distinguished by color alone', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				30
			)
		);

		$settings->add_field(
			'performance',
			'accessibility',
			new Field(
				'skip_link',
				__( 'Skip to content link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Add a "Skip to content" link, visible on keyboard focus, as the first focusable element on the page', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Skip to content link', 'all-in-one-utilities' ),
					'', // short.
					__( 'Lets keyboard and screen-reader users jump straight past the header/navigation to the main content. The link finds the page\'s main content area itself (whatever id the theme gives it), and is left out on pages that already have a working skip link, such as the default WordPress themes.', 'all-in-one-utilities' )
				),
				40
			)
		);

		( new Feature() )->register();
	}
}
