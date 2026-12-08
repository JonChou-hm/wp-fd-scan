
<!--
 * CSS editor.
 *
 * @package fwdssc
 * @since fwdssc 1.0 
-->

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>

<form action="" method="post" class="fwdssc">

	<h1 class="fwdssc-main-header"><?php esc_html_e('CSS Editor', 'shader-spiral-carousel'); ?></h1>

	<div class="ui-widget ui-widget-content ui-corner-all">
	  	<textarea id="fwdssc_textarea">  		
	  	</textarea>
  	</div>
  	
	 <!-- Update button. -->
	 <div id="fwdssc_buttons">
        <div id="pap_update_btn" class="fwdssc-dialog-button"><?php esc_html_e('Update CSS file', 'shader-spiral-carousel'); ?></div>
    </div>
	
</form>