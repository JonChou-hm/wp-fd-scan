<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo Quickout_BuyBox_Renderer::render( get_the_ID() );
