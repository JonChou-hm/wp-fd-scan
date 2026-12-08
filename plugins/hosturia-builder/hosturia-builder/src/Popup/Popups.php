<?php
/**
 * Popups.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Popup;

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\ThemeBuilder\LocationRenderer;
use Hosturia\Builder\ThemeBuilder\TemplateResolver;
use Hosturia\Builder\ThemeBuilder\TemplateType;
use Hosturia\Builder\ThemeBuilder\TemplateTypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Popup templates: designed in the builder, shown where their display
 * conditions match (several per page are possible), opened by a trigger.
 *
 * Each popup is a native <dialog>: focus handling, Esc to close and screen
 * reader support come from the browser. A small script (loaded only on
 * pages with a popup) handles the triggers and how often a visitor sees it.
 * Settings travel in data- attributes, so no inline JavaScript is printed.
 */
final class Popups {

	public const LOCATION = 'popup';

	/**
	 * Whether the shared popup CSS was printed.
	 *
	 * @var bool
	 */
	private bool $styled = false;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'hosturia_builder/template_types/register', array( $this, 'add_type' ) );
		add_action( 'wp_footer', array( $this, 'render' ), 5 );
	}

	/**
	 * The Popup template type and its settings fields.
	 *
	 * @param TemplateTypeRegistry $types Registry.
	 */
	public function add_type( TemplateTypeRegistry $types ): void {
		$types->add(
			new TemplateType(
				id: 'popup',
				label: __( 'Popup', 'hosturia-builder' ),
				location: self::LOCATION,
				multiple: true,
				fields: self::fields()
			)
		);
	}

	/**
	 * Settings of a popup (Theme Builder → Settings).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields(): array {
		return array(
			array(
				'id'      => 'trigger',
				'label'   => __( 'Open', 'hosturia-builder' ),
				'type'    => 'select',
				'default' => 'load',
				'options' => array(
					'load'     => __( 'After the page loads (with a delay)', 'hosturia-builder' ),
					'scroll'   => __( 'After scrolling part of the page', 'hosturia-builder' ),
					'exit'     => __( 'When the visitor is about to leave (exit intent)', 'hosturia-builder' ),
					'click'    => __( 'Only when clicked (a link or button)', 'hosturia-builder' ),
					'inactive' => __( 'After the visitor is inactive', 'hosturia-builder' ),
				),
			),
			array(
				'id'      => 'delay',
				'label'   => __( 'Delay or inactivity (seconds)', 'hosturia-builder' ),
				'type'    => 'number',
				'default' => 3,
				'min'     => 0,
				'max'     => 600,
			),
			array(
				'id'      => 'scroll',
				'label'   => __( 'Scrolled (% of the page)', 'hosturia-builder' ),
				'type'    => 'number',
				'default' => 50,
				'min'     => 1,
				'max'     => 100,
			),
			array(
				'id'      => 'selector',
				'label'   => __( 'Click on (CSS selector, optional)', 'hosturia-builder' ),
				'type'    => 'text',
				'default' => '',
				'help'    => __( 'Links to #popup-ID always open the popup (ID = this template\'s number).', 'hosturia-builder' ),
			),
			array(
				'id'      => 'frequency',
				'label'   => __( 'Show it', 'hosturia-builder' ),
				'type'    => 'select',
				'default' => 'session',
				'options' => array(
					'always'  => __( 'Every time', 'hosturia-builder' ),
					'session' => __( 'Once per visit', 'hosturia-builder' ),
					'days'    => __( 'Once every few days', 'hosturia-builder' ),
				),
			),
			array(
				'id'      => 'days',
				'label'   => __( 'Days between two showings', 'hosturia-builder' ),
				'type'    => 'number',
				'default' => 7,
				'min'     => 1,
				'max'     => 365,
			),
			array(
				'id'      => 'position',
				'label'   => __( 'Position', 'hosturia-builder' ),
				'type'    => 'select',
				'default' => 'center',
				'options' => array(
					'center' => __( 'Center', 'hosturia-builder' ),
					'start'  => __( 'Side (start)', 'hosturia-builder' ),
					'end'    => __( 'Side (end)', 'hosturia-builder' ),
					'bottom' => __( 'Bottom bar', 'hosturia-builder' ),
					'top'    => __( 'Top bar', 'hosturia-builder' ),
				),
			),
			array(
				'id'      => 'width',
				'label'   => __( 'Width', 'hosturia-builder' ),
				'type'    => 'select',
				'default' => 'md',
				'options' => array(
					'sm'   => 'S',
					'md'   => 'M',
					'lg'   => 'L',
					'full' => __( 'Full width', 'hosturia-builder' ),
				),
			),
			array(
				'id'      => 'overlay',
				'label'   => __( 'Dark overlay behind the popup', 'hosturia-builder' ),
				'type'    => 'toggle',
				'default' => true,
			),
			array(
				'id'      => 'close_outside',
				'label'   => __( 'Close when clicking outside', 'hosturia-builder' ),
				'type'    => 'toggle',
				'default' => true,
			),
		);
	}

	/**
	 * Print the popups of this page (or the editor canvas) at the end of the body.
	 */
	public function render(): void {
		$container = Plugin::container();
		if ( null === $container || is_admin() ) {
			return;
		}

		$resolver  = $container->get( TemplateResolver::class );
		$locations = $container->get( LocationRenderer::class );

		// Editing a popup: show it open, around the editor's mount point.
		if ( TemplateResolver::CANVAS === $resolver->selected( self::LOCATION ) ) {
			$this->styles();
			echo wp_kses( '<dialog open class="hb-popup hb-popup--center hb-popup--w-md">' . (string) $locations->html( self::LOCATION ) . '</dialog>', AllowedHtml::tags() );
			return;
		}

		$popups = $locations->html_each( self::LOCATION );
		if ( array() === $popups ) {
			return;
		}

		$this->styles();
		$templates = $container->get( TemplateRepository::class );
		foreach ( $popups as $id => $html ) {
			echo wp_kses( $this->dialog( (int) $id, (array) ( $templates->settings( (int) $id )['extra'] ?? array() ), $html ), AllowedHtml::tags() );
		}

		wp_enqueue_script( 'hosturia-builder-popup', HOSTURIA_BUILDER_URL . 'assets/build/frontend/popup.js', array(), HOSTURIA_BUILDER_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * One popup.
	 *
	 * @param int                  $id       Template id.
	 * @param array<string, mixed> $settings Popup settings.
	 * @param string               $html     Rendered design.
	 */
	private function dialog( int $id, array $settings, string $html ): string {
		$value = static fn( string $key ) => $settings[ $key ] ?? array_column( self::fields(), 'default', 'id' )[ $key ];

		$classes = array(
			'hb-popup',
			'hb-popup--' . sanitize_html_class( (string) $value( 'position' ) ),
			'hb-popup--w-' . sanitize_html_class( (string) $value( 'width' ) ),
		);
		if ( ! $value( 'overlay' ) ) {
			$classes[] = 'hb-popup--no-overlay';
		}

		$attributes = array(
			'id'                 => 'popup-' . $id,
			'class'              => implode( ' ', $classes ),
			'data-hb-popup'      => (string) $id,
			'data-trigger'       => (string) $value( 'trigger' ),
			'data-delay'         => (string) (int) $value( 'delay' ),
			'data-scroll'        => (string) (int) $value( 'scroll' ),
			'data-selector'      => (string) $value( 'selector' ),
			'data-frequency'     => (string) $value( 'frequency' ),
			'data-days'          => (string) (int) $value( 'days' ),
			'data-close-outside' => $value( 'close_outside' ) ? '1' : '0',
			'aria-label'         => get_the_title( $id ),
		);

		$attrs = '';
		foreach ( $attributes as $name => $attribute ) {
			$attrs .= ' ' . $name . '="' . esc_attr( $attribute ) . '"';
		}

		return '<dialog' . $attrs . '>'
			. '<button type="button" class="hb-popup__close" data-hb-popup-close aria-label="' . esc_attr__( 'Close', 'hosturia-builder' ) . '">&#10005;</button>'
			. $html . '</dialog>';
	}

	/**
	 * The shared popup CSS (once per page, only where popups are). Enqueued
	 * from wp_footer (priority 5), so WordPress prints it with the late styles.
	 */
	private function styles(): void {
		if ( $this->styled ) {
			return;
		}
		$this->styled = true;

		$css = '.hb-popup{position:fixed;inline-size:100%;max-inline-size:min(36rem,calc(100vw - 2rem));max-block-size:calc(100dvh - 2rem);padding:0;border:0;border-radius:1rem;background:var(--hb-color-background,#fff);color:var(--hb-color-text,inherit);box-shadow:0 20px 60px rgb(0 0 0/.25);overflow:auto}'
			. '.hb-popup::backdrop{background:rgb(15 23 42/.55)}.hb-popup--no-overlay::backdrop{background:transparent}'
			. '.hb-popup--w-sm{max-inline-size:min(24rem,calc(100vw - 2rem))}.hb-popup--w-lg{max-inline-size:min(48rem,calc(100vw - 2rem))}.hb-popup--w-full{max-inline-size:calc(100vw - 2rem)}'
			. '.hb-popup--start{margin-inline:1rem auto}.hb-popup--end{margin-inline:auto 1rem}'
			. '.hb-popup--bottom,.hb-popup--top{max-inline-size:100%;border-radius:0}.hb-popup--bottom{margin-block:auto 0}.hb-popup--top{margin-block:0 auto}'
			. '.hb-popup__close{position:absolute;inset-block-start:.5rem;inset-inline-end:.5rem;z-index:1;inline-size:2.25rem;block-size:2.25rem;border:0;border-radius:999px;background:color-mix(in srgb,currentColor 10%,transparent);color:inherit;font-size:1rem;cursor:pointer}'
			. '@media (prefers-reduced-motion:no-preference){.hb-popup[open]{animation:hb-popup-in .25s ease-out}}@keyframes hb-popup-in{from{opacity:0;translate:0 1rem}}';

		wp_register_style( 'hosturia-builder-popup', false, array(), HOSTURIA_BUILDER_VERSION );
		wp_add_inline_style( 'hosturia-builder-popup', $css );
		wp_enqueue_style( 'hosturia-builder-popup' );
	}
}
