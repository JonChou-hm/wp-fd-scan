<?php
/**
 * Color element — its options, in the shared "choice" format.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads this element's saved colors and hands them to core code in the
 * format every choice element shares (see
 * PersoNailit_Element_Choice_Interface) — the only place outside the
 * sanitizer that knows colors live in $settings['colors'].
 *
 * Extracted from PersoNailit_Element_Color (see that file for the
 * reasoning behind the split). The common fields are filled in by
 * PersoNailit_Element_Choice_Values::build(); this class only decides
 * where the rows are and how each one's swatch is drawn.
 */
class PersoNailit_Element_Color_Choices {

	/**
	 * @var PersoNailit_Element_Color
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Color $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * This element's colors, normalized, in the order the store owner
	 * arranged them. Rows without a stable id are left out.
	 *
	 * @param array $settings The element's saved settings.
	 * @return array[] See PersoNailit_Element_Choice_Interface::get_choice_values().
	 */
	public function get_choice_values( array $settings ) {

		$default = isset( $settings['default_color'] ) ? (string) $settings['default_color'] : '';
		$rows    = isset( $settings['colors'] ) && is_array( $settings['colors'] ) ? array_values( $settings['colors'] ) : array();
		$values  = array();

		foreach ( $rows as $position => $row ) {

			if ( empty( $row['id'] ) ) {
				continue;
			}

			$values[] = PersoNailit_Element_Choice_Values::build(
				$row,
				/* translators: %d: color position, used when no name was given. */
				sprintf( __( 'Color #%d', 'personailit' ), $position + 1 ),
				$this->get_swatch( $row ),
				'' !== $default && (string) $row['id'] === $default
			);
		}

		return $values;
	}

	/**
	 * A color is always drawn as its own hex color.
	 *
	 * @param array $row Saved color row.
	 * @return array Swatch descriptor.
	 */
	private function get_swatch( array $row ) {

		return array(
			'kind'  => PersoNailit_Element_Choice_Interface::SWATCH_COLOR,
			'value' => isset( $row['hex'] ) ? (string) $row['hex'] : '',
		);
	}
}
