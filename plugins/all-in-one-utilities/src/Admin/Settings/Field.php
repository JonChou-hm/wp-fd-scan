<?php
/**
 * A single settings field.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describes one field within a settings section: how it's labeled,
 * rendered, sanitized, and (optionally) documented.
 */
final class Field {

	/**
	 * Custom sanitize callback, if any.
	 *
	 * @var callable|null
	 */
	private $sanitize_cb;

	/**
	 * Field id, unique within its section.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Field label.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Field type.
	 *
	 * @var string
	 */
	public $type;

	/**
	 * Default value.
	 *
	 * @var mixed
	 */
	public $default;

	/**
	 * Type-specific args.
	 *
	 * @var array
	 */
	public $args;

	/**
	 * Documentation panel content.
	 *
	 * @var Doc|null
	 */
	public $doc;

	/**
	 * Ordering within its section.
	 *
	 * @var int
	 */
	public $priority;

	/**
	 * Constructor.
	 *
	 * @param string        $id       Field id, unique within its section.
	 * @param string        $label    Field label.
	 * @param string        $type     Field type: checkbox|text|password|number|textarea|code|html|color|button_link|select|media|page|post_types|checklist|email, or a custom type handled via the `aiou_settings_render_field` filter.
	 * @param mixed         $default  Default value.
	 * @param array         $args     Type-specific args (e.g. 'choices' for select/radio/post_types/checklist -- an array, or a Closure returning one when the list is only complete after `init`, 'toggle_label' for checkbox, 'post_type'/'none_label' for page (see PagePicker), 'language' (css|javascript|html) for code, 'placeholder'/'description' for text), plus the universal 'label_above' (true: span the full width with the label above the control, for wide controls) and 'depends_on' (another field id in the same section -- a checkbox, or a select whose "off" choice is '', '0' or 'off'; while it is off this field's row is shown disabled and, for a checkbox, switched off, both server-side and live via JS; a `radio` counts as off on the same choices; add 'depends_hide' => true to hide the row instead of greying it out).
	 * @param callable|null $sanitize Custom sanitizer `function( $value, Field $field )`. Falls back to a sane default per type.
	 * @param Doc|null      $doc      Documentation panel content.
	 * @param int           $priority Ordering within its section.
	 */
	public function __construct(
		string $id,
		string $label,
		string $type = 'checkbox',
		// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- `default` is the clearest name for this concept (matches common convention, e.g. dict.get(key, default)); used as a public property throughout the codebase.
		$default = '',
		array $args = array(),
		?callable $sanitize = null,
		?Doc $doc = null,
		int $priority = 10
	) {
		$this->id          = $id;
		$this->label       = $label;
		$this->type        = $type;
		$this->default     = $default;
		$this->args        = $args;
		$this->doc         = $doc;
		$this->priority    = $priority;
		$this->sanitize_cb = $sanitize;
	}

	/**
	 * Sanitize a raw submitted/imported value for this field.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public function sanitize( $value ) {

		if ( null !== $this->sanitize_cb ) {
			return ( $this->sanitize_cb )( $value, $this );
		}

		return FieldRenderer::default_sanitize( $this->type, $value, $this->args );
	}
}
