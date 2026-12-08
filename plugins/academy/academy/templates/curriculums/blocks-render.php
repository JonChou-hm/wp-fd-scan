<?php
/**
 * The block learn page. Its blocks can be changed with the
 * `academy/learn_page/template` filter.
 *
 * @package Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo \Academy\Helper::kses_rendered( do_blocks( \Academy\LearnPage::template() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
