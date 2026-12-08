<?php
/**
 * Loop Grid widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;
use Hosturia\Builder\Loop\LoopQueryBuilder;
use Hosturia\Builder\Loop\LoopRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * A grid of posts, each drawn with a Loop item template designed in the
 * builder. Shows the current archive/search (no extra query) or a custom
 * query, with page numbers or a Load More button (works without JavaScript:
 * the button is a link to the next page).
 */
final class LoopGrid extends AbstractWidget {

	public const PAGE_PREFIX = 'hbp_';

	/**
	 * Loop item templates (id => title), loaded once per request.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $items = null;

	/**
	 * Constructor.
	 *
	 * @param LoopQueryBuilder $queries Query builder.
	 * @param LoopRenderer     $loops   Item renderer.
	 */
	public function __construct(
		private readonly LoopQueryBuilder $queries,
		private readonly LoopRenderer $loops
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'loop-grid';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Loop grid', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'layout-dashboard';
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
		return array( 'loop', 'posts', 'grid', 'query', 'blog', 'cards' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'preview';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'loop-load-more';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_dynamic(): bool {
		return true;
	}

	/**
	 * The loop item template's CSS must load with the page.
	 *
	 * @param array<string, mixed> $settings Node settings.
	 * @return int[]
	 */
	public function get_dependencies( array $settings ): array {
		$id = absint( $settings['template'] ?? 0 );

		return $id > 0 ? array( $id ) : array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'item', __( 'Loop item', 'hosturia-builder' ) )
			->control(
				'template',
				'select',
				__( 'Loop item template', 'hosturia-builder' ),
				array(
					'options' => self::loop_items(),
					'help'    => __( 'Design loop items in Theme Builder (type "Loop item"), then reopen the editor.', 'hosturia-builder' ),
				)
			)
			->section( 'query', __( 'Query', 'hosturia-builder' ) )
			->control(
				'source',
				'select',
				__( 'Show', 'hosturia-builder' ),
				array(
					'default' => 'custom',
					'options' => array(
						'custom'  => __( 'Chosen posts', 'hosturia-builder' ),
						'current' => __( 'Current archive or search (in templates)', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'post_type',
				'select',
				__( 'Content type', 'hosturia-builder' ),
				array(
					'default' => 'post',
					'options' => self::post_types(),
				)
			)
			->control( 'per_page', 'number', __( 'Posts per page', 'hosturia-builder' ), self::number( 6, 1, LoopQueryBuilder::MAX_PER_PAGE ) )
			->control(
				'product_filter',
				'select',
				__( 'Products (when the content type is Products)', 'hosturia-builder' ),
				array(
					'default' => 'all',
					'options' => array(
						'all'      => __( 'All visible products', 'hosturia-builder' ),
						'on_sale'  => __( 'On sale', 'hosturia-builder' ),
						'featured' => __( 'Featured', 'hosturia-builder' ),
						'in_stock' => __( 'In stock only', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'orderby',
				'select',
				__( 'Order by', 'hosturia-builder' ),
				array(
					'default' => 'date',
					'options' => array(
						'date'          => __( 'Date', 'hosturia-builder' ),
						'modified'      => __( 'Last updated', 'hosturia-builder' ),
						'title'         => __( 'Title', 'hosturia-builder' ),
						'menu_order'    => __( 'Menu order', 'hosturia-builder' ),
						'comment_count' => __( 'Number of comments', 'hosturia-builder' ),
						'rand'          => __( 'Random', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'order',
				'select',
				__( 'Order', 'hosturia-builder' ),
				array(
					'default' => 'desc',
					'options' => array(
						'desc' => __( 'Newest or highest first', 'hosturia-builder' ),
						'asc'  => __( 'Oldest or lowest first', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'taxonomy',
				'select',
				__( 'Filter by taxonomy', 'hosturia-builder' ),
				array( 'options' => self::taxonomies() )
			)
			->control( 'terms', 'text', __( 'Term IDs (comma separated)', 'hosturia-builder' ), self::list_field() )
			->control( 'authors', 'text', __( 'Author IDs', 'hosturia-builder' ), self::list_field() )
			->control( 'include', 'text', __( 'Only these post IDs', 'hosturia-builder' ), self::list_field() )
			->control( 'exclude', 'text', __( 'Exclude post IDs', 'hosturia-builder' ), self::list_field() )
			->control( 'exclude_current', 'toggle', __( 'Exclude the post being viewed', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'avoid_duplicates', 'toggle', __( 'Skip posts shown by earlier grids on the page', 'hosturia-builder' ) )
			->control( 'offset', 'number', __( 'Skip the first posts', 'hosturia-builder' ), self::number( 0, 0, 100 ) )
			->section( 'paging', __( 'Pagination', 'hosturia-builder' ) )
			->control(
				'pagination',
				'select',
				__( 'Pagination', 'hosturia-builder' ),
				array(
					'default' => 'none',
					'options' => array(
						'none'      => __( 'None', 'hosturia-builder' ),
						'numbers'   => __( 'Page numbers', 'hosturia-builder' ),
						'load_more' => __( 'Load more button', 'hosturia-builder' ),
					),
				)
			)
			->control( 'load_more_text', 'text', __( 'Button text', 'hosturia-builder' ), array( 'default' => __( 'Load more', 'hosturia-builder' ) ) )
			->control( 'empty_message', 'text', __( 'Message when there are no posts', 'hosturia-builder' ), array( 'default' => __( 'Nothing was found.', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'columns',
				'select',
				__( 'Columns', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '3',
						'tablet'  => '2',
						'mobile'  => '1',
					),
					'options'    => array(
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
						'5' => '5',
						'6' => '6',
					),
					'classes'    => 'grid-cols-{value}',
					'responsive' => true,
					'target'     => 'grid',
				)
			)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '8',
					'options' => StyleOptions::spacing(),
					'classes' => 'gap-{value}',
					'target'  => 'grid',
				)
			);
	}

	/**
	 * Editor template: the loop items come from the server (preview data).
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if items_html}}<div class="tw:grid {{@class:grid}}">{{ items_html | html }}</div>'
			. '{{else}}<p class="tw:rounded-lg tw:border tw:border-dashed tw:border-muted tw:p-6 tw:text-center tw:text-muted">{{#if template}}{{ empty_message }}{{else}}' . esc_html__( 'Choose a loop item template in the Content tab.', 'hosturia-builder' ) . '{{/if}}</p>{{/if}}</div>';
	}

	/**
	 * Editor preview: the first page of items, drawn by the server.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$template = absint( $data['template'] ?? 0 );
		if ( $template > 0 ) {
			$query              = $this->queries->query( $data, 1, (string) ( $data['_node'] ?? 'preview' ) );
			$data['items_html'] = $this->loops->items( $query, $template );
		}

		return $data;
	}

	/**
	 * The grid on the page.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$template = absint( $data['template'] ?? 0 );
		$node     = (string) ( $data['_node'] ?? '' );
		if ( 0 === $template ) {
			return '';
		}

		$page  = $this->page( $data, $node );
		$query = $this->queries->query( $data, $page, $node );
		$items = $this->loops->items( $query, $template );
		$attrs = HtmlAttributes::build( $attributes );

		if ( '' === $items ) {
			return '<div ' . $attrs . '><p class="hb-loop__empty">' . esc_html( (string) ( $data['empty_message'] ?? '' ) ) . '</p></div>';
		}

		$grid = '<div class="tw:grid ' . esc_attr( $targets['grid'] ?? '' ) . '" data-hb-loop-items>' . $items . '</div>';

		return '<div ' . $attrs . ' data-hb-loop>' . $grid . $this->pagination( $data, $query, $page, $node, $context->post_id() ) . '</div>';
	}

	/**
	 * Current page number of this grid.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @param string               $node Node id.
	 */
	private function page( array $data, string $node ): int {
		if ( 'current' === ( $data['source'] ?? 'custom' ) ) {
			return max( 1, (int) get_query_var( 'paged' ) );
		}

		// Same ceiling as Load more: huge page numbers only waste queries.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public page number, read only.
		return min( 1000, max( 1, isset( $_GET[ self::PAGE_PREFIX . $node ] ) ? absint( $_GET[ self::PAGE_PREFIX . $node ] ) : 1 ) );
	}

	/**
	 * Page numbers or the Load More button.
	 *
	 * @param array<string, mixed> $data    Settings.
	 * @param \WP_Query            $query   Query.
	 * @param int                  $page    Current page.
	 * @param string               $node    Node id.
	 * @param int                  $doc_id  Document containing the grid.
	 */
	private function pagination( array $data, \WP_Query $query, int $page, string $node, int $doc_id ): string {
		$mode  = (string) ( $data['pagination'] ?? 'none' );
		$total = (int) $query->max_num_pages;
		if ( 'none' === $mode || $total < 2 ) {
			return '';
		}

		$current_source = 'current' === ( $data['source'] ?? 'custom' );

		if ( 'load_more' === $mode && ! $current_source ) {
			if ( $page >= $total ) {
				return '';
			}
			$args = array(
				'doc'  => $doc_id,
				'node' => $node,
			);
			// Load more runs outside the page: tell it which post the visitor is on, so
			// "Exclude the post being viewed" gives the same list as on the page.
			if ( ! empty( $data['exclude_current'] ) && is_singular() && get_queried_object_id() > 0 ) {
				$args['exclude'] = (int) get_queried_object_id();
			}
			$endpoint = add_query_arg( $args, rest_url( Config::get( 'rest.namespace' ) . '/loop' ) );

			return '<p class="tw:mt-8 tw:text-center"><a class="hb-loop__more tw:inline-flex tw:rounded-lg tw:bg-primary tw:px-6 tw:py-3 tw:font-semibold tw:text-background tw:no-underline" href="' . esc_url( $this->page_url( $page + 1, $node, $current_source ) ) . '" data-hb-loop-more="' . esc_url( $endpoint ) . '" data-page="' . ( $page + 1 ) . '" data-pages="' . $total . '">'
				. esc_html( (string) ( $data['load_more_text'] ?? '' ) ) . '</a></p>';
		}

		$links = '';
		for ( $n = 1; $n <= $total; $n++ ) {
			$links .= $n === $page
				? '<li><span class="tw:inline-flex tw:min-w-10 tw:justify-center tw:rounded-lg tw:bg-primary tw:px-3 tw:py-2 tw:text-background" aria-current="page">' . esc_html( number_format_i18n( $n ) ) . '</span></li>'
				: '<li><a class="tw:inline-flex tw:min-w-10 tw:justify-center tw:rounded-lg tw:border tw:border-surface tw:px-3 tw:py-2 tw:text-inherit tw:no-underline" href="' . esc_url( $this->page_url( $n, $node, $current_source ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</a></li>';
		}

		return '<nav class="tw:mt-8" aria-label="' . esc_attr__( 'Pages', 'hosturia-builder' ) . '"><ul class="tw:m-0 tw:flex tw:list-none tw:flex-wrap tw:justify-center tw:gap-2 tw:p-0">' . $links . '</ul></nav>';
	}

	/**
	 * URL of a page of this grid: WordPress paging for the current query,
	 * a per-grid query argument for custom queries (several grids can page
	 * independently on one page).
	 *
	 * @param int    $page    Page number.
	 * @param string $node    Node id.
	 * @param bool   $current Whether the grid shows the current query.
	 */
	private function page_url( int $page, string $node, bool $current ): string {
		if ( $current ) {
			return (string) get_pagenum_link( $page );
		}

		$url = remove_query_arg( self::PAGE_PREFIX . $node );

		return 1 === $page ? $url : add_query_arg( self::PAGE_PREFIX . $node, $page, $url );
	}

	/**
	 * Loop item templates for the template select. Only loaded where the
	 * list is used (editor, saving); visitors' page views skip the query.
	 *
	 * @return array<string, string>
	 */
	private static function loop_items(): array {
		if ( null !== self::$items ) {
			return self::$items;
		}

		$needed = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI );
		$repo   = $needed ? Plugin::container()?->get( TemplateRepository::class ) : null;

		self::$items = array();
		foreach ( null === $repo ? array() : $repo->all() as $template ) {
			if ( 'loop_item' === ( $template['settings']['type'] ?? '' ) ) {
				self::$items[ (string) $template['id'] ] = (string) $template['title'];
			}
		}

		return self::$items;
	}

	/**
	 * Viewable post types.
	 *
	 * @return array<string, string>
	 */
	private static function post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[ $type->name ] = (string) $type->labels->name;
			}
		}

		return $types;
	}

	/**
	 * Public taxonomies.
	 *
	 * @return array<string, string>
	 */
	private static function taxonomies(): array {
		$list = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$list[ $taxonomy->name ] = (string) $taxonomy->labels->singular_name;
		}

		return $list;
	}

	/**
	 * Arguments of a number field (never dynamic).
	 *
	 * @param int $default_value Default.
	 * @param int $min           Minimum.
	 * @param int $max           Maximum.
	 * @return array<string, mixed>
	 */
	private static function number( int $default_value, int $min, int $max ): array {
		return array(
			'default' => $default_value,
			'min'     => $min,
			'max'     => $max,
			'dynamic' => false,
		);
	}

	/**
	 * Arguments of an id-list text field (never dynamic, LTR).
	 *
	 * @return array<string, mixed>
	 */
	private static function list_field(): array {
		return array(
			'placeholder' => '12, 34',
			'dynamic'     => false,
		);
	}
}
