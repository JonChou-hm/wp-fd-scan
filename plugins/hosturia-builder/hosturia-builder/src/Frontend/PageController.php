<?php
/**
 * Outputs builder pages on the front end.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Frontend;

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Document\DocumentRecord;
use Hosturia\Builder\Performance\FrontendOptimizer;
use Hosturia\Builder\Rendering\Renderer;
use Hosturia\Builder\Rendering\StyleOutput;

defined( 'ABSPATH' ) || exit;

/**
 * On a builder page: replaces the post content with the rendered document and
 * queues its CSS. The document row is usually already loaded by the
 * TemplateResolver together with the header and footer (one query in total).
 */
final class PageController {

	public const META_ENABLED = '_hosturia_builder_enabled';

	/**
	 * Document of the current request.
	 *
	 * @var DocumentRecord|null
	 */
	private ?DocumentRecord $record = null;

	/**
	 * Rendered HTML, so the content filter renders only once per request.
	 *
	 * @var string|null
	 */
	private ?string $html = null;

	/**
	 * Constructor.
	 *
	 * @param DocumentRepository $documents Documents.
	 * @param StyleOutput        $styles    CSS output.
	 * @param FrontendOptimizer  $optimizer Optimizer.
	 * @param CanvasMode         $canvas    Editor canvas mode.
	 * @param \Closure           $renderer  Factory returning the Renderer (built only when needed).
	 */
	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly StyleOutput $styles,
		private readonly FrontendOptimizer $optimizer,
		private readonly CanvasMode $canvas,
		private readonly \Closure $renderer
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp', array( $this, 'setup' ) );
	}

	/**
	 * Whether a post shows builder content.
	 *
	 * @param int $post_id Post id.
	 */
	public static function is_builder_post( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, self::META_ENABLED, true ) && ! post_password_required( $post_id );
	}

	/**
	 * Decide whether this request shows a builder page.
	 */
	public function setup(): void {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post_id = (int) get_queried_object_id();

		if ( $this->canvas->is_request( $post_id ) ) {
			$this->canvas->setup( $post_id );
			$this->styles->add_canvas();
			return;
		}

		if ( ! self::is_builder_post( $post_id ) ) {
			return;
		}

		$this->record = $this->documents->find( $post_id );
		if ( null === $this->record ) {
			return;
		}

		add_filter( 'the_content', array( $this, 'filter_content' ), PHP_INT_MAX - 10 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		$this->styles->add( $this->record );
		$this->optimizer->apply();
	}

	/**
	 * Replace the main post's content with the builder HTML.
	 *
	 * @param string|null $content Original content.
	 */
	public function filter_content( $content ): string {
		$content = (string) $content;
		if ( null === $this->record || (int) get_the_ID() !== $this->record->post_id ) {
			return $content;
		}

		if ( null === $this->html ) {
			$this->html = $this->cached_html( $this->record );
		}

		return wp_kses( $this->html, AllowedHtml::tags() );
	}

	/**
	 * Add a body class for builder pages.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function body_class( array $classes ): array {
		$classes[] = 'hb-page';

		return $classes;
	}

	/**
	 * Rendered HTML, from the persistent object cache when one is available.
	 * Without one, rendering is cheap PHP and caching in the database would
	 * cost more queries than it saves.
	 *
	 * @param DocumentRecord $record Document.
	 */
	private function cached_html( DocumentRecord $record ): string {
		// Dynamic fields follow the live query, so such pages are rendered fresh.
		$use_cache = wp_using_ext_object_cache() && ! $record->dynamic;
		$group     = (string) Config::get( 'cache_group' );
		$key       = 'html_' . $record->post_id . '_' . md5( $record->updated_at . determine_locale() . HOSTURIA_BUILDER_VERSION );

		if ( $use_cache ) {
			$cached = wp_cache_get( $key, $group );
			if ( is_string( $cached ) ) {
				return $cached;
			}
		}

		$html = ( $this->renderer )()->render_document( $record->document, $record->post_id );

		if ( $use_cache ) {
			wp_cache_set( $key, $html, $group, DAY_IN_SECONDS );
		}

		return $html;
	}
}
