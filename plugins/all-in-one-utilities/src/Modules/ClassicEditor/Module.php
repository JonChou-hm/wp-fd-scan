<?php
/**
 * Classic Editor module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\ClassicEditor;

use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after inspecting the official "Classic Editor" plugin, but scoped
 * to just its core effect (restoring the classic TinyMCE editor) via the
 * two filters WordPress core itself documents for this exact purpose --
 * not a port of its additional features (per-post/per-user editor choice,
 * a "Classic" entry in the block inserter, etc.), which would need a much
 * larger surface for a single toggle's worth of value.
 *
 * Adds its own "Editor" section to the existing Settings -> Performance
 * tab (owned by the Disable Unnecessary Features module) -- this module
 * must therefore boot after that one; see `ModuleManager::built_in_modules()`.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'classic_editor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'performance',
			'editor',
			__( 'Editor', 'all-in-one-utilities' ),
			'',
			80
		);

		$settings->add_field(
			'performance',
			'editor',
			new Field(
				'classic_editor',
				__( 'Use the classic editor', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Replace the block editor with the classic (TinyMCE) editor for posts, pages, and widgets', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		( new Feature() )->register();
	}
}
