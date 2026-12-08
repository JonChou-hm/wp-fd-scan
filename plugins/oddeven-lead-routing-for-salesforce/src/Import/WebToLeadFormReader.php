<?php
/**
 * Reads a Salesforce-generated Web-to-Lead form.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the HTML Salesforce generates under Setup → Web-to-Lead into the destination
 * side of a mapping: the parameter names it accepts, the labels it gave them, the
 * org id, and the fixed values its hidden inputs carry.
 *
 * That form is the one artefact a Salesforce administrator has already produced that
 * names every custom field by its `00N…` id, so reading it saves the person who
 * maintains the WordPress side from ever having to know those ids. It is also where
 * the decisions that are not fields live -- `recordType`, `lead_source`, a fixed
 * `country` -- and those become fixed-value rows rather than being lost.
 *
 * Pure: HTML in, an array out. The bookkeeping Salesforce puts in the form is set
 * aside deliberately: `oid` is the org id and belongs on the feed, `retURL` only
 * matters to a browser, and `debug` / `debugEmail` must never travel in a mapping.
 */
final class WebToLeadFormReader {

	/**
	 * Hidden inputs that are not fixed values.
	 *
	 * @var array<int, string>
	 */
	private const BOOKKEEPING = array( 'oid', 'returl', 'debug', 'debugemail', 'encoding' );

	/**
	 * Read a Web-to-Lead form.
	 *
	 * @param string $html The form's HTML, or a page containing it.
	 * @return array{found: bool, oid: string, sandbox: bool, fields: array<string, array{label: string, type: string}>, fixed: array<string, string>}
	 */
	public static function read( string $html ): array {
		$result = array(
			'found'   => false,
			'oid'     => '',
			'sandbox' => false,
			'fields'  => array(),
			'fixed'   => array(),
		);

		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return $result;
		}

		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new \DOMXPath( $document );
		$form  = self::web_to_lead_form( $xpath );

		if ( null === $form ) {
			return $result;
		}

		$result['found']   = true;
		$result['sandbox'] = false !== stripos( $form->getAttribute( 'action' ), 'test.salesforce.com' );

		$controls = $xpath->query( './/input|.//select|.//textarea', $form );

		foreach ( $controls instanceof \DOMNodeList ? $controls : array() as $control ) {
			if ( ! $control instanceof \DOMElement ) {
				continue;
			}

			$name = trim( $control->getAttribute( 'name' ) );
			$tag  = strtolower( $control->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			$type = 'input' === $tag ? strtolower( $control->getAttribute( 'type' ) ) : $tag;
			$type = '' !== $type ? $type : 'text';

			if ( '' === $name || in_array( $type, array( 'submit', 'button', 'reset', 'image' ), true ) ) {
				continue;
			}

			if ( 'hidden' === $type ) {
				$lower = strtolower( $name );

				if ( 'oid' === $lower ) {
					$result['oid'] = trim( $control->getAttribute( 'value' ) );
				} elseif ( ! in_array( $lower, self::BOOKKEEPING, true ) ) {
					$result['fixed'][ $name ] = trim( $control->getAttribute( 'value' ) );
				}

				continue;
			}

			if ( isset( $result['fields'][ $name ] ) ) {
				continue;
			}

			$result['fields'][ $name ] = array(
				'label' => self::label_for( $control, $xpath, $name ),
				'type'  => $type,
			);
		}

		return $result;
	}

	/**
	 * The form that posts to Salesforce's Web-to-Lead servlet, or the only form when
	 * the HTML is a bare fragment with no action.
	 *
	 * @param \DOMXPath $xpath Query helper.
	 * @return \DOMElement|null
	 */
	private static function web_to_lead_form( \DOMXPath $xpath ): ?\DOMElement {
		$forms = $xpath->query( '//form' );

		if ( ! $forms instanceof \DOMNodeList ) {
			return null;
		}

		foreach ( $forms as $form ) {
			if ( $form instanceof \DOMElement && false !== stripos( $form->getAttribute( 'action' ), 'servlet.WebToLead' ) ) {
				return $form;
			}
		}

		// No action pointing at Salesforce, but an oid inside a form is proof enough:
		// nothing else uses that name.
		foreach ( $forms as $form ) {
			if ( ! $form instanceof \DOMElement ) {
				continue;
			}

			$oid = $xpath->query( './/input[@name="oid"]', $form );

			if ( $oid instanceof \DOMNodeList && $oid->length > 0 ) {
				return $form;
			}
		}

		return null;
	}

	/**
	 * The label Salesforce (or the site author) attached to a control.
	 *
	 * Generated forms use `<label for="name">`; hand-built ones may wrap the control.
	 * The parameter name is the fallback, made readable.
	 *
	 * @param \DOMElement $control The control.
	 * @param \DOMXPath   $xpath   Query helper.
	 * @param string      $name    Parameter name.
	 * @return string
	 */
	private static function label_for( \DOMElement $control, \DOMXPath $xpath, string $name ): string {
		foreach ( array_unique( array( $control->getAttribute( 'id' ), $name ) ) as $id ) {
			if ( '' === $id ) {
				continue;
			}

			$labels = $xpath->query( '//label[@for="' . $id . '"]' );

			if ( $labels instanceof \DOMNodeList && $labels->length > 0 ) {
				$text = self::text( $labels->item( 0 ) );

				if ( '' !== $text ) {
					return $text;
				}
			}
		}

		$wrapping = $xpath->query( 'ancestor::label[1]', $control );

		if ( $wrapping instanceof \DOMNodeList && $wrapping->length > 0 ) {
			$text = self::text( $wrapping->item( 0 ) );

			if ( '' !== $text ) {
				return $text;
			}
		}

		return ucwords( str_replace( '_', ' ', $name ) );
	}

	/**
	 * Visible text of a node, collapsed, without a required marker or trailing colon.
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

		// Hand-built forms often append "required" or "*" to the label text.
		$text = preg_replace( '/\s*(\*|required|optional)\s*$/i', '', $text );

		return is_string( $text ) ? trim( rtrim( trim( $text ), ':*' ) ) : '';
	}
}
