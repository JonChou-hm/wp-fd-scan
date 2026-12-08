<?php 


require_once( $pluginUrl . $vendorPath . '/Layer/easycpt.php' );
require_once( $pluginUrl . '/app/Cpt/Branch.php' );
require_once( $pluginUrl . '/app/Pages/Locator.php' );
require_once( $pluginUrl . '/app/Taxonomy/LocatorCity.php' );
require_once( $pluginUrl . '/app/Metaboxes/LocatorMeta.php' );


// require_once( $plugin_url . $libPath . '/Layer/Utilities/Utility.php' );


use App\Taxonomy\locatorCity;

use App\Metaboxes\LocatorMeta;

use App\Pages\Locator as LocatorPage;

use Particles\Layer\Utilities\Utility;

class LocatorInit{
	function __construct(){


		/* 	
			Only register post type, metabox and settings page 
			if current user has capabilities 
		*/

		if( current_user_can( 'manage_options' ) ){
			
			new Branch();
			new LocatorMeta();

			new LocatorCity();

			$this->settingsPage();
		}


		
	}

	function settingsPage(){
		Utility::addSettingsPage( 'admin_menu', __( 'LocatorLTE Settings', 'textdomain' ), __( 'LocatorLTE Settings', 'textdomain' ), 'manage_options', 'locatorlte-settings', function(){
			$this->settingPageContent();
		});
	}

	static function ifEmptySetDefault( $variable, $default ){
		return ( isset( $_POST[$variable] ) && !empty( $_POST[$variable] ) ) ? sanitize_text_field( $_POST[$variable] ) : sanitize_text_field( $default );
	}

	function settingPageContent(){  

		if( current_user_can( 'manage_options' ) ){

			if( isset( $_POST['ltesettings'] ) ):
				$options = array(
						"mapapi_key" => self::ifEmptySetDefault( 'mapapi_key', null ),
						"zoom" => self::ifEmptySetDefault( 'zoom', 4 ),
						"clustering" => self::ifEmptySetDefault( 'clusterize', 'off' ),
						"styles" => trim( self::ifEmptySetDefault( 'styles', null ) ),
					);

				if( !empty( trim( $options['styles'] ) ) )
					$options['styles'] = json_encode( $options['styles'] );

				update_option( 'locator_settings', json_encode( $options ) );

			endif;	



			$options = json_decode( get_option('locator_settings') );

		}

		?>

	<style type="text/css">
		.opt_label{
			display: inline-block;
			width: 150px;
			padding: 10px;
		}
		#ltesettings{
			margin-top: 20px;
		}

		.ltemap_sect{
			background: #fff;
		    border-bottom: 1px solid #dedede;
		    margin: 10px 0;
		    padding: 20px;
		    box-shadow: 1px 1px 12px 4px #dadada;
		}

	</style>

	<h1> LocatorLTE Settings </h1>
	<hr>
	<form method="POST">

		<section class="ltemap_sect">

			<h3> Google Map API Key | <small> Guide to get API Key: <a target="_blank" href="https://developers.google.com/maps/documentation/javascript/get-api-key">Guide</a> </small> </h3> 
			<label class="opt_label" for="mapapi_key"> Google Map API Key </label>
			<input type="text" id="mapapi_key" value="<?php echo $options->mapapi_key; ?>" name="mapapi_key" placeholder="Enter API Key">

		</section>

		<section class="ltemap_sect">

			<h3> Map Options </h3>

			<div> 
				<label class="opt_label" for="zoom" >Zoom: </label> <input type="text" value="<?php echo $options->zoom; ?>" placeholder="Defaults to 4" id="zoom" name="zoom">
			</div>	

			<div> 
				<label class="opt_label" for="clustering" >Enable Clustering: </label> <input type="checkbox" name="clusterize" id="clustering" <?php  echo ( $options->clustering == 'on' ) ? 'checked' : ''; ?> >
			</div>	

			<div> 
				<label class="opt_label" for="styles" >Custom map style: </label> 
				<textarea style="min-width: 400px; max-height: 200px; display:inline-block;" id="styles" placeholder="Defaults to grayish" name="styles"><?php echo stripslashes( json_decode( $options->styles ) ); ?></textarea>

				<div> 	<a href="https://snazzymaps.com/explore" target="_blank"> Explore Map styles </a>  </div>

			</div>	

		</section>	
		
		<section class="ltemap_sect">

			<h3> Pagination Options </h3>

			<label class="opt_label" for="items" >Items Per Pages: </label> <input type="text" value="<?php echo $options->items; ?>" placeholder="Defaults to 5" id="items" name="items">

		</section>	

		<div>
			<input type="submit" class=" button button-primary button-large " id="ltesettings" name="ltesettings" value="Save Settings">
		</div>	

	</form>
	<?php }

}