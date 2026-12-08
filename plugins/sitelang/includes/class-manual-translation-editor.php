<?php
/**
 * Manual translation editor for linked WordPress content.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

final class Manual_Translation_Editor {
	private $languages;
	private $mapping;
	private $translations;
	private $translator;
	private $page_hook = '';
	private $seo_meta_keys = array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', '_aioseo_title', '_aioseo_description', '_aioseo_keywords' );

	public function __construct( Languages $languages, Mapping_Repository $mapping, Translation_Service $translations, OpenAI_Translator $translator ) {
		$this->languages    = $languages;
		$this->mapping      = $mapping;
		$this->translations = $translations;
		$this->translator   = $translator;
	}

	public function init() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_post' ), 30 );
		add_action( 'wp_ajax_sitelang_manual_translation_save', array( $this, 'ajax_save' ) );
		add_filter( 'request', array( $this, 'filter_preview_request' ), 20 );
		add_action( 'parse_request', array( $this, 'prepare_preview_language' ) );
		add_filter( 'the_posts', array( $this, 'apply_preview_to_posts' ), 20, 2 );
		add_filter( 'get_post_metadata', array( $this, 'filter_preview_metadata' ), 20, 4 );
	}

	public function register_page() {
		$this->page_hook = add_submenu_page( 'sitelang-wc', __( 'Manual Translation Editor', 'sitelang' ), __( 'Manual Translation Editor', 'sitelang' ), 'edit_posts', 'sitelang-wc-manual-editor', array( $this, 'render_page' ) );
		remove_submenu_page( 'sitelang-wc', 'sitelang-wc-manual-editor' );
		if ( $this->page_hook ) {
			add_action( 'load-' . $this->page_hook, array( $this, 'set_admin_title' ) );
		}
	}

	public function set_admin_title() {
		$GLOBALS['title'] = __( 'Manual Translation Editor', 'sitelang' );
	}

	public function get_editor_url( $translation_id ) {
		return add_query_arg( array( 'page' => 'sitelang-wc-manual-editor', 'translation_id' => absint( $translation_id ) ), admin_url( 'admin.php' ) );
	}

	public function render_page() {
		$translation_id = isset( $_GET['translation_id'] ) ? absint( $_GET['translation_id'] ) : 0;
		$context = $this->get_context( $translation_id );
		if ( is_wp_error( $context ) ) {
			wp_die( esc_html( $context->get_error_message() ) );
		}

		$source_fields = $this->collect_fields( $context['original'], $context['translation'], $context['language_code'] );
		$working       = get_post_meta( $translation_id, '_sitelang_manual_working_fields', true );
		$working       = is_array( $working ) ? $working : array();
		$snapshot      = get_post_meta( $translation_id, '_sitelang_manual_source_snapshot', true );
		if ( ! is_array( $snapshot ) ) {
			$snapshot = $this->make_snapshot( $source_fields );
			update_post_meta( $translation_id, '_sitelang_manual_source_snapshot', $snapshot );
		}
		$targets = $this->resolve_targets( $source_fields, $working, $context['translation'] );
		$changed = $this->changed_source_fields( $source_fields, $snapshot );
		$nonce   = wp_create_nonce( 'sitelang_manual_translation_save' );
		$notice  = isset( $_GET['manual_notice'] ) ? sanitize_key( wp_unslash( $_GET['manual_notice'] ) ) : '';
		$groups  = $this->group_fields( $source_fields );
		$elementor_enabled = ! empty( $source_fields['elementor'] );
		wp_enqueue_style( 'sitelang-admin', SITELANG_URL . 'assets/css/admin.css', array(), SITELANG_VERSION );
		wp_enqueue_style( 'sitelang-admin-overview', SITELANG_URL . 'assets/css/admin-overview.css', array( 'sitelang-admin' ), SITELANG_VERSION );
		wp_enqueue_style( 'sitelang-admin-brand', SITELANG_URL . 'assets/css/admin-brand.css', array( 'sitelang-admin-overview' ), (string) filemtime( SITELANG_PATH . 'assets/css/admin-brand.css' ) );
		wp_enqueue_style( 'sitelang-admin-design-system', SITELANG_URL . 'assets/css/admin-design-system.css', array( 'sitelang-admin-brand' ), (string) filemtime( SITELANG_PATH . 'assets/css/admin-design-system.css' ) );
		wp_enqueue_script( 'sitelang-manual-editor', SITELANG_URL . 'assets/js/manual-editor.js', array(), SITELANG_VERSION, true );
		wp_localize_script( 'sitelang-manual-editor', 'slwManualEditor', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => $nonce, 'translationId' => $translation_id, 'savedMessage' => __( 'Progress saved.', 'sitelang' ), 'savingMessage' => __( 'Saving…', 'sitelang' ), 'errorMessage' => __( 'Autosave failed. Use Save draft before leaving.', 'sitelang' ) ) );
		?>
		<div class="wrap sitelang-admin sitelang-manual-editor">
			<div class="sitelang-editor-topbar"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sitelang-wc&tab=translations&translation_language=' . rawurlencode( $context['language_code'] ) . '&content_type=' . sanitize_key( $context['original']->post_type ) ) ); ?>">&larr; <?php esc_html_e( 'Translations', 'sitelang' ); ?></a><span class="sitelang-state-badge <?php echo 'publish' === $context['translation']->post_status ? 'good' : 'warning'; ?>"><?php echo esc_html( 'publish' === $context['translation']->post_status ? __( 'Published translation', 'sitelang' ) : __( 'Draft translation', 'sitelang' ) ); ?></span><span class="sitelang-editor-save-state" data-sitelang-save-state role="status" aria-live="polite"><?php echo esc_html( 'published' === $notice ? __( 'Translation published; its public language route was verified.', 'sitelang' ) : ( 'saved' === $notice ? __( 'Progress saved.', 'sitelang' ) : __( 'All changes saved', 'sitelang' ) ) ); ?></span></div>
			<?php /* translators: %s is the title of the original WordPress item. */ ?>
			<header class="sitelang-editor-heading"><div><span class="sitelang-kicker"><?php echo esc_html( $context['language']['native_label'] . ' · ' . $this->post_type_label( $context['original']->post_type ) ); ?></span><h1><?php echo esc_html( sprintf( __( 'Translate: %s', 'sitelang' ), get_the_title( $context['original'] ) ) ); ?></h1><p><?php esc_html_e( 'Your work is stored on the linked translation only. The original content is never changed.', 'sitelang' ); ?></p></div><div class="sitelang-editor-heading__actions"><a class="button" href="<?php echo esc_url( get_edit_post_link( $translation_id ) ); ?>"><?php esc_html_e( 'Open WordPress editor', 'sitelang' ); ?></a><?php if ( $elementor_enabled ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'post.php?post=' . $translation_id . '&action=elementor' ) ); ?>"><?php esc_html_e( 'Open Elementor', 'sitelang' ); ?></a><?php endif; ?></div></header>
			<?php if ( $changed ) : ?><section class="sitelang-editor-source-warning" role="status"><strong><?php esc_html_e( 'The source has changed since this translation was started.', 'sitelang' ); ?></strong><p><?php esc_html_e( 'Changed source fields are marked below. SiteLang will not overwrite your translation. Review them and update the translated fields deliberately.', 'sitelang' ); ?></p></section><?php endif; ?>
			<form method="post" action="<?php echo esc_url( $this->get_editor_url( $translation_id ) ); ?>" class="sitelang-manual-editor-form" data-sitelang-editor-form>
				<?php wp_nonce_field( 'sitelang_manual_translation_save' ); ?><input type="hidden" name="sitelang_action" value="manual_editor_save" /><input type="hidden" name="translation_id" value="<?php echo esc_attr( $translation_id ); ?>" /><input type="hidden" name="manual_intent" value="save" data-sitelang-manual-intent />
				<div class="sitelang-editor-toolbar"><label for="sitelang-field-search"><?php esc_html_e( 'Find a field', 'sitelang' ); ?><input id="sitelang-field-search" type="search" data-sitelang-field-search /></label><div class="sitelang-editor-progress"><strong data-sitelang-complete><?php echo esc_html( $this->completion_count( $source_fields, $targets ) ); ?></strong><span><?php esc_html_e( 'of', 'sitelang' ); ?></span><span><?php echo esc_html( count( $source_fields['fields'] ) ); ?></span><span><?php esc_html_e( 'fields edited', 'sitelang' ); ?></span></div><button type="submit" class="button" data-intent="preview"><?php esc_html_e( 'Preview', 'sitelang' ); ?></button></div>
			<?php foreach ( $groups as $group_key => $entries ) : ?><section class="sitelang-editor-section" aria-labelledby="sitelang-section-<?php echo esc_attr( $group_key ); ?>"><header><div><span class="sitelang-kicker"><?php echo esc_html( $this->group_label( $group_key ) ); ?></span><h2 id="sitelang-section-<?php echo esc_attr( $group_key ); ?>"><?php echo esc_html( $this->group_label( $group_key ) ); ?></h2></div><span class="sitelang-count-chip"><?php echo esc_html( count( $entries ) ); ?></span></header>
					<?php foreach ( $entries as $entry ) : $key = $entry['id']; $field = $entry['field']; $field_type = $source_fields['records'][ $key ]['type']; $value = isset( $targets[ $key ] ) ? (string) $targets[ $key ] : ''; $is_changed = isset( $changed[ $key ] ); ?><article class="sitelang-editor-field <?php echo $is_changed ? 'is-source-changed' : ''; ?>" data-sitelang-editor-field data-field-label="<?php echo esc_attr( strtolower( $entry['label'] . ' ' . $field['source'] ) ); ?>"><header><div><label for="sitelang-target-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $entry['label'] ); ?></label><?php if ( $is_changed ) : ?><span class="sitelang-field-changed"><?php esc_html_e( 'Source changed', 'sitelang' ); ?></span><?php endif; ?></div><span class="sitelang-field-state" data-sitelang-field-state><?php echo '' !== trim( $value ) && $value !== (string) $field['source'] ? esc_html__( 'Edited', 'sitelang' ) : esc_html__( 'Untranslated / unchanged', 'sitelang' ); ?></span></header><div class="sitelang-editor-pair"><div class="sitelang-editor-source"><span><?php esc_html_e( 'Source', 'sitelang' ); ?></span><div><?php echo esc_html( $field['source'] ); ?></div></div><div class="sitelang-editor-target"><span><?php esc_html_e( 'Translation', 'sitelang' ); ?></span><?php if ( 'slug' === $field_type || 'single' === $field_type ) : ?><input id="sitelang-target-<?php echo esc_attr( $key ); ?>" type="text" name="fields[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" data-sitelang-target /><?php else : ?><textarea id="sitelang-target-<?php echo esc_attr( $key ); ?>" name="fields[<?php echo esc_attr( $key ); ?>]" rows="<?php echo esc_attr( max( 2, min( 8, substr_count( $field['source'], "\n" ) + 2 ) ) ); ?>" data-sitelang-target><?php echo esc_textarea( $value ); ?></textarea><?php endif; ?><button type="button" class="button-link" data-sitelang-clear><?php esc_html_e( 'Clear translation', 'sitelang' ); ?></button></div></div></article><?php endforeach; ?>
				</section><?php endforeach; ?>
				<?php $this->render_unsupported_fields( $context ); ?>
				<footer class="sitelang-editor-footer"><span class="description"><?php esc_html_e( 'Blank fields remain unchanged and use the content saved in this translation.', 'sitelang' ); ?></span><div><button class="button" type="submit" data-intent="save"><?php esc_html_e( 'Save draft', 'sitelang' ); ?></button><button class="button" type="submit" data-intent="preview"><?php esc_html_e( 'Save and preview', 'sitelang' ); ?></button><button class="button button-primary" type="submit" data-intent="publish"><?php echo 'publish' === $context['translation']->post_status ? esc_html__( 'Update translation', 'sitelang' ) : esc_html__( 'Publish translation', 'sitelang' ); ?></button></div></footer>
			</form>
			<?php if ( 'publish' === $context['translation']->post_status ) : $public_url = Plugin::instance()->router->get_language_url_for_post( $translation_id, $context['language_code'] ); ?><p class="sitelang-editor-view-link"><a class="button" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View translation', 'sitelang' ); ?></a></p><?php endif; ?>
		</div>
		<?php
	}

	public function handle_admin_post() {
		if ( 'admin.php' !== ( $GLOBALS['pagenow'] ?? '' ) || empty( $_POST['sitelang_action'] ) || 'manual_editor_save' !== sanitize_key( wp_unslash( $_POST['sitelang_action'] ) ) ) {
			return;
		}
		check_admin_referer( 'sitelang_manual_translation_save' );
		$translation_id = isset( $_POST['translation_id'] ) ? absint( $_POST['translation_id'] ) : 0;
		$posted_fields  = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_textarea_field' ) : array();
		$context = $this->get_context( $translation_id );
		if ( is_wp_error( $context ) ) {
			wp_die( esc_html( $context->get_error_message() ) );
		}
		$result = $this->save_working_fields( $context, $this->posted_fields( $posted_fields ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		$intent = isset( $_POST['manual_intent'] ) ? sanitize_key( wp_unslash( $_POST['manual_intent'] ) ) : 'save';
		if ( 'preview' === $intent ) {
			wp_safe_redirect( $this->create_preview_link( $context['translation_id'], $context['language_code'], $result ) );
			exit;
		}
		if ( 'publish' === $intent ) {
			$published = $this->publish_translation( $context, $result );
			if ( is_wp_error( $published ) ) {
				wp_die( esc_html( $published->get_error_message() ) );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'sitelang-wc-manual-editor', 'translation_id' => $translation_id, 'manual_notice' => 'published' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'sitelang-wc-manual-editor', 'translation_id' => $translation_id, 'manual_notice' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function ajax_save() {
		check_ajax_referer( 'sitelang_manual_translation_save', 'nonce' );
		$translation_id = isset( $_POST['translation_id'] ) ? absint( $_POST['translation_id'] ) : 0;
		$posted_fields  = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_textarea_field' ) : array();
		$context = $this->get_context( $translation_id );
		if ( is_wp_error( $context ) ) {
			wp_send_json_error( array( 'message' => $context->get_error_message() ), 403 );
		}
		$result = $this->save_working_fields( $context, $this->posted_fields( $posted_fields ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'saved_at' => current_time( 'mysql' ) ) );
	}

	public function prepare_preview_language( $wp ) {
		if ( empty( $_GET['sitelang_manual_preview'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['sitelang_manual_preview'] ) );
		$preview = get_transient( 'sitelang_manual_preview_' . hash( 'sha256', $token ) );
		if ( is_array( $preview ) && get_current_user_id() === absint( $preview['user_id'] ?? 0 ) ) {
			$this->preview_state( $preview );
			$this->languages->set_current( $preview['language_code'] );
		}
	}

	/** Resolve authenticated manual previews directly to their linked draft. */
	public function filter_preview_request( $vars ) {
		if ( empty( $_GET['preview'] ) || ! isset( $_GET['sitelang_manual_preview'] ) || ! is_string( $_GET['sitelang_manual_preview'] ) ) {
			return $vars;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['sitelang_manual_preview'] ) );
		$preview = get_transient( 'sitelang_manual_preview_' . hash( 'sha256', $token ) );
		if ( ! is_array( $preview ) || get_current_user_id() !== absint( $preview['user_id'] ?? 0 ) || empty( $preview['fields'] ) || ! is_array( $preview['fields'] ) ) {
			return $vars;
		}

		$translation_id = absint( $preview['translation_id'] ?? 0 );
		$context = $this->get_context( $translation_id );
		if ( is_wp_error( $context ) || $context['language_code'] !== $this->languages->sanitize_code( $preview['language_code'] ?? '' ) ) {
			return $vars;
		}

		$this->languages->set_current( $context['language_code'] );
		unset( $vars['sitelang_home'], $vars['sitelang_path'], $vars['error'], $vars['name'], $vars['pagename'], $vars['page_id'], $vars['p'], $vars['post_type'] );
		$vars['sitelang_lang'] = $context['language_code'];
		if ( 'page' === $context['translation']->post_type ) {
			$vars['page_id'] = $translation_id;
		} else {
			$vars['p']         = $translation_id;
			$vars['post_type'] = $context['translation']->post_type;
		}

		return $vars;
	}

	public function apply_preview_to_posts( $posts, $query ) {
		$preview = $this->preview_state();
		if ( ! $preview || ! is_array( $posts ) ) {
			return $posts;
		}
		foreach ( $posts as $post ) {
			if ( (int) $post->ID !== absint( $preview['translation_id'] ) ) {
				continue;
			}
			$context = $this->get_context( $post->ID );
			if ( is_wp_error( $context ) ) {
				continue;
			}
			$applied = $this->apply_values_to_post( $context, $preview['fields'] );
			if ( ! is_wp_error( $applied ) ) {
				foreach ( array( 'post_title', 'post_name', 'post_excerpt', 'post_content' ) as $property ) {
					$post->{$property} = $applied['post'][$property];
				}
				$preview['elementor_data'] = $applied['elementor_data'];
				$preview['meta'] = $applied['meta'];
				$this->preview_state( $preview );
			}
		}
		return $posts;
	}

	public function filter_preview_metadata( $value, $object_id, $meta_key, $single ) {
		$preview = $this->preview_state();
		if ( ! $preview || absint( $object_id ) !== absint( $preview['translation_id'] ) ) {
			return $value;
		}
		if ( '_elementor_element_cache' === $meta_key && isset( $preview['elementor_data'] ) ) {
			return $single ? false : array();
		}
		if ( '_elementor_data' === $meta_key && isset( $preview['elementor_data'] ) ) {
			$elementor_json = wp_json_encode( $preview['elementor_data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			return $single ? $elementor_json : array( $elementor_json );
		}
		if ( isset( $preview['meta'] ) && array_key_exists( $meta_key, $preview['meta'] ) ) {
			return $single ? $preview['meta'][ $meta_key ] : array( $preview['meta'][ $meta_key ] );
		}
		return $value;
	}

	private function get_context( $translation_id ) {
		$translation_id = absint( $translation_id );
		$row = $translation_id ? $this->mapping->get_by_translation_id( $translation_id ) : null;
		$translation = $translation_id ? get_post( $translation_id ) : null;
		$original = $row ? get_post( absint( $row->original_id ) ) : null;
		$language_code = $row ? $this->languages->sanitize_code( $row->language_code ) : '';
		$enabled = $this->languages->get_enabled();
		if ( ! $row || ! $translation || ! $original || ! isset( $enabled[ $language_code ] ) || $this->mapping->get_translation_id( $original->ID, $language_code ) !== $translation_id ) {
			return new \WP_Error( 'sitelang_manual_invalid_mapping', __( 'This linked translation or target language could not be found.', 'sitelang' ) );
		}
		if ( ! current_user_can( 'edit_post', $translation_id ) || ! current_user_can( 'edit_post', (int) $original->ID ) ) {
			return new \WP_Error( 'sitelang_manual_permission', __( 'You do not have permission to edit this translation.', 'sitelang' ) );
		}
		return array( 'translation_id' => $translation_id, 'translation' => $translation, 'original' => $original, 'row' => $row, 'language_code' => $language_code, 'language' => $enabled[ $language_code ] );
	}

	private function collect_fields( \WP_Post $original, \WP_Post $translation, $language_code = '' ) {
		$fields = array( 'fields' => array(), 'records' => array(), 'elementor' => array( 'fields' => array(), 'paths' => array() ), 'product_tags' => array() );
		$this->add_field( $fields, 'post_title', __( 'Title', 'sitelang' ), $original->post_title, $translation->post_title, 'single' );
		$this->add_field( $fields, 'post_slug', __( 'URL slug', 'sitelang' ), $original->post_name, $translation->post_name, 'slug' );
		$this->add_field( $fields, 'post_excerpt', __( 'Excerpt / short description', 'sitelang' ), $original->post_excerpt, $translation->post_excerpt, 'multiline' );
		$this->collect_blocks( $original->post_content, $fields, array() );
		$translated_blocks = array( 'fields' => array(), 'records' => array() );
		$this->collect_blocks( $translation->post_content, $translated_blocks, array() );
		foreach ( $translated_blocks['fields'] as $id => $translated_field ) {
			if ( isset( $fields['fields'][ $id ] ) ) {
				$fields['fields'][ $id ]['target'] = (string) $translated_field['source'];
			}
		}
		foreach ( $this->seo_meta_keys as $meta_key ) {
			$source = get_post_meta( $original->ID, $meta_key, true );
			if ( is_string( $source ) && '' !== trim( $source ) ) {
				$this->add_field( $fields, 'seo_' . substr( hash( 'sha256', $meta_key ), 0, 16 ), $this->seo_label( $meta_key ), $source, (string) get_post_meta( $translation->ID, $meta_key, true ), 'multiline', array( 'meta_key' => $meta_key ) );
			}
		}
		$source_elementor = $this->translator->get_manual_elementor_fields( $original->ID );
		$target_elementor = $this->translator->get_manual_elementor_fields( $translation->ID );
		$fields['elementor'] = $source_elementor;
		foreach ( $source_elementor['fields'] as $elementor_key => $source ) {
			$id = 'elementor_' . substr( hash( 'sha256', $elementor_key ), 0, 16 );
			$path = $source_elementor['paths'][ $elementor_key ] ?? array();
			$label = $this->elementor_label( $path );
			$target = isset( $target_elementor['fields'][ $elementor_key ] ) ? (string) $target_elementor['fields'][ $elementor_key ] : (string) $source;
			$this->add_field( $fields, $id, $label, (string) $source, $target, 'multiline', array( 'elementor_key' => $elementor_key ) );
		}
		if ( 'product' === $original->post_type && taxonomy_exists( 'product_tag' ) ) {
			$terms = wp_get_post_terms( $original->ID, 'product_tag' );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$id = 'product_tag_' . absint( $term->term_id );
				// translators: %s is the source product-tag name.
					$this->add_field( $fields, $id, sprintf( __( 'Product tag: %s', 'sitelang' ), $term->name ), $term->name, $this->translated_tag_name( $translation->ID, $term->term_id, $language_code ), 'single', array( 'tag_id' => absint( $term->term_id ) ) );
					$fields['product_tags'][ $id ] = absint( $term->term_id );
				}
			}
		}
		return $fields;
	}

	private function add_field( array &$data, $id, $label, $source, $target, $type, array $extra = array() ) {
		$id = sanitize_key( $id );
		$data['fields'][ $id ] = array( 'source' => (string) $source, 'target' => (string) $target );
		$data['records'][ $id ] = array_merge( array( 'label' => (string) $label, 'type' => $type, 'group' => 'content' ), $extra );
	}

	private function collect_blocks( $content, array &$data, array $path ) {
		$blocks = parse_blocks( (string) $content );
		foreach ( $blocks as $index => $block ) {
			$block_path = array_merge( $path, array( $index ) );
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : 'core/freeform';
			$label = $this->block_label( $name );
			$this->collect_block_inner_content( $block, $block_path, $label, $data );
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$this->collect_block_attributes( $block['attrs'], array_merge( $block_path, array( 'attrs' ) ), $label, $data );
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->collect_nested_blocks( $block['innerBlocks'], $block_path, $data );
			}
		}
	}

	private function collect_nested_blocks( array $blocks, array $parent_path, array &$data ) {
		foreach ( $blocks as $index => $block ) {
			$path = array_merge( $parent_path, array( 'innerBlocks', $index ) );
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : 'core/freeform';
			$label = $this->block_label( $name );
			$this->collect_block_inner_content( $block, $path, $label, $data );
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) { $this->collect_block_attributes( $block['attrs'], array_merge( $path, array( 'attrs' ) ), $label, $data ); }
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) { $this->collect_nested_blocks( $block['innerBlocks'], $path, $data ); }
		}
	}

	private function collect_block_inner_content( array $block, array $path, $label, array &$data ) {
		if ( empty( $block['innerContent'] ) || ! is_array( $block['innerContent'] ) ) { return; }
		foreach ( $block['innerContent'] as $fragment => $html ) {
			if ( is_string( $html ) && '' !== $html ) { $this->collect_html_text( $html, $path, $label, $data, absint( $fragment ) ); }
		}
	}

	private function collect_html_text( $html, array $path, $label, array &$data, $fragment ) {
		$parts = wp_html_split( (string) $html );
		foreach ( $parts as $index => $part ) {
			if ( preg_match( '/^<\s*img\b/i', $part ) ) {
				foreach ( array( 'alt', 'title' ) as $attribute ) {
					$attribute_pattern = '/\b' . preg_quote( $attribute, '/' ) . '\s*=\s*"([^"]*)"/is';
					if ( ! preg_match( $attribute_pattern, $part, $attribute_match ) ) {
						$attribute_pattern = "/\\b" . preg_quote( $attribute, '/' ) . "\\s*=\\s*'([^']*)'/is";
						if ( ! preg_match( $attribute_pattern, $part, $attribute_match ) ) { continue; }
					}
					$attribute_source = html_entity_decode( (string) $attribute_match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( ! $this->is_text_field( $attribute_source ) ) { continue; }
					$id = 'image_' . substr( hash( 'sha256', wp_json_encode( array( $path, $fragment, $index, $attribute ) ) ), 0, 18 );
				// translators: %s is the image text-attribute label, such as alt text or caption.
					$this->add_field( $data, $id, sprintf( __( 'Image %s', 'sitelang' ), $this->humanize( $attribute ) ), trim( $attribute_source ), trim( $attribute_source ), 'multiline', array( 'kind' => 'block_html_attribute', 'path' => $path, 'fragment' => absint( $fragment ), 'token' => absint( $index ), 'attribute' => $attribute ) );
				}
			}
			if ( '' === trim( wp_strip_all_tags( $part ) ) || preg_match( '/^\s*<.*>\s*$/s', $part ) ) { continue; }
			$source = html_entity_decode( (string) $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( ! $this->is_text_field( $source ) ) { continue; }
			$id = 'block_' . substr( hash( 'sha256', wp_json_encode( array( $path, $fragment, $index ) ) ), 0, 18 );
			$this->add_field( $data, $id, $label, trim( $source ), trim( $source ), 'multiline', array( 'group' => 'content', 'kind' => 'block_text', 'path' => $path, 'fragment' => absint( $fragment ), 'token' => absint( $index ), 'raw_source' => (string) $part ) );
		}
	}

	private function collect_block_attributes( array $attrs, array $path, $label, array &$data ) {
		foreach ( $attrs as $key => $value ) {
			if ( in_array( strtolower( (string) $key ), array( 'alt', 'title' ), true ) ) { continue; }
			if ( is_array( $value ) ) {
				$this->collect_block_attributes( $value, array_merge( $path, array( $key ) ), $label, $data );
				continue;
			}
			if ( ! is_string( $value ) || ! preg_match( '/^(text|title|caption|alt|label|description|content|placeholder|buttonText|summary|quote|mediaAlt)$/i', (string) $key ) || ! $this->is_text_field( $value ) ) { continue; }
			$id = 'block_attr_' . substr( hash( 'sha256', wp_json_encode( array( $path, $key ) ) ), 0, 18 );
			$this->add_field( $data, $id, $label . ' · ' . $this->humanize( (string) $key ), $value, $value, 'multiline', array( 'kind' => 'block_attribute', 'path' => array_merge( $path, array( $key ) ) ) );
		}
	}

	private function is_text_field( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! preg_match( '/[\p{L}]/u', wp_strip_all_tags( $value ) ) || preg_match( '#^(https?:)?//#i', $value ) || preg_match( '/^\[[a-z0-9_-]+(?:\s[^\]]*)?\]$/i', $value ) ) { return false; }
		return true;
	}

	private function resolve_targets( array $data, array $working, \WP_Post $translation ) {
		$targets = array();
		foreach ( $data['fields'] as $id => $field ) {
			$targets[ $id ] = array_key_exists( $id, $working ) && is_scalar( $working[ $id ] ) ? (string) $working[ $id ] : (string) $field['target'];
		}
		return $targets;
	}

	private function posted_fields( array $fields ) {
		$output = array();
		foreach ( $fields as $key => $value ) {
			if ( is_scalar( $value ) ) { $output[ sanitize_key( $key ) ] = (string) $value; }
		}
		return $output;
	}

	private function save_working_fields( array $context, array $posted ) {
		$source = $this->collect_fields( $context['original'], $context['translation'], $context['language_code'] );
		$sanitized = array();
		foreach ( $posted as $key => $value ) {
			if ( ! isset( $source['fields'][ $key ], $source['records'][ $key ] ) ) { continue; }
			$type = $source['records'][ $key ]['type'];
			if ( 'slug' === $type ) { $value = sanitize_title( $value ); }
			elseif ( 'multiline' === $type ) { $value = sanitize_textarea_field( $value ); }
			else { $value = sanitize_text_field( $value ); }
			$sanitized[ $key ] = $value;
		}
		$current = get_post_meta( $context['translation_id'], '_sitelang_manual_working_fields', true );
		$current = is_array( $current ) ? $current : array();
		$sanitized = array_merge( $current, $sanitized );
		update_post_meta( $context['translation_id'], '_sitelang_manual_working_fields', $sanitized );
		update_post_meta( $context['translation_id'], '_sitelang_manual_saved_at', current_time( 'mysql' ) );
		return $sanitized;
	}

	private function publish_translation( array $context, array $targets ) {
		$source = $this->collect_fields( $context['original'], $context['translation'], $context['language_code'] );
		$title = isset( $targets['post_title'] ) ? sanitize_text_field( $targets['post_title'] ) : '';
		$slug  = isset( $targets['post_slug'] ) ? sanitize_title( $targets['post_slug'] ) : '';
		if ( '' === trim( $title ) || '' === $slug ) {
			return new \WP_Error( 'sitelang_manual_required_fields', __( 'Add a translated title and URL slug before publishing.', 'sitelang' ) );
		}
		$applied = $this->apply_values_to_post( $context, $targets );
		if ( is_wp_error( $applied ) ) { return $applied; }
		$slug = wp_unique_post_slug( $slug, $context['translation_id'], 'publish', $context['translation']->post_type, $context['translation']->post_parent );
		$post = array_merge( $applied['post'], array( 'ID' => $context['translation_id'], 'post_status' => 'publish', 'post_name' => $slug ) );
		$result = wp_update_post( wp_slash( $post ), true );
		if ( is_wp_error( $result ) || ! $result ) {
			return is_wp_error( $result ) ? $result : new \WP_Error( 'sitelang_manual_publish_failed', __( 'WordPress could not publish this translation.', 'sitelang' ) );
		}
		foreach ( $applied['meta'] as $key => $value ) { update_post_meta( $context['translation_id'], $key, wp_slash( $value ) ); }
		if ( ! empty( $applied['elementor_targets'] ) ) {
			$elementor_result = $this->translator->apply_manual_elementor_fields( $context['translation_id'], $applied['elementor_targets'] );
			if ( is_wp_error( $elementor_result ) ) { return $elementor_result; }
		}
		if ( 'product' === $context['original']->post_type ) {
			$this->translator->apply_manual_product_tags( $context['translation_id'], $context['language_code'], $targets, $source['product_tags'] );
		}
		$this->mapping->update_translation_meta( $context['translation_id'], 'complete', false );
		$this->translator->refresh_manual_translation( $context['translation_id'], $context['original']->ID, $context['language_code'] );
		delete_post_meta( $context['translation_id'], '_sitelang_manual_working_fields' );
		delete_post_meta( $context['translation_id'], '_sitelang_manual_preview_url' );
		$ready = $this->mapping->get_ready_translation_id( $context['original']->ID, $context['language_code'] );
		$url = Plugin::instance()->router->get_language_url_for_post( $context['translation_id'], $context['language_code'] );
		if ( absint( $ready ) !== absint( $context['translation_id'] ) || ! $url ) {
			return new \WP_Error( 'sitelang_manual_route_failed', __( 'The translation was saved, but SiteLang could not verify its public language route. Review URL settings before sharing it.', 'sitelang' ) );
		}
		update_post_meta( $context['translation_id'], '_sitelang_manual_source_snapshot', $this->make_snapshot( $source ) );
		return $url;
	}

	private function apply_values_to_post( array $context, array $targets ) {
		$source = $this->collect_fields( $context['original'], $context['translation'], $context['language_code'] );
		$content = $context['translation']->post_content;
		$blocks = parse_blocks( (string) $content );
		$elementor_targets = array();
		$meta = array();
		$post = array( 'post_title' => $context['translation']->post_title, 'post_name' => $context['translation']->post_name, 'post_excerpt' => $context['translation']->post_excerpt, 'post_content' => $content );
		foreach ( $source['records'] as $id => $record ) {
			if ( ! array_key_exists( $id, $targets ) || ! is_string( $targets[ $id ] ) ) { continue; }
			$value = $targets[ $id ];
			switch ( $record['kind'] ?? '' ) {
				case 'block_text':
					$this->set_block_text( $blocks, $record['path'], $record['fragment'], $record['token'], $value );
					break;
				case 'block_attribute':
					$this->set_nested_value( $blocks, $record['path'], $value );
					break;
				case 'block_html_attribute':
					$this->set_block_html_attribute( $blocks, $record['path'], $record['fragment'], $record['token'], $record['attribute'], $value );
					break;
				default:
					if ( isset( $record['meta_key'] ) ) { $meta[ $record['meta_key'] ] = $value; }
					elseif ( isset( $record['elementor_key'] ) ) { $elementor_targets[ $record['elementor_key'] ] = $value; }
					elseif ( isset( $record['tag_id'] ) ) { $elementor_targets[ $id ] = $value; }
					elseif ( 'post_title' === $id ) { $post['post_title'] = sanitize_text_field( $value ); }
					elseif ( 'post_slug' === $id ) { $post['post_name'] = sanitize_title( $value ); }
					elseif ( 'post_excerpt' === $id ) { $post['post_excerpt'] = wp_kses_post( $value ); }
					break;
			}
		}
		$post['post_content'] = serialize_blocks( $blocks );
		$translated_elementor = array();
		$block_replacements = array();
		foreach ( $source['records'] as $id => $record ) {
			if ( 'block_text' !== ( $record['kind'] ?? '' ) || ! isset( $targets[ $id ], $source['fields'][ $id ]['source'] ) ) { continue; }
			$original_text = trim( (string) $source['fields'][ $id ]['source'] );
			$translated_text = trim( (string) $targets[ $id ] );
			if ( '' !== $original_text && $original_text !== $translated_text ) {
				$block_replacements[ $original_text ] = $translated_text;
			}
		}
		foreach ( $source['records'] as $id => $record ) {
			if ( ! isset( $record['elementor_key'], $targets[ $id ] ) ) { continue; }
			$value = (string) $targets[ $id ];
			$original_value = (string) ( $source['fields'][ $id ]['source'] ?? '' );
			if ( $block_replacements && wp_strip_all_tags( $value ) === wp_strip_all_tags( $original_value ) ) {
				$parts = wp_html_split( $original_value );
				foreach ( $parts as &$part ) {
					$plain = trim( html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					if ( isset( $block_replacements[ $plain ] ) ) {
						$leading = preg_match( '/^\s*/u', $part, $match ) ? $match[0] : '';
						$trailing = preg_match( '/\s*$/u', $part, $match ) ? $match[0] : '';
						$part = $leading . esc_html( $block_replacements[ $plain ] ) . $trailing;
					}
				}
				unset( $part );
				$value = implode( '', $parts );
			}
			$translated_elementor[ $record['elementor_key'] ] = wp_kses_post( $value );
		}
		$elementor_data = null;
		if ( $translated_elementor ) {
			$elementor_data = $this->translator->get_manual_elementor_data( $context['translation_id'], $translated_elementor );
		}
		return array( 'post' => $post, 'meta' => $meta, 'elementor_data' => $elementor_data, 'elementor_targets' => $translated_elementor );
	}

	private function set_block_text( array &$blocks, array $path, $fragment, $token_index, $value ) {
		$this->set_block_text_at_path( $blocks, $path, absint( $fragment ), absint( $token_index ), (string) $value );
	}

	private function set_block_text_at_path( array &$blocks, array $path, $fragment, $token_index, $value ) {
		if ( ! $path ) { return; }
		$index = array_shift( $path );
		if ( ! is_numeric( $index ) || ! isset( $blocks[ $index ] ) || ! is_array( $blocks[ $index ] ) ) { return; }
		if ( $path && 'innerBlocks' === $path[0] ) {
			array_shift( $path );
			if ( isset( $blocks[ $index ]['innerBlocks'] ) && is_array( $blocks[ $index ]['innerBlocks'] ) ) {
				$this->set_block_text_at_path( $blocks[ $index ]['innerBlocks'], $path, $fragment, $token_index, $value );
			}
			return;
		}
		$block = &$blocks[ $index ];
		if ( ! isset( $block['innerContent'][ $fragment ] ) || ! is_string( $block['innerContent'][ $fragment ] ) ) { return; }
		$parts = wp_html_split( (string) $block['innerContent'][ $fragment ] );
		if ( ! isset( $parts[ $token_index ] ) ) { return; }
		$raw = (string) $parts[ $token_index ];
		$leading = preg_match( '/^\s*/u', $raw, $match ) ? $match[0] : '';
		$trailing = preg_match( '/\s*$/u', $raw, $match ) ? $match[0] : '';
		$parts[ $token_index ] = $leading . esc_html( trim( $value ) ) . $trailing;
		$block['innerContent'][ $fragment ] = implode( '', $parts );
	}

	private function set_block_html_attribute( array &$blocks, array $path, $fragment, $token_index, $attribute, $value ) {
		if ( ! $path ) { return; }
		$index = array_shift( $path );
		if ( ! is_numeric( $index ) || ! isset( $blocks[ $index ] ) || ! is_array( $blocks[ $index ] ) ) { return; }
		if ( $path && 'innerBlocks' === $path[0] ) {
			array_shift( $path );
			if ( isset( $blocks[ $index ]['innerBlocks'] ) && is_array( $blocks[ $index ]['innerBlocks'] ) ) { $this->set_block_html_attribute( $blocks[ $index ]['innerBlocks'], $path, $fragment, $token_index, $attribute, $value ); }
			return;
		}
		if ( ! isset( $blocks[ $index ]['innerContent'][ $fragment ] ) || ! is_string( $blocks[ $index ]['innerContent'][ $fragment ] ) ) { return; }
		$parts = wp_html_split( $blocks[ $index ]['innerContent'][ $fragment ] );
		if ( ! isset( $parts[ $token_index ] ) ) { return; }
		$double_pattern = '/(\b' . preg_quote( (string) $attribute, '/' ) . '\s*=\s*)"([^"]*)"/is';
		if ( preg_match( $double_pattern, $parts[ $token_index ] ) ) {
			$parts[ $token_index ] = preg_replace_callback( $double_pattern, static function ( $match ) use ( $value ) { return $match[1] . '"' . esc_attr( $value ) . '"'; }, $parts[ $token_index ], 1 );
		} else {
			$single_pattern = "/(\\b" . preg_quote( (string) $attribute, '/' ) . "\\s*=\\s*)'([^']*)'/is";
			$parts[ $token_index ] = preg_replace_callback( $single_pattern, static function ( $match ) use ( $value ) { return $match[1] . "'" . esc_attr( $value ) . "'"; }, $parts[ $token_index ], 1 );
		}
		$blocks[ $index ]['innerContent'][ $fragment ] = implode( '', $parts );
	}

	private function set_nested_value( array &$array, array $path, $value ) {
		$ref = &$array;
		foreach ( $path as $index => $part ) {
			if ( $index === count( $path ) - 1 ) { $ref[ $part ] = $value; return; }
			if ( ! isset( $ref[ $part ] ) || ! is_array( $ref[ $part ] ) ) { return; }
			$ref = &$ref[ $part ];
		}
	}

	private function create_preview_link( $translation_id, $language_code, array $fields ) {
		$token = wp_generate_password( 40, false, false );
		$state = array( 'user_id' => get_current_user_id(), 'translation_id' => absint( $translation_id ), 'language_code' => $language_code, 'fields' => $fields );
		set_transient( 'sitelang_manual_preview_' . hash( 'sha256', $token ), $state, 15 * MINUTE_IN_SECONDS );
		$url = get_preview_post_link( get_post( $translation_id ) );
		return add_query_arg( array( 'sitelang_manual_preview' => $token, 'sitelang_preview_lang' => $language_code ), $url );
	}

	private function get_preview_link( $translation_id ) {
		return (string) get_post_meta( absint( $translation_id ), '_sitelang_manual_preview_url', true );
	}

	private function preview_state( $set = null ) {
		static $state = null;
		if ( null !== $set ) { $state = $set; }
		if ( null !== $state ) { return $state; }
		if ( empty( $_GET['sitelang_manual_preview'] ) ) { return null; }
		$token = sanitize_text_field( wp_unslash( $_GET['sitelang_manual_preview'] ) );
		$state = get_transient( 'sitelang_manual_preview_' . hash( 'sha256', $token ) );
		if ( ! is_array( $state ) || get_current_user_id() !== absint( $state['user_id'] ?? 0 ) ) { $state = null; }
		return $state;
	}

	private function make_snapshot( array $data ) {
		$snapshot = array();
		foreach ( $data['fields'] as $key => $field ) { $snapshot[ $key ] = hash( 'sha256', (string) $field['source'] ); }
		return $snapshot;
	}

	private function changed_source_fields( array $data, array $snapshot ) {
		$changed = array();
		foreach ( $data['fields'] as $key => $field ) {
			if ( isset( $snapshot[ $key ] ) && ! hash_equals( (string) $snapshot[ $key ], hash( 'sha256', (string) $field['source'] ) ) ) { $changed[ $key ] = true; }
		}
		return $changed;
	}

	private function group_fields( array $data ) {
		$groups = array( 'basic' => array(), 'content' => array(), 'seo' => array(), 'elementor' => array(), 'product' => array() );
		foreach ( $data['fields'] as $id => $field ) {
			$record = $data['records'][ $id ];
			$group = isset( $record['meta_key'] ) ? 'seo' : ( isset( $record['elementor_key'] ) ? 'elementor' : ( isset( $record['tag_id'] ) ? 'product' : ( in_array( $id, array( 'post_title', 'post_slug', 'post_excerpt' ), true ) ? 'basic' : 'content' ) ) );
			$groups[ $group ][] = array( 'id' => $id, 'field' => $field, 'label' => $record['label'] );
		}
		return array_filter( $groups );
	}

	private function completion_count( array $data, array $targets ) {
		$count = 0;
		foreach ( $data['fields'] as $id => $field ) { if ( isset( $targets[ $id ] ) && trim( (string) $targets[ $id ] ) !== trim( (string) $field['source'] ) ) { ++$count; } }
		return $count;
	}

	private function render_unsupported_fields( array $context ) {
		$elementor = $this->translator->get_manual_elementor_fields( $context['original']->ID );
		?>
			<?php /* translators: %1$s is the unsupported Elementor widget type; %2$s is its optional element ID. */ ?>
		<section class="sitelang-editor-unsupported"><h2><?php esc_html_e( 'Preserved fields', 'sitelang' ); ?></h2><p><?php esc_html_e( 'SiteLang does not change these fields in the manual editor. This protects shared media, technical settings, and store operations.', 'sitelang' ); ?></p><ul><li><?php esc_html_e( 'Image alt text and captions in translated content can be changed per translation; shared attachment metadata remains unchanged.', 'sitelang' ); ?></li><li><?php esc_html_e( 'WooCommerce prices, SKU, stock, tax, shipping, downloads, variation IDs, and variation relationships are preserved.', 'sitelang' ); ?></li><li><?php esc_html_e( 'Product categories and attributes remain as currently assigned; product tags have editable translation fields when present.', 'sitelang' ); ?></li><li><?php esc_html_e( 'Elementor text settings for supported widgets are editable above. Links, CSS, IDs, responsive values, scripts, dynamic tags, and unsupported widgets are preserved unchanged.', 'sitelang' ); ?></li><?php foreach ( (array) ( $elementor['unsupported'] ?? array() ) as $widget ) : ?><li><?php echo esc_html( sprintf( __( 'Unsupported Elementor widget: %1$s%2$s. Its settings remain unchanged.', 'sitelang' ), $widget['type'], ! empty( $widget['id'] ) ? ' (' . $widget['id'] . ')' : '' ) ); ?></li><?php endforeach; ?></ul><?php if ( 'product' === $context['original']->post_type && function_exists( 'wc_get_product' ) ) : $product = wc_get_product( $context['original']->ID ); if ( $product && $product->is_type( 'variable' ) ) : ?><p><strong><?php esc_html_e( 'Variable product:', 'sitelang' ); ?></strong> <?php esc_html_e( 'This translation keeps the source variation structure and sellable product identity. Edit only the translated title, descriptions, tags, and supported text fields here.', 'sitelang' ); ?></p><?php endif; endif; ?></section>
		<?php
	}

// translators: %s is the human-readable SEO metadata field.
	private function seo_label( $key ) { return sprintf( __( 'SEO: %s', 'sitelang' ), $this->humanize( preg_replace( '/^(_yoast_wpseo_|rank_math_|_aioseo_)/', '', $key ) ) ); }
// translators: %s is the human-readable Elementor setting label.
	private function elementor_label( $path ) { $last = is_array( $path ) && $path ? end( $path ) : __( 'Elementor text', 'sitelang' ); return sprintf( __( 'Elementor · %s', 'sitelang' ), $this->humanize( (string) $last ) ); }
	private function humanize( $value ) { return ucwords( str_replace( array( '_', '-' ), ' ', sanitize_text_field( (string) $value ) ) ); }
// translators: %s is the human-readable Gutenberg block name.
	private function block_label( $name ) { $name = preg_replace( '/^core\//', '', (string) $name ); return sprintf( __( 'Block · %s', 'sitelang' ), $this->humanize( $name ) ); }
	private function group_label( $key ) { $labels = array( 'basic' => __( 'Title and URL', 'sitelang' ), 'content' => __( 'Page content', 'sitelang' ), 'seo' => __( 'SEO metadata', 'sitelang' ), 'elementor' => __( 'Elementor content', 'sitelang' ), 'product' => __( 'Product text', 'sitelang' ) ); return $labels[ $key ] ?? __( 'Content', 'sitelang' ); }
	private function post_type_label( $type ) { $object = get_post_type_object( $type ); return $object && ! empty( $object->labels->singular_name ) ? $object->labels->singular_name : $this->humanize( $type ); }
	private function translated_tag_name( $translation_id, $source_term_id, $language_code ) { $terms = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false, 'number' => 1, 'meta_query' => array( array( 'key' => '_sitelang_original_term_id', 'value' => absint( $source_term_id ) ), array( 'key' => '_sitelang_language', 'value' => sanitize_key( $language_code ) ) ) ) ); return ! is_wp_error( $terms ) && $terms ? (string) $terms[0]->name : ''; }
}
