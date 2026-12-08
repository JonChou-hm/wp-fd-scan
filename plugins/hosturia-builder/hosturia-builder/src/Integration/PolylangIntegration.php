<?php
/**
 * Polylang support.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Integration;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\ThemeBuilder\QueryContext;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Arabic / English (or any languages) with Polylang:
 * - templates can be translated (Languages column, "+" to add a translation);
 * - a new translation of a builder page or template starts as a copy of the
 *   original design, ready to translate in the editor;
 * - display conditions are set once on the original template: on a page in
 *   another language its published translation is shown instead.
 *
 * The language display condition (Theme Builder) keeps working for designs
 * that are different per language.
 */
final class PolylangIntegration {

	/**
	 * Constructor.
	 *
	 * @param DocumentRepository $documents Documents.
	 * @param \Closure           $assets    fn( Document ): array — assets to store with a document (StyleFreshness).
	 */
	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly \Closure $assets
	) {}

	/**
	 * Register hooks (only with Polylang active).
	 */
	public function register(): void {
		if ( ! function_exists( 'pll_get_post' ) ) {
			return;
		}

		add_filter( 'pll_get_post_types', array( $this, 'post_types' ), 10, 2 );
		add_action( 'wp_insert_post', array( $this, 'copy_design' ), 10, 3 );
		add_filter( 'hosturia_builder/resolver/selected_template', array( $this, 'translated_template' ) );
	}

	/**
	 * Make builder templates translatable.
	 *
	 * @param array<string, string> $post_types Translatable post types.
	 * @param bool                  $is_settings Whether Polylang's settings screen asks.
	 * @return array<string, string>
	 */
	public function post_types( array $post_types, bool $is_settings ): array {
		if ( ! $is_settings ) {
			$post_types[ TemplatePostType::name() ] = TemplatePostType::name();
		}

		return $post_types;
	}

	/**
	 * New translation (Polylang's "+": post-new.php?from_post=X&new_lang=Y):
	 * copy the original's design so the translator starts from it.
	 *
	 * @param int      $post_id New post id.
	 * @param \WP_Post $post    New post.
	 * @param bool     $update  Whether this is an update.
	 */
	public function copy_design( int $post_id, \WP_Post $post, bool $update ): void {
		if ( $update || 'auto-draft' !== $post->post_status || ! isset( $_GET['from_post'], $_GET['new_lang'], $_GET['_wpnonce'] ) ) {
			return;
		}
		// Polylang signs its "add translation" link with this nonce.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'new-post-translation' ) ) {
			return;
		}
		$from = absint( $_GET['from_post'] );

		if ( $from <= 0 || ! current_user_can( 'edit_post', $from ) || ! current_user_can( 'edit_post', $post_id ) || get_post_type( $from ) !== $post->post_type ) {
			return;
		}

		$record = $this->documents->find( $from );
		if ( null === $record || null !== $this->documents->find( $post_id ) ) {
			return;
		}

		$this->documents->save( $post_id, $record->doc_type, $record->document, $record->css, ( $this->assets )( $record->document ) );
		update_post_meta( $post_id, PageController::META_ENABLED, '1' );
	}

	/**
	 * Show the chosen template's translation in the current language, when
	 * it exists and is published.
	 *
	 * @param int $template_id Chosen template id.
	 */
	public function translated_template( int $template_id ): int {
		$language    = QueryContext::current_language();
		$translation = '' === $language ? 0 : (int) pll_get_post( $template_id, $language );

		return $translation > 0 && 'publish' === get_post_status( $translation ) && null !== $this->documents->find( $translation )
			? $translation
			: $template_id;
	}
}
