<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Elementor;

use Dev4Press\Plugin\BreadcrumbsPress\Blocks\Render;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Single extends Widget {
	public static function get_element_type() : string {
		return 'breadcrumbspress-single';
	}

	public function get_title() {
		return esc_html__( 'Breadcrumbs', 'breadcrumbspress' );
	}

	protected function render() {
		$settings   = $this->get_atomic_settings();
		$attributes = $this->breadcrumb_attributes( $settings );
		$post_id    = Context::single_post_id();
		$content    = $post_id === null ? '' : Render::instance()->single( $post_id, $attributes );

		if ( $content === '' && Context::is_editor() ) {
			$content = esc_html__( 'Breadcrumbs can\'t be rendered in this context.', 'breadcrumbspress' );
		}

		$this->render_root( $content, $settings, $attributes );
	}
}
