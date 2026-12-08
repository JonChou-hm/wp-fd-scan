<?php

	/**
	 *	Menu Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_chef_menu_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_chef_menu_partial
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


				$obj -> add_field( $slug, array(
					'type'			=> 'checkbox',
					'label'			=> __( 'Display Menu Section', 'gourmand-light' ),
					'description'	=> sprintf( __( 'To edit the Dishes go to %1$s', 'gourmand-light' ), '<a href="' . admin_url( 'edit.php?post_type=gourmand-food-menu' ) . '" target="_blank">' . __( 'Food Menus Custom Posts &rarr;', 'gourmand-light' ) . '</a>' ),
				));

				//	Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				$menus = apply_filters( 'gourmand_menus_args', array(
					1 => array(
						'id'	=> '1',
						'title'	=> __( 'Menu', 'gourmand-light' ),
					)
				));

				foreach( $menus as $i => $menu ){
					$obj = $this -> menu( $slug, $menu, $obj );
				}
			}

			public function menu( $slug, $args, $obj )
			{
				$args = gourmand_light_customize_partial::parse_args( $args, apply_filters( 'gourmand_menu_args', array(
					'id' 	=> '0',
					'title'	=> __( 'Menu', 'gourmand-light' )
				)));

				$id = esc_attr( $args[ 'id' ] );

				$menu = $obj -> add_tab_( "{$slug}-{$id}", array(
					'title'	=> $args[ 'title' ]
				));

				$menu = apply_filters( 'gourmand_menu_fields', $menu, "{$slug}-{$id}", $args );

				{	// Menu Fields

					$menu -> add_field( "{$slug}-{$id}-food-menu", array(
						'type' 			=> 'select',
						'label'			=> __( 'Food Menu', 'gourmand-light' ),
						'description'	=> __( 'You can build your own Food Menus on your Admin Dashboard &rsaquo; Food Menus', 'gourmand-light' ),
						'options'		=> gourmand_options_posts( 'gourmand-food-menu', __( ' - Choose a Food Menu - ', 'gourmand-light' ) )
					));
				}

				return $obj;
			}
		}
	}
?>
