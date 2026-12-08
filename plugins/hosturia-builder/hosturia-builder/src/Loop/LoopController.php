<?php
/**
 * GET /hosturia-builder/v1/loop — the next page of a Loop Grid.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Loop;

use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Http\PublicNodeAccess;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Public and read-only, like the page it serves:
 * - the grid's settings are read from the saved document on the server,
 *   never from the request, so a visitor cannot change the query;
 * - only published, public content is shown (the query forces it);
 * - the document must be published (a page, or a template);
 * - rate limited per IP (pages are often cached, so a nonce for visitors
 *   would go stale; logged-in users still send the REST nonce).
 */
final class LoopController {

	private const RATE_LIMIT  = 60;
	private const RATE_WINDOW = MINUTE_IN_SECONDS;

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
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			(string) \Hosturia\Builder\Core\Config::get( 'rest.namespace' ),
			'/loop',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'page' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'doc'     => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'node'    => array(
						'type'     => 'string',
						'pattern'  => '^[a-z0-9]{4,16}$',
						'required' => true,
					),
					'page'    => array(
						'type'     => 'integer',
						'minimum'  => 2,
						'maximum'  => 1000,
						'required' => true,
					),
					'exclude' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
	}

	/**
	 * Items of one page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->within_limit() ) {
			return new WP_Error( 'hosturia_builder_rate_limited', __( 'Too many requests. Try again later.', 'hosturia-builder' ), array( 'status' => 429 ) );
		}

		$doc_id = (int) $request['doc'];
		if ( 'publish' !== get_post_status( $doc_id ) || post_password_required( $doc_id ) ) {
			return $this->not_found();
		}

		$record = Plugin::container()?->get( DocumentRepository::class )->find( $doc_id );
		$path   = null === $record ? null : PublicNodeAccess::path( $record->document->nodes(), (string) $request['node'] );
		$node   = null === $path ? null : end( $path );
		if ( ! is_array( $node ) || 'loop-grid' !== ( $node['type'] ?? '' ) || 'custom' !== ( $node['settings']['source'] ?? 'custom' ) ) {
			return $this->not_found();
		}

		// Display conditions (on the grid and the sections around it) and a
		// template's visitor conditions apply here too, as on the page.
		$access = PublicNodeAccess::create();
		if ( ! $access->allows( $doc_id, $path ) ) {
			return $this->not_found();
		}

		$exclude  = (int) $request['exclude'];
		$settings = $this->with_current( (array) $node['settings'], $exclude );
		$template = absint( $settings['template'] ?? 0 );

		// Same page as the visitor sees: earlier grids' posts are skipped too.
		if ( ! empty( $settings['avoid_duplicates'] ) ) {
			foreach ( $this->grids_before( $record->document->nodes(), (string) $node['id'] ) as $earlier ) {
				$this->queries->query( $this->with_current( (array) $earlier['settings'], $exclude ), 1, (string) $earlier['id'] );
			}
		}
		$page  = (int) $request['page'];
		$query = $this->queries->query( $settings, $page, (string) $node['id'] );

		$response = new WP_REST_Response(
			array(
				'html'  => $this->loops->items( $query, $template ),
				'page'  => $page,
				'pages' => (int) $query->max_num_pages,
			)
		);
		// An answer that depends on the visitor is never stored by shared caches.
		// Logged-in visitors may see parts of the loop item that others do not.
		$response->header( 'Cache-Control', is_user_logged_in() || $access->personal( $doc_id, $path ) ? 'private, no-store' : 'public, max-age=300' );

		return $response;
	}

	/**
	 * Grid settings with the visitor's current post excluded, when the grid
	 * excludes the post being viewed (the page sends its id).
	 *
	 * @param array<string, mixed> $settings Grid settings.
	 * @param int                  $current  Current post id (0: none).
	 * @return array<string, mixed>
	 */
	private function with_current( array $settings, int $current ): array {
		if ( $current > 0 && ! empty( $settings['exclude_current'] ) ) {
			$settings['exclude'] = trim( (string) ( $settings['exclude'] ?? '' ) . ',' . $current, ', ' );
		}

		return $settings;
	}

	/**
	 * Custom-source Loop Grids that come before a node, in page order.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @param string                           $id    Target node id.
	 * @return array<int, array<string, mixed>>
	 */
	private function grids_before( array $nodes, string $id ): array {
		$found = array();
		$this->walk( $nodes, $id, $found );

		return $found;
	}

	/**
	 * Depth-first walk collecting grids until the target node.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @param string                           $id    Target node id.
	 * @param array<int, array<string, mixed>> $found Collected grids (by reference).
	 * @return bool True once the target was reached.
	 */
	private function walk( array $nodes, string $id, array &$found ): bool {
		foreach ( $nodes as $node ) {
			if ( ( $node['id'] ?? '' ) === $id ) {
				return true;
			}
			if ( 'loop-grid' === ( $node['type'] ?? '' ) && 'custom' === ( $node['settings']['source'] ?? 'custom' ) ) {
				$found[] = $node;
			}
			if ( $this->walk( (array) ( $node['children'] ?? array() ), $id, $found ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Count this request against the visitor's per-minute limit.
	 */
	private function within_limit(): bool {
		// Shared per-visitor limit (proxy header only when the owner set one).
		return \Hosturia\Builder\Http\ClientAddress::within_limit( 'loop', self::RATE_LIMIT, self::RATE_WINDOW );
	}

	/**
	 * The "not found" error (also for drafts and private content).
	 */
	private function not_found(): WP_Error {
		return new WP_Error( 'hosturia_builder_loop_not_found', __( 'This list could not be found.', 'hosturia-builder' ), array( 'status' => 404 ) );
	}
}
