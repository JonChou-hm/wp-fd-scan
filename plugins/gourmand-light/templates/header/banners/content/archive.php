<?php
	/**
	 *	Archive Header Antet
	 */
?>

	<div id="gourmand-breadcrumbs-wrapper" class="antet">

		<div class="container">
			<div class="row">

				<!-- page section -->
				<div class="col-layout">
					<nav class="tempo-navigation">

						<ul>
							<?php echo gourmand_breadcrumbs::home(); ?>

							<?php
								if ( is_day() ){
									$day    = get_the_date( );
									$m      = get_the_date( 'm' );
									$d      = get_the_date( 'd' );

									$month  = get_the_date( 'F' );
									$year   = get_the_date( 'Y' );
									$FY     = get_the_date( 'F Y' );

									echo '<li><a href="' . esc_url( get_year_link( $year ) ) . '" title="' . sprintf( __( 'Yearly archives - %s' , 'tempo' ), esc_attr( $year ) ) . '">'  . $year . '</a></li>';
									echo '<li><a href="' . esc_url( get_month_link( $year, $m ) ) . '" title="' . sprintf( __( 'Monthly archives - %s' , 'tempo' ), esc_attr( $FY ) ) . '">'  . $month . '</a></li>';
									echo '<li><time datetime="' . esc_attr( get_the_date( 'Y-m-d' ) ) . '">' . $d . '</time></li>';

									$title  = __( 'Daily Archives' , 'tempo' );

								}else if ( is_month() ){
									$month  = get_the_date( 'F' );
									$year   = get_the_date( 'Y' );

									echo '<li><a href="' . esc_url( get_year_link( $year ) ) . '" title="' . sprintf( __( 'Yearly archives - %s' , 'tempo' ), esc_attr( $year ) ) . '">'  . $year . '</a></li>';
									echo '<li><time datetime="' . esc_attr( get_the_date( 'Y-m-d' ) ) . '">' . $month . '</time></li>';

									$title  = __( 'Monthly Archives' , 'tempo' );

								}else if ( is_year() ){
									$year   = get_the_date( 'Y' );
									echo '<li><time datetime="' . esc_attr( get_the_date( 'Y-m-d' ) ) . '">'  . $year . '</time></li>';

									$title  = __( 'Yearly Archives' , 'tempo' );

								}else{
									$year   = __( 'Archives' , 'tempo' );
									echo '<li>' . $year . '</li>';
									$title  = $year;
								}
							?>

						</ul>

						<?php // Archive Counter ?>
						<?php global $wp_query; ?>
						<?php echo gourmand_breadcrumbs::count( $wp_query ); ?>

						<?php // Archive Headline ?>
						<h1 class="breadcrumbs-title"><?php echo esc_html( $title ); ?></h1>

					</nav>
				</div>

			</div>
		</div>

	</div>
