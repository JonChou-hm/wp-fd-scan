<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Admin Localize  enqueue
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists ( "vb_text_translate" )){ 
function vb_text_translate() {
 	return array(
	
		'vb_import'				=>	__('Import','visual-builder'), 
		'remove'				=>	__('Remove','visual-builder'), 
		'yes'					=>	__('Yes','visual-builder'), 
		'no'					=>	__('No','visual-builder'), 
		'cancel'				=>	__('Cancel','visual-builder'), 
		'vb_delete'				=>	__('Delete','visual-builder'), 
		'savechanges'			=>	__('Save Changes','visual-builder'), 
 		'saveallchanges'	=>	__('Save All Changes','visual-builder'), 
 		'delete_template'		=>	__('Are You Sure You Want To Delete This template?','visual-builder'), 
		'override'				=>	__('This Will Override The Design, Layout, And Other Settings You’re Working On.','visual-builder'), 
		'dontapply'				=>	__('Don’t Apply','visual-builder'), 
		'apply'					=>	__('Apply','visual-builder'), 
		'export'				=>	__('Export','visual-builder'), 
		'export_json'			=>	__('Copy The Code From The Following Text Area And Save It. You Will Be Able To Import It Later With Our Import Function In The Headers Manager.','visual-builder'), 
		'import'				=>	__('Import','visual-builder'), 
		'import_json'			=>	__('Paste Your Json Header Export Data Here And Click "Import"','visual-builder'),
		'addelement'			=>	__('Add Element','visual-builder'), 
 		'options'				=>	__('Options','visual-builder'), 
 		'advancedsettings'				=>	__('Advanced Settings','visual-builder'), 
		'edit'					=>	__('Edit','visual-builder'), 
		'saveintemplate'		=>	__('Save in Templates','visual-builder'), 
		'clone'					=>	__('Clone','visual-builder'), 
		'copy'					=>	__('Copy','visual-builder'), 
		'paste'					=>	__('Paste','visual-builder'), 
		'toggle'				=>	__('Toggle','visual-builder'), 
		'choose'				=>	__('Choose Image','visual-builder'), 
		'uploader_button'		=>	__('Use This Image','visual-builder'), 
		'upload'				=>	__('Upload','visual-builder'), 
		'mylibrary'				=>	__('My Library','visual-builder'), 
		'mytemplate'			=>	__('My Template','visual-builder'), 
		'templates'				=>	__('Templates','visual-builder'), 
		'addtemplate'			=>	__('Add Template','visual-builder'), 
		'all'					=>	__('All','visual-builder'), 
		'searchelement'			=>	__('Search Element By Name','visual-builder'), 
		'general'				=>	__('General','visual-builder'), 
		'addimage'				=>	__('Add Image','visual-builder'), 
		'select'				=>	__('Select','visual-builder'), 
		'additem'				=>	__('Add Item','visual-builder'), 
		'chooseicon'			=>	__('Choose Icon','visual-builder'), 
		'empty'					=>	__('Empty','visual-builder'), 
		'savedsuccessfully'		=>	__('Saved Successfully','visual-builder'), 
		'deletedsuccessfully'	=>	__('Deleted Successfully','visual-builder'), 
		'theoperationfailed'	=>	__('The Operation Failed','visual-builder'), 
		'elementor'				=>	__('Elementor','visual-builder'), 
		'visualbuilder'			=>	__('Visual Builder','visual-builder'), 
		'duplicate_template'	=>	__('Are You Sure You Want To Duplicate This template?','visual-builder'), 
		'duplicate'				=>	__('Duplicate','visual-builder'), 
		'allcontent'			=>	__('All Content','visual-builder'), 
		'import'				=>	__('Import','visual-builder'), 
		'export'				=>	__('Export','visual-builder'), 
		'selectparent'			=>	__('Select Parent','visual-builder'), 
		'settings'				=>	__('Settings','visual-builder'), 
 		'editvisualbuilder'		=>	__('Edit with Visual Builder','visual-builder'), 
 		'optionsreset'			=>	__('Click OK to reset. All settings will be lost and replaced with default settings!','visual-builder'), 
 		'dock_side'				=>	__('Dock Side','visual-builder'), 
 		'connectionstimeout'	=>	__('Connections Timeout','visual-builder'), 
 		'frontendeditor'	=>	__('Frontend Editor','visual-builder'), 
 		'backendeditor'	=>	__('Backend Editor','visual-builder'), 
 		'updatechanges'	=>	__('Update Changes','visual-builder'), 
 		'view'	=>	__('View','visual-builder'), 
 		'backtoeditor'	=>	__('Back To Editor','visual-builder'), 
 		'optionsreset'	=>	__('Options Reset','visual-builder'), 
 		'column'	=>	__('Column','visual-builder'), 
 		'selectafont'	=>	__('Select a font','visual-builder'), 
 		'recommended'	=>	__('Recommended','visual-builder'), 
 		'recommended'	=>	__('Recommended','visual-builder'), 
 		'next'	=>	__('Next','visual-builder'), 
 		'previous'	=>	__('Previous','visual-builder'), 
 	//	'is_fake'	=>	__('Is Fake','visual-builder'), 
 		  	  
  
   
 	);
 }
}
 