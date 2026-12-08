<!--
 * Metabox.
 *
 * @package fwdssc
 * @since fwdssc 1.0 
-->

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>

<div class="fwdssc-meta-box ui-widget">

	<div>
		<label for="fwdssc_presets"><?php esc_html_e('Select preset:', 'shader-spiral-carousel'); ?></label>
		<select id="fwdssc_presets" class="ui-widget ui-corner-all"></select>
	
		<label for="fwdssc_galleries" id="fwdssc_galleries_label"><?php esc_html_e('Select gallery:', 'shader-spiral-carousel'); ?></label>
		<select id="fwdssc_galleries" class="ui-widget ui-corner-all"></select>
	</div>

    <p id="fwdssc_no_gallery"><?php esc_html_e('No available galleries!', 'shader-spiral-carousel'); ?></p>
	
	<input type="text" id="fwdssc_shortcode" class="text ui-widget-content ui-corner-all">

</div>