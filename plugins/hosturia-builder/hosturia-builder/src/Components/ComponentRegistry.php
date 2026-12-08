<?php
/**
 * Registry of all widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\MenuRepository;
use Hosturia\Builder\Contracts\WidgetInterface;
use Hosturia\Builder\Widgets\TemplateEngine;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\JsonWidgetLoader;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Holds every widget.
 *
 * Built only on requests that need it (editor, REST save, builder pages).
 * Third parties add widgets with:
 *
 *   add_action( 'hosturia_builder/components/register', fn( $registry ) => $registry->add( new My_Widget() ) );
 */
final class ComponentRegistry {

	/**
	 * Widgets keyed by name.
	 *
	 * @var array<string, WidgetInterface>
	 */
	private array $widgets = array();

	/**
	 * Style hashes keyed by widget name.
	 *
	 * @var array<string, string>
	 */
	private array $hashes = array();

	/**
	 * Constructor.
	 *
	 * @param TemplateEngine   $engine         Template engine (validates templates on add).
	 * @param LoggerInterface  $logger         Logger.
	 * @param JsonWidgetLoader $files          File widgets.
	 */
	public function __construct(
		private readonly TemplateEngine $engine,
		private readonly LoggerInterface $logger,
		private readonly JsonWidgetLoader $files
	) {}

	/**
	 * Register the core widgets and file widgets, then let others add theirs.
	 */
	public function boot(): void {
		foreach ( array(
			new Layout\Section(),
			new Layout\Container(),
			new Basic\Heading(),
			new Basic\Text(),
			new Basic\Button(),
			new Basic\CheckList(),
			new Basic\Accordion(),
			new Basic\Spacer(),
			new Basic\Divider(),
			new Basic\Form(),
			new Layout\Carousel(),
			new General\Icon(),
			new General\IconBox(),
			new General\ImageBox(),
			new General\Counter(),
			new General\ProgressBar(),
			new General\StarRating(),
			new General\Testimonial(),
			new General\Blockquote(),
			new General\Tabs(),
			new General\Alert(),
			new General\SocialIcons(),
			new General\PriceList(),
			new General\PricingTable(),
			new General\CallToAction(),
			new General\Countdown(),
			new General\FlipBox(),
			new General\AnimatedHeadline(),
			new General\ProgressCircle(),
			new General\PricingSwitch(),
			new General\ComparisonTable(),
			new General\Timeline(),
			new General\TeamMember(),
			new General\BusinessHours(),
			new General\Steps(),
			new General\DataTable(),
			new Media\Image(),
			new Media\Video(),
			new Media\Gallery(),
			new Media\ImageCarousel(),
			new Sliders\HeroSlider(),
			new Sliders\ContentSlider(),
			new Sliders\TestimonialSlider(),
			new Sliders\Marquee(),
			new Sliders\BeforeAfter(),
			new Media\GoogleMap(),
			new Media\ImageHotspots(),
			new Media\ImageAccordion(),
			new Media\ScrollingMockup(),
			new Media\VideoLightbox(),
			new Site\NavMenu( new MenuRepository() ),
			new Site\SearchForm(),
			new Site\Breadcrumbs(),
			new Site\Posts(),
			new Site\DarkToggle(),
			new Site\TableOfContents(),
			new Site\ReadingProgress(),
			new Site\BackToTop(),
			new Site\StickyBar(),
			new Site\ShareButtons(),
			new Basic\Shortcode(),
			new Basic\CustomHtml(),
		) as $widget ) {
			$this->add( $widget );
		}

		foreach ( $this->files->load() as $widget ) {
			$this->add( $widget );
		}

		/**
		 * Register extra widgets.
		 *
		 * @param ComponentRegistry $registry The registry.
		 */
		do_action( 'hosturia_builder/components/register', $this );
	}

	/**
	 * Add a widget. Invalid widgets are logged and skipped, never fatal.
	 *
	 * @param WidgetInterface $widget Widget.
	 */
	public function add( WidgetInterface $widget ): void {
		$name = $widget->get_name();

		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{1,63}$/', $name ) || isset( $this->widgets[ $name ] ) ) {
			$this->logger->error( 'Widget skipped: invalid or duplicate name.', array( 'name' => $name ) );
			return;
		}

		try {
			$widget->get_controls();
			if ( $widget instanceof AbstractWidget ) {
				$this->engine->parse( $widget->get_template() );
			}
		} catch ( InvalidArgumentException $e ) {
			$this->logger->error( 'Widget skipped: ' . $e->getMessage(), array( 'name' => $name ) );
			return;
		}

		$this->widgets[ $name ] = $widget;
	}

	/**
	 * Get a widget by name.
	 *
	 * @param string $name Widget name.
	 */
	public function get( string $name ): ?WidgetInterface {
		return $this->widgets[ $name ] ?? null;
	}

	/**
	 * All widgets.
	 *
	 * @return array<string, WidgetInterface>
	 */
	public function all(): array {
		return $this->widgets;
	}

	/**
	 * Definitions for the editor.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function to_array(): array {
		return array_values( array_map( static fn( WidgetInterface $w ): array => $w->to_array(), $this->all() ) );
	}

	/**
	 * Short hash of everything in a widget that ends up in compiled CSS
	 * (template and base classes). When it changes, pages using the widget
	 * need their styles rebuilt.
	 *
	 * @param string $name Widget name.
	 */
	public function style_hash( string $name ): string {
		if ( ! isset( $this->hashes[ $name ] ) ) {
			$widget = $this->get( $name );
			// Only class names affect compiled CSS; translated text in templates must not.
			$source = $widget instanceof AbstractWidget && preg_match_all( '/class="([^"]*)"/', $widget->get_template(), $matches ) ? implode( ' ', $matches[1] ) : '';

			$this->hashes[ $name ] = null === $widget ? '' : substr( md5( $source . '|' . implode( ' ', $widget->get_base_classes() ) ), 0, 10 );
		}

		return $this->hashes[ $name ];
	}
}
