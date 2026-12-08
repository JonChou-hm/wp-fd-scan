<?php

defined( 'ABSPATH' ) || exit;

$search_desk_attributes = isset( $attributes ) && is_array( $attributes ) ? $attributes : array();
echo wp_kses( '<div ' . get_block_wrapper_attributes( array( 'class' => 'searchdesk-block' ) ) . '>' . \SearchDesk\Forms::render( $search_desk_attributes ) . '</div>', \SearchDesk\Forms::allowed_html() );
