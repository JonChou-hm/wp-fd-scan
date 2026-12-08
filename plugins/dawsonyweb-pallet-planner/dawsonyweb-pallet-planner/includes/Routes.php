<?php
namespace DWPP;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text JSON errors are encoded by REST and escaped by the workspace; HTML entities would corrupt the message.

final class Routes {
	public const NS = 'dawsony-pallet/v1';
	private static function endpoint( string $method, callable $callback, array $args = array() ): array {
		return array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => array( Plugin::class, 'permission' ),
			'args'                => $args,
		); }
	public static function register(): void {
		register_rest_route(
			self::NS,
			'/calculate',
			self::endpoint(
				'POST',
				static fn( $r ) => self::attempt( static fn() => Planner::calculate( $r->get_param( 'input' ) ) ),
				array(
					'input' => array(
						'type'     => 'object',
						'required' => true,
					),
				)
			)
		);
		register_rest_route(
			self::NS,
			'/plans',
			array(
				self::endpoint(
					'GET',
					array( self::class, 'listing' ),
					array(
						'page'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'search' => array(
							'type'      => 'string',
							'maxLength' => 100,
							'default'   => '',
						),
						'trash'  => array(
							'type'    => 'boolean',
							'default' => false,
						),
					)
				),
				self::endpoint(
					'POST',
					array( self::class, 'save' ),
					array(
						'title'    => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 160,
							'required'  => true,
						),
						'input'    => array(
							'type'     => 'object',
							'required' => true,
						),
						'id'       => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'revision' => array(
							'type'      => 'string',
							'maxLength' => 40,
							'default'   => '',
						),
					)
				),
			)
		);
		register_rest_route( self::NS, '/plans/(?P<id>\d+)', self::endpoint( 'GET', static fn( $r ) => self::attempt( static fn() => self::document( (int) $r['id'] ) ) ) );
		register_rest_route( self::NS, '/plans/(?P<id>\d+)/trash', self::endpoint( 'POST', static fn( $r ) => self::status( (int) $r['id'], true ) ) );
		register_rest_route( self::NS, '/plans/(?P<id>\d+)/restore', self::endpoint( 'POST', static fn( $r ) => self::status( (int) $r['id'], false ) ) );
		if ( class_exists( 'WooCommerce' ) ) {
			register_rest_route(
				self::NS,
				'/products',
				self::endpoint(
					'GET',
					array( Products::class, 'search' ),
					array(
						'search' => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 100,
							'required'  => true,
						),
					)
				)
			);
			register_rest_route( self::NS, '/products/(?P<id>\d+)', self::endpoint( 'GET', static fn( $r ) => Products::row( (int) $r['id'] ) ) ); }
		add_filter(
			'rest_post_dispatch',
			static function ( $response, $server, $request ) {
				if ( str_starts_with( $request->get_route(), '/' . self::NS . '/' ) ) {
					$response->header( 'Cache-Control', 'private, no-store' );
				} return $response;
			},
			10,
			3
		);
	}
	public static function attempt( callable $fn ): mixed {
		try {
			return rest_ensure_response( $fn() );
		} catch ( \InvalidArgumentException $e ) {
			return new \WP_Error( 'dwpp_invalid', $e->getMessage(), array( 'status' => 400 ) );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'dwpp_conflict', $e->getMessage(), array( 'status' => 409 ) ); }
	}
	public static function document( int $id, bool $trash = false ): array {
		$post = get_post( $id );
		if ( ! $post || Plugin::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, $trash ? array( 'private', 'trash' ) : array( 'private' ), true ) ) {
			throw new \InvalidArgumentException( __( 'That saved plan is not available.', 'dawsonyweb-pallet-planner' ) ); }
		$doc = get_post_meta( $id, '_dwpp_document', true );
		if ( ! is_array( $doc ) || ! isset( $doc['revision'], $doc['input'], $doc['result'] ) ) {
			throw new \InvalidArgumentException( __( 'The saved plan is incomplete. Import its JSON backup instead.', 'dawsonyweb-pallet-planner' ) ); }
		return $doc + array(
			'id'      => $id,
			'updated' => $post->post_modified_gmt,
			'trashed' => 'trash' === $post->post_status,
		);
	}
	public static function listing( \WP_REST_Request $r ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => Plugin::POST_TYPE,
				'post_status'    => $r['trash'] ? 'trash' : 'private',
				'posts_per_page' => 20,
				'paged'          => $r['page'],
				's'              => sanitize_text_field( $r['search'] ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$rows  = array();
		foreach ( $query->posts as $post ) {
			$doc = get_post_meta( $post->ID, '_dwpp_document', true );
			if ( ! is_array( $doc ) ) {
				continue;
			} $rows[] = array(
				'id'      => $post->ID,
				'title'   => $doc['title'] ?? $post->post_title,
				'updated' => $post->post_modified_gmt,
				'pallets' => $doc['result']['pallet_count'] ?? 0,
				'cartons' => $doc['result']['total_cartons'] ?? 0,
				'mode'    => $doc['input']['mode'] ?? 'single',
			); }
		return array(
			'items' => $rows,
			'pages' => $query->max_num_pages,
			'page'  => $r['page'],
			'total' => $query->found_posts,
		);
	}
	public static function save( \WP_REST_Request $r ): mixed {
		return self::attempt(
			static function () use ( $r ) {
				$title = sanitize_text_field( $r['title'] );
				if ( '' === trim( $title ) ) {
					throw new \InvalidArgumentException( __( 'Give the plan a name before saving.', 'dawsonyweb-pallet-planner' ) ); }
				$result = Planner::calculate( $r['input'] );
				$doc    = array(
					'title'    => $title,
					'revision' => wp_generate_uuid4(),
					'input'    => $result['input'],
					'result'   => $result,
					'engine'   => DWPP_VERSION,
				);
				$id     = (int) $r['id'];
				if ( $id ) {
					$old = self::document( $id );
					unset( $old['id'], $old['updated'], $old['trashed'] );
					if ( ! hash_equals( $old['revision'], (string) $r['revision'] ) || ! update_post_meta( $id, '_dwpp_document', wp_slash( $doc ), $old ) ) {
						throw new \RuntimeException( __( 'Someone has changed this plan. Reload it or save a separate copy.', 'dawsonyweb-pallet-planner' ) ); }
					wp_update_post(
						array(
							'ID'         => $id,
							'post_title' => $title,
						)
					);
				} else {
					$id = wp_insert_post(
						array(
							'post_type'   => Plugin::POST_TYPE,
							'post_status' => 'private',
							'post_title'  => $title,
							'post_author' => get_current_user_id(),
						),
						true
					);
					if ( is_wp_error( $id ) ) {
						throw new \RuntimeException( __( 'The plan could not be saved. Download its JSON backup and try again.', 'dawsonyweb-pallet-planner' ) ); }
					if ( ! update_post_meta( $id, '_dwpp_document', wp_slash( $doc ) ) ) {
						throw new \RuntimeException( __( 'The plan could not be saved. Download its JSON backup and try again.', 'dawsonyweb-pallet-planner' ) ); }
				}
				return self::document( (int) $id );
			}
		);
	}
	private static function status( int $id, bool $trash ): mixed {
		return self::attempt(
			static function () use ( $id, $trash ) {
				self::document( $id, true );
				$ok = wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => $trash ? 'trash' : 'private',
					),
					true
				);
				if ( ! $ok || is_wp_error( $ok ) ) {
					throw new \RuntimeException( __( 'The plan could not be moved. Try again.', 'dawsonyweb-pallet-planner' ) );
				} return array(
					'id'      => $id,
					'trashed' => $trash,
				);
			}
		);
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
