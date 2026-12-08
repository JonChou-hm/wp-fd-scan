<?php
/**
 * The template post type.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Templates (headers, footers, single, archive and other layouts) are
 * private posts. Every capability maps to hosturia_builder_edit_templates.
 * They are managed from Hosturia Builder > Theme Builder, not the posts list.
 */
final class TemplatePostType {

	/**
	 * Post type name.
	 */
	public static function name(): string {
		return (string) Config::get( 'templates.post_type' );
	}

	/**
	 * Register on init.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Register the post type.
	 */
	public function register_post_type(): void {
		$cap = Capabilities::EDIT_TEMPLATES;

		register_post_type(
			self::name(),
			array(
				'labels'              => array(
					'name'          => __( 'Templates', 'hosturia-builder' ),
					'singular_name' => __( 'Template', 'hosturia-builder' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'revisions', 'author' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_published_posts'   => $cap,
					'edit_private_posts'     => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_published_posts' => $cap,
					'delete_private_posts'   => $cap,
					'create_posts'           => $cap,
				),
			)
		);
	}
}
