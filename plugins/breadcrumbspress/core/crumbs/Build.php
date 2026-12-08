<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Crumbs;

use Dev4Press\Plugin\BreadcrumbsPress\Basic\Helper;
use Dev4Press\Plugin\BreadcrumbsPress\Data\Crumb;
use Dev4Press\v56\Core\Quick\WPR;
use WP_Post;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Build {
	protected array $rendered_json = array();

	public function __construct() {
	}

	public static function instance() : Build {
		static $instance = null;

		if ( ! isset( $instance ) ) {
			$instance = new Build();
		}

		return $instance;
	}

	public function current( array $args = array() ) : string {
		$args = $this->args( $args, true );

		$render = '';

		if ( $args['force'] === true || Visibility::instance()->is_visible() ) {
			$breadcrumbs = Generator::instance()->build();

			$render = $this->render( $breadcrumbs, $args );
			breadcrumbspress_settings()->track_current();
		}

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}

	public function current_json_only( array $args = array() ) : string {
		$args = $this->args( $args, true );

		$render = '';

		if ( $args['force'] === true || Visibility::instance()->is_visible() ) {
			$breadcrumbs = $this->prepare_crumbs( Generator::instance()->build() );

			if ( ! empty( $breadcrumbs ) ) {
				$renderer = $args['renderer'] === false ? Render::instance() : $args['renderer'];
				$render   = $this->render_single_jsonld_once( $renderer, $breadcrumbs );

				if ( $render !== '' ) {
					breadcrumbspress_settings()->track_current( true );
				}
			}
		}

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}

	/**
	 * @param \WP_Post|int $post
	 * @param array        $args
	 *
	 * @return string
	 */
	public function post( $post, array $args = array() ) : string {
		$args = $this->args( $args );
		$post = get_post( $post );

		if ( $post && $this->can_read_post( $post ) ) {
			$breadcrumbs = Content::instance()->single( $post, $args['path'], $args['taxonomy'] );

			$render = $this->render( $breadcrumbs, $args );
		} else {
			$render = '';
		}

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}

	/**
	 * @param \WP_Term|int $term
	 * @param string       $taxonomy
	 * @param array        $args
	 *
	 * @return string
	 */
	public function term( $term, string $taxonomy = '', array $args = array() ) : string {
		$args = $this->args( $args );
		$term = WPR::get_term( $term, $taxonomy );

		if ( $term instanceof WP_Term ) {
			$breadcrumbs = Archives::instance()->single( $term, $args['path'] );

			$render = $this->render( $breadcrumbs, $args );
		} else {
			$render = '';
		}

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}

	/**
	 * @param \Dev4Press\Plugin\BreadcrumbsPress\Data\Crumb[] $breadcrumbs
	 * @param array                                           $args
	 *
	 * @return string
	 */
	public function custom( array $breadcrumbs, array $args = array() ) : string {
		$args = $this->args( $args );

		$render = $this->render( $breadcrumbs, $args );

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}

	public function jsonld_custom_single( $breadcrumbs, $args = array() ) : string {
		return $this->jsonld_render( $breadcrumbs, $args );
	}

	public function jsonld_custom_multi( $breadcrumbs, $args = array() ) : string {
		return $this->jsonld_render( $breadcrumbs, $args, false );
	}

	protected function can_read_post( WP_Post $post ) : bool {
		return Helper::instance()->can_read_post( $post );
	}

	protected function args( $args = array(), $current = false, $menu = false ) : array {
		$defaults = array(
			'rich_snippet' => $menu ? false : breadcrumbspress_settings()->get( 'include_rich_snippets' ),
			'list'         => breadcrumbspress_settings()->get( 'markup_list_type' ),
			'id'           => '',
			'class'        => '',
			'font_size'    => '',
			'align'        => '',
			'hide'         => null,
			'renderer'     => false,
			'echo'         => true,
		);

		if ( $current ) {
			$defaults['force'] = false;
		} else {
			$defaults['path']     = null;
			$defaults['taxonomy'] = null;
		}

		return shortcode_atts( $defaults, $args );
	}

	protected function render( $breadcrumbs, $args ) : string {
		$breadcrumbs = $this->prepare_crumbs( $breadcrumbs );
		$render      = '';

		if ( ! empty( $breadcrumbs ) ) {
			$renderer = $args['renderer'] === false ? Render::instance() : $args['renderer'];

			if ( $args['rich_snippet'] ) {
				$render .= $this->render_single_jsonld_once( $renderer, $breadcrumbs );
			}

			$attrs = array(
				'id'        => $args['id'],
				'class'     => $args['class'],
				'list'      => $args['list'],
				'font_size' => $args['font_size'],
				'align'     => $args['align'],
				'hide'      => $args['hide'],
			);

			$render .= $renderer->html( $breadcrumbs, $attrs );
		}

		return $render;
	}

	protected function render_single_jsonld_once( $renderer, array $breadcrumbs ) : string {
		$json = $renderer->single_jsonld( $breadcrumbs );

		if ( $json === '' ) {
			return '';
		}

		$key = hash( 'sha256', $json );

		if ( isset( $this->rendered_json[ $key ] ) ) {
			return '';
		}

		$this->rendered_json[ $key ] = true;

		return $json;
	}

	protected function prepare_crumbs( array $breadcrumbs ) : array {
		if ( ! breadcrumbspress_settings()->get( 'home_crumb' ) ) {
			$breadcrumbs = array_filter( $breadcrumbs, static fn( $crumb ) : bool => ! ( $crumb instanceof Crumb ) || $crumb->type !== 'home' );
		}

		return $breadcrumbs;
	}

	protected function jsonld_args( array $args = array() ) : array {
		$defaults = array(
			'renderer' => false,
			'echo'     => true,
		);

		return shortcode_atts( $defaults, $args );
	}

	protected function jsonld_render( array $breadcrumbs, $args, $single = true ) : string {
		if ( $single ) {
			$breadcrumbs = $this->prepare_crumbs( $breadcrumbs );
		} else {
			foreach ( $breadcrumbs as $sequence => $crumbs ) {
				$breadcrumbs[ $sequence ] = $this->prepare_crumbs( $crumbs );
			}
			$breadcrumbs = array_filter( $breadcrumbs );
		}

		$args     = $this->jsonld_args( $args );
		$renderer = $args['renderer'] === false ? Render::instance() : $args['renderer'];
		$render   = empty( $breadcrumbs ) ? '' : ( $single ? $renderer->single_jsonld( $breadcrumbs ) : $renderer->multi_jsonld( $breadcrumbs ) );

		if ( $args['echo'] ) {
			echo $render;
		}

		return $render;
	}
}
