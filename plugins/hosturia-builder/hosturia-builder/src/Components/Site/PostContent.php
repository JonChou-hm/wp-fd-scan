<?php
/**
 * Post content widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * The current post's content, through the_content (so shortcodes, embeds,
 * plugins and password protection work as in any theme). Used in Single
 * templates.
 */
final class PostContent extends AbstractWidget {

	/**
	 * Nesting depth, so a post that shows itself cannot loop forever.
	 *
	 * @var int
	 */
	private static int $depth = 0;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'post-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Post content', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'file-text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'content', 'article', 'single', 'body' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:space-y-4', 'tw:leading-relaxed' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'preview';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'style' )
			->section( 'style', __( 'Text', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array( 'classes' => 'text-{value}' )
			)
			->control( 'typography', 'typography', __( 'Typography', 'hosturia-builder' ), array( 'responsive' => true ) );
		CommonControls::alignment( $c );
	}

	/**
	 * Editor template (the page uses render()).
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if content}}{{ content | html }}{{else}}<p>' . esc_html__( 'The content of the post appears here.', 'hosturia-builder' ) . '</p>{{/if}}</div>';
	}

	/**
	 * Content for the editor preview.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$data['content'] = $this->content();

		return $data;
	}

	/**
	 * Print the post content on the page.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . $this->content() . '</div>';
	}

	/**
	 * The current post's content through the_content filter ('' outside a post, or when nested).
	 */
	private function content(): string {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || self::$depth > 0 ) {
			return '';
		}

		++self::$depth;
		try {
			// Filtered like any theme does; the_content handles password-protected posts.
			return (string) apply_filters( 'the_content', get_the_content( null, false, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
		} finally {
			--self::$depth;
		}
	}
}
