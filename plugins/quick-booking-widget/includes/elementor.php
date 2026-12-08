<?php
/**
 * Elementor integration (only when Elementor is active).
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'elementor/init', 'qbwdgt_elementor_bootstrap' );

/**
 * Register Elementor widget.
 */
function qbwdgt_elementor_bootstrap() {
	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		return;
	}

	$widget_file = QBWDGT_PLUGIN_DIR . 'includes/class-elementor-widget.php';
	if ( ! is_readable( $widget_file ) ) {
		return;
	}

	require_once $widget_file;

	if ( ! class_exists( 'QBWDGT_Elementor_Widget' ) ) {
		return;
	}

	$register = static function () {
		$widgets_manager = \Elementor\Plugin::instance()->widgets_manager;
		if ( ! $widgets_manager || ! class_exists( 'QBWDGT_Elementor_Widget' ) ) {
			return;
		}
		if ( method_exists( $widgets_manager, 'register' ) ) {
			$widgets_manager->register( new QBWDGT_Elementor_Widget() );
		}
	};

	add_action( 'elementor/widgets/register', $register );
	add_action( 'elementor/preview/enqueue_scripts', 'qbwdgt_elementor_enqueue', 5 );
	add_action( 'elementor/frontend/after_enqueue_scripts', 'qbwdgt_elementor_enqueue', 5 );
}

/**
 * Ensure assets load in Elementor editor and frontend.
 */
function qbwdgt_elementor_enqueue() {
	if ( function_exists( 'qbwdgt_enqueue_assets' ) ) {
		qbwdgt_enqueue_assets( true );
	}
}

add_filter(
	'qbwdgt_force_enqueue_assets',
	static function ( $force ) {
		if ( $force ) {
			return true;
		}
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_queried_object_id();
		if ( $post_id && get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return true;
		}
		return false;
	}
);
