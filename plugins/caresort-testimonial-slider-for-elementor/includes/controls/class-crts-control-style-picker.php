<?php
/**
 * A custom Elementor control that renders a grid of clickable image thumbnails
 * (like a visual "Choose Style" picker) instead of a plain dropdown.
 *
 * @package CRTS_Testimonial_Slider
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CRTS_Control_Style_Picker
 */
class CRTS_Control_Style_Picker extends \Elementor\Base_Data_Control {

	/**
	 * Control type identifier, referenced from widget controls as
	 * 'type' => \CRTS_Control_Style_Picker::CONTROL_TYPE (or the raw string).
	 *
	 * @return string
	 */
	public function get_type() {
		return 'crts_style_picker';
	}

	/**
	 * Default settings: an empty options list; widgets pass their own
	 * value => [ 'title' => ..., 'image' => ... ] array via 'options'.
	 *
	 * @return array
	 */
	protected function get_default_settings() {
		return array(
			'options' => array(),
			'columns' => 2,
		);
	}

	/**
	 * Underscore.js template used by the Elementor editor panel to render
	 * this control. Elements carrying `data-setting` are auto-wired by
	 * Elementor's default control view to save their value on change —
	 * no custom JS is required.
	 */
	public function content_template() {
		?>
		<div class="elementor-control-field crts-style-picker-field">
			<# if ( data.label ) { #>
			<label class="elementor-control-title">{{{ data.label }}}</label>
			<# } #>
			<div class="elementor-control-input-wrapper">
				<div class="crts-style-picker-grid" style="grid-template-columns: repeat( {{ data.columns || 2 }}, 1fr );">
					<# _.each( data.options, function( option, key ) { #>
						<label class="crts-style-picker-item">
							<input
								type="radio"
								class="crts-style-picker-radio"
								data-setting="{{ data.name }}"
								name="crts-style-picker-{{ data.name }}-{{ data._cid }}"
								value="{{ key }}"
								<# if ( data.controlValue === key ) { #>checked="checked"<# } #>
							/>
							<span class="crts-style-picker-thumb">
								<img src="{{ option.image }}" alt="{{ option.title }}" />
							</span>
							<span class="crts-style-picker-label">{{{ option.title }}}</span>
						</label>
					<# } ); #>
				</div>
			</div>
		</div>
		<?php
	}
}
