<?php
/**
 * "Edit with Hosturia Builder" links.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the editor link to post lists, the post edit screen (classic and block
 * editor, as a side box) and the front-end admin bar.
 */
final class EditLinks {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 80 );
	}

	/**
	 * Row action in post lists.
	 *
	 * @param array<string, string> $actions Actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public function row_action( array $actions, \WP_Post $post ): array {
		if ( EditorPage::can_edit( $post ) ) {
			$actions['hosturia_builder'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( EditorPage::url( $post->ID ) ),
				esc_html__( 'Edit with Hosturia Builder', 'hosturia-builder' )
			);
		}

		return $actions;
	}

	/**
	 * Side box on the edit screen.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 */
	public function add_meta_box( string $post_type, $post ): void {
		if ( ! $post instanceof \WP_Post || ! in_array( $post_type, (array) Config::get( 'post_types' ), true ) || ! EditorPage::can_edit( $post ) ) {
			return;
		}

		add_meta_box(
			'hosturia-builder',
			__( 'Hosturia Builder', 'hosturia-builder' ),
			array( $this, 'render_meta_box' ),
			$post_type,
			'side',
			'high'
		);
	}

	/**
	 * Meta box content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_meta_box( \WP_Post $post ): void {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the draft first, then edit it with Hosturia Builder.', 'hosturia-builder' ) . '</p>';
			return;
		}

		printf(
			'<p><a class="button button-primary button-large" href="%s">%s</a></p>',
			esc_url( EditorPage::url( $post->ID ) ),
			esc_html__( 'Edit with Hosturia Builder', 'hosturia-builder' )
		);
	}

	/**
	 * Admin bar link on the front end.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! EditorPage::can_edit( $post ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'hosturia-builder',
				'title' => esc_html__( 'Edit with Hosturia Builder', 'hosturia-builder' ),
				'href'  => EditorPage::url( $post->ID ),
			)
		);
	}
}
