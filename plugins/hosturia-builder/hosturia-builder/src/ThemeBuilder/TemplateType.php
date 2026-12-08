<?php
/**
 * A Theme Builder template type.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Header, footer or a content type such as Single or Archive.
 *
 * Several types can share one location: all content types use "content",
 * and $applies decides which of them may be used on the current request
 * (Single only on single pages, Archive only on archives, ...).
 */
final class TemplateType {

	public const LOCATION_CONTENT = 'content';

	/**
	 * Constructor.
	 *
	 * @param string        $id       Type id (a-z, 0-9, _).
	 * @param string        $label    Translated label.
	 * @param string        $location Location it fills: header, footer, content, or '' (not rendered by location).
	 * @param string        $tag      Wrapper element of the rendered location.
	 * @param \Closure|null $applies  fn( QueryContext ): bool — when the type may be used; null = always.
	 * @param string        $preview  Preview kind for the editor: single, archive, search, not_found, or ''.
	 * @param bool          $conditional Whether templates are placed by display conditions
	 *                                   (false for parts used by widgets, such as loop items).
	 * @param bool          $multiple    Whether every matching template is shown (popups), not one winner.
	 * @param array         $fields      Extra settings fields: [ { id, label, type: select|number|text|toggle, options?, default?, min?, max? } ].
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $label,
		public readonly string $location = '',
		public readonly string $tag = 'div',
		private readonly ?\Closure $applies = null,
		public readonly string $preview = '',
		public readonly bool $conditional = true,
		public readonly bool $multiple = false,
		public readonly array $fields = array()
	) {}

	/**
	 * Whether this type may be used for the current request.
	 *
	 * @param QueryContext $context Request context.
	 */
	public function applies( QueryContext $context ): bool {
		return null === $this->applies || (bool) ( $this->applies )( $context );
	}

	/**
	 * Whether this type replaces the main content (single, archive, ...).
	 */
	public function is_content(): bool {
		return self::LOCATION_CONTENT === $this->location;
	}

	/**
	 * Data for the admin screens and the editor.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'label'       => $this->label,
			'location'    => $this->location,
			'preview'     => $this->preview,
			'conditional' => $this->conditional,
			'multiple'    => $this->multiple,
			'fields'      => $this->fields,
		);
	}
}
