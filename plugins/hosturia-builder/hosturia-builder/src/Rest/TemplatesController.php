<?php
/**
 * REST endpoints of the Theme Builder dashboard.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\ThemeBuilder\TemplateSettings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET    /templates                 list
 * POST   /templates                 create { title, type }
 * POST   /templates/{id}            update { title?, settings? }
 * POST   /templates/{id}/duplicate  copy (inactive)
 * DELETE /templates/{id}            delete permanently
 *
 * Every route needs hosturia_builder_edit_templates.
 */
final class TemplatesController {

	/**
	 * Constructor.
	 *
	 * @param TemplateRepository $templates Templates.
	 * @param TemplateSettings   $settings  Settings sanitizer.
	 * @param DocumentRepository $documents Documents (for duplicates).
	 */
	public function __construct(
		private readonly TemplateRepository $templates,
		private readonly TemplateSettings $settings,
		private readonly DocumentRepository $documents
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace  = (string) Config::get( 'rest.namespace' );
		$permission = static fn(): bool => current_user_can( Capabilities::EDIT_TEMPLATES );
		$id         = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);

		register_rest_route(
			$namespace,
			'/templates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => fn(): WP_REST_Response => new WP_REST_Response( array( 'templates' => $this->templates->all() ) ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $permission,
					'args'                => array(
						'title' => array(
							'type'     => 'string',
							'required' => true,
						),
						'type'  => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/templates/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => fn( WP_REST_Request $request ): bool => $this->can_use_template( $request, 'edit_post' ),
					'args'                => $id + array(
						'title'    => array( 'type' => 'string' ),
						'settings' => array( 'type' => 'object' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => fn( WP_REST_Request $request ): bool => $this->can_use_template( $request, 'delete_post' ),
					'args'                => $id,
				),
			)
		);

		register_rest_route(
			$namespace,
			'/templates/(?P<id>\d+)/duplicate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => fn( WP_REST_Request $request ): bool => $this->can_use_template( $request, 'edit_post' ),
				'args'                => $id,
			)
		);
	}

	/**
	 * Whether the current user may act on the template named in the request:
	 * the id must be a builder template, and the user needs the template
	 * capability plus the per-template capability (edit_post or delete_post).
	 *
	 * @param WP_REST_Request $request Request with an "id".
	 * @param string          $cap     Meta capability for this template.
	 * @return bool
	 */
	private function can_use_template( WP_REST_Request $request, string $cap ): bool {
		$id = absint( $request['id'] );

		return $id > 0
			&& TemplatePostType::name() === get_post_type( $id )
			&& current_user_can( Capabilities::EDIT_TEMPLATES )
			&& current_user_can( $cap, $id );
	}

	/**
	 * Create a template.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = $this->settings->sanitize( $this->settings->defaults( (string) $request['type'] ) );
		if ( null === $settings ) {
			return new WP_Error( 'hosturia_builder_invalid_type', __( 'Unknown template type.', 'hosturia-builder' ), array( 'status' => 400 ) );
		}
		$id = $this->insert( (string) $request['title'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$this->templates->save_settings( $id, $settings );

		return $this->response( $id );
	}

	/**
	 * Update title and/or settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( null === $this->templates->settings( $id ) ) {
			return $this->not_found();
		}

		if ( isset( $request['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $this->title( (string) $request['title'] ),
				)
			);
		}

		if ( isset( $request['settings'] ) ) {
			$settings = $this->settings->sanitize( $request['settings'] );
			if ( null === $settings ) {
				return new WP_Error( 'hosturia_builder_invalid_type', __( 'Unknown template type.', 'hosturia-builder' ), array( 'status' => 400 ) );
			}
			$this->templates->save_settings( $id, $settings );
		}

		do_action( 'litespeed_purge_all', 'Hosturia Builder template settings' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.

		return $this->response( $id );
	}

	/**
	 * Duplicate a template (the copy starts inactive).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$source   = (int) $request['id'];
		$settings = $this->templates->settings( $source );
		if ( null === $settings ) {
			return $this->not_found();
		}

		/* translators: %s: template title. */
		$id = $this->insert( sprintf( __( '%s (copy)', 'hosturia-builder' ), get_the_title( $source ) ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$settings['active'] = false;
		$this->templates->save_settings( $id, $settings );

		$record = $this->documents->find( $source );
		if ( null !== $record ) {
			$this->documents->save( $id, $record->doc_type, $record->document, $record->css );
		}

		return $this->response( $id );
	}

	/**
	 * Delete a template permanently (its document and index rows go too).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( null === $this->templates->settings( $id ) ) {
			return $this->not_found();
		}

		wp_delete_post( $id, true );
		do_action( 'litespeed_purge_all', 'Hosturia Builder template deleted' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.

		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Insert a published template post.
	 *
	 * @param string $title Title.
	 * @return int|WP_Error
	 */
	private function insert( string $title ): int|WP_Error {
		$id = wp_insert_post(
			array(
				'post_type'   => TemplatePostType::name(),
				'post_status' => 'publish',
				'post_title'  => $this->title( $title ),
			),
			true
		);

		return is_wp_error( $id ) ? new WP_Error( 'hosturia_builder_template_failed', __( 'The template could not be created.', 'hosturia-builder' ), array( 'status' => 500 ) ) : (int) $id;
	}

	/**
	 * Clean title, with a fallback.
	 *
	 * @param string $title Raw title.
	 */
	private function title( string $title ): string {
		$title = mb_substr( sanitize_text_field( $title ), 0, 120 );

		return '' === $title ? __( 'Untitled template', 'hosturia-builder' ) : $title;
	}

	/**
	 * One template as returned by the list.
	 *
	 * @param int $id Template id.
	 */
	private function response( int $id ): WP_REST_Response {
		$post = get_post( $id );

		return new WP_REST_Response(
			array(
				'id'       => $id,
				'title'    => get_the_title( $post ),
				'status'   => $post instanceof \WP_Post ? $post->post_status : '',
				'modified' => $post instanceof \WP_Post ? $post->post_modified_gmt : '',
				'settings' => $this->templates->settings( $id ),
			)
		);
	}

	/**
	 * 404 error.
	 */
	private function not_found(): WP_Error {
		return new WP_Error( 'hosturia_builder_template_not_found', __( 'Template not found.', 'hosturia-builder' ), array( 'status' => 404 ) );
	}
}
