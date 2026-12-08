<?php
/**
 * Who may export a design.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Transfer;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * One rule for every export, single design or whole site: an export holds
 * the full design of a post, also of drafts and private posts, so the user
 * must be allowed to edit that very post.
 */
final class TransferAccess {

	/**
	 * Whether the current user may export (or replace) this post's design:
	 * a builder content type, the builder capability for it, and the right
	 * to edit this post.
	 *
	 * @param int $post_id Post id.
	 */
	public static function can_export( int $post_id ): bool {
		$type = get_post_type( $post_id );
		if ( false === $type || ! in_array( $type, (array) Config::get( 'post_types' ), true ) ) {
			return false;
		}
		$capability = TemplatePostType::name() === $type ? Capabilities::EDIT_TEMPLATES : Capabilities::EDIT_DOCUMENTS;

		return current_user_can( $capability ) && current_user_can( 'edit_post', $post_id );
	}
}
