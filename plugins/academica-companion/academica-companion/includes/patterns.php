<?php
/**
 * School Kit: block patterns ("Academica School" category).
 *
 * Each pattern is built by a function so the one-click setup can reuse the
 * exact same markup when it creates the demo home page.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve a School Kit link: a page by slug, the events archive, or a fallback.
 * Works with plain and pretty permalinks.
 *
 * @param string $key Page slug, or "events".
 * @return string
 */
function academica_school_kit_link( $key ) {
	if ( 'events' === $key ) {
		$url = get_post_type_archive_link( 'academica_event' );
		return $url ? $url : academica_school_kit_link( 'events' );
	}
	$page = get_page_by_path( $key );
	if ( $page && 'publish' === $page->post_status ) {
		return get_permalink( $page );
	}
	return home_url( '/' . $key . '/' );
}

/**
 * Hero with headline and call-to-action buttons.
 *
 * @param string $school School name.
 * @return string
 */
function academica_school_kit_pattern_hero( $school = '' ) {
	$school = $school ? $school : get_bloginfo( 'name' );
	$image  = ACADEMICA_SCHOOL_KIT_URI . '/assets/images/hero-campus.jpg';

	return '<!-- wp:columns {"align":"wide","className":"ask-hero ask-hero--split"} -->
<div class="wp-block-columns alignwide ask-hero ask-hero--split"><!-- wp:column {"width":"56%","className":"ask-hero__content"} -->
<div class="wp-block-column ask-hero__content" style="flex-basis:56%"><!-- wp:paragraph {"className":"ask-eyebrow"} -->
<p class="ask-eyebrow">' . esc_html( sprintf( /* translators: %s: school name. */ __( 'Welcome to %s', 'academica-companion' ), $school ) ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2,"className":"ask-hero__title"} -->
<h2 class="wp-block-heading ask-hero__title">' . esc_html__( 'Where curious minds find their path', 'academica-companion' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"ask-hero__lead"} -->
<p class="ask-hero__lead">' . esc_html__( 'A friendly, ambitious college with small classes, expert teaching and more than 60 programmes, from foundation courses to bachelor\'s degrees.', 'academica-companion' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"className":"ask-hero__buttons"} -->
<div class="wp-block-buttons ask-hero__buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( academica_school_kit_link( 'admissions' ) ) . '">' . esc_html__( 'Apply now', 'academica-companion' ) . '</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="' . esc_url( academica_school_kit_link( 'events' ) ) . '">' . esc_html__( 'Visit an open day', 'academica-companion' ) . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"44%","className":"ask-hero__media"} -->
<div class="wp-block-column ask-hero__media" style="flex-basis:44%"><!-- wp:image {"sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full"><img src="' . esc_url( $image ) . '" alt="' . esc_attr__( 'Campus buildings among autumn trees', 'academica-companion' ) . '"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->';
}

/**
 * One quick-link card.
 *
 * @param string $class Modifier class (sets the icon).
 * @param string $title Title.
 * @param string $url   URL.
 * @param string $text  Description.
 * @return string
 */
function academica_school_kit_pattern_quicklink( $class, $title, $url, $text ) {
	return '<!-- wp:column {"className":"ask-quicklink ' . esc_attr( $class ) . '"} -->
<div class="wp-block-column ask-quicklink ' . esc_attr( $class ) . '"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>' . esc_html( $text ) . '</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->';
}

/**
 * Quick links: Admissions, Calendar, Staff, Contact.
 *
 * @return string
 */
function academica_school_kit_pattern_quicklinks() {
	return '<!-- wp:columns {"className":"ask-quicklinks","align":"wide"} -->
<div class="wp-block-columns alignwide ask-quicklinks">'
		. academica_school_kit_pattern_quicklink( 'ask-ql-admissions', __( 'Admissions', 'academica-companion' ), academica_school_kit_link( 'admissions' ), __( 'How to apply, entry requirements and key dates.', 'academica-companion' ) )
		. academica_school_kit_pattern_quicklink( 'ask-ql-calendar', __( 'Calendar', 'academica-companion' ), academica_school_kit_link( 'events' ), __( 'Term dates, open days, concerts and fixtures.', 'academica-companion' ) )
		. academica_school_kit_pattern_quicklink( 'ask-ql-staff', __( 'People', 'academica-companion' ), academica_school_kit_link( 'people-directory' ), __( 'Find a person or department and get in touch.', 'academica-companion' ) )
		. academica_school_kit_pattern_quicklink( 'ask-ql-contact', __( 'Contact', 'academica-companion' ), academica_school_kit_link( 'contact' ), __( 'Opening hours, phone numbers and how to find the campus.', 'academica-companion' ) )
		. '</div>
<!-- /wp:columns -->';
}

/**
 * Admissions call-to-action band.
 *
 * @return string
 */
function academica_school_kit_pattern_admissions_cta() {
	return '<!-- wp:group {"className":"ask-cta-band","align":"wide"} -->
<div class="wp-block-group alignwide ask-cta-band"><!-- wp:heading {"className":"ask-cta-band__title"} -->
<h2 class="wp-block-heading ask-cta-band__title">' . esc_html__( 'Applications are open for September', 'academica-companion' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"ask-cta-band__text"} -->
<p class="ask-cta-band__text">' . esc_html__( 'Come and see the campus for yourself. Book a tour, meet our lecturers and find the programme that is right for you.', 'academica-companion' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( academica_school_kit_link( 'admissions' ) ) . '">' . esc_html__( 'Start your application', 'academica-companion' ) . '</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="' . esc_url( academica_school_kit_link( 'contact' ) ) . '">' . esc_html__( 'Book a tour', 'academica-companion' ) . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->';
}

/**
 * One statistic.
 *
 * @param string $number Number.
 * @param string $label  Label.
 * @return string
 */
function academica_school_kit_pattern_stat( $number, $label ) {
	return '<!-- wp:column {"className":"ask-stat"} -->
<div class="wp-block-column ask-stat"><!-- wp:paragraph {"className":"ask-stat__number"} -->
<p class="ask-stat__number">' . esc_html( $number ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"className":"ask-stat__label"} -->
<p class="ask-stat__label">' . esc_html( $label ) . '</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->';
}

/**
 * Stats strip.
 *
 * @return string
 */
function academica_school_kit_pattern_stats() {
	return '<!-- wp:columns {"className":"ask-stats","align":"wide"} -->
<div class="wp-block-columns alignwide ask-stats">'
		. academica_school_kit_pattern_stat( '1,200', __( 'Students', 'academica-companion' ) )
		. academica_school_kit_pattern_stat( '14:1', __( 'Student–lecturer ratio', 'academica-companion' ) )
		. academica_school_kit_pattern_stat( '98%', __( 'In work or further study after graduating', 'academica-companion' ) )
		. academica_school_kit_pattern_stat( '40+', __( 'Programmes to choose from', 'academica-companion' ) )
		. '</div>
<!-- /wp:columns -->';
}

/**
 * Latest news + upcoming events, side by side.
 *
 * @return string
 */
function academica_school_kit_pattern_news_events() {
	$news_url = get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : academica_school_kit_link( 'news' );

	return '<!-- wp:columns {"className":"ask-news-events","align":"wide"} -->
<div class="wp-block-columns alignwide ask-news-events"><!-- wp:column {"width":"58%","className":"ask-news-col"} -->
<div class="wp-block-column ask-news-col" style="flex-basis:58%"><!-- wp:heading {"className":"ask-section-title"} -->
<h2 class="wp-block-heading ask-section-title">' . esc_html__( 'Latest news', 'academica-companion' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:latest-posts {"postsToShow":3,"displayPostContent":true,"excerptLength":24,"displayPostDate":true,"className":"ask-latest-news"} /-->

<!-- wp:paragraph {"className":"ask-view-all"} -->
<p class="ask-view-all"><a href="' . esc_url( $news_url ) . '">' . esc_html__( 'All news', 'academica-companion' ) . ' →</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"42%","className":"ask-events-col"} -->
<div class="wp-block-column ask-events-col" style="flex-basis:42%"><!-- wp:heading {"className":"ask-section-title"} -->
<h2 class="wp-block-heading ask-section-title">' . esc_html__( 'Upcoming events', 'academica-companion' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:academica/upcoming-events {"count":4} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->';
}

/**
 * People directory section: heading, intro and the People Directory block.
 *
 * @return string
 */
function academica_school_kit_pattern_people() {
	return '<!-- wp:heading {"className":"ask-section-title"} -->
<h2 class="wp-block-heading ask-section-title">' . esc_html__( 'Our people', 'academica-companion' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>' . esc_html__( 'Find the right person to contact. Search by name or role, or filter by department.', 'academica-companion' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:academica/people-directory {"columns":3} /-->';
}

/**
 * Register the pattern category and patterns.
 */
function academica_school_kit_register_patterns() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}

	// Share the theme's "Academica" category (register it on other themes).
	if ( ! WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'academica' ) ) {
		register_block_pattern_category( 'academica', array( 'label' => __( 'Academica', 'academica-companion' ) ) );
	}

	// Patterns that need this plugin's blocks.
	$patterns = array(
		'news-and-events' => array( __( 'Latest news and upcoming events', 'academica-companion' ), academica_school_kit_pattern_news_events() ),
		'people-section'  => array( __( 'People directory section', 'academica-companion' ), academica_school_kit_pattern_people() ),
	);

	// Core-block patterns: the Academica theme ships its own versions.
	if ( ! academica_school_kit_theme_has_patterns() ) {
		$patterns += array(
			'school-hero'        => array( __( 'Hero with photo', 'academica-companion' ), academica_school_kit_pattern_hero() ),
			'school-quick-links' => array( __( 'Quick links', 'academica-companion' ), academica_school_kit_pattern_quicklinks() ),
			'admissions-cta'     => array( __( 'Call to action panel', 'academica-companion' ), academica_school_kit_pattern_admissions_cta() ),
			'school-stats'       => array( __( 'Key figures', 'academica-companion' ), academica_school_kit_pattern_stats() ),
		);
	}

	foreach ( $patterns as $slug => $pattern ) {
		register_block_pattern(
			'academica/' . $slug,
			array(
				'title'      => $pattern[0],
				'categories' => array( 'academica' ),
				'content'    => $pattern[1],
			)
		);
	}

	register_block_pattern(
		'academica/school-homepage',
		array(
			'title'       => __( 'Complete homepage', 'academica-companion' ),
			'description' => __( 'Hero, quick links, news and events, stats and an admissions call to action.', 'academica-companion' ),
			'categories'  => array( 'academica' ),
			'content'     => academica_school_kit_homepage_content(),
		)
	);
}
add_action( 'init', 'academica_school_kit_register_patterns', 30 );

/**
 * Full homepage built from the patterns.
 *
 * @param string $school School name.
 * @return string
 */
function academica_school_kit_homepage_content( $school = '' ) {
	return implode(
		"\n\n",
		array(
			academica_school_kit_pattern_hero( $school ),
			academica_school_kit_pattern_quicklinks(),
			academica_school_kit_pattern_news_events(),
			academica_school_kit_pattern_stats(),
			academica_school_kit_pattern_admissions_cta(),
		)
	);
}
