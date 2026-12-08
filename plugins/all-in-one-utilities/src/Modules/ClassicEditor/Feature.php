<?php
/**
 * Classic Editor behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\ClassicEditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two filters WordPress core itself documents as the supported way to
 * disable the block editor (see the core "Classic Editor" plugin, and
 * `wp-admin/includes/post.php`'s own use of `use_block_editor_for_post_type`).
 */
final class Feature {

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register(): void {

		if ( ! $this->enabled() ) {
			return;
		}

		add_filter( 'use_block_editor_for_post_type', '__return_false' );
		add_filter( 'use_widgets_block_editor', '__return_false' );
	}

	/**
	 * Whether the feature is enabled.
	 *
	 * @return bool
	 */
	private function enabled(): bool {
		return (bool) aiou()->settings()->get_value( 'performance', 'editor', 'classic_editor', 0 );
	}
}
