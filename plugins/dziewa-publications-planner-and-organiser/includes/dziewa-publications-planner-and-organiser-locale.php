<?php
/**
 * Helpers for user-visible strings (gettext, text domain dziewa-publications-planner-and-organiser).
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Credit line (HTML) for flyout and footer — free plugin + support link.
 *
 * @param string $coffee_url Raw coffee URL (e.g. https://buycoffee.to/...).
 * @return string Markup for wp_kses.
 */
function DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_credit_body( $coffee_url ) {
	return wp_kses(
		sprintf(
			/* translators: 1: support URL, 2: same URL as visible link text. */
			__( 'Completely free—no paid version, subscriptions, or in-plugin upsells. If you would like to support my work, you can buy me a coffee: <a href="%1$s" class="dpc-credit__link" target="_blank" rel="noopener noreferrer">%2$s</a>', 'dziewa-publications-planner-and-organiser' ),
			esc_url( $coffee_url ),
			esc_html( $coffee_url )
		),
		array(
			'a' => array(
				'href'   => array(),
				'class'  => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	);
}

/**
 * “N posts in this view” (plural forms via gettext).
 *
 * @param int $count Count.
 * @return string Plain text (already contains number).
 */
function DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_posts_in_view_label( $count ) {
	$n = (int) $count;
	return sprintf(
		/* translators: %d: number of posts visible in the week view. */
		_n( '%d post in this view', '%d posts in this view', $n, 'dziewa-publications-planner-and-organiser' ),
		$n
	);
}
