<?php
/**
 * Renders loop items.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Loop;

use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Rendering\Renderer;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Each post of a loop is drawn with the Loop item template, by the same
 * Renderer as every page: WordPress's global post is set for each item, so
 * dynamic tags (title, image, date...) show that post. The global post is
 * restored afterwards.
 */
final class LoopRenderer {

	/**
	 * Nesting depth: a loop item that contains a loop must not recurse forever.
	 *
	 * @var int
	 */
	private static int $depth = 0;

	private const MAX_DEPTH = 2;

	/**
	 * HTML of every post of a query, each wrapped in an item element.
	 *
	 * @param WP_Query $query       Query.
	 * @param int      $template_id Loop item template id.
	 */
	public function items( WP_Query $query, int $template_id ): string {
		$container = Plugin::container();
		$record    = null === $container ? null : $container->get( DocumentRepository::class )->find( $template_id );
		if ( null === $record || self::$depth >= self::MAX_DEPTH || 'publish' !== get_post_status( $template_id ) ) {
			return '';
		}

		$renderer = $container->get( Renderer::class );
		$saved    = $GLOBALS['post'] ?? null;
		$html     = '';

		++self::$depth;
		try {
			foreach ( (array) $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}
				$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below; this is how loops work in WordPress.
				setup_postdata( $post );
				$html .= '<div class="hb-loop__item" data-hb-post="' . (int) $post->ID . '">'
					. $renderer->render_document( $record->document, $record->post_id, 'div', 'hb hb-loop-item' )
					. '</div>';
			}
		} finally {
			--self::$depth;
			$GLOBALS['post'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( $saved instanceof \WP_Post ) {
				setup_postdata( $saved );
			}
		}

		return $html;
	}
}
