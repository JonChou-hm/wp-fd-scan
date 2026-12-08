<?php 

namespace Particles\Layer\Cpt;

if( !interface_exists('Particles\Layer\Cpt\CptInterface') ):

interface CptInterface{

	function generateLabels();

	function setQueryVar( $var );

	function setSlugs( $slug );

	function isPublic();

	function setIcon( $folder, $url );

	function addSupport( $support );

	function register();

}
endif;
?>