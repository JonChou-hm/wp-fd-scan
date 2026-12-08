<?php
/** Site-local, opt-in page writing. @package NeutropeWPAgentBridge */
defined( 'ABSPATH' ) || exit;

final class NWAB_Pages {

	private NWAB_Auth $auth;
	public function __construct( NWAB_Auth $auth ) {
		$this->auth = $auth;
	}

	public static function error( string $code, int $status = 409 ): WP_Error {
		return new WP_Error( 'nwab_' . $code, str_replace( '_', ' ', $code ), array( 'status' => $status ) );
	}

	public static function route( string $route ): bool {
		return 1 === preg_match( '#^/neutrope-wp-agent-bridge/v1/pages/(drafts|[1-9][0-9]{0,9}/(review|publish))$#D', $route );
	}

	public function register_routes(): void {
		foreach ( array( 'drafts', '(?P<id>[1-9][0-9]{0,9})/review', '(?P<id>[1-9][0-9]{0,9})/publish' ) as $route ) {
			register_rest_route( NWAB_REST_Controller::NWAB_REST_NAMESPACE, '/pages/' . $route, array(
				'methods' => 'POST', 'permission_callback' => array( $this, 'authorize' ), 'callback' => array( $this, 'dispatch' ),
			) );
		}
	}

	public function authorize( WP_REST_Request $request ) {
		$allowed = $this->auth->authorize( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$token = $this->auth->page_write_identity( $request );
		$operation = basename( $request->get_route() );
		$scope = 'drafts' === $operation ? 'pages:create' : 'pages:publish';
		if ( '1' !== (string) get_option( 'nwab_page_writes_enabled', false ) || ! in_array( $scope, $token['scopes'] ?? array(), true ) ) {
			return self::error( 'write_forbidden', 403 );
		}
		$user = (int) ( $token['created_by'] ?? 0 );
		$caps = get_post_type_object( 'page' )->cap;
		if ( ! $user || ! user_can( $user, $caps->edit_posts ) || ( 'drafts' === $operation && ! user_can( $user, $caps->create_posts ) ) || ( 'drafts' !== $operation && ! user_can( $user, $caps->publish_posts ) ) ) {
			return self::error( 'capability_denied', 403 );
		}
		if ( 'drafts' !== $operation ) {
			$post = get_post( (int) $request->get_url_params()['id'] );
			if ( ! $post || 'page' !== $post->post_type || ! user_can( $user, 'edit_post', $post->ID ) ) {
				return self::error( 'page_unavailable', 404 );
			}
		}
		return true;
	}

	/** Reject collisions including draft reservations and attachments before WP adds a suffix. */
	private function collision( string $slug, int $parent, int $id = 0 ): bool {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_name=%s AND post_parent=%d AND ID<>%d AND post_type IN ('page','attachment') AND post_status NOT IN ('trash','auto-draft') LIMIT 1",
			$slug, $parent, $id
		) );
		return null !== $found || wp_unique_post_slug( $slug, $id, 'publish', 'page', $parent ) !== $slug;
	}

	private function snapshot( WP_Post $post, bool $require_public = false ) {
		$ancestors = array();
		$seen = array( $post->ID );
		$parent = (int) $post->post_parent;
		while ( $parent ) {
			if ( in_array( $parent, $seen, true ) || count( $seen ) > 50 ) {
				return self::error( 'invalid_parent', 400 );
			}
			$seen[] = $parent;
			clean_post_cache( $parent );
			$p = get_post( $parent );
			if ( ! $p || 'page' !== $p->post_type || ! in_array( $p->post_status, $require_public ? array( 'publish' ) : array( 'draft', 'publish' ), true ) || '' === $p->post_name || '' !== $p->post_password ) {
				return self::error( 'parent_not_public', 409 );
			}
			$ancestors[] = array( $p->ID, $p->post_name, $p->post_modified_gmt );
			$parent = (int) $p->post_parent;
		}
		if ( '' === get_option( 'permalink_structure' ) ) {
			return self::error( 'pretty_permalinks_required', 409 );
		}
		// A published clone gives the planned permalink without changing the stored draft.
		$clone = clone $post;
		$clone->post_status = 'publish';
		$url = get_permalink( $clone );
		if ( ! is_string( $url ) || ! str_starts_with( $url, trailingslashit( home_url() ) ) ) {
			return self::error( 'invalid_permalink', 409 );
		}
		return array( 'id' => $post->ID, 'title' => $post->post_title, 'content' => $post->post_content,
			'slug' => $post->post_name, 'parent_id' => (int) $post->post_parent, 'planned_url' => $url,
			'fingerprint' => hash( 'sha256', wp_json_encode( array( $post->to_array(), $ancestors, $url, get_post_meta( $post->ID ) ) ) ),
		);
	}

	private function receipt( array $snapshot, string $token_id, int $expires ): string {
		return $expires . '.' . hash_hmac( 'sha256', get_current_blog_id() . '|' . $token_id . '|' . $expires . '|' . $snapshot['fingerprint'], wp_salt( 'auth' ) );
	}

	/** Fail closed unless all tables participating in atomic creation support transactions. */
	private function transactional(): bool {
		global $wpdb;
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->prefix . 'nwab_page_requests', $wpdb->prefix . 'nwab_access_log' ) as $table ) {
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
			if ( 'InnoDB' !== $engine ) {
				return false;
			}
		}
		return true;
	}

	public function dispatch( WP_REST_Request $request ) {
		global $wpdb;
		$body = $request->get_json_params();
		$query = $request->get_query_params();
		unset( $query['rest_route'] );
		$op = basename( $request->get_route() );
		$keys = 'drafts' === $op ? array( 'request_id', 'title', 'content', 'slug', 'parent_id' ) : ( 'review' === $op ? array() : array( 'confirmation', 'confirmed' ) );
		if ( ! is_array( $body ) || $query || count( $body ) !== count( $keys ) || array_diff( array_keys( $body ), $keys ) || strlen( $request->get_body() ) > 524288 ) {
			return self::error( 'invalid_arguments', 400 );
		}
		$lock = 'nwab_pages_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return self::error( 'write_busy', 503 );
		}
		$previous = get_current_user_id();
		$id = (int) ( $request->get_url_params()['id'] ?? 0 );
		$token = $this->auth->page_write_identity( $request );
		$transaction = false;
		try {
			if ( ! $this->transactional() ) {
				return self::error( 'transactional_storage_required', 503 );
			}
			if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE' ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
				return self::error( 'transactional_storage_required', 503 );
			}
			$transaction = true;
			// Lock page/attachment rows (including slug index gaps) against concurrent core editors.
			if ( false === $wpdb->query( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('page','attachment') FOR UPDATE" ) ) {
				return self::error( 'write_busy', 503 );
			}
			if ( $id && false === $wpdb->query( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d FOR UPDATE", $id ) ) ) {
				return self::error( 'write_busy', 503 );
			}
			wp_set_current_user( (int) $token['created_by'] );
			$result = 'drafts' === $op ? $this->create( $body, $token, $id ) : $this->review_or_publish( $id, $op, $body, $token );
			if ( is_wp_error( $result ) ) {
				$wpdb->query( 'ROLLBACK' );
				$transaction = false;
			} else {
				// Audit and page mutation commit together, or both fail.
				$this->auth->audit( $request, $id, 'drafts' === $op ? 'draft_ready' : ( 'review' === $op ? 'reviewed' : 'published' ) );
				$logger = new NWAB_Logger();
				if ( ! $logger->write( $request, 200, $this->auth->context( $request ) ) ) {
					return self::error( 'audit_failed', 503 );
				}
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					return self::error( 'commit_failed', 503 );
				}
				$transaction = false;
				$this->auth->audit( $request, $id, $this->auth->context( $request )['result'], true );
				return new WP_REST_Response( array( 'ok' => true, 'data' => $result, 'meta' => array( 'plugin_version' => NWAB_VERSION, 'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ) ) ), 200 );
			}
			$this->auth->audit( $request, $id, substr( $result->get_error_code(), 5, 32 ) );
			return $result;
		} catch ( Throwable $e ) {
			$this->auth->audit( $request, $id, 'write_failed' );
			return self::error( 'write_failed', 503 );
		} finally {
			if ( $transaction ) {
				$wpdb->query( 'ROLLBACK' );
			}
			if ( $id ) {
				clean_post_cache( $id );
			}
			wp_set_current_user( $previous );
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private function create( array $body, array $token, int &$id ) {
		global $wpdb;
		foreach ( array( 'request_id', 'title', 'content', 'slug' ) as $key ) {
			if ( ! is_string( $body[ $key ] ) ) {
				return self::error( 'invalid_arguments', 400 );
			}
		}
		if ( ! preg_match( '/\A[A-Za-z0-9_-]{16,128}\z/', $body['request_id'] ) || ! is_int( $body['parent_id'] ) || $body['parent_id'] < 0 || '' === trim( $body['title'] ) || strlen( $body['title'] ) > 1000 || strlen( $body['content'] ) > 262144 || '' === $body['slug'] || strlen( $body['slug'] ) > 190 || sanitize_title( $body['slug'] ) !== $body['slug'] ) {
			return self::error( 'invalid_arguments', 400 );
		}
		$key = hash( 'sha256', $token['id'] . '|' . $body['request_id'] );
		ksort( $body );
		$digest = hash( 'sha256', wp_json_encode( $body ) );
		$table = $wpdb->prefix . 'nwab_page_requests';
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key=%s', $table, $key ), ARRAY_A );
		if ( $existing ) {
			$id = (int) $existing['page_id'];
			if ( ! hash_equals( $existing['body_hash'], $digest ) ) {
				return self::error( 'idempotency_conflict' );
			}
			$post = get_post( $id );
			if ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( 'page_unavailable', 410 );
			}
			return array( 'id' => $id, 'planned_url' => $existing['planned_url'], 'status' => $post->post_status, 'replayed' => true );
		}
		if ( $body['parent_id'] && ! current_user_can( 'edit_post', $body['parent_id'] ) ) {
			return self::error( 'capability_denied', 403 );
		}
		if ( $this->collision( $body['slug'], $body['parent_id'] ) ) {
			return self::error( 'slug_conflict' );
		}
		$inserted = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $body['title'], 'post_content' => wp_kses_post( $body['content'] ), 'post_name' => $body['slug'], 'post_parent' => $body['parent_id'], 'post_author' => (int) $token['created_by'] ) ), true );
		if ( is_wp_error( $inserted ) ) {
			$id = 0;
			return self::error( 'create_failed', 503 );
		}
		$id = (int) $inserted;
		$post = get_post( $id );
		if ( 'draft' !== $post->post_status || $post->post_name !== $body['slug'] || (int) $post->post_parent !== $body['parent_id'] ) {
			return self::error( 'unexpected_page_change' );
		}
		$snapshot = $this->snapshot( $post );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		if ( false === $wpdb->insert( $table, array( 'request_key' => $key, 'body_hash' => $digest, 'page_id' => $id, 'planned_url' => $snapshot['planned_url'] ) ) ) {
			return self::error( 'request_storage_failed', 503 );
		}
		return array( 'id' => $id, 'planned_url' => $snapshot['planned_url'], 'status' => 'draft', 'replayed' => false );
	}

	private function review_or_publish( int $id, string $op, array $body, array $token ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post || 'page' !== $post->post_type || 'draft' !== $post->post_status || '' !== $post->post_password || ! current_user_can( 'edit_post', $id ) ) {
			return self::error( 'draft_required' );
		}
		$snapshot = $this->snapshot( $post, true );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		if ( $this->collision( $post->post_name, (int) $post->post_parent, $id ) ) {
			return self::error( 'slug_conflict' );
		}
		if ( 'review' === $op ) {
			$expires = time() + 900;
			return array_merge( $snapshot, array( 'confirmation' => $this->receipt( $snapshot, $token['id'], $expires ), 'expires_at' => gmdate( 'Y-m-d\TH:i:s\Z', $expires ) ) );
		}
		if ( true !== $body['confirmed'] || ! is_string( $body['confirmation'] ) || ! preg_match( '/\A([0-9]{10})\.[a-f0-9]{64}\z/', $body['confirmation'], $match ) ) {
			return self::error( 'confirmation_required', 400 );
		}
		if ( (int) $match[1] < time() || ! hash_equals( $this->receipt( $snapshot, $token['id'], (int) $match[1] ), $body['confirmation'] ) ) {
			return self::error( 'review_required' );
		}
		$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
		clean_post_cache( $id );
		$published = get_post( $id );
		if ( is_wp_error( $result ) || ! $published || 'publish' !== $published->post_status || get_permalink( $published ) !== $snapshot['planned_url'] || $published->post_content !== $snapshot['content'] || $published->post_title !== $snapshot['title'] ) {
			return self::error( 'publish_mismatch' );
		}
		return array( 'id' => $id, 'url' => get_permalink( $published ), 'status' => 'publish' );
	}
}
