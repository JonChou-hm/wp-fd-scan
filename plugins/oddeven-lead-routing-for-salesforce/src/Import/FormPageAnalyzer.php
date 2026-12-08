<?php
/**
 * Reads the forms out of a rendered WordPress page.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Import;

use OddevenLeadRouting\Adapters\Cf7Adapter;
use OddevenLeadRouting\Adapters\FormidableAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the HTML of a live page into a list of the forms on it, each with the field
 * keys and labels a feed mapping would use.
 *
 * This is the same work a person does by viewing the page source and reading
 * `item_meta[82][first]` out of it, which is error-prone and which nobody should have
 * to do. It reads only what the markup says; it never asks the host plugin, because
 * the page may belong to a different site from the one this plugin runs on.
 *
 * Every form found is reported, supported or not, so that "nothing happened" is never
 * the outcome. A WPForms form is named as WPForms and marked unsupported rather than
 * being silently ignored, and a page with no form at all says so.
 *
 * Pure: HTML in, an array out, no WordPress calls. That keeps it testable against
 * saved copies of real pages.
 */
final class FormPageAnalyzer {

	/**
	 * Form plugins recognised but not supported, by a CSS marker and a display name.
	 *
	 * @var array<string, string>
	 */
	private const UNSUPPORTED = array(
		'wpforms-form'    => 'WPForms',
		'gform_wrapper'   => 'Gravity Forms',
		'gform_fields'    => 'Gravity Forms',
		'nf-form-cont'    => 'Ninja Forms',
		'nf-form-layout'  => 'Ninja Forms',
		'fluentform'      => 'Fluent Forms',
		'frm-fluent-form' => 'Fluent Forms',
		'elementor-form'  => 'Elementor Pro Forms',
		'forminator-ui'   => 'Forminator',
		'wpcf7-form'      => '',
		'frm-show-form'   => '',
	);

	/**
	 * Analyse a page.
	 *
	 * @param string $html Rendered HTML.
	 * @return array<int, array{plugin: string, plugin_label: string, supported: bool, form_id: string, title: string, fields: array<string, array{label: string, type: string}>, reason: string}>
	 *         One entry per form found, in page order. Empty when the page has no form.
	 */
	public static function analyze( string $html ): array {
		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return array();
		}

		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );

		// The prefix pins the charset so multibyte labels survive; real pages declare
		// one in <head>, but a fragment pasted from a browser may not.
		$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new \DOMXPath( $document );
		$forms = array();

		foreach ( self::elements( $xpath, '//form' ) as $form ) {
			$forms[] = self::describe( $form, $xpath );
		}

		return $forms;
	}

	/**
	 * Describe one form element.
	 *
	 * @param \DOMElement $form  The form.
	 * @param \DOMXPath   $xpath Query helper.
	 * @return array{plugin: string, plugin_label: string, supported: bool, form_id: string, title: string, fields: array<string, array{label: string, type: string}>, reason: string}
	 */
	private static function describe( \DOMElement $form, \DOMXPath $xpath ): array {
		$classes = ' ' . $form->getAttribute( 'class' ) . ' ' . $form->getAttribute( 'id' ) . ' ';

		if ( false !== strpos( $classes, ' frm-show-form ' ) || null !== self::hidden( $form, $xpath, 'frm_action' ) ) {
			return self::formidable( $form, $xpath );
		}

		if ( false !== strpos( $classes, ' wpcf7-form ' ) || null !== self::hidden( $form, $xpath, '_wpcf7' ) ) {
			return self::cf7( $form, $xpath );
		}

		foreach ( self::UNSUPPORTED as $marker => $label ) {
			if ( '' === $label ) {
				continue;
			}

			$inside = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $marker . ' ")]', $form );
			$around = $xpath->query( 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " ' . $marker . ' ")]', $form );

			if ( false !== strpos( $classes, ' ' . $marker . ' ' ) || ( $inside && $inside->length > 0 ) || ( $around && $around->length > 0 ) ) {
				return self::unsupported( $label, $form );
			}
		}

		// The search box, the comment form and the login form are all forms too. They
		// are reported so the message can say what was found, but named for what they
		// are rather than as an unknown plugin.
		$name = $form->getAttribute( 'id' );
		$name = '' !== $name ? $name : $form->getAttribute( 'class' );

		return array(
			'plugin'       => '',
			'plugin_label' => '' !== $name ? $name : 'form',
			'supported'    => false,
			'form_id'      => '',
			'title'        => '',
			'fields'       => array(),
			'reason'       => 'not_a_form_plugin',
		);
	}

	/**
	 * A form from a plugin this one does not deliver from.
	 *
	 * @param string      $label Plugin name.
	 * @param \DOMElement $form  The form.
	 * @return array{plugin: string, plugin_label: string, supported: bool, form_id: string, title: string, fields: array<string, array{label: string, type: string}>, reason: string}
	 */
	private static function unsupported( string $label, \DOMElement $form ): array {
		return array(
			'plugin'       => '',
			'plugin_label' => $label,
			'supported'    => false,
			'form_id'      => $form->getAttribute( 'id' ),
			'title'        => '',
			'fields'       => array(),
			'reason'       => 'unsupported_plugin',
		);
	}

	/**
	 * A Formidable Forms form.
	 *
	 * Fields are keyed the way {@see FormidableAdapter} keys them: the numeric field
	 * id, with combo parts as `82.first`. The honeypot, the captcha, the submit
	 * button and Formidable's own bookkeeping inputs are left out.
	 *
	 * @param \DOMElement $form  The form.
	 * @param \DOMXPath   $xpath Query helper.
	 * @return array{plugin: string, plugin_label: string, supported: bool, form_id: string, title: string, fields: array<string, array{label: string, type: string}>, reason: string}
	 */
	private static function formidable( \DOMElement $form, \DOMXPath $xpath ): array {
		$form_id = (string) self::hidden( $form, $xpath, 'form_id' );
		$fields  = array();

		foreach ( self::elements( $xpath, './/input|.//select|.//textarea', $form ) as $control ) {
			$name = $control->getAttribute( 'name' );
			$type = self::control_type( $control );

			if ( 1 !== preg_match( '/^item_meta\[(\d+)\](?:\[([a-z0-9_]*)\])?$/i', $name, $match ) || '0' === $match[1] ) {
				continue;
			}

			if ( 'hidden' === $type || 'submit' === $type || false !== strpos( ' ' . $control->getAttribute( 'class' ) . ' ', ' frm_verify ' ) ) {
				continue;
			}

			$id   = $match[1];
			$part = isset( $match[2] ) ? $match[2] : '';

			if ( '' !== $part ) {
				// A checkbox group posts with an empty trailing bracket pair; a combo part
				// posts with the part name in it.
				$key   = $id . FormidableAdapter::PART_SEPARATOR . $part;
				$label = self::formidable_label( $id, $xpath, $form ) . ' — ' . self::formidable_part_label( $control, $part, $xpath );
			} else {
				$key   = $id;
				$label = self::formidable_label( $id, $xpath, $form );
			}

			if ( isset( $match[2] ) && '' === $part ) {
				$key  = $id;
				$type = 'checkbox';
			}

			if ( isset( $fields[ $key ] ) ) {
				continue;
			}

			$fields[ $key ] = array(
				'label' => '' !== $label ? $label : $key,
				'type'  => $type,
			);
		}

		$legend = $xpath->query( './/legend[contains(concat(" ", normalize-space(@class), " "), " frm_screen_reader ")]', $form );
		$title  = $legend && $legend->length > 0 ? self::text( $legend->item( 0 ) ) : '';

		if ( '' === $title ) {
			$title = (string) self::hidden( $form, $xpath, 'form_key' );
		}

		return array(
			'plugin'       => FormidableAdapter::SOURCE_ID,
			'plugin_label' => 'Formidable Forms',
			'supported'    => '' !== $form_id && array() !== $fields,
			'form_id'      => $form_id,
			'title'        => $title,
			'fields'       => $fields,
			'reason'       => '' === $form_id ? 'no_form_id' : ( array() === $fields ? 'no_fields' : '' ),
		);
	}

	/**
	 * The label Formidable prints for a field id.
	 *
	 * @param string      $id    Field id.
	 * @param \DOMXPath   $xpath Query helper.
	 * @param \DOMElement $form  The form.
	 * @return string
	 */
	private static function formidable_label( string $id, \DOMXPath $xpath, \DOMElement $form ): string {
		$label = $xpath->query( './/*[@id="frm_field_' . $id . '_container"]//*[contains(concat(" ", normalize-space(@class), " "), " frm_primary_label ")]', $form );

		return $label && $label->length > 0 ? self::text( $label->item( 0 ) ) : '';
	}

	/**
	 * The sub-label of a combo part: the screen-reader label beside the input.
	 *
	 * @param \DOMElement $control The input.
	 * @param string      $part    Part name.
	 * @param \DOMXPath   $xpath   Query helper.
	 * @return string
	 */
	private static function formidable_part_label( \DOMElement $control, string $part, \DOMXPath $xpath ): string {
		$id = $control->getAttribute( 'id' );

		if ( '' !== $id ) {
			$label = $xpath->query( '//label[@for="' . $id . '"]' );

			if ( $label && $label->length > 0 ) {
				$text = self::text( $label->item( 0 ) );

				if ( '' !== $text ) {
					return $text;
				}
			}
		}

		return ucfirst( $part );
	}

	/**
	 * A Contact Form 7 form.
	 *
	 * Fields are keyed by tag name, as {@see Cf7Adapter} keys them.
	 *
	 * @param \DOMElement $form  The form.
	 * @param \DOMXPath   $xpath Query helper.
	 * @return array{plugin: string, plugin_label: string, supported: bool, form_id: string, title: string, fields: array<string, array{label: string, type: string}>, reason: string}
	 */
	private static function cf7( \DOMElement $form, \DOMXPath $xpath ): array {
		$form_id = (string) self::hidden( $form, $xpath, '_wpcf7' );
		$fields  = array();

		foreach ( self::elements( $xpath, './/input|.//select|.//textarea', $form ) as $control ) {
			$name = $control->getAttribute( 'name' );
			$type = self::control_type( $control );

			if ( '' === $name || 0 === strpos( $name, '_wpcf7' ) || 0 === strpos( $name, '_wpnonce' ) || 'g-recaptcha-response' === $name ) {
				continue;
			}

			if ( 'hidden' === $type || 'submit' === $type ) {
				continue;
			}

			$key = preg_replace( '/\[\]$/', '', $name );

			if ( ! is_string( $key ) || '' === $key || isset( $fields[ $key ] ) ) {
				continue;
			}

			$fields[ $key ] = array(
				'label' => self::cf7_label( $control, $xpath, $key ),
				'type'  => $key !== $name ? 'checkbox' : $type,
			);
		}

		return array(
			'plugin'       => Cf7Adapter::SOURCE_ID,
			'plugin_label' => 'Contact Form 7',
			'supported'    => '' !== $form_id && array() !== $fields,
			'form_id'      => $form_id,
			'title'        => '',
			'fields'       => $fields,
			'reason'       => '' === $form_id ? 'no_form_id' : ( array() === $fields ? 'no_fields' : '' ),
		);
	}

	/**
	 * The best label available for a Contact Form 7 control.
	 *
	 * CF7 markup is whatever the site author typed, so the label may wrap the control,
	 * point at it with `for`, or not exist. The tag name is the fallback, and it is
	 * also what the mapping will use, so it is never wrong -- merely terse.
	 *
	 * @param \DOMElement $control The input.
	 * @param \DOMXPath   $xpath   Query helper.
	 * @param string      $key     Tag name.
	 * @return string
	 */
	private static function cf7_label( \DOMElement $control, \DOMXPath $xpath, string $key ): string {
		$id = $control->getAttribute( 'id' );

		if ( '' !== $id ) {
			$label = $xpath->query( '//label[@for="' . $id . '"]' );

			if ( $label && $label->length > 0 && '' !== self::text( $label->item( 0 ) ) ) {
				return self::text( $label->item( 0 ) );
			}
		}

		$wrapping = $xpath->query( 'ancestor::label[1]', $control );

		if ( $wrapping && $wrapping->length > 0 ) {
			$text = self::text( $wrapping->item( 0 ) );

			if ( '' !== $text ) {
				return $text;
			}
		}

		return $key;
	}

	/**
	 * The value of a hidden input by name, if the form has one.
	 *
	 * @param \DOMElement $form  The form.
	 * @param \DOMXPath   $xpath Query helper.
	 * @param string      $name  Input name.
	 * @return string|null
	 */
	private static function hidden( \DOMElement $form, \DOMXPath $xpath, string $name ): ?string {
		$input = $xpath->query( './/input[@name="' . $name . '"]', $form );

		if ( ! $input || 0 === $input->length ) {
			return null;
		}

		$element = $input->item( 0 );

		return $element instanceof \DOMElement ? $element->getAttribute( 'value' ) : null;
	}

	/**
	 * The elements an XPath query finds, as a plain list.
	 *
	 * @param \DOMXPath        $xpath   Query helper.
	 * @param string           $query   XPath expression.
	 * @param \DOMElement|null $context Element to query within.
	 * @return array<int, \DOMElement>
	 */
	private static function elements( \DOMXPath $xpath, string $query, ?\DOMElement $context = null ): array {
		$found    = null === $context ? $xpath->query( $query ) : $xpath->query( $query, $context );
		$elements = array();

		if ( ! $found instanceof \DOMNodeList ) {
			return $elements;
		}

		foreach ( $found as $node ) {
			if ( $node instanceof \DOMElement ) {
				$elements[] = $node;
			}
		}

		return $elements;
	}

	/**
	 * The control's type: the input type, or the tag name for selects and textareas.
	 *
	 * @param \DOMElement $control The control.
	 * @return string
	 */
	private static function control_type( \DOMElement $control ): string {
		$tag = strtolower( $control->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.

		if ( 'input' !== $tag ) {
			return $tag;
		}

		$type = strtolower( $control->getAttribute( 'type' ) );

		return '' !== $type ? $type : 'text';
	}

	/**
	 * Visible text of a node, collapsed, without a required marker.
	 *
	 * @param \DOMNode|null $node The node.
	 * @return string
	 */
	private static function text( ?\DOMNode $node ): string {
		if ( null === $node ) {
			return '';
		}

		$text = preg_replace( '/\s+/u', ' ', $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
		$text = is_string( $text ) ? trim( $text ) : '';

		return trim( rtrim( $text, '*' ) );
	}
}
