<?php
/**
 * Markup for the native field editor meta box.
 *
 * Presentation only: it prints the form controls for a post's fields. Saving
 * and value cleaning are handled by CBAH_Native_Editor and
 * CBAH_Native_Field_Sanitizer.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBAH_Native_Field_Renderer {

	/** @var array Field definitions keyed by post type. */
	private $schema;

	public function __construct( array $schema ) {
		$this->schema = $schema;
	}

	/**
	 * Select choices for a field. The currency list is built on first use, while an
	 * admin screen is rendering, because translating it earlier than `init` is not
	 * allowed and plugins add their cbah_currency_pairs filters after this file loads.
	 *
	 * @param array $field Field definition.
	 * @return array<string,string>
	 */
	private function choices_for( $field ) {
		if ( isset( $field['choices_source'] ) && 'currency_pairs' === $field['choices_source'] ) {
			static $currency_choices = null;
			if ( null === $currency_choices ) {
				$currency_choices = CBAH_Currency_Pairs::get_choices();
			}
			return $currency_choices;
		}

		return isset( $field['choices'] ) ? (array) $field['choices'] : array();
	}
	private function label( $field ) {
		return isset( $field['label'] ) ? CBAH_Native_Strings::translate( $field['label'] ) : $field['name'];
	}
	private function render_input( $field, $name, $value, $repeater_row = false ) {
		$type = $field['type'];
		$input_id = 'cbah-native-' . substr( md5( $name ), 0, 16 );
		$aria_label = $this->label( $field );
		if ( 'hidden' === $type ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
			return;
		}
		if ( 'select' === $type ) {
			echo '<select ' . ( $repeater_row ? '' : ' id="' . esc_attr( $input_id ) . '"' ) . ' aria-label="' . esc_attr( $aria_label ) . '" name="' . esc_attr( $name ) . '">';
			if ( isset( $field['placeholder'] ) ) {
				echo '<option value="" ' . selected( '', (string) $value, false ) . '>' . esc_html( CBAH_Native_Strings::translate( $field['placeholder'] ) ) . '</option>';
			}
			$choices = $this->choices_for( $field );
			foreach ( $choices as $key => $text ) {
				echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( CBAH_Native_Strings::translate( $text ) ) . '</option>';
			}
			if ( '' !== (string) $value && ! isset( $choices[ (string) $value ] ) ) { echo '<option selected value="' . esc_attr( (string) $value ) . '">' . esc_html( (string) $value ) . ' (' . esc_html__( 'legacy', 'spindle-market-research' ) . ')</option>'; }
			echo '</select>';
			return;
		}
		// The native editor should provide WordPress rich-text editing, not only a plain textarea.
		// Repeater templates retain textareas because dynamically cloned wp_editor instances
		// cannot safely share TinyMCE IDs. The same HTML metadata is preserved in both modes.
		if ( 'wysiwyg' === $type && false === strpos( $name, '[rows]' ) ) {
			$editor_id = $input_id;
			wp_editor( (string) $value, $editor_id, array(
				'textarea_name' => $name,
				'textarea_rows' => 10,
				'media_buttons' => current_user_can( 'upload_files' ),
			) );
			return;
		}
		if ( in_array( $type, array( 'textarea', 'wysiwyg' ), true ) ) {
			echo '<textarea ' . ( $repeater_row ? '' : ' id="' . esc_attr( $input_id ) . '"' ) . ' aria-label="' . esc_attr( $aria_label ) . '" class="widefat' . ( 'wysiwyg' === $type ? ' cbah-native-rich-value' : ( 'growth_drivers' === $field['name'] && $repeater_row ? ' cbah-native-drivers-source' : '' ) ) . '" rows="' . ( 'wysiwyg' === $type ? '5' : '4' ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( 'textarea' === $type ? CBAH_Native_Field_Sanitizer::plain_text( $value ) : (string) $value ) . '</textarea>';
			if ( 'growth_drivers' === $field['name'] && $repeater_row ) {
				echo '<div class="cbah-native-rich-preview">' . nl2br( esc_html( CBAH_Native_Field_Sanitizer::plain_text( $value ) ) ) . '</div>';
				echo '<button type="button" class="button cbah-native-drivers-edit">' . esc_html__( 'Edit text', 'spindle-market-research' ) . '</button>';
			}
			if ( 'wysiwyg' === $type ) {
				echo '<div class="cbah-native-rich-preview" aria-label="' . esc_attr( $aria_label ) . '">' . nl2br( esc_html( CBAH_Native_Field_Sanitizer::plain_text( $value ) ) ) . '</div>';
				echo '<button type="button" class="button cbah-native-rich-edit">' . esc_html__( 'Visual editor', 'spindle-market-research' ) . '</button>';
			}
			return;
		}
		if ( 'date_picker' === $type ) {
			// ACF stores dates as Ymd, whereas HTML date controls need Y-m-d.
			// Preserve unknown legacy values via text rather than silently clearing them.
			$stored = trim( (string) $value );
			$iso = CBAH_Native_Field_Sanitizer::date_to_iso( $stored );
			if ( '' !== $iso || '' === $stored ) {
				echo '<input ' . ( $repeater_row ? '' : ' id="' . esc_attr( $input_id ) . '"' ) . ' aria-label="' . esc_attr( $aria_label ) . '" class="widefat cbah-native-date" type="date" name="' . esc_attr( $name ) . '" value="' . esc_attr( $iso ) . '">';
			} else {
				echo '<input ' . ( $repeater_row ? '' : ' id="' . esc_attr( $input_id ) . '"' ) . ' aria-label="' . esc_attr( $aria_label ) . '" class="widefat cbah-native-date-legacy" type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $stored ) . '">';
				echo '<small class="description">' . esc_html__( 'Unrecognized legacy date: retained without conversion. Enter YYYY-MM-DD to use the calendar.', 'spindle-market-research' ) . '</small>';
			}
			return;
		}
		$html_type = in_array( $type, array( 'url', 'number' ), true ) ? $type : 'text';
		echo '<input ' . ( $repeater_row ? '' : ' id="' . esc_attr( $input_id ) . '"' ) . ' aria-label="' . esc_attr( $aria_label ) . '" class="widefat" type="' . esc_attr( $html_type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		if ( 'url' === $type ) { echo ' <button type="button" class="button cbah-native-media">' . esc_html__( 'Choose file', 'spindle-market-research' ) . '</button>'; }
	}
	public function render_box( $post ) {
		wp_nonce_field( 'cbah_native_save_' . $post->ID, 'cbah_native_nonce' );
		echo '<div class="cbah-native-editor">';
		foreach ( $this->schema[ $post->post_type ] as $field ) {
			$name = $field['name'];
			if ( 'repeater' !== $field['type'] ) {
				$value = get_post_meta( $post->ID, $name, true );
				echo '<div class="cbah-native-field"><label for="cbah-native-' . esc_attr( substr( md5( 'cbah_native[fields][' . $name . ']' ), 0, 16 ) ) . '"><strong>' . esc_html( $this->label( $field ) ) . '</strong></label>';
				$this->render_input( $field, 'cbah_native[fields][' . $name . ']', $value );
				if ( ! empty( $field['instructions'] ) ) { echo '<p class="description">' . esc_html( CBAH_Native_Strings::translate( $field['instructions'] ) ) . '</p>'; }
				echo '</div>';
				continue;
			}
			$rows = cbah_get_field( $name, $post->ID );
			if ( ! is_array( $rows ) ) { $rows = array(); }
			echo '<fieldset class="cbah-native-repeater" data-repeater="' . esc_attr( $name ) . '"><legend>' . esc_html( $this->label( $field ) ) . '</legend>';
			echo '<input type="hidden" name="cbah_native[present][' . esc_attr( $name ) . ']" value="1">';
			if ( ! empty( $field['instructions'] ) ) { echo '<p class="description">' . esc_html( CBAH_Native_Strings::translate( $field['instructions'] ) ) . '</p>'; }
			echo '<div class="cbah-native-table-scroll"><table class="widefat striped cbah-native-table"><thead><tr><th scope="col" class="cbah-native-row-number">#</th>';
			foreach ( $field['sub_fields'] as $sub ) { if ( 'hidden' !== $sub['type'] ) { echo '<th scope="col">' . esc_html( $this->label( $sub ) ) . '</th>'; } }
			echo '<th scope="col" class="cbah-native-actions">' . esc_html__( 'Actions', 'spindle-market-research' ) . '</th></tr></thead><tbody class="cbah-native-rows">';
			foreach ( $rows as $index => $row ) { $this->render_row( $field, $name, $index, $row ); }
			echo '</tbody></table></div><div class="cbah-native-footer"><button type="button" class="button button-secondary cbah-native-add">' . esc_html__( 'Add row', 'spindle-market-research' ) . '</button>'
				. ' <button type="button" class="button cbah-native-select-all">' . esc_html__( 'Select all', 'spindle-market-research' ) . '</button>'
				. ' <button type="button" class="button cbah-native-delete-selected" disabled>' . esc_html__( 'Delete selected', 'spindle-market-research' ) . '</button>'
				. ' <span class="cbah-native-bulk-status" role="status" aria-live="polite"></span>';
			if ( in_array( $name, array( 'market_gainers', 'market_losers' ), true ) ) {
				echo '<label class="cbah-native-import">' . esc_html__( 'Import CSV (Symbol, Price, Percentage)', 'spindle-market-research' ) . ' <input type="file" class="cbah-native-csv" accept=".csv,text/csv"></label>';
			}
			echo '<span class="cbah-native-count" aria-live="polite"></span></div>';
			echo '<template class="cbah-native-template"><tbody>';
			$this->render_row( $field, $name, '__INDEX__', array() );
			echo '</tbody></template></fieldset>';
		}
		echo '<div id="cbah-rich-modal" class="cbah-rich-modal" hidden><div class="cbah-rich-dialog" role="dialog" aria-modal="true" aria-labelledby="cbah-rich-title"><div class="cbah-rich-header"><h2 id="cbah-rich-title">' . esc_html__( 'Edit rich text', 'spindle-market-research' ) . '</h2><button type="button" class="button cbah-rich-cancel">' . esc_html__( 'Close', 'spindle-market-research' ) . '</button></div><textarea id="cbah-rich-shared"></textarea><div class="cbah-rich-footer"><button type="button" class="button button-primary cbah-rich-apply">' . esc_html__( 'Apply to row', 'spindle-market-research' ) . '</button></div></div></div>';
		echo '</div>';
	}
	private function render_row( $field, $name, $index, $row ) {
		echo '<tr class="cbah-native-row"><th scope="row" class="cbah-native-row-number"><input type="checkbox" class="cbah-native-select" aria-label="' . esc_attr__( 'Select this row', 'spindle-market-research' ) . '"><span class="cbah-native-position">' . esc_html( is_numeric( $index ) ? ( (int) $index + 1 ) : '#' ) . '</span></th>';
		foreach ( $field['sub_fields'] as $sub ) {
			$subname = $sub['name'];
			$input = 'cbah_native[rows][' . $name . '][' . $index . '][' . $subname . ']';
			$value = isset( $row[ $subname ] ) ? $row[ $subname ] : '';
			if ( 'hidden' === $sub['type'] ) {
				echo '<td class="cbah-native-hidden-cell">';
				$this->render_input( $sub, $input, $value, true );
				echo '</td>';
				continue;
			}
			echo '<td data-field="' . esc_attr( $subname ) . '" data-label="' . esc_attr( $this->label( $sub ) ) . '">';
			$this->render_input( $sub, $input, $value, true );
			echo '</td>';
		}
		echo '<td class="cbah-native-actions"><button type="button" class="button-link cbah-native-up" aria-label="' . esc_attr__( 'Move row up', 'spindle-market-research' ) . '">↑</button> <button type="button" class="button-link cbah-native-down" aria-label="' . esc_attr__( 'Move row down', 'spindle-market-research' ) . '">↓</button> <button type="button" class="button-link-delete cbah-native-remove">' . esc_html__( 'Remove', 'spindle-market-research' ) . '</button></td></tr>';
	}
}
