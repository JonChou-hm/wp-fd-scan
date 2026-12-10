<?php

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

echo sprintf( '[gsteam id=%d]', $settings->shortcode_id );