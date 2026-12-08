<?php
/**
 * Chooses the templates of the current request.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Frontend\CanvasMode;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\Rendering\StyleOutput;
use Hosturia\Builder\ThemeBuilder\Conditions\SpecificityResolver;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once on "wp" (before anything is printed):
 *   1. Build the QueryContext from the main query (never modified).
 *   2. Read the rules of published templates (one indexed query, or none).
 *   3. Evaluate conditions and exclusions, resolve conflicts.
 *   4. Apply page overrides (they beat everything).
 *   5. Load the chosen documents and the page's own document in one query,
 *      and queue their CSS.
 * When nothing matches, the theme's own header and footer are kept.
 */
final class TemplateResolver {

	public const CANVAS = 'canvas';
	public const NONE   = 'none';

	/**
	 * Selection per location: template id, 'none', 'canvas', or missing.
	 *
	 * @var array<string, int|string>
	 */
	private array $selected = array();

	/**
	 * All matching templates of locations whose types allow several (popups).
	 *
	 * @var array<string, int[]>
	 */
	private array $multiple = array();

	/**
	 * Constructor.
	 *
	 * @param TemplateTypeRegistry $types      Template types.
	 * @param TemplateRepository   $templates  Templates.
	 * @param SpecificityResolver  $resolver   Conflict resolution.
	 * @param PageOverrides        $overrides  Per-page overrides.
	 * @param DocumentRepository   $documents  Documents.
	 * @param StyleOutput          $styles     CSS output.
	 * @param CanvasMode           $canvas     Editor canvas.
	 * @param LoggerInterface      $logger     Logger.
	 */
	public function __construct(
		private readonly TemplateTypeRegistry $types,
		private readonly TemplateRepository $templates,
		private readonly SpecificityResolver $resolver,
		private readonly PageOverrides $overrides,
		private readonly DocumentRepository $documents,
		private readonly StyleOutput $styles,
		private readonly CanvasMode $canvas,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp', array( $this, 'resolve' ), 5 );
	}

	/**
	 * Choose templates for every location.
	 */
	public function resolve(): void {
		if ( is_admin() ) {
			return;
		}

		$locations = $this->types->by_location();
		$post_id   = is_singular() ? (int) get_queried_object_id() : 0;
		$editing   = $this->canvas->template_request();

		if ( null !== $editing ) {
			$this->canvas->setup_template();
			$this->styles->add_canvas();
		}

		$rows    = $this->templates->rules_for( array_map( static fn( TemplateType $t ): string => $t->id, array_merge( ...array_values( $locations ) ) ) );
		$context = QueryContext::from_wp();

		foreach ( $locations as $location => $types ) {
			if ( null !== $editing && $editing['location'] === $location ) {
				$this->selected[ $location ] = self::CANVAS;
				continue;
			}

			// Page overrides exist for header and footer only.
			$override = $post_id && TemplateType::LOCATION_CONTENT !== $location ? $this->overrides->get( $post_id, $location ) : 'default';
			if ( self::NONE === $override ) {
				$this->selected[ $location ] = self::NONE;
				continue;
			}
			if ( 1 === preg_match( '/^\d+$/', $override ) && PageOverrides::fits( (int) $override, $types ) ) {
				$this->selected[ $location ] = (int) $override;
				continue;
			}

			// Only types that fit this request compete (Single on single pages, ...).
			$allowed = array_map( static fn( TemplateType $t ): string => $t->id, array_filter( $types, static fn( TemplateType $t ): bool => $t->applies( $context ) ) );
			if ( array() === $allowed ) {
				continue;
			}

			$candidates = array_values( array_filter( $rows, static fn( array $r ): bool => in_array( $r['template_type'], $allowed, true ) ) );
			if ( $types[0]->multiple ) {
				$this->multiple[ $location ] = array_map(
					/** This filter is documented below. */
					static fn( int $id ): int => (int) apply_filters( 'hosturia_builder/resolver/selected_template', $id, $location, array( 'id' => $id ) ),
					$this->resolver->matching( $candidates, $context )
				);
				continue;
			}

			$winner = $this->resolver->resolve( $candidates, $context );
			if ( null !== $winner ) {
				/**
				 * The template chosen for a location (for example its translation).
				 *
				 * @param int    $template_id Chosen template id.
				 * @param string $location    Location (header, footer, content).
				 * @param array  $winner      The winning rule row.
				 */
				$this->selected[ $location ] = (int) apply_filters( 'hosturia_builder/resolver/selected_template', (int) $winner['id'], $location, $winner );
				$this->logger->info( 'Template chosen.', array( 'location' => $location ) + $winner );
			}
		}//end foreach

		$this->load_documents( $post_id );
	}

	/**
	 * Selection for a location.
	 *
	 * @param string $location Location.
	 * @return int|string|null Template id, 'none', 'canvas', or null (theme default).
	 */
	public function selected( string $location ): int|string|null {
		return $this->selected[ $location ] ?? null;
	}

	/**
	 * Every template shown in a location that allows several (popups), in
	 * priority order; [] for other locations.
	 *
	 * @param string $location Location.
	 * @return int[]
	 */
	public function selected_all( string $location ): array {
		return $this->multiple[ $location ] ?? array();
	}

	/**
	 * One query for the chosen templates and the page itself; queue their CSS.
	 * A chosen template that was never designed falls back to the theme.
	 *
	 * @param int $post_id Current post id (0 if not singular).
	 */
	private function load_documents( int $post_id ): void {
		$ids = array_merge( array_values( array_filter( $this->selected, 'is_int' ) ), ...array_values( $this->multiple ) );
		if ( $post_id && PageController::is_builder_post( $post_id ) ) {
			$ids[] = $post_id;
		}

		$this->documents->prime( array_values( $ids ) );

		foreach ( $this->selected as $location => $id ) {
			if ( ! is_int( $id ) ) {
				continue;
			}
			$record = $this->documents->find( $id );
			if ( null === $record ) {
				unset( $this->selected[ $location ] );
				continue;
			}
			$this->styles->add( $record );
		}

		foreach ( $this->multiple as $location => $list ) {
			$this->multiple[ $location ] = array_values(
				array_filter(
					$list,
					function ( int $id ): bool {
						$record = $this->documents->find( $id );
						if ( null !== $record ) {
							$this->styles->add( $record );
						}
						return null !== $record;
					}
				)
			);
		}
	}
}
