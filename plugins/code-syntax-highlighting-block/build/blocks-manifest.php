<?php
// This file is generated. Do not modify it manually.
return array(
	'code-syntax-highlighting-block' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'code-syntax-highlighting-block/code-syntax-highlighting-block',
		'version' => '1.1.3',
		'title' => 'Code with Syntax Highlighting',
		'category' => 'text',
		'icon' => 'editor-code',
		'description' => 'Display computer code with syntax highlighting.',
		'example' => array(
			
		),
		'supports' => array(
			'html' => false,
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => false
			)
		),
		'textdomain' => 'code-syntax-highlighting-block',
		'editorScript' => 'file:./index.js',
		'attributes' => array(
			'code' => array(
				'type' => 'string',
				'default' => ''
			),
			'codeHighlightedHtml' => array(
				'type' => 'string',
				'default' => ''
			),
			'language' => array(
				'type' => 'string',
				'default' => ''
			),
			'theme' => array(
				'type' => 'string',
				'default' => ''
			),
			'themeLight' => array(
				'type' => 'string',
				'default' => ''
			),
			'themeDark' => array(
				'type' => 'string',
				'default' => ''
			)
		)
	)
);
