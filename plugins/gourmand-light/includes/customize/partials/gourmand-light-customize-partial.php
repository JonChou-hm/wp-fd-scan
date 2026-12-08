<?php

	/**
	 *
	 */

	if( !class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_partial
		{
			// to do replace with - tab_args()
			private static function args( $args, $tab = array() )
			{
				$tab = wp_parse_args( $tab, array(
					'title' => $args[ 'title' ]
				));

				if( isset( $args[ 'priority' ] ) )
					$tab[ 'priority' ] = absint( $args[ 'priority' ] );

				if( isset( $args[ 'params' ] ) && is_array( $args[ 'params' ] ) )
					$tab[ 'params' ] = (array)$args[ 'params' ];

				if( isset( $args[ 'param' ] ) )
					$tab[ 'param' ] = esc_attr( $args[ 'param' ] );

				if( isset( $args[ 'callback' ] ) && is_callable( $args[ 'callback' ] ) )
					$tab[ 'callback' ] = $args[ 'callback' ];

				return $tab;
			}

			public static function tab_args( $args, $tab = array() )
			{
				$tab = wp_parse_args( $tab, array(
					'title' => $args[ 'title' ]
				));

				if( isset( $args[ 'description' ] ) )
					$tab[ 'description' ] = esc_attr( $args[ 'description' ] );

				if( isset( $args[ 'priority' ] ) )
					$tab[ 'priority' ] = absint( $args[ 'priority' ] );

				if( isset( $args[ 'params' ] ) && is_array( $args[ 'params' ] ) )
					$tab[ 'params' ] = (array)$args[ 'params' ];

				if( isset( $args[ 'param' ] ) )
					$tab[ 'param' ] = esc_attr( $args[ 'param' ] );

				if( isset( $args[ 'callback' ] ) && is_callable( $args[ 'callback' ] ) )
					$tab[ 'callback' ] = $args[ 'callback' ];

				return $tab;
			}

			public static function parse_args( $__args, $args )
			{
				foreach( $args as $key => $value ){
					if( is_array( $value ) && isset( $__args[ $key ] ) ){
						$__args[ $key ] = wp_parse_args( $__args[ $key ], $args[ $key ] );
					}
				}

				return wp_parse_args( $__args, $args );
			}

			// Elements
			public static function text_tab( $slug, $args, $obj )
			{
				$_args = array(
					'id'			=> 'text-tab',
					'title'			=> __( 'Text Tab', 'gourmand-light' ),
					'display' 		=> array(
						'use'			=> true,
						'label'			=> __( 'Display Text', 'gourmand-light' )
					),
					'text' 			=> array(
						'use'			=> true,
						'label'			=> __( 'Text', 'gourmand-light' )
					),
					'editor' 		=> array(
						'use'			=> true,
						'label'			=> __( 'Editor', 'gourmand-light' ),
						'attrs'			=> array(
							'aligns'		=> true,
							'accent'		=> false,
							'break'			=> false,
							'style'			=> 2
						)
					),
					'url'			=> array(
						'use'			=> false,
						'label'			=> __( 'Url', 'gourmand-light' ),
					),
					'max-width'		=> array(
						'use'			=> true,
						'label'			=> __( 'Max Width', 'gourmand-light' ),
						'attrs'			=> array(
							'min'			=> 0,
							'step'			=> 1,
							'max'			=> 1600,
							'unit'			=> 'px'
						)
					),
					'color' 		=> array(
						'use'			=> true,
						'label'			=> __( 'Color', 'gourmand-light' )
					),
					'h-color' 		=> array(
						'use'			=> false,
						'label'			=> __( 'Effect Color', 'gourmand-light' ),
						'description' 	=> __( 'the Color when the mouse cursor is over the Text', 'gourmand-light' )
					),
					'transp' 		=> array(
						'use'			=> true,
						'label'			=> __( 'Transparency', 'gourmand-light' )
					),
					'h-transp' 		=> array(
						'use'			=> false,
						'label'			=> __( 'Effect Transparency', 'gourmand-light' ),
						'description' 	=> __( 'the Transparency when the mouse cursor is over the Text', 'gourmand-light' )
					)
				);

				if( !isset( $args['editor'] ) )
					$_args['editor']['use'] = false;

				$args 	= self::parse_args( $args, $_args );
				$id 	= esc_attr( $args[ 'id' ] );
				$tab 	= $obj -> add_tab_( "{$slug}-{$id}", self::tab_args( $args ) );

					{	// Text Fields

						if( $args[ 'display' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}", array(
								'type'		=> 'checkbox',
								'label'		=> $args['display']['label']
							));

						if( $args[ 'text' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-text", array(
								'type'		=> 'text',
								'label'		=> $args['text']['label'],
							));

						if( $args[ 'editor' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-text", array(
								'type'		=> 'editor',
								'label'		=> $args['editor']['label'],
								'attrs'		=> $args['editor']['attrs']
							));

						if( $args[ 'url' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-url", array(
								'type'		=> 'url',
								'label'		=> $args['url']['label'],
							));

						if( $args[ 'max-width' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-max-width", array(
								'type'		=> 'range',
								'sanitize'	=> 'absint',
								'label'		=> $args['max-width']['label'],
								'attrs'		=> $args['max-width']['attrs']
							));

						if( $args[ 'color' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-color", array(
								'type'		=> 'color',
								'label'		=> $args['color']['label']
							));

						if( $args[ 'h-color' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-h-color", array(
								'type'			=> 'color',
								'label'			=> $args['h-color']['label'],
								'description'	=> $args['h-color']['description'],
							));

						if( $args[ 'transp' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-transp", array(
								'type'		=> 'percent',
								'label'		=> $args['transp']['label']
							));

						if( $args[ 'h-transp' ][ 'use' ] )
							$tab -> add_field( "{$slug}-{$id}-h-transp", array(
								'type'			=> 'percent',
								'label'			=> $args['h-transp']['label'],
								'description'	=> $args['h-transp']['description']
							));
					}

				return $obj;
			}

			public static function button_tab( $slug, $args, $obj )
			{
				$args = self::parse_args( $args, array(
					'id'			=> 'btn',
					'title'			=> __( 'Button', 'gourmand-light' ),
					'display' 		=> array(
						'use'			=> true,
						'label' 		=> __( 'Display Button', 'gourmand-light' )
					),
					'label'			=> array(
						'use'			=> true,
						'label'			=> __( 'Label', 'gourmand-light' )
					),
					'desc'			=> array(
						'use'			=> true,
						'label'			=> __( 'Description', 'gourmand-light' )
					),
					'url'			=> array(
						'use'			=> true,
						'label'			=> __( 'Url', 'gourmand-light' )
					),
					'target'		=> array(
						'use'			=> true,
						'label'			=> __( 'Open Url in new Window', 'gourmand-light' ),
						'description'	=> __( 'enable / disable link attribut target="_blank"', 'gourmand-light' )
					),
					'size'			=> array(
						'use'			=> true,
						'label'			=> __( 'Size', 'gourmand-light' )
					),
					'color'			=> array(
						'use'			=> true,
						'label'			=> __( 'Label Color', 'gourmand-light' )
					),
					'h-color'		=> array(
						'use'			=> true,
						'label'			=> __( 'Label effect Color', 'gourmand-light' ),
						'description' 	=> __( 'the Label Color when the mouse cursor is over the Button', 'gourmand-light' )
					),
					'bkg-color'		=> array(
						'use'			=> true,
						'label'			=> __( 'Background Color', 'gourmand-light' )
					),
					'bkg-h-color'	=> array(
						'use'			=> true,
						'label'			=> __( 'Background effect Color', 'gourmand-light' ),
						'description' 	=> __( 'the Background Color when the mouse cursor is over the Button', 'gourmand-light' )
					),
					'style'			=> array(
						'use'			=> true,
						'label'			=> __( 'Use Bordered Style', 'gourmand-light' ),
						'description' 	=> __( 'The bordered Button is with transparent background and with a border around the Button Label.', 'gourmand-light' )
					),
					'bordered-color' => array(
						'use'			=> true,
						'label'			=> __( 'Bordered Color', 'gourmand-light' ),
						'description' 	=> __( 'the Color and Border Color', 'gourmand-light' )
					),
					'bordered-h-color' => array(
						'use'			=> true,
						'label'			=> __( 'Bordered Effect Color', 'gourmand-light' ),
						'description' 	=> __( 'the Color and Border Color when the mouse cursor is over the Button', 'gourmand-light' )
					)
				));

				$id = esc_attr( $args[ 'id' ] );

				$button = $obj -> add_tab_( "{$slug}-{$id}", self::args( $args ) );

				{	// Button Fields

					if( $args['display']['use'] )
						$button -> add_field( "{$slug}-{$id}", array(
							'type'			=> 'checkbox',
							'label'			=> $args['display']['label']
						));

					if( $args['label']['use'] )
						$button -> add_field( "{$slug}-{$id}-label", array(
							'type'			=> 'text',
							'label'			=> $args['label']['label']
						));

					if( $args['desc']['use'] )
						$button -> add_field( "{$slug}-{$id}-desc", array(
							'type'			=> 'text',
							'label'			=> $args['desc']['label']
						));

					if( $args['url']['use'] )
						$button -> add_field( "{$slug}-{$id}-url", array(
							'type'			=> 'url',
							'label'			=> $args['url']['label']
						));

					if( $args['target']['use'] )
						$button -> add_field( "{$slug}-{$id}-target", array(
							'type'			=> 'checkbox',
							'label'			=> $args['target']['label'],
							'description'	=> $args['target']['description']
						));

					if( $args['size']['use'] )
						$button -> add_field( "{$slug}-{$id}-size", array(
							'type'			=> 'select',
							'label'			=> $args['size']['label'],
							'options'		=> array(
								''			=> __( 'Default', 'gourmand-light' ),
								'small'		=> __( 'Small', 'gourmand-light' ),
								'large'		=> __( 'Large', 'gourmand-light' ),
							)
						));

					if( $args['color']['use'] )
						$button -> add_field( "{$slug}-{$id}-color", array(
							'type'			=> 'color',
							'label'			=> $args['color']['label']
						));

					if( $args['h-color']['use'] )
						$button -> add_field( "{$slug}-{$id}-h-color", array(
							'type'			=> 'color',
							'label'			=> $args['h-color']['label'],
							'description'	=> $args['h-color']['description']
						));

					if( $args['bkg-color']['use'] )
						$button -> add_field( "{$slug}-{$id}-bkg-color", array(
							'type'			=> 'color',
							'label'			=> $args['bkg-color']['label']
						));

					if( $args['bkg-h-color']['use'] )
						$button -> add_field( "{$slug}-{$id}-bkg-h-color", array(
							'type'			=> 'color',
							'label'			=> $args['bkg-h-color']['label'],
							'description'	=> $args['bkg-h-color']['description']
						));

					if( $args['style']['use'] )
						$button -> add_field( "{$slug}-{$id}-style", array(
							'type'			=> 'checkbox',
							'label'			=> $args['style']['label'],
							'description'	=> $args['style']['description']
						));

					if( $args['bordered-color']['use'] )
						$button -> add_field( "{$slug}-{$id}-bordered-color", array(
							'type'			=> 'color',
							'label'			=> $args['bordered-color']['label']
						));

					if( $args['bordered-h-color']['use'] )
						$button -> add_field( "{$slug}-{$id}-bordered-h-color", array(
							'type'			=> 'color',
							'label'			=> $args['bordered-h-color']['label'],
							'description'	=> $args['bordered-h-color']['description']
						));
				}

				return $obj;
			}

			public static function form( $slug, $args, $obj )
			{
				$args = self::parse_args( $args, array(
					'id'		=> 'form',
					'title'		=> __( 'Form', 'gourmand-light' ),
					'display'	=> array(
						'label' 		=> __( 'Display Form', 'gourmand-light' )
					),
					'select' 	=> array(
						'sanitize'		=> 'absint',
						'label'			=> __( 'Choose Form', 'gourmand-light' ),
						'description'	=> '',
						'options'		=> array()
					),
					'bkg'		=> array(),
					'border'	=> array(),
					'shadow'	=> array()
				));

				$id = esc_attr( $args[ 'id' ] );

				$form = $obj -> add_tab_( "{$slug}-{$id}", self::args( $args ) );

					{	// Form Fields and Tabs

						$form -> add_field( "{$slug}-{$id}", array(
							'type'			=> 'checkbox',
							'label'			=> $args['display']['label']
						));

						$form -> add_field( "{$slug}-{$id}-id", array(
							'type'			=> 'select',
							'sanitize'		=> $args['select']['sanitize'],
							'label'			=> $args['select']['label'],
							'description'	=> $args['select']['description'],
							'options'		=> $args['select']['options']
						));

						// Background Tab
						$form = self::background( "{$slug}-{$id}", $args['bkg'], $form );

						// Border Tab
						$form = self::background( "{$slug}-{$id}", $args['border'], $form );

						// Shadow Tab
						$form = self::background( "{$slug}-{$id}", $args['shadow'], $form );
					}

				return $obj;
			}

			public static function background( $slug, $args, $obj )
			{
				$args = self::parse_args( $args, array(
					'id'			=> 'bkg',
					'title'			=> __( 'Background', 'gourmand-light' ),
					'use' 			=> array(
						'label'	=> __( 'Use Background Settings', 'gourmand-light' ),
						'value'	=> false,
					),
					'image'			=> '',
					'video' 		=> '',
					'video-url' 	=> '',
					'color'			=> '#ffffff',
					'transp'		=> 100,
					'mask' 			=> array(
						'label'	=> __( 'Use Background Mask', 'gourmand-light' ),
						'value'	=> false
					),
					'mask-color'	=> '#000000',
					'mask-transp'	=> 60
				));

				$id = esc_attr( $args[ 'id' ] );

				$bkg = $obj -> add_tab_( "{$slug}-{$id}", self::args( $args ) );

					{	// Background Fields

						$bkg -> add_field( "{$slug}-{$id}", array(
							'type'			=> 'checkbox',
							'label'			=> $args['use']['label']
						));

						$bkg -> add_field( "{$slug}-{$id}-image", array(
							'type'		=> 'uploader',
							'label'		=> __( 'Background Image', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-video", array(
							'type'		=> 'uploader',
							'label'		=> __( 'Background Video', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-video-url", array(
							'type'			=> 'url',
							'description'	=> __( 'Or, enter a YouTube URL:', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-color", array(
							'type'		=> 'color',
							'label'		=> __( 'Background Color', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-transp", array(
							'type'		=> 'percent',
							'label'		=> __( 'Background Opacity', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-mask", array(
							'type'			=> 'checkbox',
							'label'			=> $args['mask']['label']
						));

						$bkg -> add_field( "{$slug}-{$id}-mask-color", array(
							'type'		=> 'color',
							'label'		=> __( 'Background Mask Color', 'gourmand-light' )
						));

						$bkg -> add_field( "{$slug}-{$id}-mask-transp", array(
							'type'		=> 'percent',
							'label'		=> __( 'Background Mask Opacity', 'gourmand-light' )
						));
					}

				return $obj;
			}

			public static function border( $slug, $args, $obj )
			{
				// tab border

					// border (logic)
					// border size
					// border style
					// border color
					// border transp

				return $obj;
			}

			public static function shadow( $slug, $args, $obj )
			{
				// tab shadow

					// shadow (logic)
					// shadow top position
					// shadow left position
					// shadow size
					// shadow brighnest
					// shadow color
					// shadow transparency

				return $obj;
			}

			/**
			 *	Sections Settings
			 */

			public static function section( $slug, $args, $obj )
			{
				$args = self::parse_args( $args, array(
					'appearance'	=> array(
						'between-space'	=> 80,
					),
					'title'	=> array(
						'display'		=> true,
						'max-width'		=> 600
					),
					'subtitle'		=> array(
						'display'		=> true
					),
					'desc'			=> array(
						'display'		=> true,
						'max-width'		=> 600
					),
					'icon'		=> array(
						'display'		=> false,
						'size'			=> 120,
						'style'			=> 'circled'
					)
				));

				$settings = $obj -> add_tab_( "{$slug}-settings", array(
					'title' => __( 'Section Settings', 'gourmand-light' ),
				));

				{	//	Settings Tabs

					$appearance = $settings -> add_tab_( "{$slug}-appearance", array(
						'title' => __( 'Appearance', 'gourmand-light' ),
					));

					{	// Appearance fields

						// to do: Invert Gradient
						// to do: Gradient Angle
						// to do: Gradient Size

						$appearance -> add_field( "{$slug}-space", array(
							'type'			=> 'natural',
							'label'			=> __( 'Space', 'gourmand-light' ),
							'description'	=> __( 'Top and Bottom inner Section space.', 'gourmand-light' ),
							'attrs'			=> array(
								'min'	=> 40,
								'max'	=> 200,
								'unit'	=> 'px'
							)
						));

						$appearance -> add_field( "{$slug}-between-space", array(
							'type'			=> 'natural',
							'label'			=> __( 'Between Space', 'gourmand-light' ),
							'description'	=> __( 'Section space between Header and Content', 'gourmand-light' ),
							'attrs'			=> array(
								'min'	=> 0,
								'max'	=> 200,
								'unit'	=> 'px'
							)
						));

						$appearance -> add_field( "{$slug}-bkg-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Background Color', 'gourmand-light' )
						));

						$appearance -> add_field( "{$slug}-bkg-image", array(
							'type'			=> 'uploader',
							'label'			=> __( 'Background Image', 'gourmand-light' ),
						));

						$appearance -> add_field( "{$slug}-gradient", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Use Gradient', 'gourmand-light' ),
							'description'	=> __( 'use background color as a linear gradient from transparent to specified color', 'gourmand-light' )
						));

						$appearance -> add_field( "{$slug}-gradient-bkg-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Gradient Background Color', 'gourmand-light' )
						));

						// mask
						/*$appearance -> add_field( "{$slug}-mask", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Use Background Mask', 'gourmand-light' ),
							'description'	=> __( 'Background Mask is semy transparent foil over the background image. This feature allow improve the contrast between background image and content elements.', 'gourmand-light' )
						));

						$appearance -> add_field( "{$slug}-mask-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Mask Color', 'gourmand-light' ),
							'default'		=> '#ffffff'
						));

						$appearance -> add_field( "{$slug}-mask-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Mask Transparency', 'gourmand-light' ),
							'default'		=> 40
						));*/
					}


					//	Decorations
					$decor = $settings -> add_tab_( "{$slug}-decor", array(
						'title' => __( 'Decorations', 'gourmand-light' ),
					));

					{	// Decorations Fields

						$decor -> add_field( "{$slug}-decor", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Use Decorations', 'gourmand-light' )
						));

						$decor -> add_field( "{$slug}-decor-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Decorations Color', 'gourmand-light' )
						));

						$decor -> add_field( "{$slug}-decor-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Decorations Transparency', 'gourmand-light' )
						));

					}


					{	// Title Fields

						$_args = array(
							'id'			=> 'title',
							'title'			=> __( 'Title', 'gourmand-light' ),
							'display' 		=> array(
								'label'		=> __( 'Display Title', 'gourmand-light' )
							),
							'editor'		=> array(
								'label'		=> __( 'Title', 'gourmand-light' ),
								'attrs'		=> array(
									'aligns'	=> false,
									'accent'	=> true,
									'break'		=> false,
									'style'		=> 1
								)
							),
							'max-width'		=> array(
								'use'		=> false
							),
							'color'			=> array(
								//'default'	=> '#233141'
							)
						);

						$settings = gourmand_light_customize_partial::text_tab( $slug, $_args, $settings );
					}


					{	// Subtitle Fields

						$_args = array(
							'id'			=> 'subtitle',
							'title'			=> __( 'Subtitle', 'gourmand-light' ),
							'display' 		=> array(
								'label'		=> __( 'Display Subtitle', 'gourmand-light' )
							),
							'text'			=> array(
								'label'		=> __( 'Subtitle', 'gourmand-light' ),
							),
							'max-width'	=> array(
								'use'		=> false
							),
							'color'		=> array(
								//'default'	=> '#ef4836'
							)
						);

						$settings = gourmand_light_customize_partial::text_tab( $slug, $_args, $settings );
					}


					{	// Description

						$_args = array(
							'id'			=> 'desc',
							'title'			=> __( 'Description', 'gourmand-light' ),
							'display' 		=> array(
								'label'		=> __( 'Display Description', 'gourmand-light' )
							),
							'editor'		=> array(
								'label'		=> __( 'Description', 'gourmand-light' ),
								'attrs'		=> array(
									'aligns'	=> false,
									'accent'	=> false,
									'break'		=> true,
									'style'		=> 2
								)
							),
							'max-width'		=> array(
								//'default'	=> $args['desc']['max-width']
							),
							'color'			=> array(
								//'default'	=> '#555555'
							)
						);

						$settings = gourmand_light_customize_partial::text_tab( $slug, $_args, $settings );
					}

					// Icon Image
					$icon = $settings -> add_tab_( "{$slug}-icon", array(
						'title'	=> __( 'Icon Image', 'gourmand-light' )
					));

					{	// Iconic Image Fields

						$icon -> add_field( "{$slug}-icon", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Display Icon Image', 'gourmand-light' ),
							'default'		=> $args[ 'icon' ][ 'display' ]
						));

						$icon -> add_field( "{$slug}-icon-image", array(
							'type'			=> 'uploader',
							'label'			=> __( 'Image', 'gourmand-light' )
						));

						$icon -> add_field( "{$slug}-icon-size", array(
							'type'			=> 'natural',
							'label'			=> __( 'Size', 'gourmand-light' ),
							'description'	=> __( 'Image Height and Width Size', 'gourmand-light' ),
							'attrs'			=> array(
								'min'	=> 60,
								'max'	=> 150,
								'unit'	=> 'px'
							)
						));

						$icon -> add_field( "{$slug}-icon-style", array(
							'type'			=> 'select',
							'label'			=> __( 'Style', 'gourmand-light' ),
							'options'		=> array(
								'rounded'	=> __( 'Rounded', 'gourmand-light' ),
								'circled'	=> __( 'Circled', 'gourmand-light' ),
								'squared'	=> __( 'Squared', 'gourmand-light' )
							)
						));
					}
				}

				return $obj;
			}
		}
	}
?>
