<?php
/**
 * REST routes of the Library view.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Connection\ConnectionTester;
use TagDuck\Features;
use TagDuck\Library\Filter;
use TagDuck\Library\LibraryItems;
use TagDuck\Library\LibraryQuery;
use TagDuck\Limits;
use TagDuck\Settings;
use TagDuck\Woo\ProductContext;
use TagDuck\Woo\ProductImages;

defined( 'ABSPATH' ) || exit;

/**
 * Routes `tagduck/v1/library[/options|/count]`. Cookie auth + the REST nonce + `tagduck_use`. People
 * without `edit_others_posts` only ever see (and count) their own uploads.
 */
class LibraryController {

	/** Most IDs a product count accepts (a Media Library selection can be large). */
	private const MAX_COUNT_IDS = 50000;

	/** Examples of the product text the Start dialog can show. */
	private const EXAMPLES = 5;

	/**
	 * Query (lazy).
	 *
	 * @var LibraryQuery|null
	 */
	private ?LibraryQuery $query;

	/**
	 * Tiles (lazy).
	 *
	 * @var LibraryItems|null
	 */
	private ?LibraryItems $tiles;

	/**
	 * Constructor.
	 *
	 * @param LibraryQuery|null     $query Library query.
	 * @param LibraryItems|null     $items Tile builder.
	 * @param ConnectionTester|null $tester Connection tester (plan features).
	 */
	public function __construct( ?LibraryQuery $query = null, ?LibraryItems $items = null, private ?ConnectionTester $tester = null ) {
		$this->query = $query;
		$this->tiles = $items;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			''              => array( \WP_REST_Server::READABLE, 'items' ),
			'options'       => array( \WP_REST_Server::READABLE, 'options' ),
			'count'         => array( \WP_REST_Server::CREATABLE, 'count' ),
			'product-count' => array( \WP_REST_Server::CREATABLE, 'product_count' ),
		);
		foreach ( $routes as $route => $config ) {
			register_rest_route(
				'tagduck/v1',
				'/library' . ( '' === $route ? '' : '/' . $route ),
				array(
					'methods'             => $config[0],
					'callback'            => array( $this, $config[1] ),
					'permission_callback' => array( $this, 'can_use' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_use(): bool {
		return current_user_can( Access::CAP );
	}

	/**
	 * One page of tiles.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function items( $request ) {
		$parsed = Filter::normalize(
			array(
				'alt'      => $request->get_param( 'alt' ),
				'status'   => $request->get_param( 'status' ),
				'month'    => $request->get_param( 'month' ),
				'attached' => $request->get_param( 'attached' ),
				'search'   => $request->get_param( 'search' ),
			),
			LibraryQuery::woo_active()
		);
		if ( '' !== $parsed['error'] ) {
			return $this->invalid( $parsed['error'] );
		}
		$per_page = (int) $request->get_param( 'per_page' );
		if ( 0 === $per_page ) {
			$per_page = Filter::PER_PAGE[0];
		}
		if ( ! in_array( $per_page, Filter::PER_PAGE, true ) ) {
			return $this->invalid( 'per_page' );
		}
		$page  = max( 1, (int) $request->get_param( 'page' ) );
		$found = $this->query()->page( $parsed['filter'], LibraryQuery::scope_for_current_user(), $page, $per_page );

		return rest_ensure_response(
			array(
				'items' => $this->tiles()->rows( $found['ids'] ),
				'total' => $found['total'],
				'pages' => max( 1, (int) ceil( $found['total'] / $per_page ) ),
				'page'  => $page,
			)
		);
	}

	/**
	 * Months with images (visible to this user), Woo flag and page sizes.
	 *
	 * @return \WP_REST_Response
	 */
	public function options(): \WP_REST_Response {
		global $wpdb;
		$author = current_user_can( 'edit_others_posts' ) ? 0 : get_current_user_id();
		$sql    = "SELECT DISTINCT YEAR( post_date ) AS y, MONTH( post_date ) AS m FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ( 'inherit', 'private', 'publish' ) AND post_mime_type LIKE 'image/%'"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
		if ( $author > 0 ) {
			$sql = $wpdb->prepare( $sql . ' AND post_author = %d', $author ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed fragment above plus one placeholder.
		}
		$rows   = $wpdb->get_results( $sql . ' ORDER BY y DESC, m DESC', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- One small DISTINCT query; the SQL is built above.
		$months = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['y'], $row['m'] ) ) {
				$year     = (int) $row['y'];
				$month    = (int) $row['m'];
				$months[] = array(
					'value' => sprintf( '%04d%02d', $year, $month ),
					'label' => (string) wp_date( 'F Y', (int) gmmktime( 0, 0, 0, $month, 1, $year ), new \DateTimeZone( 'UTC' ) ),
				);
			}
		}

		return rest_ensure_response(
			array(
				'months'  => $months,
				'woo'     => LibraryQuery::woo_active(),
				'perPage' => Filter::PER_PAGE,
			)
		);
	}

	/**
	 * How many images "select all matching" would describe and how many of them already have a suggestion.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function count( $request ) {
		$parsed = Filter::normalize( $request->get_param( 'filter' ), LibraryQuery::woo_active() );
		if ( '' !== $parsed['error'] ) {
			return $this->invalid( 'filter.' . $parsed['error'] );
		}
		$exclude = self::exclude( $request->get_param( 'exclude' ) );
		if ( null === $exclude ) {
			return $this->invalid( 'exclude' );
		}
		$query = $this->query();

		return rest_ensure_response(
			array(
				'total'     => $query->count( $parsed['filter'], LibraryQuery::scope_for_current_user( true, $exclude ) ),
				'described' => $query->count( $parsed['filter'], LibraryQuery::scope_for_current_user( true, $exclude, 0, true ) ),
			)
		);
	}

	/**
	 * How many of the images about to be described are WooCommerce product images (the Start dialog's context line),
	 * plus whether the setting is on and the cached plan has the feature. Either the `ids` of the selection (batched
	 * queries) or the Library `filter` + `exclude` ("select all matching": one COUNT with the product-image predicate).
	 * Without WooCommerce it answers 0 without touching the database.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function product_count( $request ) {
		$out = array(
			'count'    => 0,
			'enabled'  => Settings::woo_context(),
			'unlocked' => null,
			'examples' => array(),
		);
		if ( ! LibraryQuery::woo_active() ) {
			return rest_ensure_response( $out );
		}
		$ids = $request->get_param( 'ids' );
		if ( null !== $ids ) {
			if ( ! is_array( $ids ) || count( $ids ) > self::MAX_COUNT_IDS ) {
				return $this->invalid( 'ids' );
			}
			$ids          = LibraryQuery::limit_to_scope( $ids, LibraryQuery::scope_for_current_user() ); // Only what this person may see in the Library.
			$resolved     = ( new ProductImages() )->resolve( $ids );
			$out['count'] = count( $resolved );
			$sample       = array();
			foreach ( $ids as $id ) { // Lazily: the permission check of a product is only made until there are enough examples.
				if ( isset( $resolved[ $id ] ) && current_user_can( 'read_post', $resolved[ $id ]['product'] ) ) {
					$sample[] = $id;
					if ( count( $sample ) >= self::EXAMPLES ) {
						break;
					}
				}
			}

			return rest_ensure_response( $this->with_plan( $out, $sample ) );
		}
		$parsed = Filter::normalize( $request->get_param( 'filter' ), true );
		if ( '' !== $parsed['error'] ) {
			return $this->invalid( 'filter.' . $parsed['error'] );
		}
		$exclude = self::exclude( $request->get_param( 'exclude' ) );
		if ( null === $exclude ) {
			return $this->invalid( 'exclude' );
		}
		$filter = $parsed['filter'];
		$sample = array();
		// Product images are "attached to products": a selection already narrowed to pages, posts or unattached has none.
		if ( in_array( $filter['attached'], array( Filter::ATTACHED_ANY, Filter::ATTACHED_PRODUCT ), true ) ) {
			$filter['attached'] = Filter::ATTACHED_PRODUCT;
			// The first page of a few rows carries the total as well: the examples cost no extra query.
			$found        = $this->query()->page( $filter, LibraryQuery::scope_for_current_user( true, $exclude ), 1, self::EXAMPLES );
			$out['count'] = $found['total'];
			$sample       = $this->readable_product_images( $found['ids'] );
		}

		return rest_ensure_response( $this->with_plan( $out, $sample ) );
	}

	/**
	 * The product images among the given ones whose product the person may read: the product name, category and
	 * variant of a draft, pending or private product must not reach someone who cannot open that product.
	 *
	 * @param int[] $ids Attachment IDs (a handful: the examples of a filter).
	 * @return list<int>
	 */
	private function readable_product_images( array $ids ): array {
		$resolved = ( new ProductImages() )->resolve( $ids );

		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => isset( $resolved[ $id ] ) && current_user_can( 'read_post', $resolved[ $id ]['product'] ) ) );
	}

	/**
	 * Adds the plan state and, when the context will really be sent, the exact text of a few examples. `/me` is
	 * fetched (throttled) when the plan is not cached, so the dialog never has to guess.
	 *
	 * @param array<string,mixed> $out    Answer so far.
	 * @param int[]               $sample Product image IDs to show (at most EXAMPLES).
	 * @return array<string,mixed>
	 */
	private function with_plan( array $out, array $sample ): array {
		if ( 0 === $out['count'] ) {
			return $out; // Nothing to say about the plan.
		}
		$tester  = $this->tester ??= new ConnectionTester();
		$payload = $tester->cached() ?? $tester->fresh();
		$known   = Features::per_image_context_known( $payload );

		$out['unlocked'] = $known;
		if ( true === $known && $out['enabled'] && array() !== $sample ) {
			$texts           = $this->context_builder()->for_images( $sample, Limits::from_payload( $payload )['perImageContextMaxLength'] );
			$out['examples'] = array();
			foreach ( $sample as $id ) { // In the order of the selection.
				if ( isset( $texts[ $id ] ) ) {
					$out['examples'][] = $texts[ $id ];
				}
			}
		}

		return $out;
	}

	/**
	 * Builder of the product text (a seam for tests).
	 *
	 * @return ProductContext
	 */
	protected function context_builder(): ProductContext {
		return new ProductContext();
	}

	/**
	 * Validates the `exclude` list: at most Filter::MAX_EXCLUDE positive integers.
	 *
	 * @param mixed $raw Raw value (null = none).
	 * @return list<int>|null Null when invalid.
	 */
	public static function exclude( $raw ): ?array {
		if ( null === $raw || '' === $raw ) {
			return array();
		}
		if ( ! is_array( $raw ) || count( $raw ) > Filter::MAX_EXCLUDE ) {
			return null;
		}
		$out = array();
		foreach ( $raw as $value ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				return null;
			}
			if ( (int) $value < 1 ) {
				return null;
			}
			$out[] = (int) $value;
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * 400 for an invalid parameter.
	 *
	 * @param string $param Parameter name.
	 * @return \WP_Error
	 */
	private function invalid( string $param ): \WP_Error {
		return new \WP_Error(
			'tagduck_invalid_param',
			/* translators: %s: parameter name. */
			sprintf( __( 'Invalid value for "%s".', 'tagduck' ), $param ),
			array(
				'status' => 400,
				'param'  => $param,
			)
		);
	}

	/**
	 * Query.
	 *
	 * @return LibraryQuery
	 */
	private function query(): LibraryQuery {
		if ( null === $this->query ) {
			$this->query = new LibraryQuery();
		}

		return $this->query;
	}

	/**
	 * Tile builder.
	 *
	 * @return LibraryItems
	 */
	private function tiles(): LibraryItems {
		if ( null === $this->tiles ) {
			$this->tiles = new LibraryItems();
		}

		return $this->tiles;
	}
}
