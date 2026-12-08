<?php
/**
 * Saved form submissions.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Forms;

use Hosturia\Builder\Admin\SettingsPage;
use Hosturia\Builder\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Submissions are private posts (Hosturia Builder → Submissions): WordPress
 * gives the list, search, trash and bulk delete. They can be read and
 * deleted, never created or edited in the admin.
 */
final class SubmissionPostType {

	public const NAME        = 'hosturia_submission';
	public const META_FIELDS = '_hosturia_builder_fields';
	public const META_EMAIL  = '_hosturia_builder_email';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_type' ) );
		add_action( 'add_meta_boxes_' . self::NAME, array( $this, 'add_meta_box' ) );
		add_filter( 'manage_' . self::NAME . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::NAME . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
	}

	/**
	 * The post type.
	 */
	public function register_type(): void {
		$cap = Capabilities::MANAGE_SETTINGS;

		register_post_type(
			self::NAME,
			array(
				'labels'          => array(
					'name'          => __( 'Submissions', 'hosturia-builder' ),
					'singular_name' => __( 'Submission', 'hosturia-builder' ),
					'menu_name'     => __( 'Submissions', 'hosturia-builder' ),
					'all_items'     => __( 'Submissions', 'hosturia-builder' ),
					'edit_item'     => __( 'Submission', 'hosturia-builder' ),
					'search_items'  => __( 'Search submissions', 'hosturia-builder' ),
					'not_found'     => __( 'No submissions yet.', 'hosturia-builder' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => SettingsPage::SLUG,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'map_meta_cap'    => false,
				'capabilities'    => array(
					'edit_post'          => $cap,
					'read_post'          => $cap,
					'delete_post'        => $cap,
					'edit_posts'         => $cap,
					'edit_others_posts'  => $cap,
					'delete_posts'       => $cap,
					'publish_posts'      => 'do_not_allow',
					'read_private_posts' => $cap,
					'create_posts'       => 'do_not_allow',
				),
				'rewrite'         => false,
				'query_var'       => false,
				'capability_type' => 'post',
			)
		);
	}

	/**
	 * Save a submission.
	 *
	 * @param int                                                                         $document Document the form is in.
	 * @param string                                                                      $title    Form name.
	 * @param array<int, array{label: string, name: string, type: string, value: string}> $values   Checked values.
	 * @return int Submission id (0 on failure).
	 */
	public static function create( int $document, string $title, array $values ): int {
		$email = FormFields::email( $values );
		$id    = wp_insert_post(
			array(
				'post_type'   => self::NAME,
				'post_status' => 'private',
				'post_title'  => '' === $email ? $title : $title . ' – ' . $email,
				'post_parent' => $document,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}

		update_post_meta( (int) $id, self::META_FIELDS, wp_slash( $values ) );
		if ( '' !== $email ) {
			update_post_meta( (int) $id, self::META_EMAIL, $email );
		}

		return (int) $id;
	}

	/**
	 * The fields box on the submission screen.
	 */
	public function add_meta_box(): void {
		remove_meta_box( 'submitdiv', self::NAME, 'side' );
		add_meta_box( 'hosturia-submission', __( 'Submitted fields', 'hosturia-builder' ), array( $this, 'render' ), self::NAME, 'normal', 'high' );
	}

	/**
	 * Read-only table of the submitted fields.
	 *
	 * @param \WP_Post $post Submission.
	 */
	public function render( \WP_Post $post ): void {
		$values = (array) get_post_meta( $post->ID, self::META_FIELDS, true );
		// WordPress's form-table gives the label column its width (no inline styles).
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $values as $value ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( (string) ( $value['label'] ?? '' ) ), nl2br( esc_html( (string) ( $value['value'] ?? '' ) ) ) );
		}
		echo '</tbody></table>';
		printf(
			'<p>%s %s</p>',
			esc_html__( 'Sent from:', 'hosturia-builder' ),
			$post->post_parent ? '<a href="' . esc_url( (string) get_permalink( $post->post_parent ) ) . '">' . esc_html( get_the_title( $post->post_parent ) ) . '</a>' : '—'
		);
	}

	/**
	 * List columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'                 => $columns['cb'] ?? '',
			'title'              => __( 'Submission', 'hosturia-builder' ),
			'hosturia_form_page' => __( 'Sent from', 'hosturia-builder' ),
			'date'               => __( 'Date', 'hosturia-builder' ),
		);
	}

	/**
	 * Print a list column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Submission id.
	 */
	public function column( string $column, int $post_id ): void {
		if ( 'hosturia_form_page' === $column ) {
			$parent = (int) wp_get_post_parent_id( $post_id );
			echo $parent ? esc_html( get_the_title( $parent ) ) : '—';
		}
	}

	/**
	 * Remove every submission (uninstall).
	 */
	public static function delete_all(): void {
		\Hosturia\Builder\Core\Uninstaller::delete_posts( self::NAME );
	}
}
