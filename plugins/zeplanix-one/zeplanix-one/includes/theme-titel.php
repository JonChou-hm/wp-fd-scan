<?php
/**
 * 2.1.4 – Geen dubbele titel op het aanbod en de huurpagina.
 * Die pagina's tonen zelf een grote titel ("Ons aanbod", "Huren"). Veel thema's (Astra, Twenty Twenty-Five,
 * OceanWP …) zetten de paginatitel er nog eens boven, in een witte strook. Die titel van het thema verbergen we
 * alleen op deze pagina's. Uit te zetten met add_filter( 'zeplanix_hide_theme_title', '__return_false' ).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Is dit een pagina met het volledige aanbod of de huurpagina? */
function zeplanix_is_plugin_page() {
	static $hit = null;
	if ( null !== $hit ) {
		return $hit;
	}
	if ( ! did_action( 'wp' ) ) {
		return false; // nog te vroeg: de pagina is nog niet bekend (niet bewaren)
	}
	$hit = false;
	if ( is_page() ) {
		$p = get_queried_object();
		if ( $p instanceof WP_Post ) {
			foreach ( (array) apply_filters( 'zeplanix_full_page_shortcodes', array( 'zeplanix_aanbod', 'zeplanix_huren' ) ) as $sc ) {
				if ( has_shortcode( (string) $p->post_content, $sc ) ) {
					$hit = true;
					break;
				}
			}
		}
	}
	$hit = (bool) apply_filters( 'zeplanix_is_plugin_page', $hit );
	return $hit;
}

/** Thematitel verbergen op deze pagina's? */
function zeplanix_hide_theme_title() {
	return zeplanix_is_plugin_page() && (bool) apply_filters( 'zeplanix_hide_theme_title', true );
}

/* Astra (en thema's die hetzelfde filter gebruiken). */
add_filter( 'astra_the_title_enabled', function ( $on ) {
	return zeplanix_hide_theme_title() ? false : $on;
} );

/* Blokthema's (Twenty Twenty-Four, Twenty Twenty-Five …): het blok "Berichttitel" van de pagina zelf, niet in een lijst. */
add_filter( 'render_block_core/post-title', function ( $html, $block, $instance = null ) {
	if ( ! zeplanix_hide_theme_title() || ! $instance instanceof WP_Block ) {
		return $html;
	}
	$ctx = $instance->context;
	if ( isset( $ctx['queryId'] ) || ! isset( $ctx['postId'] ) || (int) $ctx['postId'] !== (int) get_queried_object_id() ) {
		return $html;
	}
	return '';
}, 10, 3 );

/* Blokthema's: een groep met alleen de titel (en witruimte) helemaal weg, anders blijft er een lege strook (Twenty Twenty-Four). */
add_filter( 'render_block_core/group', function ( $html, $block ) {
	if ( ! zeplanix_hide_theme_title() || empty( $block['innerBlocks'] ) ) {
		return $html;
	}
	$names = array_map( function ( $b ) {
		return isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
	}, $block['innerBlocks'] );
	$names = array_values( array_filter( $names ) );
	if ( in_array( 'core/post-title', $names, true ) && ! array_diff( $names, array( 'core/post-title', 'core/spacer', 'core/separator', 'core/post-featured-image' ) ) ) {
		return '';
	}
	return $html;
}, 10, 2 );

/* Klassieke thema's: klasse op de body en verbergen met CSS (alleen titels buiten de plugin). */
add_filter( 'body_class', function ( $c ) {
	if ( zeplanix_hide_theme_title() ) {
		$c[] = 'zeplanix-geen-thematitel';
	}
	return $c;
} );
add_action( 'wp_enqueue_scripts', function () {
	if ( zeplanix_hide_theme_title() && wp_style_is( 'zeplanix', 'enqueued' ) ) {
		wp_add_inline_style( 'zeplanix', 'body.zeplanix-geen-thematitel :is(.entry-header>.entry-title,.page-header .page-title,.page-header-title,h1.entry-title,.ast-archive-title,.wp-block-post-title):not(.zeplanix *){display:none!important}body.zeplanix-geen-thematitel .entry-header:not(.zeplanix *):not(:has(>:not(.entry-title):not(:empty))){display:none!important}' );
	}
}, 30 );
