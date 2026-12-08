<?php
/**
 * Live data for the editor preview.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Document\DocumentValidator;
use Hosturia\Builder\Document\ValidationException;
use Hosturia\Builder\Dynamic\DynamicSettings;
use Hosturia\Builder\Dynamic\PreviewScope;
use Hosturia\Builder\Dynamic\TagResolver;
use Hosturia\Builder\ThemeBuilder\PreviewTargets;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\Widgets\AbstractWidget;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /preview/data              dynamic values and widget data for the previewed content
 * GET  /preview/targets           choices for "Preview with" (posts, archives, search)
 * POST /templates/{id}/preview    save a template's preview target, get the new canvas URL
 *
 * The editor renders in the browser, so live values (post title, archive
 * posts, ...) come from here, computed by the same PHP code as the front end.
 */
final class PreviewController {

	private const MAX_VALUES  = 200;
	private const MAX_WIDGETS = 50;

	/**
	 * Constructor.
	 *
	 * @param \Closure       $registry  Returns the ComponentRegistry.
	 * @param \Closure       $validator Returns the DocumentValidator.
	 * @param \Closure       $resolver  Returns the TagResolver.
	 * @param PreviewTargets $targets   Preview targets.
	 */
	public function __construct(
		private readonly \Closure $registry,
		private readonly \Closure $validator,
		private readonly \Closure $resolver,
		private readonly PreviewTargets $targets
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace = (string) Config::get( 'rest.namespace' );
		$can_edit  = static fn(): bool => current_user_can( Capabilities::EDIT_DOCUMENTS );

		register_rest_route(
			$namespace,
			'/preview/data',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'data' ),
				'permission_callback' => $can_edit,
				'args'                => array(
					'preview' => array(
						'type'    => 'object',
						'default' => array(),
					),
					'values'  => array(
						'type'    => 'array',
						'default' => array(),
					),
					'widgets' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/preview/targets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'options' ),
				'permission_callback' => $can_edit,
				'args'                => array(
					'kind'   => array(
						'type'     => 'string',
						'enum'     => array( 'single', 'archive', 'search', 'not_found' ),
						'required' => true,
					),
					'search' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/templates/(?P<id>\d+)/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_target' ),
				'permission_callback' => static fn( WP_REST_Request $request ): bool => current_user_can( Capabilities::EDIT_TEMPLATES ) && current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => array(
					'id'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'spec' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Resolve dynamic values and widget data inside the preview scope.
	 *
	 * Values: [ { key, widget, control, entry, current } ]
	 * Widgets: [ { key, type, settings } ] (widgets with the "preview" data source)
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function data( WP_REST_Request $request ): WP_REST_Response {
		$spec    = PreviewScope::sanitize( $request['preview'] );
		$values  = array_slice( (array) $request['values'], 0, self::MAX_VALUES );
		$widgets = array_slice( (array) $request['widgets'], 0, self::MAX_WIDGETS );

		$result = PreviewScope::run(
			$spec,
			fn(): array => array(
				'values'  => $this->values( $values ),
				'widgets' => $this->widget_data( $widgets ),
			)
		);

		return new WP_REST_Response( $result );
	}

	/**
	 * "Preview with" choices.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function options( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->targets->options( (string) $request['kind'], sanitize_text_field( (string) $request['search'] ) ) );
	}

	/**
	 * Save a template's preview target.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_target( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$template = get_post( (int) $request['id'] );
		if ( ! $template instanceof \WP_Post || TemplatePostType::name() !== $template->post_type ) {
			return new WP_Error( 'hosturia_builder_not_template', __( 'This is not a template.', 'hosturia-builder' ), array( 'status' => 404 ) );
		}

		$spec = PreviewScope::sanitize( $request['spec'] );
		$this->targets->save( $template->ID, $spec );

		return new WP_REST_Response(
			array(
				'spec'      => $spec,
				'label'     => $this->targets->label( $spec ),
				'canvasUrl' => $this->targets->canvas_url( $template, $spec ),
			)
		);
	}

	/**
	 * Dynamic field values keyed by the editor's keys.
	 *
	 * @param array<int, mixed> $items Requested values.
	 * @return array<string, mixed>
	 */
	private function values( array $items ): array {
		$out = array();

		foreach ( $items as $item ) {
			$key    = is_array( $item ) ? substr( (string) ( $item['key'] ?? '' ), 0, 500 ) : '';
			$widget = '' === $key ? null : ( $this->registry )()->get( (string) ( $item['widget'] ?? '' ) );
			if ( null === $widget ) {
				continue;
			}

			$controls   = $widget->get_controls();
			$control_id = (string) ( $item['control'] ?? '' );
			$entry      = DynamicSettings::sanitize( $controls, array( $control_id => $item['entry'] ?? null ) )[ $control_id ] ?? null;
			if ( null === $entry ) {
				continue;
			}

			$out[ $key ] = ( $this->resolver )()->value( $controls[ $control_id ], $entry, $item['current'] ?? null );
		}

		return $out;
	}

	/**
	 * Data added by widgets with the "preview" data source (only the keys
	 * they add, not the settings the editor already has).
	 *
	 * @param array<int, mixed> $items Requested widgets.
	 * @return array<string, array<string, mixed>>
	 */
	private function widget_data( array $items ): array {
		$out = array();

		foreach ( $items as $item ) {
			$key    = is_array( $item ) ? substr( (string) ( $item['key'] ?? '' ), 0, 100 ) : '';
			$widget = '' === $key ? null : ( $this->registry )()->get( (string) ( $item['type'] ?? '' ) );
			if ( ! $widget instanceof AbstractWidget || 'preview' !== $widget->get_data_source() ) {
				continue;
			}

			try {
				$document = ( $this->validator )()->validate(
					array(
						'version' => 1,
						'nodes'   => array(
							array(
								'id'       => 'preview0',
								'type'     => $widget->get_name(),
								'settings' => (array) ( $item['settings'] ?? array() ),
							),
						),
					)
				);
			} catch ( ValidationException $e ) {
				continue;
			}

			$settings    = (array) ( $document->nodes()[0]['settings'] ?? array() );
			$data        = $widget->preview_data( $settings );
			$out[ $key ] = array_diff_key( $data, $settings );
		}//end foreach

		return $out;
	}
}
