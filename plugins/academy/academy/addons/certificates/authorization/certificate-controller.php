<?php
namespace AcademyCertificates\Authorization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Posts_Controller;
use WP_Error;

class CertificateController extends WP_REST_Posts_Controller {

	public function __construct() {
		parent::__construct( 'academy_certificate' );
		add_filter( 'rest_academy_certificate_query', array( __CLASS__, 'restrict_collection_query' ) );
	}

	public function get_item_permissions_check( $request ) {
		$allowed = $this->check_academy_course_action( $request, __FUNCTION__, true );
		if ( true !== $allowed || current_user_can( 'manage_options' ) ) {
			return $allowed;
		}
		// Outside administrators only published templates and the user's own
		// drafts are readable: an instructor's role includes edit_others, which
		// would otherwise expose another instructor's draft or private template.
		$post = get_post( (int) $request['id'] );
		if ( $post && 'publish' !== $post->post_status && (int) $post->post_author !== get_current_user_id() ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view this certificate template.', 'academy' ), [ 'status' => rest_authorization_required_code() ] );
		}
		return $allowed;
	}

	public function get_items_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__, true );
	}

	/**
	 * The course builder lists published templates with `context=edit`, where
	 * core drops every item the user cannot edit. Listing is not editing, so
	 * the ownership rule is lifted for the collection; drafts stay limited to
	 * their author by restrict_collection_query().
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$callback = array( __CLASS__, 'require_ownership' );
		$priority = has_filter( 'user_has_cap', $callback );
		if ( false !== $priority ) {
			remove_filter( 'user_has_cap', $callback, $priority );
		}
		$response = parent::get_items( $request );
		if ( false !== $priority ) {
			add_filter( 'user_has_cap', $callback, $priority, 4 );
		}
		return $response;
	}

	/**
	 * Editing or deleting another user's certificate needs
	 * `edit_others_academy_certificates`. The post type registers without
	 * `map_meta_cap`, so core neither compares the author nor runs the
	 * `map_meta_cap` filter for it: the check is made on `user_has_cap`.
	 *
	 * @param bool[]   $allcaps The user's capabilities.
	 * @param string[] $caps    Required primitive capabilities.
	 * @param array    $args    Requested capability, user ID, then the post ID.
	 * @param \WP_User $user    User being checked.
	 * @return bool[]
	 */
	public static function require_ownership( $allcaps, $caps, $args, $user ) {
		if ( empty( $args[2] ) || ! in_array( $args[0], array( 'edit_post', 'delete_post' ), true )
			|| ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps['edit_others_academy_certificates'] ) ) {
			return $allcaps;
		}
		$post = get_post( $args[2] );
		if ( ! $post || 'academy_certificate' !== $post->post_type || (int) $post->post_author === (int) $user->ID ) {
			return $allcaps;
		}
		foreach ( $caps as $cap ) {
			$allcaps[ $cap ] = false;
		}
		return $allcaps;
	}

	/**
	 * Limit a collection query for non-administrators to published templates
	 * and their own drafts or private templates.
	 *
	 * @param array $args WP_Query arguments.
	 * @return array
	 */
	public static function restrict_collection_query( $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			// The filter runs just before the REST query and removes itself.
			add_filter( 'posts_where', array( __CLASS__, 'own_unpublished_where' ) );
		}
		return $args;
	}

	/**
	 * Adds "published, or authored by the current user" to the collection query.
	 *
	 * @param string $where SQL WHERE.
	 * @return string
	 */
	public static function own_unpublished_where( $where ) {
		global $wpdb;
		remove_filter( 'posts_where', array( __CLASS__, 'own_unpublished_where' ) );
		return $where . $wpdb->prepare( " AND ( {$wpdb->posts}.post_status = 'publish' OR {$wpdb->posts}.post_author = %d )", get_current_user_id() );
	}

	public function create_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function update_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function delete_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	private function check_academy_course_action( $request, $perm_method, bool $pass = false ) {

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized.', 'academy' ), [ 'status' => 401 ] );
		}

		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		// The parent check returns true or a WP_Error. A WP_Error is an object and
		// therefore truthy, so it has to be tested explicitly: otherwise a denied
		// read (a draft or private template) would be treated as allowed.
		$allowed = parent::{$perm_method}( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! $allowed ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized.', 'academy' ), [ 'status' => rest_authorization_required_code() ] );
		}

		return $pass;
	}
}
