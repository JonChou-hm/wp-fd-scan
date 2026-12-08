<?php
/**
 * REST endpoints for the editor's Site settings and Page settings panels.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /site-settings  { tokens }                  global colors, fonts, width (settings capability)
 * POST /pages/{id}     { title?, status?, template? }  page title, status and layout (edit rights)
 */
final class EditorSettingsController {

	private const STATUSES = array( 'draft', 'pending', 'private', 'publish' );

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings.
	 * @param StyleTokens        $tokens   Tokens.
	 */
	public function __construct(
		private readonly SettingsRepository $settings,
		private readonly StyleTokens $tokens
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace = (string) Config::get( 'rest.namespace' );

		register_rest_route(
			$namespace,
			'/site-settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_site' ),
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::MANAGE_SETTINGS ),
				'args'                => array(
					'tokens'      => array(
						'type'     => 'object',
						'required' => true,
					),
					'dark_mode'   => array(
						'type' => 'string',
						'enum' => StyleTokens::DARK_MODES,
					),
					'dark_tokens' => array( 'type' => 'object' ),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/pages/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_page' ),
				'permission_callback' => array( $this, 'can_edit_page' ),
				'args'                => array(
					'id'       => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'title'    => array( 'type' => 'string' ),
					'status'   => array(
						'type' => 'string',
						'enum' => self::STATUSES,
					),
					'template' => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Save global tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_site( WP_REST_Request $request ): WP_REST_Response {
		$all           = $this->settings->all();
		$all['tokens'] = $this->tokens->sanitize_tokens( (array) $request['tokens'], (array) $this->settings->defaults()['tokens'] );
		if ( null !== $request['dark_mode'] ) {
			$all['dark_mode'] = StyleTokens::sanitize_mode( $request['dark_mode'] );
		}
		if ( null !== $request['dark_tokens'] ) {
			$all['dark_tokens'] = $this->tokens->sanitize_dark( (array) $request['dark_tokens'] );
		}
		$this->settings->update( $all );

		// Tokens are printed on every builder page.
		do_action( 'litespeed_purge_all', 'Hosturia Builder site settings' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.

		return new WP_REST_Response(
			array(
				'tokens' => $this->tokens->all(),
				'dark'   => self::dark( $this->tokens ),
				'css'    => $this->tokens->to_css(),
			)
		);
	}

	/**
	 * Dark mode data for the editor: mode, colors in use, colors the owner set.
	 *
	 * @param StyleTokens $tokens Tokens.
	 * @return array{mode: string, tokens: array<string, string>, overrides: array<string, string>}
	 */
	public static function dark( StyleTokens $tokens ): array {
		return array(
			'mode'      => $tokens->mode(),
			'tokens'    => $tokens->dark(),
			'overrides' => $tokens->dark_overrides(),
		);
	}

	/**
	 * Edit rights on a normal page or post (not templates).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_edit_page( WP_REST_Request $request ): bool {
		$id = (int) $request['id'];

		return get_post_type( $id ) !== TemplatePostType::name()
			&& in_array( get_post_type( $id ), (array) Config::get( 'post_types' ), true )
			&& current_user_can( Capabilities::EDIT_DOCUMENTS )
			&& current_user_can( 'edit_post', $id );
	}

	/**
	 * Save title, status and page template.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id     = (int) $request['id'];
		$post   = get_post( $id );
		$update = array( 'ID' => $id );

		if ( isset( $request['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $request['title'] );
		}

		if ( isset( $request['status'] ) ) {
			$status = (string) $request['status'];
			$type   = get_post_type_object( (string) $post?->post_type );
			if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( (string) $type?->cap->publish_posts ) ) {
				return new WP_Error( 'hosturia_builder_cannot_publish', __( 'You are not allowed to publish this page.', 'hosturia-builder' ), array( 'status' => 403 ) );
			}
			$update['post_status'] = $status;
		}

		if ( isset( $request['template'] ) ) {
			$template = (string) $request['template'];
			if ( '' !== $template && ! array_key_exists( $template, wp_get_theme()->get_page_templates( $post ) ) ) {
				return new WP_Error( 'hosturia_builder_invalid_template', __( 'This page layout does not exist in the theme.', 'hosturia-builder' ), array( 'status' => 400 ) );
			}
			$update['page_template'] = '' === $template ? 'default' : $template;
		}

		$result = wp_update_post( $update, true );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'hosturia_builder_page_failed', __( 'The page settings could not be saved.', 'hosturia-builder' ), array( 'status' => 500 ) );
		}

		clean_post_cache( $id );
		do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		$post = get_post( $id );

		return new WP_REST_Response(
			array(
				'title'    => $post?->post_title,
				'status'   => $post?->post_status,
				'template' => (string) get_page_template_slug( $id ),
				'viewUrl'  => set_url_scheme( (string) get_permalink( $id ) ),
			)
		);
	}
}
