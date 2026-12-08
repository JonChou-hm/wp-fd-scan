<?php

	/**
	 *
	 *	Dishes Manager
	 *
	 *	Multiple Settings (adding dynamically)
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_dishes' ) ){

		class gourmand_light_dishes
		{
			private $prefix = 'gourmand-dishes';
			private $currency;

			public function __construct( $args )
			{
				?>
					<div class="<?php echo esc_attr( $this -> prefix ); ?>">

						<?php $this -> tmp_action_add_new_section(); ?>

						<div class="sections-wrapper">

							<?php $this -> sections( $args ); ?>

						</div>

					</div>
				<?php
			}

			public static function labels( $key = null, $subkey = null )
			{

				$labels = array(
					'confirm' => array(
						'section'		=> esc_html__( 'Before delete this Section please confirm the Action!', 'gourmand-light' ),
						'dish'			=> esc_html__( 'Before delete this Dish please confirm the Action!', 'gourmand-light' )
					),
					'add_new_section'	=> sprintf( __( '%1$s Add New Section', 'gourmand-light' ), '<span>+</span>' ),
					'section' => array(
						'ph_title'		=> esc_html__( 'Section Title', 'gourmand-light' ),
						'start'			=> esc_html__( 'Start Time', 'gourmand-light' ),
						'ph_start'		=> gourmand_esc::time( __( '08:00', 'gourmand-light' ) ),
						'end'			=> esc_html__( 'End Time', 'gourmand-light' ),
						'ph_end'		=> gourmand_esc::time( __( '11:00', 'gourmand-light' ) ),
						'other'			=> esc_html__( 'Or display the content from the field below', 'gourmand-light' ),
						'edit'			=> esc_html__( 'List / Edit', 'gourmand-light' ),
						'delete'		=> esc_html__( 'Delete', 'gourmand-light' ),
						'add_new_dish'	=> sprintf( __( '%1$s Add New Dish', 'gourmand-light' ), '<span>+</span>')
					),
					'dish'		=> array(
						'ph_title'		=> __( 'Dish Title', 'gourmand-light' ),
						'currency'		=> gourmand_mod::get( 'dish-currency' ),
						'ph_price'		=> __( 'Price', 'gourmand-light' ),
						'ph_desc'		=> __( 'Dish Description ..', 'gourmand-light' ),
						'daily_dish'	=> __( 'Daily Dish', 'gourmand-light' )
					)
				);

				$rett = $labels;

				if( !empty( $key ) && isset( $labels[ $key ] ) )
					$rett = $labels[ $key ];

				if( !empty( $key ) && !empty( $subkey ) && isset( $labels[ $key ][ $subkey ] ) )
					$rett = $labels[ $key ][ $subkey ];

				return $rett;
			}

			public function sections( $args )
			{
				if( !empty( $args ) && is_array( $args ) ){
					foreach( $args as $id => $side ){
						$this -> section( $id, $side );
					}
				}

				else{
					$this -> tmp_empty_section( time() . rand( 1000, 9999 ) );
				}
			}

			public function section( $id, $args )
			{
				$args = wp_parse_args( $args, array(
					'title'		=> null,
					'dishes'	=> array()
				));

				$prefix = esc_attr( $this -> prefix . '[' . $id . ']' );
				$labels = self::labels( 'section' );

				?>
					<div class="section not-collapsed">
						<div class="inner">

							<div class="header-section">
								<strong><?php echo esc_html( $args['title'] ); ?></strong>
								<input class="title" type="text" name="<?php echo esc_attr( $prefix ); ?>[title]" value="<?php echo sanitize_text_field( $args['title'] ); ?>" placeholder="<?php echo esc_attr( $labels['ph_title'] ); ?>"/>

								<?php do_action( 'gourmand_dishes_header_section', $args, $prefix ); ?>

								<a href="javascript:void(null);" class="edit-section"><?php echo esc_html( $labels['edit'] ); ?></a>
								<a href="javascript:void(null);" class="delete-section"><?php echo esc_html( $labels['delete'] ); ?></a>
							</div>
							<div class="content-section">
								<ul class="dishes">
									<?php
										foreach( $args[ 'dishes' ] as $dish_id => $dish ){
											$this -> dish( $id, $dish_id, $dish );
										}
									?>
								</ul>

								<?php $this -> tmp_action_add_new_dish( $id ); ?>
							</div>

						</div>
					</div>
				<?php
			}

			public function tmp_empty_section( $id )
			{
				$prefix = esc_attr( $this -> prefix . '[' . $id . ']' );
				$labels = self::labels( 'section' );

				?>
					<div class="section collapsed">
						<div class="inner">

							<div class="header-section">
								<strong><?php echo esc_html( $labels['ph_title'] ); ?></strong>
								<input class="title" type="text" name="<?php echo esc_attr( $prefix ); ?>[title]" value="" placeholder="<?php echo esc_attr( $labels['ph_title'] ); ?>"/>

								<?php
									do_action( 'gourmand_dishes_header_section', null, $prefix );
								?>

								<a href="javascript:void(null);" class="edit-section"><?php echo esc_html( $labels['edit'] ); ?></a>
								<a href="javascript:void(null);" class="delete-section"><?php echo esc_html( $labels['delete'] ); ?></a>
							</div>

							<div class="content-section">
								<ul class="dishes">
								</ul>

								<?php $this -> tmp_action_add_new_dish( $id ); ?>
							</div>

						</div>
					</div>
				<?php
			}

			public function tmp_action_add_new_section()
			{
				?>
					<div class="add-new-section">
						<a href="javascript:void(null);" class="button button-primary button-hero"><?php echo self::labels( 'add_new_section' ); ?></a>
					</div>
				<?php
			}

			public function dish( $section_id, $dish_id, $args )
			{
				$args = wp_parse_args( $args, array(
					'image'		=> null,
					'image-id'	=> null,
					'title'		=> null,
					'desc'		=> null,
					'price'		=> null
				));

				$prefix = esc_attr( $this -> prefix . '[' . $section_id . '][dishes][' . $dish_id  . ']' );
				$labels = self::labels( 'dish' );

				?>
					<li class="dish not-collapsed">
						<div class="header">
							<a href="javascript:void(null);" class="delete-dish gourmand-icon-cancel-circled-1"></a>
							<strong><?php echo esc_html( $args['title'] ); ?></strong>
						</div>
						<div class="content">

							<?php if( esc_url( $args['image'] ) ) : ?>

								<a href="javascript:void(null);" class="image" data-action="uploader">
									<i class="gourmand-icon-picture"></i>
									<img src="<?php echo esc_url( $args['image'] ); ?>"/>
									<input class="image-src" type="hidden" name="<?php echo esc_attr( $prefix ); ?>[image]" value="<?php echo esc_url( $args['image'] ); ?>"/>
									<input class="image-id" type="hidden" name="<?php echo esc_attr( $prefix ); ?>[image-id]" value="<?php echo absint( $args['image-id'] ); ?>"/>
								</a>

							<?php else : ?>

								<a href="javascript:void(null);" class="image not-has-image" data-action="uploader">
									<i class="gourmand-icon-picture"></i>
									<img src=""/>
									<input class="image-src" type="hidden" name="<?php echo esc_attr( $prefix ); ?>[image]" value=""/>
									<input class="image-id" type="hidden" name="<?php echo esc_attr( $prefix ); ?>[image-id]" value="<?php echo absint( $args['image-id'] ); ?>"/>
								</a>

							<?php endif; ?>

							<div>
								<span class="fields-wrapper">
									<input class="title" type="text" name="<?php echo esc_attr( $prefix ); ?>[title]" value="<?php echo sanitize_text_field( $args['title'] ); ?>" placeholder="<?php echo esc_attr( $labels['ph_title'] ); ?>"/>
									<input class="currency" type="text" disabled="disabled" value="<?php echo esc_attr( $labels['currency'] ); ?>"/>
									<input class="price" type="number" step="any" name="<?php echo esc_attr( $prefix ); ?>[price]" value="<?php echo floatval( $args['price'] ); ?>" placeholder="<?php echo esc_attr( $labels['ph_price'] ); ?>"/>
								</span>
								<textarea name="<?php echo esc_attr( $prefix ); ?>[desc]" placeholder="<?php echo esc_attr( $labels['ph_desc'] ); ?>"><?php echo esc_textarea( $args['desc'] ); ?></textarea>

								<?php do_action( 'gourmand_dishes_dish_content', $args, $prefix ); ?>

							</div>
						</div>
					</li>
				<?php
			}

			public function tmp_action_add_new_dish( $id )
			{
				?>
					<div class="add-new-dish">
						<a href="javascript:void(null);" class="button" data-section-id="<?php echo esc_attr( $id ); ?>"><?php echo self::labels( 'section', 'add_new_dish' ); ?></a>
					</div>
				<?php
			}

			public static function display( $index, $prefix )
			{
				$rett = false;

				// check if is enable current menu
				if( !gourmand_mod::get( "front-page-content-{$prefix}-{$index}-display" ) )
					return false;

				// check if can be displayed current menu
				$day 		= gourmand_mod::get( "front-page-content-{$prefix}-{$index}-day" );
				$date		= gourmand_mod::get( "front-page-content-{$prefix}-{$index}-date" );

				if( $day == 'every-day' )
					$rett = true;

				if( is_numeric( $day ) || !empty( $date ) ){

					$current 	= date( get_option( 'date_format' ) );
					$date_	 	= date( get_option( 'date_format' ), strtotime( $date ) );
					$day_		= date( 'w' );
					$d 			= absint( $day );

					if( !empty( $date ) &&  $date_ == $current ){
						$rett = true;
					}

					else if ( is_numeric( $day ) && $day_ == $d ){
						$rett = true;
					}
				}

				return $rett;
			}

			public static function section_has_dishes( $section )
			{
				$rett = false;

				$dishes	= isset( $section['dishes'] ) ? $section['dishes'] : array();
				$count  = 0;

				// check if exists dishes in current section
				if( is_array( $dishes ) && !empty( $dishes ) ) {
					foreach( $dishes as $dishe_id => $dish ){
						if( isset( $dish['daily-dish'] ) && absint( $dish['daily-dish'] ) )
							$rett = true;
					}
				}

				return $rett;
			}

			public static function count_sections( $food_menu, $empty = true )
			{
				$rett = 0;
				// count empty sections ( not has dishes )
				if( $empty ){
					$rett = count( $food_menu );
				}

				else{
					foreach( $food_menu as $section_id => $section ){
						if( self::section_has_dishes( $section ) )
							$rett++;
					}
				}

				return $rett;
			}
		}
	}
?>
