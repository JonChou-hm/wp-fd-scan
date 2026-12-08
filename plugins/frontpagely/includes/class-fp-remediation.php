<?php
/**
 * Reversible fix application for Frontpagely action items.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A sanitized remediation failure that can safely cross the REST boundary. */
class FRONTPAGELY_Remediation_Exception extends Exception {
	/** @var int */
	public $status;
	/** @var string */
	public $error_code;
	/** @var array */
	public $data;

	/**
	 * @param int    $status HTTP status.
	 * @param string $error_code Stable public code.
	 * @param string $message Safe public message.
	 * @param array  $data Optional response fields.
	 */
	public function __construct( $status, $error_code, $message, array $data = array() ) {
		$this->status     = (int) $status;
		$this->error_code = sanitize_key( $error_code );
		$this->data       = $data;
		parent::__construct( $message );
	}
}

class FRONTPAGELY_Remediation {

	/** Supported `/apply/{kind}` route names. */
	const KINDS = array( 'meta', 'canonical', 'schema', 'redirect', 'alt', 'llms', 'sitemap', 'robots' );

	/** Apply requests per minute per site key, in addition to the adapter IP cap. */
	const RATE_LIMIT = 60;

	/**
	 * Create or migrate the durable apply/revert ledger.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = frontpagely_table( 'apply_log' );
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			kind VARCHAR(20) NOT NULL,
			post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			target_url TEXT NULL,
			action_item_id VARCHAR(191) NOT NULL,
			before_json LONGTEXT NULL,
			after_json LONGTEXT NULL,
			revert_token VARCHAR(191) NULL,
			result VARCHAR(24) NOT NULL DEFAULT 'applied',
			actor VARCHAR(40) NOT NULL DEFAULT 'generator',
			revision_id VARCHAR(64) NOT NULL DEFAULT '',
			response_json LONGTEXT NULL,
			created_at BIGINT UNSIGNED NOT NULL,
			reverted_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY action_item_id (action_item_id),
			UNIQUE KEY revert_token (revert_token),
			KEY created_at (created_at),
			KEY post_id (post_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/** Register the REST surface. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/** Register apply and revert routes under the existing adapter namespace. */
	public static function register_routes() {
		$auth = array( 'FRONTPAGELY_Auth', 'verify_bearer' );
		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/apply/revert',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_revert' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/apply/(?P<kind>meta|canonical|schema|redirect|alt|llms|sitemap|robots)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_apply' ),
				'permission_callback' => $auth,
			)
		);
	}

	/**
	 * POST /apply/{kind}.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function rest_apply( $request ) {
		if ( ! self::rate_ok( $request ) ) {
			return self::failure( 429, 'apply_rate_limited', __( 'Too many apply requests.', 'frontpagely' ) );
		}

		$kind = sanitize_key( (string) $request->get_param( 'kind' ) );
		if ( ! self::kind_permitted( $kind ) ) {
			return self::failure( 403, 'apply_not_permitted', __( 'This fix kind is not permitted by the site owner.', 'frontpagely' ) );
		}

		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();
		$dry  = ! empty( $body['dry_run'] );
		$idem = self::idempotency_key( $request );
		if ( ! $dry && '' === $idem ) {
			return self::failure( 400, 'idempotency_key_required', __( 'Idempotency-Key is required for an apply.', 'frontpagely' ) );
		}

		$locked         = false;
		$resource_locked = false;
		$resource_key    = '';
		if ( ! $dry ) {
			$locked = FRONTPAGELY_Auth::idem_lock( 'apply:' . $idem );
			if ( ! $locked ) {
				return self::failure( 503, 'apply_busy', __( 'This fix is already being applied.', 'frontpagely' ) );
			}
		}

		try {
			if ( ! $dry ) {
				$prior = self::find_by_action_item( $idem );
				if ( $prior ) {
					if ( $kind !== $prior['kind'] ) {
						return self::failure( 422, 'idempotency_conflict', __( 'That idempotency key belongs to a different fix kind.', 'frontpagely' ) );
					}
					if ( 'reverted' === $prior['result'] ) {
						return self::failure( 410, 'idempotency_reverted', __( 'That apply was already reverted. Retry with a new attempt key.', 'frontpagely' ) );
					}
					return self::response( self::decode( $prior['response_json'] ), 200, $prior['revision_id'] );
				}
			}

			$target  = isset( $body['target'] ) && is_array( $body['target'] ) ? $body['target'] : array();
			$payload = isset( $body['payload'] ) && is_array( $body['payload'] ) ? $body['payload'] : array();
			$force   = ! empty( $body['force'] );
			if ( ! $dry ) {
				$resource_key     = self::resource_lock_key( $kind, $target, $payload );
				$resource_locked  = FRONTPAGELY_Auth::idem_lock( $resource_key );
				if ( ! $resource_locked ) {
					return self::failure( 503, 'target_busy', __( 'Another fix is changing this target.', 'frontpagely' ) );
				}
			}
			$plan    = self::attach_runtime_state( $kind, self::build_plan( $kind, $target, $payload ) );
			$post_id = (int) ( $plan['post_id'] ?? 0 );
			$current_revision = $post_id > 0
				? FRONTPAGELY_Content::revision_id( $post_id )
				: (string) FRONTPAGELY_Settings::get( 'site_revision_id', '' );

			$if_match = FRONTPAGELY_Auth::normalize_if_match( (string) $request->get_header( 'if-match' ) );
			if ( '' !== $if_match && '*' !== $if_match && $if_match !== $current_revision ) {
				return new WP_REST_Response( null, 412 );
			}

			if ( $post_id > 0 && ! $dry && ! $force && FRONTPAGELY_Content::is_tracked( $post_id ) && 'operator' === FRONTPAGELY_Content::last_editor( $post_id ) ) {
				return self::failure(
					409,
					'human_edited',
					__( 'The target was edited by a person after Frontpagely last changed it.', 'frontpagely' ),
					array(
						'before' => $plan['before'],
						'after'  => $plan['after'],
						'diff'   => array( 'before' => $plan['before'], 'after' => $plan['after'] ),
					)
				);
			}

			$changed = ! empty( $plan['always_apply'] ) || wp_json_encode( $plan['state_before'] ) !== wp_json_encode( $plan['state_after'] );
			if ( $dry ) {
				return self::response(
					array(
						'ok'           => true,
						'dry_run'      => true,
						'kind'         => $kind,
						'post_id'      => $post_id ?: null,
						'changed'      => $changed,
						'before'       => $plan['before'],
						'after'        => $plan['after'],
						'revision_id'  => $current_revision ?: null,
						'revert_token' => null,
						'verify'       => $plan['verify'],
					),
					200,
					$current_revision
				);
			}

			if ( $changed ) {
				self::perform( $kind, $plan );
			}
			// Every real receipt gets a revision, including an idempotent no-op.
			if ( $post_id > 0 ) {
				FRONTPAGELY_Content::mark_remediation_target( $post_id );
				$current_revision = FRONTPAGELY_Content::bump_remediation_revision( $post_id );
			} else {
				$current_revision = self::bump_site_revision();
			}

			$token    = 'rv_' . self::base64url( random_bytes( 24 ) );
			$response = array(
				'ok'           => true,
				'kind'         => $kind,
				'post_id'      => $post_id ?: null,
				'changed'      => $changed,
				'before'       => $plan['before'],
				'after'        => $plan['after'],
				'revision_id'  => $current_revision ?: null,
				'revert_token' => $token,
				'verify'       => $plan['verify'],
			);

			$log_id = self::record_apply( $kind, $post_id, $target, $idem, $plan, $token, $changed ? 'applied' : 'noop', $current_revision, $response );
			if ( ! $log_id ) {
				if ( $changed ) {
					self::restore( $kind, $post_id, $plan['state_before'] );
				}
				throw new FRONTPAGELY_Remediation_Exception( 500, 'apply_log_failed', esc_html__( 'The fix could not be recorded and was rolled back.', 'frontpagely' ) );
			}

			FRONTPAGELY_Logger::log(
				'remediation.apply',
				array(
					'object_type' => $kind,
					'object_id'   => (string) ( $post_id ?: $log_id ),
					'actor'       => 'generator',
					'detail'      => array( 'action_item_id' => $idem, 'changed' => $changed ),
				)
			);
			return self::response( $response, 200, $current_revision );
		} catch ( FRONTPAGELY_Remediation_Exception $e ) {
			return self::failure( $e->status, $e->error_code, $e->getMessage(), $e->data );
		} finally {
			if ( $resource_locked ) {
				FRONTPAGELY_Auth::idem_unlock( $resource_key );
			}
			if ( $locked ) {
				FRONTPAGELY_Auth::idem_unlock( 'apply:' . $idem );
			}
		}
	}

	/**
	 * POST /apply/revert.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function rest_revert( $request ) {
		if ( ! self::rate_ok( $request ) ) {
			return self::failure( 429, 'apply_rate_limited', __( 'Too many apply requests.', 'frontpagely' ) );
		}
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$token = sanitize_text_field( (string) ( $body['revert_token'] ?? '' ) );
		$result = self::revert_token( $token, false, 'generator' );
		return self::response( $result, (int) ( $result['_status'] ?? 200 ), (string) ( $result['revision_id'] ?? '' ) );
	}

	/**
	 * Restore a logged apply. Used by both REST and the nonce-protected admin UI.
	 *
	 * @param string $token Rollback token.
	 * @param bool   $force Whether to override a post-apply human edit.
	 * @param string $actor generator|operator.
	 * @return array
	 */
	public static function revert_token( $token, $force = false, $actor = 'generator' ) {
		$token = trim( (string) $token );
		if ( '' === $token ) {
			return array( 'ok' => false, 'code' => 'revert_token_required', '_status' => 400 );
		}
		$locked          = FRONTPAGELY_Auth::idem_lock( 'revert:' . $token );
		$resource_locked = false;
		$resource_key    = '';
		if ( ! $locked ) {
			return array( 'ok' => false, 'code' => 'revert_busy', '_status' => 409 );
		}

		try {
			$row = self::find_by_revert_token( $token );
			if ( ! $row ) {
				return array( 'ok' => false, 'code' => 'revert_not_found', '_status' => 404 );
			}
			$post_id = (int) $row['post_id'];
			$resource_key = self::row_resource_lock_key( $row );
			$resource_locked = FRONTPAGELY_Auth::idem_lock( $resource_key );
			if ( ! $resource_locked ) {
				return array( 'ok' => false, 'code' => 'target_busy', '_status' => 503 );
			}
			$current = $post_id > 0 ? FRONTPAGELY_Content::revision_id( $post_id ) : (string) FRONTPAGELY_Settings::get( 'site_revision_id', '' );
			if ( 'reverted' === $row['result'] ) {
				return array( 'ok' => true, 'changed' => false, 'kind' => $row['kind'], 'post_id' => $post_id ?: null, 'revision_id' => $current ?: null, '_status' => 200 );
			}
			if ( ! $force && '' !== (string) $row['revision_id'] && $current !== $row['revision_id'] ) {
				return array( 'ok' => false, 'code' => 'human_edited', 'message' => __( 'The target changed after the fix was applied.', 'frontpagely' ), '_status' => 409 );
			}

			$before = self::preserve_later_runtime_state( $row, self::decode( $row['before_json'] ) );
			self::restore( $row['kind'], $post_id, $before );
			$revision = $post_id > 0 ? FRONTPAGELY_Content::bump_remediation_revision( $post_id ) : self::bump_site_revision();
			self::mark_reverted( (int) $row['id'] );
			self::record_revert( $row, $actor, $revision );
			FRONTPAGELY_Logger::log(
				'remediation.revert',
				array(
					'object_type' => $row['kind'],
					'object_id'   => (string) ( $post_id ?: $row['id'] ),
					'actor'       => $actor,
					'reverted'    => true,
					'detail'      => array( 'apply_log_id' => (int) $row['id'] ),
				)
			);
			return array( 'ok' => true, 'changed' => true, 'kind' => $row['kind'], 'post_id' => $post_id ?: null, 'revision_id' => $revision, '_status' => 200 );
		} catch ( FRONTPAGELY_Remediation_Exception $e ) {
			return array_merge( array( 'ok' => false, 'code' => $e->error_code, 'message' => $e->getMessage(), '_status' => $e->status ), $e->data );
		} finally {
			if ( $resource_locked ) {
				FRONTPAGELY_Auth::idem_unlock( $resource_key );
			}
			FRONTPAGELY_Auth::idem_unlock( 'revert:' . $token );
		}
	}

	/**
	 * Recent apply/revert rows for the settings page.
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public static function entries( $limit = 50 ) {
		global $wpdb;
		$limit = max( 1, min( 200, (int) $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', frontpagely_table( 'apply_log' ), $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Detect whether Yoast/Rank Math already stores the exact schema type.
	 * This intentionally checks only their schema-prefixed metadata; unrelated
	 * text containing a type name must not suppress our block.
	 *
	 * @param int    $post_id Post id (0 for site-wide).
	 * @param string $schema_type Schema.org type.
	 * @return bool
	 */
	public static function seo_plugin_has_schema_type( $post_id, $schema_type ) {
		if ( ! $post_id || '' === $schema_type || null === FRONTPAGELY_SEO::detect_seo_plugin() ) {
			return false;
		}
		foreach ( (array) get_post_meta( (int) $post_id ) as $key => $values ) {
			if ( 0 !== strpos( $key, '_yoast_wpseo_schema_' ) && 0 !== strpos( $key, 'rank_math_schema_' ) ) {
				continue;
			}
			$encoded = wp_json_encode( $values );
			if ( false !== stripos( (string) $encoded, '"@type":"' . $schema_type . '"' ) || false !== stripos( (string) $encoded, '"@type";s:' . strlen( $schema_type ) . ':"' . $schema_type . '"' ) ) {
				return true;
			}
		}
		return (bool) apply_filters( 'frontpagely_seo_plugin_has_schema_type', false, (int) $post_id, $schema_type );
	}

	// --------------------------------------------------------------- planning

	/**
	 * Build a side-effect-free before/after plan.
	 *
	 * @param string $kind
	 * @param array  $target
	 * @param array  $payload
	 * @return array
	 * @throws FRONTPAGELY_Remediation_Exception Invalid target/payload.
	 */
	private static function build_plan( $kind, array $target, array $payload ) {
		switch ( $kind ) {
			case 'meta':
				return self::plan_meta( $target, $payload );
			case 'canonical':
				return self::plan_canonical( $target, $payload );
			case 'schema':
				return self::plan_schema( $target, $payload );
			case 'redirect':
				return self::plan_redirect( $target, $payload );
			case 'alt':
				return self::plan_alt( $target, $payload );
			case 'llms':
				return self::plan_llms( $target, $payload );
			case 'sitemap':
				return self::plan_sitemap( $target, $payload );
			case 'robots':
				return self::plan_robots( $target, $payload );
			default:
				throw new FRONTPAGELY_Remediation_Exception( 400, 'unsupported_kind', esc_html__( 'Unsupported fix kind.', 'frontpagely' ) );
		}
	}

	/** Plan title/meta/OpenGraph fields. */
	private static function plan_meta( array $target, array $payload ) {
		$post_id = self::require_post( $target );
		$allowed = array( 'title', 'meta_description', 'og_title', 'og_description' );
		$fields  = array_intersect( $allowed, array_keys( $payload ) );
		if ( empty( $fields ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, 'invalid_meta_payload', esc_html__( 'At least one supported meta field is required.', 'frontpagely' ) );
		}

		$keys = self::seo_meta_keys();
		$before = array();
		$after  = array();
		$meta_keys = array();
		if ( in_array( 'title', $fields, true ) ) {
			$key = $keys['title'];
			$meta_keys[] = $key;
			$stored = (string) get_post_meta( $post_id, $key, true );
			$before['title'] = '' !== $stored ? $stored : (string) get_post_field( 'post_title', $post_id );
			$after['title']  = sanitize_text_field( (string) $payload['title'] );
			if ( '' === $after['title'] ) {
				throw new FRONTPAGELY_Remediation_Exception( 422, 'invalid_title', esc_html__( 'Title cannot be empty.', 'frontpagely' ) );
			}
		}
		foreach ( array( 'meta_description', 'og_title', 'og_description' ) as $field ) {
			if ( ! in_array( $field, $fields, true ) ) {
				continue;
			}
			$key = $keys[ $field ];
			$meta_keys[] = $key;
			$before[ $field ] = (string) get_post_meta( $post_id, $key, true );
			$after[ $field ]  = 'meta_description' === $field || 'og_description' === $field
				? sanitize_textarea_field( (string) $payload[ $field ] )
				: sanitize_text_field( (string) $payload[ $field ] );
		}

		$state_before = array( 'meta' => self::meta_state( $post_id, $meta_keys ) );
		$state_after  = $state_before;
		foreach ( $after as $field => $value ) {
			$state_after['meta'][ $keys[ $field ] ] = array( 'exists' => true, 'value' => $value );
		}
		$primary = array_key_first( $after );
		return self::plan( $post_id, $before, $after, array( 'field' => $primary, 'expected' => $after[ $primary ] ), $state_before, $state_after );
	}

	/** Plan a canonical update. */
	private static function plan_canonical( array $target, array $payload ) {
		$post_id = self::require_post( $target );
		$url     = esc_url_raw( (string) ( $payload['canonical_url'] ?? '' ) );
		if ( ! self::local_http_url( $url ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, 'invalid_canonical', esc_html__( 'Canonical URL must be an HTTP URL on this site.', 'frontpagely' ) );
		}
		$key    = self::seo_meta_keys()['canonical'];
		$before = array( 'canonical' => (string) get_post_meta( $post_id, $key, true ) );
		$after  = array( 'canonical' => $url );
		$sb     = array( 'meta' => self::meta_state( $post_id, array( $key ) ) );
		$sa     = $sb;
		$sa['meta'][ $key ] = array( 'exists' => true, 'value' => $url );
		return self::plan( $post_id, $before, $after, array( 'field' => 'canonical', 'expected' => $url ), $sb, $sa );
	}

	/** Plan validated JSON-LD, per-post or site-wide. */
	private static function plan_schema( array $target, array $payload ) {
		$type = sanitize_text_field( (string) ( $payload['schema_type'] ?? '' ) );
		$json = $payload['jsonld'] ?? null;
		if ( is_string( $json ) ) {
			$json = json_decode( $json, true );
		}
		self::validate_schema( $type, $json );
		$encoded   = wp_json_encode( $json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$site_wide = in_array( $type, array( 'Organization', 'LocalBusiness' ), true );
		$post_id   = $site_wide ? 0 : self::require_post( $target );

		if ( $post_id && self::seo_plugin_has_schema_type( $post_id, $type ) ) {
			$visible = array( 'schema_type' => $type, 'jsonld' => $json );
			return self::plan( $post_id, $visible, $visible, array( 'field' => 'schema', 'schema_type' => $type ), array(), array() );
		}

		if ( $site_wide ) {
			$before = array(
				'schema_type' => (string) FRONTPAGELY_Settings::get( 'site_schema_type', '' ),
				'jsonld'      => self::decode_json_value( FRONTPAGELY_Settings::get( 'site_schema_jsonld', '' ) ),
			);
			$after = array( 'schema_type' => $type, 'jsonld' => $json );
			$sb = array( 'settings' => array( 'site_schema_type' => $before['schema_type'], 'site_schema_jsonld' => (string) FRONTPAGELY_Settings::get( 'site_schema_jsonld', '' ) ) );
			$sa = array( 'settings' => array( 'site_schema_type' => $type, 'site_schema_jsonld' => $encoded ) );
			return self::plan( 0, $before, $after, array( 'field' => 'schema', 'schema_type' => $type ), $sb, $sa );
		}

		$keys   = array( FRONTPAGELY_META_SCHEMA, FRONTPAGELY_META_SCHEMA_TYPE );
		$before = array( 'schema_type' => (string) get_post_meta( $post_id, FRONTPAGELY_META_SCHEMA_TYPE, true ), 'jsonld' => self::decode_json_value( get_post_meta( $post_id, FRONTPAGELY_META_SCHEMA, true ) ) );
		$after  = array( 'schema_type' => $type, 'jsonld' => $json );
		$sb     = array( 'meta' => self::meta_state( $post_id, $keys ) );
		$sa     = $sb;
		$sa['meta'][ FRONTPAGELY_META_SCHEMA ]      = array( 'exists' => true, 'value' => $encoded );
		$sa['meta'][ FRONTPAGELY_META_SCHEMA_TYPE ] = array( 'exists' => true, 'value' => $type );
		return self::plan( $post_id, $before, $after, array( 'field' => 'schema', 'schema_type' => $type ), $sb, $sa );
	}

	/** Plan a loop-guarded managed redirect. */
	private static function plan_redirect( array $target, array $payload ) {
		$prepared = FRONTPAGELY_SEO::prepare_redirect(
			(string) ( $payload['from'] ?? $target['url'] ?? '' ),
			(string) ( $payload['to'] ?? '' ),
			(int) ( $payload['code'] ?? 301 ),
			! empty( $payload['resolve_chain'] )
		);
		if ( is_wp_error( $prepared ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, esc_html( $prepared->get_error_code() ), esc_html( $prepared->get_error_message() ) );
		}
		$current = FRONTPAGELY_SEO::get_redirect( $prepared['from'] );
		$before  = $current ? array( 'from' => $current['from'], 'to' => $current['to'], 'code' => (int) $current['code'] ) : null;
		$after   = $prepared;
		return self::plan( 0, $before, $after, array( 'field' => 'redirect', 'from' => $prepared['from'], 'to' => $prepared['to'], 'status' => $prepared['code'] ), array( 'redirect' => $current, 'from' => $prepared['from'] ), array( 'redirect' => $prepared, 'from' => $prepared['from'] ) );
	}

	/** Plan image-alt changes for an attachment or inline image. */
	private static function plan_alt( array $target, array $payload ) {
		$post_id = self::resolve_post( $target );
		if ( ! $post_id && ! empty( $payload['post_id'] ) ) {
			$post_id = self::resolve_post( array( 'post_id' => (int) $payload['post_id'] ) );
		}

		$rules = array();
		if ( ! empty( $payload['alts'] ) && is_array( $payload['alts'] ) ) {
			foreach ( $payload['alts'] as $rule ) {
				if ( is_array( $rule ) && ! empty( $rule['src'] ) && array_key_exists( 'alt', $rule ) ) {
					$rules[] = array( 'src' => esc_url_raw( $rule['src'] ), 'alt' => sanitize_text_field( (string) $rule['alt'] ) );
				}
			}
		}
		$single_alt = array_key_exists( 'alt', $payload ) ? sanitize_text_field( (string) $payload['alt'] ) : '';
		$attachment_id = (int) ( $payload['attachment_id'] ?? 0 );
		if ( ! $attachment_id && ! empty( $payload['image_url'] ) ) {
			$attachment_id = (int) attachment_url_to_postid( esc_url_raw( $payload['image_url'] ) );
		}
		if ( ! $attachment_id && $post_id && empty( $rules ) ) {
			$attachment_id = (int) get_post_thumbnail_id( $post_id );
		}

		$attachment_alts = array();
		if ( $attachment_id > 0 ) {
			$attachment = get_post( $attachment_id );
			if ( ! $attachment || 'attachment' !== $attachment->post_type || 0 !== strpos( (string) $attachment->post_mime_type, 'image/' ) || '' === $single_alt ) {
				throw new FRONTPAGELY_Remediation_Exception( 422, 'invalid_alt_target', esc_html__( 'A valid image attachment and alt text are required.', 'frontpagely' ) );
			}
			if ( ! $post_id ) {
				$post_id = (int) ( $attachment->post_parent ?: $attachment_id );
			}
			$attachment_alts[ $attachment_id ] = array(
				'before' => self::meta_value_state( $attachment_id, '_wp_attachment_image_alt' ),
				'after'  => array( 'exists' => true, 'value' => $single_alt ),
			);
		}

		$content_before = $post_id ? (string) get_post_field( 'post_content', $post_id ) : '';
		$content_after  = $content_before;
		$inline_changes = array();
		if ( $post_id && ( ! empty( $rules ) || ( ! $attachment_id && '' !== $single_alt ) ) ) {
			$rewritten      = self::rewrite_image_alts( $content_before, $rules, $single_alt );
			$content_after  = $rewritten['content'];
			$inline_changes = $rewritten['changes'];
			foreach ( $inline_changes as $change ) {
				$aid = (int) attachment_url_to_postid( $change['src'] );
				if ( $aid > 0 && ! isset( $attachment_alts[ $aid ] ) ) {
					$attachment_alts[ $aid ] = array( 'before' => self::meta_value_state( $aid, '_wp_attachment_image_alt' ), 'after' => array( 'exists' => true, 'value' => $change['after'] ) );
				}
			}
		}
		if ( empty( $attachment_alts ) && empty( $inline_changes ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, 'alt_target_not_found', esc_html__( 'No matching image was found on the target.', 'frontpagely' ) );
		}

		$before = array( 'images' => array() );
		$after  = array( 'images' => array() );
		foreach ( $attachment_alts as $aid => $states ) {
			$src = (string) wp_get_attachment_url( $aid );
			$before['images'][] = array( 'attachment_id' => (int) $aid, 'src' => $src, 'alt' => $states['before']['value'] );
			$after['images'][]  = array( 'attachment_id' => (int) $aid, 'src' => $src, 'alt' => $states['after']['value'] );
		}
		foreach ( $inline_changes as $change ) {
			$before['images'][] = array( 'src' => $change['src'], 'alt' => $change['before'] );
			$after['images'][]  = array( 'src' => $change['src'], 'alt' => $change['after'] );
		}
		$sb = array( 'attachment_alts' => array(), 'post_content' => $content_before );
		$sa = array( 'attachment_alts' => array(), 'post_content' => $content_after );
		foreach ( $attachment_alts as $aid => $states ) {
			$sb['attachment_alts'][ (string) $aid ] = $states['before'];
			$sa['attachment_alts'][ (string) $aid ] = $states['after'];
		}
		return self::plan( $post_id, $before, $after, array( 'field' => 'alt', 'images' => $after['images'] ), $sb, $sa );
	}

	/** Plan llms.txt enablement/content refresh. */
	private static function plan_llms( array $target, array $payload ) {
		$before_entries = (array) FRONTPAGELY_Settings::get( 'llms_entries', array() );
		$after_entries  = array_key_exists( 'entries', $payload ) ? self::sanitize_llms_entries( $payload['entries'] ) : $before_entries;
		$before = array( 'enabled' => FRONTPAGELY_Settings::feature_enabled( 'llms_txt' ), 'entries' => $before_entries );
		$after  = array( 'enabled' => true, 'entries' => $after_entries );
		$sb = array( 'settings' => array( 'features' => FRONTPAGELY_Settings::get( 'features', array() ), 'llms_entries' => $before_entries ) );
		$features = (array) FRONTPAGELY_Settings::get( 'features', array() );
		$features['llms_txt'] = true;
		$sa = array( 'settings' => array( 'features' => $features, 'llms_entries' => $after_entries ) );
		$plan = self::plan( 0, $before, $after, array( 'field' => 'llms', 'url' => home_url( '/llms.txt' ) ), $sb, $sa );
		$plan['always_apply'] = ! array_key_exists( 'regenerate', $payload ) || ! empty( $payload['regenerate'] );
		return $plan;
	}

	/** Plan sitemap enablement and optional IndexNow URLs. */
	private static function plan_sitemap( array $target, array $payload ) {
		$before_urls = (array) FRONTPAGELY_Settings::get( 'sitemap_urls', array() );
		$urls = array_key_exists( 'urls', $payload ) ? self::local_urls( (array) $payload['urls'] ) : $before_urls;
		if ( empty( $urls ) && ! empty( $target['url'] ) && self::local_http_url( $target['url'] ) ) {
			$urls[] = esc_url_raw( $target['url'] );
		}
		$urls = array_values( array_unique( array_merge( $before_urls, $urls ) ) );
		$before = array( 'enabled' => FRONTPAGELY_Settings::feature_enabled( 'sitemap' ), 'urls' => $before_urls );
		$after  = array( 'enabled' => true, 'urls' => $urls, 'ping' => ! empty( $payload['ping'] ) );
		$sb = array( 'settings' => array( 'features' => FRONTPAGELY_Settings::get( 'features', array() ), 'sitemap_urls' => $before_urls ) );
		$features = (array) FRONTPAGELY_Settings::get( 'features', array() );
		$features['sitemap'] = true;
		$sa = array( 'settings' => array( 'features' => $features, 'sitemap_urls' => $urls ), 'ping_urls' => ! empty( $payload['ping'] ) ? $urls : array() );
		$plan = self::plan( 0, $before, $after, array( 'field' => 'sitemap', 'url' => home_url( '/sitemap.xml' ) ), $sb, $sa );
		$plan['always_apply'] = ! empty( $payload['ping'] );
		return $plan;
	}

	/** Plan the additive robots.txt patch. */
	private static function plan_robots( array $target, array $payload ) {
		$old_ref     = (bool) FRONTPAGELY_Settings::get( 'robots_sitemap_ref', false );
		$old_unblock = (array) FRONTPAGELY_Settings::get( 'robots_unblock_paths', array() );
		$new_ref     = $old_ref || ! empty( $payload['ensure_sitemap_ref'] );
		$new_unblock = array_values( array_unique( array_merge( $old_unblock, self::sanitize_paths( (array) ( $payload['unblock_paths'] ?? array() ) ) ) ) );
		$current_txt = self::current_robots_text();
		$after_txt   = FRONTPAGELY_SEO::patch_robots( $current_txt, $new_ref, $new_unblock );
		$before = array( 'text' => $current_txt, 'ensure_sitemap_ref' => $old_ref, 'unblock_paths' => $old_unblock );
		$after  = array( 'text' => $after_txt, 'ensure_sitemap_ref' => $new_ref, 'unblock_paths' => $new_unblock );
		$sb = array( 'settings' => array( 'robots_sitemap_ref' => $old_ref, 'robots_unblock_paths' => $old_unblock ) );
		$sa = array( 'settings' => array( 'robots_sitemap_ref' => $new_ref, 'robots_unblock_paths' => $new_unblock ) );
		return self::plan( 0, $before, $after, array( 'field' => 'robots', 'url' => home_url( '/robots.txt' ) ), $sb, $sa );
	}

	/** Uniform plan shape. */
	private static function plan( $post_id, $before, $after, $verify, $state_before, $state_after ) {
		return array(
			'post_id'     => (int) $post_id,
			'before'      => $before,
			'after'       => $after,
			'verify'      => $verify,
			'state_before'=> $state_before,
			'state_after' => $state_after,
		);
	}

	/**
	 * Include renderer/runtime feature state in the rollback snapshot. A value
	 * change is not live until its owning feature is enabled, so this also makes
	 * dry-run `changed` truthful when the stored field already matches.
	 */
	private static function attach_runtime_state( $kind, array $plan ) {
		$map = array( 'meta' => 'meta', 'canonical' => 'meta', 'schema' => 'schema', 'redirect' => 'redirects' );
		if ( ! isset( $map[ $kind ] ) ) {
			return $plan;
		}
		$features_before = (array) FRONTPAGELY_Settings::get( 'features', array() );
		$features_after  = $features_before;
		$features_after[ $map[ $kind ] ] = true;
		$plan['state_before']['settings']['features'] = $features_before;
		$plan['state_after']['settings']['features']  = $features_after;
		return $plan;
	}

	// ------------------------------------------------------- mutate / restore

	/** Perform the planned write. */
	private static function perform( $kind, array $plan ) {
		$post_id = (int) $plan['post_id'];
		$state   = $plan['state_after'];
		if ( in_array( $kind, array( 'meta', 'canonical', 'schema', 'alt' ), true ) && $post_id > 0 ) {
			self::apply_post_state( $post_id, $state );
			if ( isset( $state['settings'] ) ) {
				FRONTPAGELY_Settings::update( $state['settings'] );
			}
			return;
		}
		if ( 'schema' === $kind && isset( $state['settings'] ) ) {
			FRONTPAGELY_Settings::update( $state['settings'] );
			return;
		}
		if ( 'redirect' === $kind ) {
			$r = $state['redirect'];
			$res = FRONTPAGELY_SEO::add_redirect( $r['from'], $r['to'], $r['code'] );
			if ( is_wp_error( $res ) ) {
				throw new FRONTPAGELY_Remediation_Exception( 422, esc_html( $res->get_error_code() ), esc_html( $res->get_error_message() ) );
			}
			if ( isset( $state['settings'] ) ) {
				FRONTPAGELY_Settings::update( $state['settings'] );
			}
			return;
		}
		if ( isset( $state['settings'] ) ) {
			FRONTPAGELY_Settings::update( $state['settings'] );
		}
		if ( 'llms' === $kind ) {
			FRONTPAGELY_SEO::regenerate_llms();
		}
		if ( 'sitemap' === $kind && ! empty( $state['ping_urls'] ) ) {
			FRONTPAGELY_SEO::index_now( $state['ping_urls'] );
		}
	}

	/** Restore an exact state snapshot. */
	private static function restore( $kind, $post_id, array $state ) {
		if ( 'redirect' === $kind ) {
			if ( ! FRONTPAGELY_SEO::restore_redirect( (string) ( $state['from'] ?? '' ), $state['redirect'] ?? null ) ) {
				throw new FRONTPAGELY_Remediation_Exception( 500, 'revert_failed', esc_html__( 'The redirect could not be restored.', 'frontpagely' ) );
			}
			if ( isset( $state['settings'] ) ) {
				FRONTPAGELY_Settings::update( $state['settings'] );
			}
			return;
		}
		if ( $post_id > 0 ) {
			self::apply_post_state( $post_id, $state );
			if ( isset( $state['settings'] ) ) {
				FRONTPAGELY_Settings::update( $state['settings'] );
			}
			return;
		}
		if ( isset( $state['settings'] ) && is_array( $state['settings'] ) ) {
			FRONTPAGELY_Settings::update( $state['settings'] );
			if ( 'llms' === $kind ) {
				FRONTPAGELY_SEO::regenerate_llms();
			}
			return;
		}
		throw new FRONTPAGELY_Remediation_Exception( 500, 'revert_state_invalid', esc_html__( 'The stored rollback state is invalid.', 'frontpagely' ) );
	}

	/** Apply post title/content/meta/attachment-alt values from a state snapshot. */
	private static function apply_post_state( $post_id, array $state ) {
		$postarr = array( 'ID' => (int) $post_id );
		if ( array_key_exists( 'post_title', $state ) ) {
			$postarr['post_title'] = (string) $state['post_title'];
		}
		if ( array_key_exists( 'post_content', $state ) ) {
			// This is either an already-stored trusted snapshot or HTML changed only
			// through WP_HTML_Tag_Processor. Re-sanitizing would make rollback lossy.
			$postarr['post_content'] = (string) $state['post_content'];
		}
		if ( count( $postarr ) > 1 ) {
			FRONTPAGELY_Content::begin_generator_write();
			try {
				$result = wp_update_post( wp_slash( $postarr ), true );
			} finally {
				FRONTPAGELY_Content::end_generator_write();
			}
			if ( is_wp_error( $result ) ) {
				throw new FRONTPAGELY_Remediation_Exception( 500, 'post_update_failed', esc_html__( 'The target post could not be updated.', 'frontpagely' ) );
			}
		}
		foreach ( (array) ( $state['meta'] ?? array() ) as $key => $value_state ) {
			self::apply_meta_value_state( $post_id, $key, $value_state );
		}
		foreach ( (array) ( $state['attachment_alts'] ?? array() ) as $attachment_id => $value_state ) {
			self::apply_meta_value_state( (int) $attachment_id, '_wp_attachment_image_alt', $value_state );
		}
	}

	// --------------------------------------------------------------- storage

	/** Record one successful/no-op apply. */
	private static function record_apply( $kind, $post_id, array $target, $idem, array $plan, $token, $result, $revision, array $response ) {
		global $wpdb;
		$ok = $wpdb->insert(
			frontpagely_table( 'apply_log' ),
			array(
				'kind'           => $kind,
				'post_id'        => (int) $post_id,
				'target_url'      => esc_url_raw( (string) ( $target['url'] ?? '' ) ),
				'action_item_id'  => $idem,
				'before_json'     => wp_json_encode( $plan['state_before'] ),
				'after_json'      => wp_json_encode( $plan['state_after'] ),
				'revert_token'    => $token,
				'result'          => $result,
				'actor'           => 'generator',
				'revision_id'     => (string) $revision,
				'response_json'   => wp_json_encode( $response ),
				'created_at'      => time(),
				'reverted_at'     => 0,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/** Record the revert as its own immutable audit row. */
	private static function record_revert( array $source, $actor, $revision ) {
		global $wpdb;
		$action_id = substr( (string) $source['action_item_id'], 0, 140 ) . ':revert:' . (string) $source['id'];
		$wpdb->insert(
			frontpagely_table( 'apply_log' ),
			array(
				'kind' => $source['kind'], 'post_id' => (int) $source['post_id'], 'target_url' => $source['target_url'],
				'action_item_id' => $action_id, 'before_json' => $source['after_json'], 'after_json' => $source['before_json'],
				'revert_token' => null, 'result' => 'revert', 'actor' => $actor, 'revision_id' => $revision,
				'response_json' => null, 'created_at' => time(), 'reverted_at' => 0,
			)
		);
	}

	/** Mark the source apply reverted. */
	private static function mark_reverted( $id ) {
		global $wpdb;
		$wpdb->update( frontpagely_table( 'apply_log' ), array( 'result' => 'reverted', 'reverted_at' => time() ), array( 'id' => (int) $id ), array( '%s', '%d' ), array( '%d' ) );
	}

	/** Find an apply by Frontpagely attempt key. */
	private static function find_by_action_item( $idem ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE action_item_id = %s LIMIT 1', frontpagely_table( 'apply_log' ), $idem ), ARRAY_A );
	}

	/** Find an apply by rollback token. */
	private static function find_by_revert_token( $token ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE revert_token = %s LIMIT 1', frontpagely_table( 'apply_log' ), $token ), ARRAY_A );
	}

	// --------------------------------------------------------------- helpers

	/** Resolve a post and fail when the target is absent/non-local. */
	private static function require_post( array $target ) {
		$post_id = self::resolve_post( $target );
		if ( ! $post_id ) {
			throw new FRONTPAGELY_Remediation_Exception( 404, 'target_not_found', esc_html__( 'The target post was not found on this site.', 'frontpagely' ) );
		}
		return $post_id;
	}

	/** Resolve explicit id or local URL to a real, non-revision post. */
	private static function resolve_post( array $target ) {
		$post_id = (int) ( $target['post_id'] ?? 0 );
		if ( ! $post_id && ! empty( $target['url'] ) ) {
			$url = esc_url_raw( (string) $target['url'] );
			if ( ! self::local_http_url( $url ) ) {
				return 0;
			}
			$post_id = (int) url_to_postid( $url );
			if ( ! $post_id && untrailingslashit( $url ) === untrailingslashit( home_url() ) ) {
				$post_id = (int) get_option( 'page_on_front', 0 );
			}
		}
		$post = $post_id ? get_post( $post_id ) : null;
		return $post && ! in_array( $post->post_type, array( 'revision', 'attachment' ), true ) ? (int) $post->ID : 0;
	}

	/** SEO-plugin-aware storage keys for page tags. */
	private static function seo_meta_keys() {
		$plugin = FRONTPAGELY_SEO::detect_seo_plugin();
		if ( 'yoast' === $plugin ) {
			return array(
				'title' => '_yoast_wpseo_title',
				'meta_description' => '_yoast_wpseo_metadesc', 'og_title' => '_yoast_wpseo_opengraph-title',
				'og_description' => '_yoast_wpseo_opengraph-description', 'canonical' => '_yoast_wpseo_canonical',
			);
		}
		if ( 'rankmath' === $plugin ) {
			return array(
				'title' => 'rank_math_title',
				'meta_description' => 'rank_math_description', 'og_title' => 'rank_math_facebook_title',
				'og_description' => 'rank_math_facebook_description', 'canonical' => 'rank_math_canonical_url',
			);
		}
		return array(
			'title' => FRONTPAGELY_META_TITLE,
			'meta_description' => FRONTPAGELY_META_META_DESC, 'og_title' => FRONTPAGELY_META_OG_TITLE,
			'og_description' => FRONTPAGELY_META_OG_DESC, 'canonical' => FRONTPAGELY_META_CANONICAL,
		);
	}

	/** Capture exact existence + value for post meta rollback. */
	private static function meta_state( $post_id, array $keys ) {
		$out = array();
		foreach ( array_unique( $keys ) as $key ) {
			$out[ $key ] = self::meta_value_state( $post_id, $key );
		}
		return $out;
	}

	/** Capture one meta value. */
	private static function meta_value_state( $post_id, $key ) {
		return array(
			'exists' => metadata_exists( 'post', (int) $post_id, $key ),
			'value'  => get_post_meta( (int) $post_id, $key, true ),
		);
	}

	/** Restore/update one meta value. */
	private static function apply_meta_value_state( $post_id, $key, $state ) {
		if ( ! is_array( $state ) || empty( $state['exists'] ) ) {
			delete_post_meta( (int) $post_id, $key );
			return;
		}
		update_post_meta( (int) $post_id, $key, $state['value'] ?? '' );
	}

	/** Rewrite matching inline image tags with WP's HTML processor. */
	private static function rewrite_image_alts( $content, array $rules, $fallback_alt ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 500, 'html_processor_unavailable', esc_html__( 'This WordPress version cannot safely edit inline image attributes.', 'frontpagely' ) );
		}
		$p       = new WP_HTML_Tag_Processor( (string) $content );
		$changes = array();
		$used_fallback = false;
		while ( $p->next_tag( 'img' ) ) {
			$src = (string) $p->get_attribute( 'src' );
			$alt = null;
			foreach ( $rules as $rule ) {
				if ( self::same_image_url( $src, $rule['src'] ) ) {
					$alt = $rule['alt'];
					break;
				}
			}
			if ( null === $alt && empty( $rules ) && ! $used_fallback ) {
				$alt = $fallback_alt;
				$used_fallback = true;
			}
			if ( null === $alt ) {
				continue;
			}
			$before = (string) $p->get_attribute( 'alt' );
			if ( $before !== $alt ) {
				$p->set_attribute( 'alt', $alt );
				$changes[] = array( 'src' => $src, 'before' => $before, 'after' => $alt );
			}
		}
		return array( 'content' => $p->get_updated_html(), 'changes' => $changes );
	}

	/** Compare image URLs without query strings/fragments. */
	private static function same_image_url( $a, $b ) {
		$a = strtok( html_entity_decode( (string) $a, ENT_QUOTES, 'UTF-8' ), '?#' );
		$b = strtok( html_entity_decode( (string) $b, ENT_QUOTES, 'UTF-8' ), '?#' );
		return untrailingslashit( $a ) === untrailingslashit( $b );
	}

	/** Validate the supported schema types and their minimum required fields. */
	private static function validate_schema( $type, $json ) {
		$required = array(
			'Article' => array( 'headline', 'mainEntityOfPage' ),
			'FAQPage' => array( 'mainEntity' ),
			'LocalBusiness' => array( 'name' ),
			'HowTo' => array( 'name', 'step' ),
			'Organization' => array( 'name', 'url' ),
		);
		if ( ! isset( $required[ $type ] ) || ! is_array( $json ) ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, 'invalid_schema', esc_html__( 'Schema JSON-LD is invalid or uses an unsupported type.', 'frontpagely' ) );
		}
		$declared = $json['@type'] ?? '';
		if ( is_array( $declared ) ? ! in_array( $type, $declared, true ) : $declared !== $type ) {
			throw new FRONTPAGELY_Remediation_Exception( 422, 'schema_type_mismatch', esc_html__( 'schema_type must match the JSON-LD @type.', 'frontpagely' ) );
		}
		foreach ( $required[ $type ] as $field ) {
			if ( ! array_key_exists( $field, $json ) || '' === $json[ $field ] || null === $json[ $field ] ) {
				throw new FRONTPAGELY_Remediation_Exception( 422, 'schema_required_field', esc_html( sprintf( /* translators: %s: JSON-LD field. */ __( 'Schema is missing required field: %s.', 'frontpagely' ), $field ) ) );
			}
		}
	}

	/** Sanitize curated llms.txt entries and keep them local. */
	private static function sanitize_llms_entries( $entries ) {
		$out = array();
		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			if ( ! is_array( $entry ) || ! self::local_http_url( $entry['url'] ?? '' ) ) {
				continue;
			}
			$out[] = array(
				'title' => sanitize_text_field( (string) ( $entry['title'] ?? $entry['url'] ) ),
				'url' => esc_url_raw( $entry['url'] ),
				'description' => sanitize_text_field( (string) ( $entry['description'] ?? '' ) ),
			);
		}
		return array_slice( $out, 0, 500 );
	}

	/** Keep only local HTTP(S) URLs. */
	private static function local_urls( array $urls ) {
		$out = array();
		foreach ( $urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( self::local_http_url( $url ) ) {
				$out[] = $url;
			}
		}
		return array_values( $out );
	}

	/** Sanitize explicit robots unblock paths. */
	private static function sanitize_paths( array $paths ) {
		$out = array();
		foreach ( $paths as $path ) {
			$path = '/' . ltrim( sanitize_text_field( (string) $path ), '/' );
			if ( '/' === $path || preg_match( '#^/[A-Za-z0-9_./*?=-]+$#', $path ) ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/** Current robots text after third-party filters but before our own filter. */
	private static function current_robots_text() {
		$public = '0' !== (string) get_option( 'blog_public', '1' );
		$base   = "User-agent: *\n" . ( $public ? "Disallow:\n" : "Disallow: /\n" );
		remove_filter( 'robots_txt', array( 'FRONTPAGELY_SEO', 'filter_robots' ), 20 );
		$text = apply_filters( 'robots_txt', $base, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, applied to preview robots.txt as WordPress would serve it.
		add_filter( 'robots_txt', array( 'FRONTPAGELY_SEO', 'filter_robots' ), 20, 2 );
		return (string) $text;
	}

	/** Only allow URLs on this WordPress site's host. */
	private static function local_http_url( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}
		return 0 === strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/** Read JSON stored as a string, returning null for absent/invalid values. */
	private static function decode_json_value( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		$decoded = json_decode( (string) $value, true );
		return JSON_ERROR_NONE === json_last_error() ? $decoded : null;
	}

	/** Decode a database JSON value as an array. */
	private static function decode( $value ) {
		$decoded = json_decode( (string) $value, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/** Site-owner permission gate. */
	private static function kind_permitted( $kind ) {
		$kinds = (array) FRONTPAGELY_Settings::get( 'apply_kinds', array() );
		return in_array( $kind, self::KINDS, true ) && (bool) FRONTPAGELY_Settings::get( 'apply_enabled', false ) && ! empty( $kinds[ $kind ] );
	}

	/** Per-site-key transient rate limit. */
	private static function rate_ok( $request ) {
		$key    = FRONTPAGELY_Auth::extract_bearer( $request );
		$bucket = 'frontpagely_apply_rl_' . substr( hash( 'sha256', $key ), 0, 20 );
		$count  = (int) get_transient( $bucket );
		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}
		set_transient( $bucket, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/** Normalize/validate Frontpagely's action attempt id. */
	private static function idempotency_key( $request ) {
		$key = trim( (string) $request->get_header( 'idempotency-key' ) );
		if ( strlen( $key ) > 191 || ( '' !== $key && ! preg_match( '/^[A-Za-z0-9_.:\-]+$/', $key ) ) ) {
			return '';
		}
		return $key;
	}

	/** Resource-scoped lock so different action ids cannot race on one target. */
	private static function resource_lock_key( $kind, array $target, array $payload ) {
		$site_schema = 'schema' === $kind && in_array( (string) ( $payload['schema_type'] ?? '' ), array( 'Organization', 'LocalBusiness' ), true );
		if ( in_array( $kind, array( 'meta', 'canonical', 'schema', 'alt' ), true ) && ! $site_schema ) {
			$post_id = self::resolve_post( $target );
			if ( ! $post_id && 'alt' === $kind && ! empty( $payload['post_id'] ) ) {
				$post_id = self::resolve_post( array( 'post_id' => (int) $payload['post_id'] ) );
			}
			$identity = $post_id ? 'post:' . $post_id : 'url:' . esc_url_raw( (string) ( $target['url'] ?? '' ) );
		} elseif ( 'redirect' === $kind ) {
			$identity = 'redirect:' . (string) ( $payload['from'] ?? $target['url'] ?? '' );
		} else {
			$identity = 'site:' . $kind;
		}
		return 'resource:' . hash( 'sha256', $identity );
	}

	/** Reconstruct the matching resource lock from a durable apply row. */
	private static function row_resource_lock_key( array $row ) {
		if ( (int) $row['post_id'] > 0 ) {
			$identity = 'post:' . (int) $row['post_id'];
		} elseif ( 'redirect' === $row['kind'] ) {
			$state = self::decode( $row['after_json'] );
			$identity = 'redirect:' . (string) ( $state['from'] ?? $row['target_url'] );
		} else {
			$identity = 'site:' . $row['kind'];
		}
		return 'resource:' . hash( 'sha256', $identity );
	}

	/**
	 * Do not switch off a shared renderer feature when a later, still-active fix
	 * depends on it (for example, reverting meta on post A after canonical was
	 * applied to post B). The field-level snapshot is still restored exactly.
	 */
	private static function preserve_later_runtime_state( array $row, array $state ) {
		$feature_groups = array(
			'meta'      => array( 'feature' => 'meta', 'kinds' => array( 'meta', 'canonical' ) ),
			'canonical' => array( 'feature' => 'meta', 'kinds' => array( 'meta', 'canonical' ) ),
			'schema'    => array( 'feature' => 'schema', 'kinds' => array( 'schema' ) ),
			'redirect'  => array( 'feature' => 'redirects', 'kinds' => array( 'redirect' ) ),
		);
		if ( ! isset( $feature_groups[ $row['kind'] ], $state['settings']['features'] ) ) {
			return $state;
		}
		$group   = $feature_groups[ $row['kind'] ];
		$feature = $group['feature'];
		if ( ! empty( $state['settings']['features'][ $feature ] ) ) {
			return $state;
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $group['kinds'] ), '%s' ) );
		$args         = array_merge( array( frontpagely_table( 'apply_log' ), (int) $row['id'] ), $group['kinds'] );
		// $placeholders is a run of literal '%s' tokens sized to $group['kinds'] (a fixed allow-list).
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE id > %d AND result IN ('applied','noop') AND kind IN ({$placeholders})",
				$args
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		if ( $count > 0 ) {
			$state['settings']['features'][ $feature ] = true;
		}
		return $state;
	}

	/** Fresh site-level ETag for non-post mutations. */
	private static function bump_site_revision() {
		$revision = 'r_' . bin2hex( random_bytes( 12 ) );
		FRONTPAGELY_Settings::update( array( 'site_revision_id' => $revision ) );
		return $revision;
	}

	/** URL-safe base64. */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	/** JSON response with optional ETag/revision headers. */
	private static function response( array $body, $status, $revision = '' ) {
		unset( $body['_status'] );
		$response = new WP_REST_Response( $body, (int) $status );
		if ( '' !== $revision ) {
			$response->header( 'ETag', FRONTPAGELY_Rest_Adapter::quote_etag( $revision ) );
			$response->header( 'X-Revision-Id', $revision );
		}
		return $response;
	}

	/** Sanitized failure response. */
	private static function failure( $status, $code, $message, array $extra = array() ) {
		return new WP_REST_Response( array_merge( array( 'ok' => false, 'code' => sanitize_key( $code ), 'message' => $message ), $extra ), (int) $status );
	}
}
