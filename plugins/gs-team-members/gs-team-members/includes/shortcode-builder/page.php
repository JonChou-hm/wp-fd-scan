<?php

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$routes = [
	[
		'slug'  => '/',
		'title' => __('Shortcodes', 'gsteam')
	],
	[
		'slug'  => '/shortcode',
		'title' => __( 'Create New', 'gsteam' )
	],
	[
		'slug'  => '/preferences',
		'title' => __( 'Preferences', 'gsteam' )
	],
	[
		'slug'  => '/taxonomies',
		'title' => __( 'Taxonomies', 'gsteam' )
	],
	[
		'slug'  => '/bulk-import',
		'title' => __( 'Bulk Import', 'gsteam' )
	],
	[
		'slug'  => '/demo-data',
		'title' => __( 'Demo Data', 'gsteam' )
	],
	[
		'slug'  => '/import-export',
		'title' => __( 'Export & Import', 'gsteam' )
	]
];

if ( ! gtm_fs()->is_paying_or_trial() ) {
	$routes[] = [
		'slug'  => '/go-pro',
		'title' => __( 'Go Pro', 'gsteam' ),
		'class' => 'menu-go-pro'
	];
}

?>
<div class="app-container">
	<div class="main-container">		
		<div id="gs-team-shortcode-app">
			<header class="gs-team-header">
				<div class="gs-containeer-f">
					<div class="gs-roow">
						<div class="logo-area gs-col-xs-6 gs-col-sm-5 gs-col-md-3">
							<router-link to="/">
								<img src="<?php echo esc_url( GSTEAM_PLUGIN_URI . '/assets/img/logo.svg' ); ?>" alt="GS Team Members Logo">
								<small>v<?php echo esc_html( GSTEAM_VERSION ); ?></small>
								<?php if ( gtm_fs()->is_trial() ) : ?>
									<small class="is-pro"><?php esc_html_e( 'Pro trial', 'gsteam' ); ?></small>
								<?php elseif ( gtm_fs()->is_paying() ) : ?>
									<small class="is-pro"><?php esc_html_e( 'Pro', 'gsteam' ); ?></small>
								<?php endif; ?>
							</router-link>
						</div>
						<div class="menu-area gs-col-xs-6 gs-col-sm-7 gs-col-md-9 text-right">
							<ul>
								<?php
								foreach($routes as $route) { ?>
									<router-link to=<?php echo esc_attr($route['slug']); ?> custom v-slot="{ isActive, href, navigate, isExactActive }">
										<li class="<?php echo esc_attr( $route['class'] ?? '' ); ?>" :class="[isActive ? 'router-link-active' : '', isExactActive ? 'router-link-exact-active' : '']">
											<a :href="href" @click="navigate" @keypress.enter="navigate" role="link"><?php echo esc_html($route['title']); ?></a>
										</li>
									</router-link>									
								<?php
								}
								?>								
							</ul>
						</div>
					</div>
				</div>
			</header>

			<div class="gs-team-app-view-container">
				<router-view :key="$route.fullPath"></router-view>
			</div>

		</div>		
	</div>
</div>