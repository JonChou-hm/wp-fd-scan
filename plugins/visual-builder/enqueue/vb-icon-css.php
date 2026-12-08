<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Icon Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
include_once VISUALBUILDER_PATH . 'enqueue/icon/bootstrap-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/flaticon-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/fontawesome-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/lucide-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/metrizeicon-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/phosphorthin-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/phosphorfill-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/remixicon-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablera-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablerb-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablerc-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablerd-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablere-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablerf-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/tablerf-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/typcn-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/vbextra-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/vbwc-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/icon/vbbenefit-css.php';


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Icon Fonts
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_icon_fonts' ) ) {
function vb_icon_fonts($key='') {
 	$fonts = array(
		'vbbo' => 'bootstrap',
		'vbfl'  => 'flaticon',
		'vbfo'  => 'fontawesome',
		'vblu'  => 'lucide',
		'vbme'  => 'metrizeicon',
		'vbpht'  => 'phosphorthin',
		'vbphf'  => 'phosphorfill',
		'vbre'  => 'remixicon',
		'vbtaa'  => 'tablera',
		'vbtab'  => 'tablerb',
		'vbtac'  => 'tablerc',
		'vbtad'  => 'tablerd',
		'vbtae'  => 'tablere',
		'vbtaf' => 'tablerf',
		'vbty'  => 'typcn',
		'vbex'  => 'vbextra',
		'vbwc'  => 'vbwc',
		'vbbe'  => 'vbbenefit',
	);
	if(!empty($key)){
		return !empty($fonts[$key])?$fonts[$key]:'';
	}
	return $fonts;
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			  Old Fonts
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_old_fonts' ) ) {
function vb_icon_old_fonts() {

	return array(
  
		'fa-' => 'vbfo-',
		'flaticonarrow-' => 'vbfl-',
		'flaticonmultimedia-' => 'vbfl-',
		'flaticonbusiness-' => 'vbfl-',
		'flaticonoffice-' => 'vbfl-',
		'flaticoninterface-' => 'vbfl-',
		'flaticonessentialset-' => 'vbfl-',
		'flaticontechsupport-' => 'vbfl-',
		'flaticontech-' => 'vbfl-',
		'flaticonstrategy-' => 'vbfl-',
		'flaticonhipster-' => 'vbfl-',
		'flaticonfashion-' => 'vbfl-',
		'flaticonwebdesign-' => 'vbfl-',
		'flaticontravel-' => 'vbfl-',
		'flaticonnetwork-' => 'vbfl-',
		'metrizeicon-' => 'vbme-',
		'typcn-' => 'vbty-',
 
  );
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			  Global Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_global_icon' ) ) {
function vb_global_icon( $icon = '' ) {
	global $vb_global_icon;

	if( ! isset( $vb_global_icon ) || ! is_array( $vb_global_icon ) ) {
			$vb_global_icon = array();
	}

	if(is_array($icon)){
		$icon=!empty($icon['icon'])?$icon['icon']:'';
	}
	if( $icon !== '' ) {
		if( strpos( $icon, 'vbicon' ) === false ) {
			$vb_global_icon[$icon] = vb_icon_parse($icon);
		}
	}
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			  Icon Parse
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_icon_parse' ) ) {
function vb_icon_parse($icon='') {

	if (preg_match('/^(.+?)-(\d+)-(.+)$/', $icon, $matches)) {
		
		return array(
			'font'  => $matches[1],
			'part'  => $matches[2],
			'class' => $matches[3]
		);

	}

	if (preg_match('/^([^-]+)-(.+)$/', $icon, $matches)) {

		return array(
			'font'  => $matches[1],
			'part'  => 0,
			'class' => $matches[2]
		);

	}

	return [];

}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			  Icon Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_css_enqueue' ) ) {
function vb_icon_css_enqueue( $preview = '',$preview_global_icon =[]) {
		
	$css = '';
	if(!empty($preview)){
		 $vb_global_icon = $preview_global_icon;
	}else{
		global $vb_global_icon;
	}
 	

	if( empty( $vb_global_icon ) || ! is_array( $vb_global_icon ) ) {
		return '';
	}

	$icon_css = [];
	if( has_filter( 'vb_icon_css' ) ) {
		$icon_css = apply_filters( 'vb_icon_css', $icon_css );
	}
	$loaded_fonts = [];
	
	foreach( $vb_global_icon as $icon => $icon_info ) {
	
		$font = vb_empty( $icon_info, 'font' );
	 
		$part = (int) vb_empty( $icon_info, 'part' );
		
		$class = vb_empty( $icon_info, 'class' );
		$font_name = vb_icon_fonts( $font );
		
 		if( empty( $loaded_fonts[$font] ) ) {
			$css .= "@font-face{font-family:'{$font}';src:url('" . VISUALBUILDER_DIR . "assets/fonts/icon/{$font_name}/{$font_name}.woff2');font-weight:400;}";
			$css .= "[class*='{$font}']{--vb-icon-fm:'{$font}';}";
			$loaded_fonts[$font] = true;
		}
		
	
		if( empty( $part ) ) {
			$part = array_key_first( array_filter( vb_empty( $icon_css, $font, [] ), function( $icons ) use ( $class ) {
				return vb_empty( $icons, $class );
			} ) );
		}
	
		if( ! empty( $icon_css[$font][$part][$class] ) ) {
			$css .= ".{$icon}{" . $icon_css[$font][$part][$class] . "}";
		}
	}

	return $css;
}
}  
//vb_create_icon_css();
/*
function vb_create_icon_css() {

	$icon_css = [];

	if ( has_filter( 'vb_icon_css' ) ) {
		$icon_css = apply_filters( 'vb_icon_css', $icon_css );
	}

	foreach ( $icon_css as $prefix => $prefix_array ) {

		$face_css = '';
		$font_name = vb_icon_fonts( $prefix );
 
		$face_css .= "@font-face {font-family: '{$prefix}';src: url('../../fonts/icon/{$font_name}/{$font_name}.woff2');font-weight: normal;}";
		$face_css .= "[class*='{$prefix}']{--vb-icon-fm:'{$prefix}';}";

		foreach ( $prefix_array as $prefix_id => $prefix_id_array ) {

			foreach ( $prefix_id_array as $class => $content ) {
				$face_css .= ".{$prefix}-{$class}{{$content}}";
			}
		}

		$directory = VISUALBUILDER_PATH . 'assets/css/icon/';
		$file = fopen( $directory . "{$font_name}.css", 'w' );

		if ( $file ) {
			fwrite( $file, $face_css );
			fclose( $file );
		}
	}
}*/