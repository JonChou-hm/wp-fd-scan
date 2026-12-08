<?php
/**
 * Validates and sanitizes documents from the editor or imports.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Document;

use Hosturia\Builder\Dynamic\DynamicSettings;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Styling\ClassNameValidator;
use Hosturia\Builder\Widgets\ControlSanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The single entry point for untrusted documents.
 *
 * - Structure: known widget types, unique ids, depth and node limits.
 * - Settings: unknown keys dropped, each value sanitized by control type,
 *   missing values filled with the control default.
 * - Classes: only safe class names are kept (root and named inner targets).
 * - Unknown widgets are dropped (and logged) rather than failing the save.
 */
final class DocumentValidator {

	private const ID_PATTERN = '/^[a-z0-9]{4,16}$/';

	private const TARGET_PATTERN = '/^[a-z][a-z0-9_-]{0,30}$/';

	private const MAX_TARGETS = 20;

	/**
	 * Node count of the current validation.
	 *
	 * @var int
	 */
	private int $count = 0;

	/**
	 * Ids seen in the current validation.
	 *
	 * @var array<string, true>
	 */
	private array $ids = array();

	/**
	 * Constructor.
	 *
	 * @param ComponentRegistry  $registry  Widgets.
	 * @param ControlSanitizer   $sanitizer Setting sanitizer.
	 * @param ClassNameValidator $classes   Class validator.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly ComponentRegistry $registry,
		private readonly ControlSanitizer $sanitizer,
		private readonly ClassNameValidator $classes,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Validate a raw document.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @throws ValidationException When the document cannot be accepted.
	 */
	public function validate( mixed $raw ): Document {
		if ( ! is_array( $raw ) || ! isset( $raw['nodes'] ) || ! is_array( $raw['nodes'] ) ) {
			throw new ValidationException( esc_html__( 'The page data is not valid.', 'hosturia-builder' ) );
		}

		$version = (int) ( $raw['version'] ?? 0 );
		if ( HOSTURIA_BUILDER_SCHEMA_VERSION !== $version ) {
			throw new ValidationException( esc_html__( 'The page data uses an unsupported format version.', 'hosturia-builder' ) );
		}

		$this->count = 0;
		$this->ids   = array();

		return new Document( HOSTURIA_BUILDER_SCHEMA_VERSION, $this->validate_nodes( $raw['nodes'], 1 ) );
	}

	/**
	 * Validate a list of nodes.
	 *
	 * @param array<int|string, mixed> $nodes Raw nodes.
	 * @param int                      $depth Current depth (1 = top level).
	 * @return array<int, array<string, mixed>>
	 * @throws ValidationException When limits are exceeded.
	 */
	private function validate_nodes( array $nodes, int $depth ): array {
		if ( $depth > (int) Config::get( 'limits.max_depth' ) ) {
			throw new ValidationException( esc_html__( 'Elements are nested too deeply.', 'hosturia-builder' ) );
		}

		$clean = array();
		foreach ( $nodes as $node ) {
			$valid = $this->validate_node( $node, $depth );
			if ( null !== $valid ) {
				$clean[] = $valid;
			}
		}

		return $clean;
	}

	/**
	 * Validate one node. Returns null for nodes that must be dropped.
	 *
	 * @param mixed $node  Raw node.
	 * @param int   $depth Depth.
	 * @return array<string, mixed>|null
	 * @throws ValidationException When limits are exceeded or ids repeat.
	 */
	private function validate_node( mixed $node, int $depth ): ?array {
		if ( ! is_array( $node ) ) {
			return null;
		}

		if ( ++$this->count > (int) Config::get( 'limits.max_nodes' ) ) {
			throw new ValidationException( esc_html__( 'The page has too many elements.', 'hosturia-builder' ) );
		}

		$id   = is_string( $node['id'] ?? null ) ? $node['id'] : '';
		$type = is_string( $node['type'] ?? null ) ? $node['type'] : '';

		if ( 1 !== preg_match( self::ID_PATTERN, $id ) || isset( $this->ids[ $id ] ) ) {
			throw new ValidationException( esc_html__( 'An element has a missing or duplicate id.', 'hosturia-builder' ) );
		}
		$this->ids[ $id ] = true;

		$widget = $this->registry->get( $type );
		if ( null === $widget ) {
			$this->logger->warning( 'Unknown widget dropped from document.', array( 'type' => sanitize_key( $type ) ) );
			return null;
		}

		$children = array();
		if ( $widget->is_container() && is_array( $node['children'] ?? null ) ) {
			$children = $this->validate_nodes( $node['children'], $depth + 1 );
		}

		return array(
			'id'       => $id,
			'type'     => $type,
			'settings' => $this->sanitize_settings( $widget->get_controls(), is_array( $node['settings'] ?? null ) ? $node['settings'] : array() ),
			'classes'  => $this->classes->filter( $node['classes'] ?? array() ),
			'targets'  => $this->targets( $node['targets'] ?? array() ),
			'children' => $children,
		);
	}

	/**
	 * Classes of named inner elements: { name: string[] }.
	 *
	 * @param mixed $targets Raw targets.
	 * @return array<string, string[]>
	 */
	private function targets( mixed $targets ): array {
		$clean = array();

		foreach ( is_array( $targets ) ? $targets : array() as $name => $classes ) {
			if ( count( $clean ) >= self::MAX_TARGETS || ! is_string( $name ) || 1 !== preg_match( self::TARGET_PATTERN, $name ) ) {
				continue;
			}
			$filtered = $this->classes->filter( $classes );
			if ( array() !== $filtered ) {
				$clean[ $name ] = $filtered;
			}
		}

		return $clean;
	}

	/**
	 * Keep only known settings, sanitized, with defaults for missing ones.
	 *
	 * @param array<string, array<string, mixed>> $controls Controls.
	 * @param array<string, mixed>                $settings Raw settings.
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( array $controls, array $settings ): array {
		$clean = array();

		foreach ( $controls as $id => $control ) {
			$value = array_key_exists( $id, $settings ) ? $settings[ $id ] : $control['default'];
			if ( null === $value ) {
				continue;
			}
			$clean[ $id ] = $this->sanitizer->sanitize( $control, $value );
		}

		$dynamic = DynamicSettings::sanitize( $controls, $settings[ DynamicSettings::KEY ] ?? array() );
		if ( array() !== $dynamic ) {
			$clean[ DynamicSettings::KEY ] = $dynamic;
		}

		return $clean;
	}
}
