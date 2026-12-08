<?php
	/**
	 *	Search Header Content
	 */
?>

	<div id="gourmand-breadcrumbs-wrapper" class="antet">

		<div class="container">
			<div class="row">

				<!-- page section -->
				<div class="col-layout">

					<nav class="tempo-navigation">

						<ul class="tempo-menu-list">
							<?php echo gourmand_breadcrumbs::home(); ?>
						</ul>

						<?php
							// Counter
							global $wp_query, $post;
							echo gourmand_breadcrumbs::count( $wp_query );

							// Author Avatar and Headline
							echo '<h1 class="breadcrumbs-title">' . __( 'Search Result', 'gourmand-light' ) . '</h1>';

							echo '<div class="search-form">'; get_search_form(); echo '</div>';
						?>

					</nav>

				</div>

			</div>
		</div>

	</div>
