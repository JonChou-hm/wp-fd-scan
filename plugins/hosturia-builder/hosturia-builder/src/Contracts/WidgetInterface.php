<?php
/**
 * Widget contract.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Contracts;

use Hosturia\Builder\Rendering\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Every widget (built in, or from a developer)
 * implements this. Most widgets extend AbstractWidget instead of implementing it directly.
 */
interface WidgetInterface {

	/**
	 * Unique slug, for example "heading" or "acme-price-card".
	 */
	public function get_name(): string;

	/**
	 * Whether the widget can hold child widgets.
	 */
	public function is_container(): bool;

	/**
	 * Classes always added to the root element.
	 *
	 * @return string[]
	 */
	public function get_base_classes(): array;

	/**
	 * Front-end script this widget needs: a file name in assets/build/frontend,
	 * a registered WordPress script as "wp:handle", several separated by
	 * commas, or ''.
	 */
	public function get_script(): string;

	/**
	 * Controls keyed by setting id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_controls(): array;

	/**
	 * Render the widget.
	 *
	 * @param array<string, mixed>  $data       Sanitized settings (responsive values resolved to desktop).
	 * @param array<string, string> $attributes Root element attributes (class, id), not yet escaped.
	 * @param string                $children   Rendered child HTML (containers only).
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Classes of named inner elements (not yet escaped).
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string;

	/**
	 * Definition sent to the editor.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array;
}
