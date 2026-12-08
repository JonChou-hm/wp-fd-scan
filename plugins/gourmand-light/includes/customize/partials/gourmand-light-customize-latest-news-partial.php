<?php

	/**
	 *	Latest News Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_latest_news_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_latest_news_partial
		{
			private $slug;
			private $obj;

			public function __construct( $slug = null, $obj = null )
			{
				if( !empty( $slug ) )
					$this -> slug = $slug;

				if( !empty( $obj ) )
					$this -> obj = $obj;
			}

			public function add( $slug = null, $obj = null )
			{
				if( empty( $slug ) )
					$slug = $this -> slug;

				if( empty( $obj ) )
					$obj = $this -> obj;

				if( empty( $slug ) || empty( $obj ) )
					return;


				/**
				 *	Customize Tabs and Fields
				 */

				$obj -> add_field( $slug, array(
					'type'		=> 'checkbox',
					'label'		=> __( 'Display Latest News Section', 'gourmand-light' )
				));

				$obj -> add_field( "{$slug}-nr-articles", array(
					'type'		=> 'natural',
					'label'		=> __( 'Number of Articles', 'gourmand-light' )
				));

				$obj -> add_field( "{$slug}-nr-cols", array(
					'type'		=> 'select',
					'label'		=> __( 'Number of Columns', 'gourmand-light' ),
					'options'	=> array(
						2 	=> __( '2 Columns', 'gourmnad' ),
						3 	=> __( '3 Columns', 'gourmnad' ),
						4 	=> __( '4 Columns', 'gourmnad' ),
						5 	=> __( '5 Columns', 'gourmnad' )
					)
				));

                $obj -> add_field( "{$slug}-masonry", array(
                    'type'		=> 'checkbox',
					'label'		=> __( 'Use Masonry Effect', 'gourmand-light' )
                ));


				{	// Section Settings

					$args = array(
						'appearance'	=> array(
							'between-space'	=> 120,
						),
						'title'	=> array(
							'display'		=> true,
							'default'		=> sprintf( __( 'Gourmand %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'News', 'gourmand-light' ) . '</span>' )
						),
						'subtitle'		=> array(
							'display'		=> true,
							'default'		=> __( 'Latest from Our Blog', 'gourmand-light' )
						),
						'desc'			=> array(
							'display'		=> true,
							'default'		=> '<em>' . __( 'Discover news from our Blog you can found something interesting for you', 'gourmand-light' ) . '</em>'
						)
					);

					$obj = gourmand_light_customize_partial::section( $slug, $args, $obj );
				}
			}
		}
	}
?>
