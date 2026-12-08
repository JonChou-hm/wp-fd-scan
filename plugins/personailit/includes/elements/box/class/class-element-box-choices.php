<?php
/**
 * Box element — its options, in the shared "choice" format.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads this element's saved boxes and hands them to core code in the
 * format every choice element shares (see
 * PersoNailit_Element_Choice_Interface) — the only place outside the
 * sanitizer that knows boxes live in $settings['boxes'].
 *
 * Extracted from PersoNailit_Element_Box (see that file for the
 * reasoning behind the split). The common fields are filled in by
 * PersoNailit_Element_Choice_Values::build(); this class only decides
 * where the rows are and how each one's swatch is drawn.
 */
class PersoNailit_Element_Box_Choices {

	/**
	 * @var PersoNailit_Element_Box
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Box $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * This element's boxes, normalized, in the order the store owner
	 * arranged them. Rows without a stable id are left out.
	 *
	 * @param array $settings The element's saved settings.
	 * @return array[] See PersoNailit_Element_Choice_Interface::get_choice_values().
	 */
	public function get_choice_values( array $settings ) {

		$default = isset( $settings['default_box'] ) ? (string) $settings['default_box'] : '';
		$rows    = isset( $settings['boxes'] ) && is_array( $settings['boxes'] ) ? array_values( $settings['boxes'] ) : array();
		$values  = array();

		foreach ( $rows as $position => $row ) {

			if ( empty( $row['id'] ) ) {
				continue;
			}

			$values[] = PersoNailit_Element_Choice_Values::build(
				$row,
				/* translators: %d: box position, used when no name was given. */
				sprintf( __( 'Box #%d', 'personailit' ), $position + 1 ),
				$this->get_swatch( $row ),
				'' !== $default && (string) $row['id'] === $default
			);
		}

		return $values;
	}

	/**
	 * A box is drawn as its own image only when "Show as image" is on
	 * AND an image is actually set — otherwise as its name.
	 *
	 * @param array $row Saved box row.
	 * @return array Swatch descriptor.
	 */
	private function get_swatch( array $row ) {

		$box_image_id = ! empty( $row['box_image_id'] ) ? absint( $row['box_image_id'] ) : 0;

		if ( isset( $row['show_as_image'] ) && 'yes' === $row['show_as_image'] && $box_image_id ) {
			return array(
				'kind'     => PersoNailit_Element_Choice_Interface::SWATCH_IMAGE,
				'image_id' => $box_image_id,
			);
		}

		return array( 'kind' => PersoNailit_Element_Choice_Interface::SWATCH_TEXT );
	}
}
