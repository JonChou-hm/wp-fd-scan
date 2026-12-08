<?php
	/**
	 *  Custom Header Content
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017

	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	// Text
	$mods = gourmand_mod::pack( 'header', array(
		'logo',
		'logo-max-width',

		'small-title',
		'small-title-text',

		'strong-title',
		'strong-title-text',

		'description',
		'description-text',
	));

	// Buttons
	$btns 		= array();
	$has_btns 	= false;

	$site_title         = get_bloginfo( 'name' );
	$site_description   = get_bloginfo( 'description' );

	for( $i = 1; $i <= 3; $i++ ){
		$btns[ $i ] = gourmand_mod::pack( "header-btn-{$i}", array(
			'label',
			'desc',
			'url',
			'size',
			'style',
			'target',
		), true );

		$has_btns = $has_btns || $btns[ $i ][ 'display' ];
	}
?>

	<div id="gourmand-header-content">

		<!-- Logo -->
		<?php if( esc_url( $mods[ 'logo' ] )  ) : ?>
			<div class="logo-wrapper" style="max-width: <?php echo absint( $mods[ 'logo-max-width' ] ); ?>px;">
				<img src="<?php echo esc_url( $mods[ 'logo' ] ); ?>" class="logo" alt="<?php echo esc_attr( $site_title . ' - ' . $site_description ); ?>"/>
			</div>
		<?php endif; ?>

		<!-- Small Title -->
		<?php if( $mods[ 'small-title' ]  ) : ?>
			<small><?php echo esc_html( $mods[ 'small-title-text' ] ); ?></small>
		<?php endif; ?>

		<!-- Strong Title -->
		<?php if( $mods[ 'strong-title' ]  ) : ?>
			<h1><?php echo esc_html( $mods[ 'strong-title-text' ] ); ?></h1>
		<?php endif; ?>

		<!-- Description	 -->
		<?php if( $mods[ 'description' ]  ) : ?>
			<p><?php echo esc_html( $mods[ 'description-text' ] ); ?></p>
		<?php endif; ?>

		<!-- Buttons Wrapper -->
		<?php if( $has_btns ) : ?>

			<div class="buttons">
				<?php
					foreach( $btns as $i => $btn ){

						if( $btn[ 'display' ] ){
							$title 	= !empty( $btn[ 'desc' ] ) ? $btn[ 'desc' ] : $btn[ 'label' ];
							$target = '';
							$style 	= '';

							if( $btn[ 'target' ] )
								$target = 'target="_blank"';

							if( $btn[ 'style' ] )
								$style = 'empty-btn';

							echo '<a href="' . esc_url( $btn[ 'url' ] )  . '" class="button ' . esc_attr( trim( $btn[ 'size' ] . ' ' . $style ) ) . ' btn-' . absint( $i ) . '" title="' . esc_attr( $title ) . '" ' . $target . '>' . esc_html( $btn[ 'label' ] ) . '</a>';
						}
					}
				?>
			</div>

		<?php endif; ?>

	</div>
