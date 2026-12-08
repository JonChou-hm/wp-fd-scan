<?php
/**
 * The editor canvas: the real front-end page with an empty builder mount point.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Frontend;

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\ThemeBuilder\TemplateTypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Pages: the editor loads the page with ?hosturia_canvas={nonce}; the post
 * content becomes an empty element that the editor fills.
 *
 * Templates (header, footer): the editor loads the home page with
 * ?hosturia_canvas={nonce}&hosturia_template={id}; the template's location
 * becomes the empty element, the rest of the page shows as usual.
 */
final class CanvasMode {

	public const QUERY_ARG    = 'hosturia_canvas';
	public const TEMPLATE_ARG = 'hosturia_template';

	/**
	 * Constructor.
	 *
	 * @param TemplateRepository   $templates Templates.
	 * @param TemplateTypeRegistry $types     Template types.
	 */
	public function __construct(
		private readonly TemplateRepository $templates,
		private readonly TemplateTypeRegistry $types
	) {}

	/**
	 * Canvas URL for a post or template.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function url( \WP_Post $post ): string {
		if ( TemplatePostType::name() === $post->post_type ) {
			return add_query_arg(
				array(
					self::QUERY_ARG    => wp_create_nonce( $this->action( $post->ID ) ),
					self::TEMPLATE_ARG => $post->ID,
				),
				set_url_scheme( home_url( '/' ) )
			);
		}

		$base = 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post );

		return add_query_arg( self::QUERY_ARG, wp_create_nonce( $this->action( $post->ID ) ), set_url_scheme( (string) $base ) );
	}

	/**
	 * Canvas URL of a template on any page of the site (content templates are
	 * edited on a real post, archive or search page).
	 *
	 * @param \WP_Post $template Template post.
	 * @param string   $base     Page URL.
	 */
	public function template_url( \WP_Post $template, string $base ): string {
		return add_query_arg(
			array(
				self::QUERY_ARG    => wp_create_nonce( $this->action( $template->ID ) ),
				self::TEMPLATE_ARG => $template->ID,
			),
			$base
		);
	}

	/**
	 * Whether the current request is a valid page canvas request.
	 *
	 * @param int $post_id Queried post id.
	 */
	public function is_request( int $post_id ): bool {
		return ! isset( $_GET[ self::TEMPLATE_ARG ] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only; the nonce is verified next.
			&& $this->verify( $post_id )
			&& current_user_can( Capabilities::EDIT_DOCUMENTS )
			&& current_user_can( 'edit_post', $post_id );
	}

	/**
	 * The template being edited in this canvas request, if valid.
	 *
	 * @return array{id: int, location: string}|null
	 */
	public function template_request(): ?array {
		$id = isset( $_GET[ self::TEMPLATE_ARG ] ) ? absint( $_GET[ self::TEMPLATE_ARG ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is verified below.

		if ( 0 === $id || ! $this->verify( $id ) || ! current_user_can( Capabilities::EDIT_TEMPLATES ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}

		$settings = $this->templates->settings( $id );
		$type     = null === $settings ? null : $this->types->get( (string) $settings['type'] );

		return null === $type || '' === $type->location ? null : array(
			'id'       => $id,
			'location' => $type->location,
		);
	}

	/**
	 * Prepare a page canvas response.
	 *
	 * @param int $post_id Post id.
	 */
	public function setup( int $post_id ): void {
		$this->no_cache();
		add_filter(
			'the_content',
			static function ( $content ) use ( $post_id ): string {
				return (int) get_the_ID() === $post_id ? wp_kses( '<div class="hb alignfull" data-hb-canvas></div>', AllowedHtml::tags() ) : (string) $content;
			},
			PHP_INT_MAX - 10
		);
	}

	/**
	 * Prepare a template canvas response (the location adapter prints the mount).
	 */
	public function setup_template(): void {
		$this->no_cache();
	}

	/**
	 * Never cache canvas responses, and hide the admin bar.
	 */
	private function no_cache(): void {
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'hosturia builder canvas' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		add_filter( 'show_admin_bar', '__return_false' );
	}

	/**
	 * Verify the nonce for a post.
	 *
	 * @param int $post_id Post id.
	 */
	private function verify( int $post_id ): bool {
		$nonce = isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is the nonce check.

		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $this->action( $post_id ) );
	}

	/**
	 * Nonce action for a post.
	 *
	 * @param int $post_id Post id.
	 */
	private function action( int $post_id ): string {
		return 'hosturia_builder_canvas_' . $post_id;
	}
}
