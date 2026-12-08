<?php
/**
 * Bulk-edit table for SEO fields across all objects.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Admin;

use Seooptimierung\Toolkit\Meta\Canonical;
use Seooptimierung\Toolkit\Meta\Robots;
use Seooptimierung\Toolkit\Meta\TitleDescription;
use Seooptimierung\Toolkit\Support\Ai;
use Seooptimierung\Toolkit\Support\Ajax;
use Seooptimierung\Toolkit\Support\CoexistenceMode;
use Seooptimierung\Toolkit\Support\ContentRenderer;
use Seooptimierung\Toolkit\Support\LengthAdvisor;
use WP_Post;
use WP_Query;

/**
 * Renders an editable table of Title/Description/Robots (noindex)/
 * Canonical for every public post type, one form submit updating every
 * changed row. A plain custom table rather than WP_List_Table: that class
 * is built for bulk *actions* (apply one action to selected rows), not
 * bulk *field editing* (many different values across many rows at once).
 */
final class BulkEditor {

	/**
	 * Submenu page slug.
	 */
	private const PAGE_SLUG = 'seooptimierung-bulk-editor';

	/**
	 * Capability required to use the bulk editor.
	 */
	private const CAPABILITY = 'seo_wp_bulk_edit';

	/**
	 * Rows shown per page, when the site owner hasn't picked a different
	 * size via the per-page selector.
	 */
	private const DEFAULT_PER_PAGE = 20;

	/**
	 * Page sizes offered by the per-page selector.
	 *
	 * @var int[]
	 */
	private const PER_PAGE_OPTIONS = array( 20, 50, 100, 200 );

	/**
	 * Nonce action/field name.
	 */
	private const NONCE_ACTION = 'seo_wp_bulk_editor';

	/**
	 * Nonce field name.
	 */
	private const NONCE_NAME = 'seo_wp_bulk_editor_nonce';

	/**
	 * Registers the submenu page, the save handler and its assets.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_seo_wp_bulk_editor_save', array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'wp_ajax_seo_wp_bulk_ai_suggest', array( $this, 'handle_ai_suggest_ajax' ) );
		add_action( 'wp_ajax_seo_wp_bulk_ai_translate', array( $this, 'handle_ai_translate_ajax' ) );
	}

	/**
	 * Adds the Bulk Editor submenu page.
	 */
	public function add_menu(): void {
		add_submenu_page(
			Settings::PAGE_SLUG,
			__( 'Bulk Editor', 'cyrus-seo-toolkit' ),
			__( 'Bulk Editor', 'cyrus-seo-toolkit' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Loads the shared admin stylesheet on this page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function maybe_enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'seo-wp-admin', plugins_url( 'assets/admin/admin.css', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION );
		wp_enqueue_script( 'seo-wp-bulk-editor-ai', plugins_url( 'assets/admin/bulk-editor-ai.js', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION, true );
		wp_enqueue_script( 'seo-wp-bulk-editor-ux', plugins_url( 'assets/admin/bulk-editor-ux.js', \Seooptimierung\Toolkit\FILE ), array(), \Seooptimierung\Toolkit\VERSION, true );

		$providers = Ai::providers();

		wp_localize_script(
			'seo-wp-bulk-editor-ai',
			'seoWpBulkAi',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( self::NONCE_ACTION ),
				'suggestAction'   => 'seo_wp_bulk_ai_suggest',
				'translateAction' => 'seo_wp_bulk_ai_translate',
				'providers'       => $providers,
				'wpmlActive'      => has_filter( 'wpml_object_id' ),
				'i18n'            => array(
					'suggesting'  => __( 'Asking AI…', 'cyrus-seo-toolkit' ),
					'translating' => __( 'Translating…', 'cyrus-seo-toolkit' ),
					'error'       => __( 'Something went wrong.', 'cyrus-seo-toolkit' ),
					'done'        => __( 'Done.', 'cyrus-seo-toolkit' ),
					'noProviders' => __( 'WordPress has no AI provider connected — connect one under Settings → Connectors (WordPress 7.0 or later).', 'cyrus-seo-toolkit' ),
					'noWpml'      => __( 'WPML is not active.', 'cyrus-seo-toolkit' ),
				),
			)
		);
	}

	/**
	 * Renders the bulk editor page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination, not a state-changing action.
		$per_page = $this->per_page();

		$query = new WP_Query(
			array(
				'post_type'      => get_post_types( array( 'public' => true ), 'names' ),
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $paged,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => false,
			)
		);

		echo '<div class="wrap seo-wp-bulk-editor">';
		echo '<h1>' . esc_html__( 'Cyrus SEO Toolkit Bulk Editor', 'cyrus-seo-toolkit' ) . '</h1>';

		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only success banner, not a state-changing action.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Changes saved.', 'cyrus-seo-toolkit' ) . '</p></div>';
		}

		if ( array() === $query->posts ) {
			echo '<p>' . esc_html__( 'No content found.', 'cyrus-seo-toolkit' ) . '</p></div>';
			return;
		}

		$total_pages = (int) $query->max_num_pages;
		$total_items = (int) $query->found_posts;

		echo '<p>';
		echo '<button type="button" class="button seo-wp-bulk-ai-suggest-empty">' . esc_html__( 'Suggest AI titles/descriptions for empty fields on this page', 'cyrus-seo-toolkit' ) . '</button> ';
		echo '<span class="seo-wp-bulk-ai-suggest-empty-status"></span>';
		echo '</p>';

		$this->render_pagination( $paged, $total_pages, $total_items, $per_page, 'top' );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="seo_wp_bulk_editor_save" />';
		printf( '<input type="hidden" name="paged" value="%d" />', (int) $paged );
		printf( '<input type="hidden" name="per_page" value="%d" />', (int) $per_page );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		echo '<table class="widefat seo-wp-bulk-table">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Content', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Slug', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Title', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Description', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Canonical', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'Robots', 'cyrus-seo-toolkit' ) . '</th>';
		echo '<th>' . esc_html__( 'AI', 'cyrus-seo-toolkit' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $query->posts as $post ) {
			if ( $post instanceof WP_Post ) {
				$this->render_row( $post );
			}
		}

		echo '</tbody></table>';

		submit_button( __( 'Save changes', 'cyrus-seo-toolkit' ) );
		echo '</form>';

		$this->render_pagination( $paged, $total_pages, $total_items, $per_page, 'bottom' );

		echo '</div>';
	}

	/**
	 * The configured page size from the per-page selector, clamped to
	 * PER_PAGE_OPTIONS; anything else (never set, tampered with, a
	 * removed option) falls back to DEFAULT_PER_PAGE.
	 */
	private function per_page(): int {
		$requested = isset( $_GET['per_page'] ) ? (int) $_GET['per_page'] : self::DEFAULT_PER_PAGE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page-size selector, not a state-changing action.

		return in_array( $requested, self::PER_PAGE_OPTIONS, true ) ? $requested : self::DEFAULT_PER_PAGE;
	}

	/**
	 * Renders one editable row.
	 *
	 * @param WP_Post $post Post to render.
	 */
	private function render_row( WP_Post $post ): void {
		$title       = (string) get_post_meta( $post->ID, $this->meta_key( 'title', TitleDescription::META_TITLE ), true );
		$description = (string) get_post_meta( $post->ID, $this->meta_key( 'description', TitleDescription::META_DESCRIPTION ), true );
		$canonical   = (string) get_post_meta( $post->ID, $this->meta_key( 'canonical', Canonical::META_CANONICAL ), true );
		$noindex     = (string) get_post_meta( $post->ID, Robots::META_NOINDEX, true );

		// What the page really outputs: the stored override with its
		// {tokens} filled in, or — when nothing is stored — the template
		// for this post type. Unknown (and not shown) while Coexistence Mode
		// hands the output to Yoast or Rank Math.
		$effective_title       = '';
		$effective_description = '';
		if ( ! CoexistenceMode::active() ) {
			$resolver              = new TitleDescription();
			$effective_title       = $resolver->resolve_title_for_post( $post );
			$effective_description = $resolver->resolve_description_for_post( $post );
		}

		$post_type = get_post_type_object( $post->post_type );
		$edit_link = (string) get_edit_post_link( $post->ID, 'raw' );

		echo '<tr class="seo-wp-bulk-row" data-seo-wp-post-id="' . (int) $post->ID . '">';
		printf(
			'<td><strong><a href="%1$s">%2$s</a></strong><br /><span class="description">%3$s</span></td>',
			esc_url( $edit_link ),
			esc_html( get_the_title( $post ) ),
			esc_html( null !== $post_type ? $post_type->labels->singular_name : $post->post_type )
		);
		printf(
			'<td><textarea name="seo_wp_bulk[%1$d][slug]" rows="2" class="widefat seo-wp-bulk-slug" spellcheck="false">%2$s</textarea></td>',
			(int) $post->ID,
			esc_textarea( rawurldecode( $post->post_name ) )
		);
		printf(
			'<td><div class="seo-wp-bulk-length-wrap"><textarea name="seo_wp_bulk[%1$d][title]" rows="2" placeholder="%3$s" class="widefat seo-wp-bulk-ai-title seo-wp-bulk-length-input" data-seo-wp-length-field="title">%2$s</textarea>%4$s%5$s</div></td>',
			(int) $post->ID,
			esc_textarea( $title ),
			esc_attr( $effective_title ),
			$this->length_badge( 'title', mb_strlen( '' !== $effective_title ? $effective_title : $title ), mb_strlen( $effective_title ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- length_badge() escapes every attribute itself.
			$this->effective_note( $title, $effective_title ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- effective_note() escapes its output itself.
		);
		printf(
			'<td><div class="seo-wp-bulk-length-wrap"><textarea name="seo_wp_bulk[%1$d][description]" rows="2" placeholder="%2$s" class="widefat seo-wp-bulk-ai-description seo-wp-bulk-length-input" data-seo-wp-length-field="description">%3$s</textarea>%4$s%5$s</div></td>',
			(int) $post->ID,
			esc_attr( $effective_description ),
			esc_textarea( $description ),
			$this->length_badge( 'description', mb_strlen( '' !== $effective_description ? $effective_description : $description ), mb_strlen( $effective_description ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- length_badge() escapes every attribute itself.
			$this->effective_note( $description, $effective_description ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- effective_note() escapes its output itself.
		);
		printf( '<td><textarea name="seo_wp_bulk[%1$d][canonical]" rows="2" class="widefat" spellcheck="false">%2$s</textarea></td>', (int) $post->ID, esc_textarea( $canonical ) );

		echo '<td>';
		printf( '<select name="seo_wp_bulk[%1$d][noindex]">', (int) $post->ID );
		foreach (
			array(
				''  => __( 'Default', 'cyrus-seo-toolkit' ),
				'0' => __( 'Index', 'cyrus-seo-toolkit' ),
				'1' => __( 'Noindex', 'cyrus-seo-toolkit' ),
			) as $value => $label
		) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $noindex, $value, false ), esc_html( $label ) );
		}
		echo '</select></td>';

		echo '<td class="seo-wp-bulk-ai-cell">';
		echo '<select class="seo-wp-bulk-ai-provider"></select> ';
		echo '<button type="button" class="button seo-wp-bulk-ai-suggest">' . esc_html__( 'Suggest', 'cyrus-seo-toolkit' ) . '</button> ';
		echo '<button type="button" class="button seo-wp-bulk-ai-translate">' . esc_html__( 'Translate', 'cyrus-seo-toolkit' ) . '</button>';
		echo '<div class="seo-wp-bulk-ai-status"></div>';
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Renders the traffic-light character-count badge next to a title/
	 * description field: red when too long (a Google search result would
	 * truncate it), amber when too short (probably not saying enough),
	 * green in between. bulk-editor-ux.js re-renders this live as the
	 * field is typed into; this is only the pre-JS/initial state.
	 *
	 * @param string $field            'title' or 'description', a LengthAdvisor::bands() key.
	 * @param int    $length           Character count of what the page outputs (the stored value when the output is unknown).
	 * @param int    $effective_length Character count of what the page outputs, used again when the field is emptied.
	 */
	private function length_badge( string $field, int $length, int $effective_length = 0 ): string {
		$status = LengthAdvisor::status( $field, $length );

		return sprintf(
			'<span class="seo-wp-bulk-length is-%1$s" data-seo-wp-length-field="%2$s" data-seo-wp-effective-length="%4$d">%3$d</span>',
			esc_attr( $status ),
			esc_attr( $field ),
			(int) $length,
			(int) $effective_length
		);
	}

	/**
	 * The line under a field that shows what the page actually outputs:
	 * for an empty field the automatic value from the template, for a
	 * stored value that contains {tokens} the text they turn into. Nothing
	 * when the stored value is already exactly what is output.
	 *
	 * @param string $stored    Value stored for this post (may be empty).
	 * @param string $effective Value the page outputs.
	 */
	private function effective_note( string $stored, string $effective ): string {
		if ( '' === $effective || $stored === $effective ) {
			return '';
		}

		$label = '' === $stored
			? __( 'Output (automatic):', 'cyrus-seo-toolkit' )
			: __( 'Output:', 'cyrus-seo-toolkit' );

		return sprintf(
			'<span class="description seo-wp-bulk-effective"><strong>%1$s</strong> %2$s</span>',
			esc_html( $label ),
			esc_html( $effective )
		);
	}

	/**
	 * Handles the bulk save form submission.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$rows = isset( $_POST['seo_wp_bulk'] ) && is_array( $_POST['seo_wp_bulk'] ) ? map_deep( wp_unslash( $_POST['seo_wp_bulk'] ), 'sanitize_textarea_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash() is called inside map_deep(); each field gets its own, stricter sanitizer below.

		foreach ( $rows as $post_id => $fields ) {
			$post_id = (int) $post_id;
			if ( $post_id <= 0 || ! is_array( $fields ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$this->save_field( $post_id, $this->meta_key( 'title', TitleDescription::META_TITLE ), isset( $fields['title'] ) ? sanitize_text_field( (string) $fields['title'] ) : '' );
			$this->save_field( $post_id, $this->meta_key( 'description', TitleDescription::META_DESCRIPTION ), isset( $fields['description'] ) ? sanitize_textarea_field( (string) $fields['description'] ) : '' );
			$this->save_field( $post_id, $this->meta_key( 'canonical', Canonical::META_CANONICAL ), isset( $fields['canonical'] ) ? sanitize_text_field( (string) $fields['canonical'] ) : '' );

			$this->save_slug( $post_id, isset( $fields['slug'] ) ? (string) $fields['slug'] : '' );

			$noindex = isset( $fields['noindex'] ) ? sanitize_text_field( (string) $fields['noindex'] ) : '';
			$this->save_field( $post_id, Robots::META_NOINDEX, in_array( $noindex, array( '0', '1' ), true ) ? $noindex : '' );
		}

		$paged    = isset( $_POST['paged'] ) ? max( 1, (int) $_POST['paged'] ) : 1;
		$per_page = isset( $_POST['per_page'] ) && in_array( (int) $_POST['per_page'], self::PER_PAGE_OPTIONS, true )
			? (int) $_POST['per_page']
			: self::DEFAULT_PER_PAGE;

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => self::PAGE_SLUG,
					'paged'    => $paged,
					'per_page' => $per_page,
					'updated'  => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handles a "Suggest" click: asks WordPress' AI client for a
	 * title/description pair, in this plugin's "{KW}: {USP} | {USP} >
	 * {CTA}" template. Returns the suggestion for the browser to drop
	 * into the row's fields — this never writes anything itself; only the
	 * normal "Save changes" submit persists it.
	 */
	public function handle_ai_suggest_ajax(): void {
		Ajax::run(
			'bulk-editor:ai-suggest',
			self::NONCE_ACTION,
			function (): void {
				check_ajax_referer( self::NONCE_ACTION, 'nonce' );

				if ( ! current_user_can( self::CAPABILITY ) ) {
					Ajax::error( array( 'message' => __( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) ), 403 );
				}

				$post_id  = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
				$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';

				$post = $post_id > 0 ? get_post( $post_id ) : null;
				if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post_id ) ) {
					Ajax::error( array( 'message' => __( 'Unknown post.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				if ( ! isset( Ai::providers()[ $provider ] ) ) {
					Ajax::error( array( 'message' => __( 'Unknown provider.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				$reply = Ai::generate( $provider, self::build_ai_prompt( $post ) );

				if ( is_wp_error( $reply ) ) {
					Ajax::error( array( 'message' => $reply->get_error_message() ) );
				}

				$parsed = Ai::parse_title_description_reply( $reply );
				if ( null === $parsed ) {
					Ajax::error( array( 'message' => __( 'Could not parse the AI reply.', 'cyrus-seo-toolkit' ) ) );
				}

				Ajax::success( $parsed );
			}
		);
	}

	/**
	 * Builds the generation prompt for a post: its URL, current title,
	 * focus keyword (if set — otherwise the model is asked to infer one),
	 * and a plain-text excerpt of its actual rendered content.
	 *
	 * @param WP_Post $post Post to build a prompt for.
	 */
	private static function build_ai_prompt( WP_Post $post ): string {
		$url           = (string) get_permalink( $post );
		$focus_keyword = (string) get_post_meta( $post->ID, Metabox::META_FOCUS_KEYWORD, true );

		$excerpt = wp_strip_all_tags( ContentRenderer::render( $post ) );
		$excerpt = trim( (string) preg_replace( '/\s+/', ' ', $excerpt ) );
		$excerpt = mb_substr( $excerpt, 0, 1200 );

		$keyword_line = '' !== $focus_keyword
			? 'Focus keyword (use this exactly): ' . $focus_keyword
			: 'No focus keyword given — derive one short keyword from the URL and content below.';

		return "You write SEO title tags and meta descriptions for a web page, in a strict template format, in the same language as the page content below.\n\n"
			. 'Page URL: ' . $url . "\n"
			. 'Page title: ' . $post->post_title . "\n"
			. $keyword_line . "\n"
			. 'Page content excerpt: ' . $excerpt . "\n\n"
			. "Identify 2 short unique selling points (USPs) for the title and 3 for the description, plus one short call to action (CTA). Each USP/CTA should be 1-4 words.\n\n"
			. "Respond with ONLY a JSON object, no other text, no markdown code fences:\n"
			. '{"title": "KW: USP1 | USP2 > CTA", "description": "KW: USP1 | USP2 | USP3 > CTA"}' . "\n\n"
			. "Rules:\n"
			. "- Replace KW, USP1, USP2, USP3 and CTA with real content — never output the literal placeholder words.\n"
			. "- Title: keep the entire string under 60 characters.\n"
			. "- Description: keep the entire string under 155 characters.\n"
			. '- Use exactly this punctuation: a colon after the keyword, pipe characters between USPs, and ">" before the CTA.';
	}

	/**
	 * Handles a "Translate" click: pushes the row's current title/
	 * description through WordPress' AI client into every other WPML-active language
	 * that already has a translation of this post, writing directly into
	 * that translation's own title/description meta. Distinct from the
	 * AI-suggest flow: this always writes immediately (it targets other
	 * posts entirely, which aren't part of the current row's form), never
	 * deferred to "Save changes".
	 */
	public function handle_ai_translate_ajax(): void {
		Ajax::run(
			'bulk-editor:ai-translate',
			self::NONCE_ACTION,
			function (): void {
				check_ajax_referer( self::NONCE_ACTION, 'nonce' );

				if ( ! current_user_can( self::CAPABILITY ) ) {
					Ajax::error( array( 'message' => __( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) ), 403 );
				}

				$post_id     = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
				$title       = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['title'] ) ) : '';
				$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['description'] ) ) : '';

				$post = $post_id > 0 ? get_post( $post_id ) : null;
				if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post_id ) ) {
					Ajax::error( array( 'message' => __( 'Unknown post.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				if ( '' === $title && '' === $description ) {
					Ajax::error( array( 'message' => __( 'Nothing to translate — fill in a title or description first.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				if ( ! Ai::core_available() ) {
					Ajax::error( array( 'message' => __( 'WordPress has no AI provider connected — connect one under Settings → Connectors (WordPress 7.0 or later).', 'cyrus-seo-toolkit' ) ), 400 );
				}

				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters, not ones of ours.
				if ( ! has_filter( 'wpml_active_languages' ) || ! has_filter( 'wpml_object_id' ) ) {
					Ajax::error( array( 'message' => __( 'WPML is not active.', 'cyrus-seo-toolkit' ) ), 400 );
				}

				$current_lang = '';
				if ( has_filter( 'wpml_element_language_code' ) ) {
					$language_args = array(
						'element_id'   => $post_id,
						'element_type' => $post->post_type,
					);
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
					$current_lang = (string) apply_filters( 'wpml_element_language_code', null, $language_args );
				}

				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
				$languages = is_array( $languages ) ? $languages : array();

				$translated = array();
				$errors     = array();

				foreach ( array_keys( $languages ) as $lang_code ) {
					$lang_code = (string) $lang_code;
					if ( $lang_code === $current_lang ) {
						continue;
					}

					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
					$translated_id = apply_filters( 'wpml_object_id', $post_id, $post->post_type, false, $lang_code );
					if ( ! is_numeric( $translated_id ) || (int) $translated_id <= 0 ) {
						continue;
					}
					$translated_id = (int) $translated_id;

					if ( '' !== $title ) {
						$result = Ai::translate( $title, $lang_code );
						if ( is_wp_error( $result ) ) {
							$errors[] = $lang_code . ': ' . $result->get_error_message();
						} else {
							update_post_meta( $translated_id, $this->meta_key( 'title', TitleDescription::META_TITLE ), $result );
						}
					}

					if ( '' !== $description ) {
						$result = Ai::translate( $description, $lang_code );
						if ( is_wp_error( $result ) ) {
							$errors[] = $lang_code . ': ' . $result->get_error_message();
						} else {
							update_post_meta( $translated_id, $this->meta_key( 'description', TitleDescription::META_DESCRIPTION ), $result );
						}
					}

					$translated[] = $lang_code;
				}

				Ajax::success(
					array(
						'translated' => $translated,
						'errors'     => $errors,
					)
				);
			}
		);
	}

	/**
	 * Changes a post's slug when the field was edited. An empty field or one
	 * that still holds the current slug is left alone, so saving a page of
	 * rows never touches slugs nobody changed. The post goes through
	 * wp_update_post(), so WordPress makes the slug unique and the slug
	 * redirect/link-rewrite module reacts exactly as for an edit in the
	 * post editor.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $raw     Slug as typed (already sanitized as textarea text).
	 */
	private function save_slug( int $post_id, string $raw ): void {
		$slug = sanitize_title( $raw );
		$post = get_post( $post_id );

		if ( '' === $slug || ! $post instanceof WP_Post || rawurldecode( $post->post_name ) === $slug ) {
			return;
		}

		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $slug,
			)
		);
	}

	/**
	 * Writes (or clears) a single post meta value.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param string $value   Value to store; an empty string deletes the meta instead.
	 */
	private function save_field( int $post_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}

		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * Resolves which postmeta key a field reads from and writes to:
	 * Yoast's or Rank Math's own key when Coexistence Mode redirects that
	 * field to them, otherwise Cyrus SEO Toolkit's own default.
	 *
	 * @param string $field       'title', 'description' or 'canonical'.
	 * @param string $default_key Cyrus SEO Toolkit's own meta key for this field.
	 */
	private function meta_key( string $field, string $default_key ): string {
		return CoexistenceMode::meta_key( $field ) ?? $default_key;
	}

	/**
	 * Renders the pager: item-count summary, per-page selector, and page
	 * navigation with a direct "go to page" jump — shown above and below
	 * the table so it's reachable without scrolling, and usable on a site
	 * with far more than a handful of pages (paginate_links() alone
	 * becomes a wall of numbers well before that).
	 *
	 * @param int    $current     Current page number.
	 * @param int    $total_pages Total number of pages.
	 * @param int    $total_items Total matching items across all pages.
	 * @param int    $per_page    Current page size.
	 * @param string $position    'top' or 'bottom', to keep element IDs unique between the two.
	 */
	private function render_pagination( int $current, int $total_pages, int $total_items, int $per_page, string $position ): void {
		echo '<div class="tablenav seo-wp-bulk-pagination"><div class="tablenav-pages">';

		$first_item = $total_items > 0 ? ( ( $current - 1 ) * $per_page ) + 1 : 0;
		$last_item  = min( $total_items, $current * $per_page );

		printf(
			'<span class="displaying-num">%s</span> ',
			esc_html(
				sprintf(
					/* translators: 1: first item shown, 2: last item shown, 3: total matching items. */
					__( '%1$d–%2$d of %3$d', 'cyrus-seo-toolkit' ),
					$first_item,
					$last_item,
					$total_items
				)
			)
		);

		$select_id = 'seo-wp-bulk-per-page-' . $position;
		printf( '<label for="%1$s" class="screen-reader-text">%2$s</label>', esc_attr( $select_id ), esc_html__( 'Rows per page', 'cyrus-seo-toolkit' ) );
		printf( '<select id="%1$s" class="seo-wp-bulk-per-page">', esc_attr( $select_id ) );
		foreach ( self::PER_PAGE_OPTIONS as $option ) {
			printf(
				'<option value="%1$d" %2$s>%3$s</option>',
				(int) $option,
				selected( $per_page, $option, false ),
				esc_html(
					sprintf(
						/* translators: %d: number of rows shown per page. */
						__( '%d per page', 'cyrus-seo-toolkit' ),
						$option
					)
				)
			);
		}
		echo '</select>';

		if ( $total_pages > 1 ) {
			$page_input_id = 'seo-wp-bulk-page-input-' . $position;
			echo ' <span class="paging-input">';
			printf(
				/* translators: 1: page-number input, 2: total number of pages. */
				esc_html__( 'Page %1$s of %2$d', 'cyrus-seo-toolkit' ),
				sprintf(
					'<input type="number" min="1" max="%1$d" value="%2$d" class="seo-wp-bulk-page-input" id="%3$s" size="2" />',
					absint( $total_pages ),
					absint( $current ),
					esc_attr( $page_input_id )
				),
				absint( $total_pages )
			);
			echo '</span> ';

			// mid_size/end_size kept small deliberately: on a large site
			// paginate_links()'s default spread becomes a wall of numbers
			// long before the page-jump input above stops being the
			// faster way to reach a distant page.
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $current,
					'total'     => $total_pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'mid_size'  => 1,
					'end_size'  => 1,
				)
			);

			if ( is_string( $links ) && '' !== $links ) {
				echo $links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() returns pre-escaped markup.
			}
		}

		echo '</div></div>';
	}
}
