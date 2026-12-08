<?php

namespace EZond\DataStudio;

class Form {

	const MANUAL_URL = 'https://ezond.com/google-data-studio-wordpress-plugin/';

	const NONCE_ACTION = 'ezond-ds-save-option-fields';

	const AJAX_METHOD = 'ezond-ds-save-settings';

	public static function get_modal_button() {

		$button = sprintf(
			'<a href="#" class="page-title-action" id="gds-open-config-modal">%s</a>',
			__( 'Configuration', Bootloader::TEXT_DOMAIN )
		);

		return $button;
	}

	public static function output( $plugin_url ) {

		$manual_url = self::MANUAL_URL;
		$logo       = $plugin_url . 'assets/images/gds.jpg';
		$button     = __( 'CONNECT', Bootloader::TEXT_DOMAIN );
		$hint       = __( 'HOW TO CONNECT', Bootloader::TEXT_DOMAIN );
		$autofill   = __( 'autofill', Bootloader::TEXT_DOMAIN );

		$options = get_option( Bootloader::OPTION_NAME, [] );
		$url     = isset( $options['url'] ) ? $options['url'] : null;
		$height  = isset( $options['height'] ) ? $options['height'] : null;
		$width   = isset( $options['width'] ) ? $options['width'] : null;

		$form = <<<FORM
<div id="gds-config-dialog" class="bootstrap-wrapper">
    <form>
    	<div class="row justify-content-center">
    		<div class="col-8"><img src="${logo}" class="img-fluid" alt="Google Data Studio"></div>
    	</div>
    	<div class="row">
	        <div class="col">
	        	<label>Embed URL
	        		<input type="url" id="ezond-ds-embed-url" value="${url}" name="ezond-embed-url" class="form-control form-control-lg" placeholder="Embed URL">
	        	</label>
			</div>
		</div>
		<div class="row justify-content-between">
			<div class="col-sm-12 col-md-5">
				<label>Height (<a href="#" class="ezond-ds-autofill-size" id="ezonds-ds-autofill-height">${$autofill}</a>)
					<input type="text" id="ezond-ds-iframe-height" value="${height}" name="ezond-embed-height" class="form-control form-control-lg" placeholder="Height">
				</label>
			</div>
			<div class="col-sm-12 col-md-5">
				<label>Width (<a href="#" class="ezond-ds-autofill-size" id="ezonds-ds-autofill-width">${$autofill}</a>)
					<input type="text" id="ezond-ds-iframe-width" value="${width}" name="ezond-embed-width" class="form-control form-control-lg" placeholder="Width">
				</label>
			</div>
		</div>
		<div id="validation-error" class="row justify-content-center" style="display: none">
			<span class="error" >No errors</span>		
		</div>
		<div class="row justify-content-center">
			<button type="submit" class="gds-config-btn btn btn-lg btn-light ">${button}</button>
		</div>
		<div class="row justify-content-center">
			<div class="connection-how-to"><a href="${manual_url}" target="_blank">${hint}</a></div>
		</div>
	</form>
</div>
FORM;

		return $form;
	}

	public function save_options() {

		$nonce  = filter_input( INPUT_POST, 'nonce', FILTER_SANITIZE_STRING );
		$url    = filter_input( INPUT_POST, 'url', FILTER_SANITIZE_URL );
		$width  = filter_input( INPUT_POST, 'width', FILTER_SANITIZE_NUMBER_INT );
		$height = filter_input( INPUT_POST, 'height', FILTER_SANITIZE_NUMBER_INT );

		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			echo json_encode( [ 'statusType' => 'error', 'message' => 'Access denied' ] );
			die;
		}

		if ( 0 === strlen( $url ) ) {
			echo json_encode( [
				'statusType' => 'error',
				'message'    => '<strong>Embed URL</strong> is missing or invalid'
			] );
			die;
		}

		if ( 0 === strlen( $width ) ) {
			echo json_encode( [
				'statusType' => 'error',
				'message'    => '<strong>Width</strong> is missing or invalid'
			] );
			die;
		}

		if ( 0 === strlen( $height ) ) {
			echo json_encode( [
				'statusType' => 'error',
				'message'    => '<strong>Height</strong> is missing or invalid'
			] );
			die;
		}

		$options = [
			'url'    => $url,
			'width'  => $width,
			'height' => $height,
		];

		update_option( Bootloader::OPTION_NAME, $options );
		$message = 'The settings successfully saved. <br>Click on \'Configuration\' button and dashboard will be updated.';
		echo json_encode( [ 'statusType' => 'success', 'message' => $message ] );
		die;
	}
}