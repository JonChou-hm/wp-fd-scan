<?php
// This file is generated. Do not modify it manually.
return array(
	'shipping-date-picker' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'coopcycle/shipping-date-picker',
		'version' => '0.1.0',
		'title' => 'Shipping Date Picker',
		'category' => 'widgets',
		'icon' => 'smiley',
		'description' => 'Displays a dropdown to select a shipping date.',
		'example' => array(
			
		),
		'supports' => array(
			'html' => false
		),
		'parent' => array(
			'woocommerce/checkout-shipping-methods-block'
		),
		'attributes' => array(
			'lock' => array(
				'type' => 'object',
				'default' => array(
					'remove' => true,
					'move' => true
				)
			)
		),
		'textdomain' => 'shipping-date-picker',
		'editorScript' => 'file:./index.js',
		'editorStyle' => 'file:./index.css',
		'style' => 'file:./style-index.css'
	)
);
