<?php

	/**
	 *	Reservation Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_reservation_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_reservation_partial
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
					'type'		=> 'checkbox',
					'label'		=> __( 'Display Reservation Section', 'gourmand-light' ),
				));

				//Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				$form = $obj -> add_tab_( "{$slug}-wrapper", array(
					'title' => __( 'Form', 'gourmand-light' )
				));

					{	// Form Tabs and Fields

						// to do: is installed plugin
						// gourmand_plugin::is_installed( 'contact-form-7' )
						// gourmand_plugin::is_active( 'contact-form-7' )

						$form -> add_field( "{$slug}-form", array(
							'type'			=> 'select',
							'label'			=> __( 'Reservation Form', 'gourmand-light' ),
							'description'	=> sprintf( __( 'Choose a form generated with %1s', 'gourmand-light' ), '<a href="' . esc_url( admin_url( '/admin.php?page=wpcf7' ) )  . '" target="_blank">' . __( 'Contact Form 7 Plugin', 'gourmand-light' ) . '</a>' ),
							'options'		=> gourmand_options_posts( 'wpcf7_contact_form', __( ' - Choose a Form - ', 'gourmand-light' ) )
						));
					}
			}
		}
	}
?>
