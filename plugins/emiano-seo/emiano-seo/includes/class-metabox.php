<?php
/**
 * Post and term editing fields.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers metadata editing controls. */
class EMIANO_SEO_Metabox {
	/** Register hooks. */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register' ) );
		add_action( 'save_post', array( $this, 'save_post' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'init', array( $this, 'register_terms' ), 99 );
	}

	/** Register public post type boxes. */
	public function register() {
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' !== $type ) {
				add_meta_box( 'emiano-seo', __( 'EMIANO SEO', 'emiano-seo' ), array( $this, 'render' ), $type, 'normal' );
			}
		}
	}

	/** Load assets on supported post and term editors only.
	 * @param string $hook Admin hook.
	 */
	public function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( 'term.php' === $hook ) {
			if ( ! $screen || ! isset( EMIANO_SEO_Settings::taxonomies()[ $screen->taxonomy ] ) ) {
				return;
			}
			wp_enqueue_style( 'emiano_seo_admin', EMIANO_SEO_PLUGIN_URL . 'assets/css/admin.css', array(), EMIANO_SEO_VERSION );
			wp_enqueue_script( 'emiano_seo_variable_editor', EMIANO_SEO_PLUGIN_URL . 'assets/js/variable-editor.js', array(), EMIANO_SEO_VERSION, true );
			wp_localize_script( 'emiano_seo_variable_editor', 'emianoSeoVariables', EMIANO_SEO_Settings::variables() );
			return;
		}
		$type = $screen ? get_post_type_object( $screen->post_type ) : null;
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $type || ! $type->public || 'attachment' === $type->name ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'emiano_seo_media', EMIANO_SEO_PLUGIN_URL . 'assets/js/media.js', array( 'media-views' ), EMIANO_SEO_VERSION, true );
		wp_enqueue_style( 'emiano_seo_admin', EMIANO_SEO_PLUGIN_URL . 'assets/css/admin.css', array(), EMIANO_SEO_VERSION );
		wp_enqueue_style( 'emiano_seo_metabox', EMIANO_SEO_PLUGIN_URL . 'assets/css/metabox.css', array(), EMIANO_SEO_VERSION );
		wp_enqueue_script( 'emiano_seo_variable_editor', EMIANO_SEO_PLUGIN_URL . 'assets/js/variable-editor.js', array(), EMIANO_SEO_VERSION, true );
		wp_localize_script( 'emiano_seo_variable_editor', 'emianoSeoVariables', EMIANO_SEO_Settings::variables() );
		wp_enqueue_script( 'emiano_seo_metabox', EMIANO_SEO_PLUGIN_URL . 'assets/js/metabox.js', array( 'emiano_seo_variable_editor' ), EMIANO_SEO_VERSION, true );
		$settings = EMIANO_SEO_Settings::get();
		wp_localize_script( 'emiano_seo_metabox', 'emianoSeoXPreview', array(
			'x_card' => $settings['x_card'],
			'image_fallback' => $settings['image_fallback'],
			'default_image' => wp_get_attachment_image_url( EMIANO_SEO_Settings::image_id( $settings['default_image'] ), 'full' ),
			'domain' => wp_parse_url( home_url(), PHP_URL_HOST ),
		) );
	}

	/** Render fields and preview.
	 * @param WP_Post $post Edited post.
	 */
	public function render( $post ) {
		$settings = EMIANO_SEO_Settings::get();
		$type = (int) get_option( 'page_on_front' ) === $post->ID && 'page' === get_option( 'show_on_front' ) ? 'home' : ( in_array( $post->post_type, array( 'post', 'page' ), true ) ? $post->post_type : 'pt_' . $post->post_type );
		$data = array(
			'values'         => EMIANO_SEO_Variables::values( $post ),
			'featured_image' => get_the_post_thumbnail_url( $post, 'full' ),
			'featured_id'    => get_post_thumbnail_id( $post ),
			'content'        => $post->post_content,
			'permalink'      => get_permalink( $post ),
			'templates'      => array( 'title' => EMIANO_SEO_Settings::template( $type, 'title' ), 'description' => EMIANO_SEO_Settings::template( $type, 'description' ) ),
		);
		wp_nonce_field( 'emiano_seo_save_post', 'emiano_seo_nonce' );
		?>
		<div class="emiano-seo-metabox" data-emiano-seo="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<?php
			$tabs = array( 'search' => __( 'Search', 'emiano-seo' ), 'sns' => __( 'SNS', 'emiano-seo' ), 'structured' => __( 'Structured Data', 'emiano-seo' ) );
			if ( current_user_can( 'edit_others_posts' ) ) {
				$tabs['advanced'] = __( 'Advanced', 'emiano-seo' );
			}
			?>
			<div class="emiano-seo-metabox-tabs" role="tablist" aria-label="<?php esc_attr_e( 'EMIANO SEO', 'emiano-seo' ); ?>" hidden>
				<?php foreach ( $tabs as $tab => $label ) : ?>
					<button type="button" role="tab" id="emiano-seo-tab-<?php echo esc_attr( $tab ); ?>" aria-controls="emiano-seo-panel-<?php echo esc_attr( $tab ); ?>" aria-selected="<?php echo 'search' === $tab ? 'true' : 'false'; ?>" tabindex="<?php echo 'search' === $tab ? '0' : '-1'; ?>"><span><?php echo esc_html( $label ); ?></span></button>
				<?php endforeach; ?>
			</div>
			<div class="emiano-seo-metabox-panel" id="emiano-seo-panel-search" role="tabpanel" aria-labelledby="emiano-seo-tab-search" tabindex="0">
			<?php foreach ( array( 'title' => __( 'Title', 'emiano-seo' ), 'description' => __( 'Description', 'emiano-seo' ) ) as $field => $label ) : ?>
				<div class="emiano-seo-field-heading"><label for="emiano-seo-field-<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
					<span class="emiano-seo-count" data-count="<?php echo esc_attr( $field ); ?>" data-min="<?php echo esc_attr( $settings[ $field . '_length_min' ] ); ?>" data-max="<?php echo esc_attr( $settings[ $field . '_length' ] ); ?>" aria-live="polite"></span>
				</div>
				<?php $this->input( $field, get_post_meta( $post->ID, '_emiano_seo_' . $field, true ), true ); ?>
				<p class="description" id="emiano-seo-field-<?php echo esc_attr( $field ); ?>-help"><?php esc_html_e( 'Leave empty to use the template.', 'emiano-seo' ); ?></p>
			<?php endforeach; ?>
			<div class="emiano-seo-preview" aria-live="polite">
				<h3><?php esc_html_e( 'Search result preview', 'emiano-seo' ); ?></h3>
				<div class="emiano-seo-preview-title" data-preview="title"></div>
				<div class="emiano-seo-preview-url"><?php echo esc_url( get_permalink( $post ) ); ?></div>
				<div data-preview="description"></div>
			</div>
			</div>
			<div class="emiano-seo-metabox-panel" id="emiano-seo-panel-sns" role="tabpanel" aria-labelledby="emiano-seo-tab-sns" tabindex="0">
			<div class="emiano-seo-sns-layout">
			<div class="emiano-seo-sns-fields">
			<?php foreach ( array( 'title' => __( 'SNS title', 'emiano-seo' ), 'description' => __( 'SNS description', 'emiano-seo' ) ) as $field => $label ) : ?>
				<p><label for="emiano-seo-field-og-<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label></p>
				<?php if ( 'title' === $field ) : ?>
					<input type="text" class="widefat emiano-seo-variable-input" id="emiano-seo-field-og-title" name="emiano_seo_og_title" value="<?php echo esc_attr( get_post_meta( $post->ID, '_emiano_seo_og_title', true ) ); ?>" aria-describedby="emiano-seo-field-og-title-help">
				<?php else : ?>
					<textarea class="widefat emiano-seo-variable-input" rows="4" id="emiano-seo-field-og-description" name="emiano_seo_og_description" aria-describedby="emiano-seo-field-og-description-help"><?php echo esc_textarea( get_post_meta( $post->ID, '_emiano_seo_og_description', true ) ); ?></textarea>
				<?php endif; ?>
				<p class="description" id="emiano-seo-field-og-<?php echo esc_attr( $field ); ?>-help"><?php esc_html_e( 'Variables are supported. Leave empty to use the search title or description.', 'emiano-seo' ); ?></p>
			<?php endforeach; ?>
			<p><strong><?php esc_html_e( 'SNS image', 'emiano-seo' ); ?></strong></p>
			<?php EMIANO_SEO_Settings::image_field( 'emiano_seo_og_image', get_post_meta( $post->ID, '_emiano_seo_og_image', true ) ); ?>
			<p class="description"><?php esc_html_e( 'Leave empty to use the featured image or the configured fallback.', 'emiano-seo' ); ?></p>
			</div>
			<div class="emiano-seo-x-preview" hidden>
				<h3><?php esc_html_e( 'X preview', 'emiano-seo' ); ?></h3>
				<div class="emiano-seo-x-card">
					<div class="emiano-seo-x-image"><img alt="" hidden></div>
					<div class="emiano-seo-x-text">
						<div class="emiano-seo-x-domain"></div>
						<div class="emiano-seo-x-title"></div>
						<div class="emiano-seo-x-description"></div>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'Actual display on X may differ.', 'emiano-seo' ); ?></p>
			</div>
			</div>
			</div>
			<div class="emiano-seo-metabox-panel" id="emiano-seo-panel-structured" role="tabpanel" aria-labelledby="emiano-seo-tab-structured" tabindex="0">
			<p><label for="emiano-seo-field-article-type"><?php esc_html_e( 'Article type', 'emiano-seo' ); ?></label><br>
			<select id="emiano-seo-field-article-type" name="emiano_seo_article_type">
			<?php foreach ( array( '' => __( 'Follow the post type setting', 'emiano-seo' ) ) + EMIANO_SEO_Settings::article_types() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( get_post_meta( $post->ID, '_emiano_seo_article_type', true ), $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select></p>
			</div>
			<?php if ( current_user_can( 'edit_others_posts' ) ) : ?>
				<div class="emiano-seo-metabox-panel" id="emiano-seo-panel-advanced" role="tabpanel" aria-labelledby="emiano-seo-tab-advanced" tabindex="0">
					<p><label for="emiano-seo-field-canonical"><strong><?php esc_html_e( 'Canonical URL', 'emiano-seo' ); ?></strong></label></p>
					<input type="text" inputmode="url" class="widefat" id="emiano-seo-field-canonical" name="emiano_seo_canonical" value="<?php echo esc_attr( get_post_meta( $post->ID, '_emiano_seo_canonical', true ) ); ?>" placeholder="<?php echo esc_url( get_permalink( $post ) ); ?>" aria-describedby="emiano-seo-field-canonical-help emiano-seo-field-canonical-error">
					<p class="emiano-seo-url-error" id="emiano-seo-field-canonical-error" aria-live="polite" hidden><?php esc_html_e( 'Enter a URL that starts with http:// or https://.', 'emiano-seo' ); ?></p>
					<p class="description" id="emiano-seo-field-canonical-help"><?php esc_html_e( 'Leave empty in most cases. Entering a different URL may remove this post from search results.', 'emiano-seo' ); ?></p>
					<?php $robots_type = in_array( $post->post_type, array( 'post', 'page' ), true ) ? $post->post_type : 'pt_' . $post->post_type; ?>
					<?php if ( in_array( (string) $robots_type, array_map( 'strval', $settings['robots_noindex'] ), true ) ) : ?>
						<p><?php esc_html_e( 'This post type is set to noindex in the settings.', 'emiano-seo' ); ?></p>
					<?php else : ?>
						<p><label for="emiano-seo-field-noindex"><input type="checkbox" id="emiano-seo-field-noindex" name="emiano_seo_noindex" value="1" <?php checked( get_post_meta( $post->ID, '_emiano_seo_noindex', true ), '1' ); ?>> <?php esc_html_e( 'Hide this post from search results (noindex)', 'emiano-seo' ); ?></label></p>
					<?php endif; ?>
					<p><label for="emiano-seo-field-nofollow"><input type="checkbox" id="emiano-seo-field-nofollow" name="emiano_seo_nofollow" value="1" <?php checked( get_post_meta( $post->ID, '_emiano_seo_nofollow', true ), '1' ); ?>> <?php esc_html_e( 'Tell search engines not to follow links on this post (nofollow)', 'emiano-seo' ); ?></label></p>
				</div>
			<?php endif; ?>

		</div>
		<?php
	}

	/** Render an escaped input.
	 * @param string $field Field name.
	 * @param string $value Saved value.
	 * @param bool   $variables Whether to enable the variable editor.
	 */
	private function input( $field, $value, $variables = false ) {
		if ( 'title' === $field ) {
			?><input type="text" class="widefat<?php echo $variables ? ' emiano-seo-variable-input' : ''; ?>" id="emiano-seo-field-title" name="emiano_seo_title" aria-describedby="emiano-seo-field-title-help" value="<?php echo esc_attr( $value ); ?>"><?php
		} else {
			?><textarea class="widefat<?php echo $variables ? ' emiano-seo-variable-input' : ''; ?>" rows="4" id="emiano-seo-field-description" name="emiano_seo_description" aria-describedby="emiano-seo-field-description-help"><?php echo esc_textarea( $value ); ?></textarea><?php
		}
	}

	/** Save post fields with nonce and capability checks.
	 * @param int $post_id Post ID.
	 */
	public function save_post( $post_id ) {
		if ( ! isset( $_POST['emiano_seo_nonce'] ) || ! is_string( $_POST['emiano_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['emiano_seo_nonce'] ) ), 'emiano_seo_save_post' ) || ! current_user_can( 'edit_post', $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$type = get_post_type_object( get_post_type( $post_id ) );
		if ( $type && $type->public && 'attachment' !== $type->name ) {
			$this->save_fields( $post_id, false );
			if ( current_user_can( 'edit_others_posts' ) && isset( $_POST['emiano_seo_canonical'] ) && is_string( $_POST['emiano_seo_canonical'] ) ) {
				$value = trim( sanitize_text_field( wp_unslash( $_POST['emiano_seo_canonical'] ) ) );
				if ( '' === $value ) {
					delete_post_meta( $post_id, '_emiano_seo_canonical' );
				} elseif ( preg_match( '#^https?://#i', $value ) && wp_parse_url( $value, PHP_URL_HOST ) ) {
					update_post_meta( $post_id, '_emiano_seo_canonical', esc_url_raw( $value, array( 'http', 'https' ) ) );
				}
			}
			if ( current_user_can( 'edit_others_posts' ) ) {
				$settings = EMIANO_SEO_Settings::get();
				$robots_type = in_array( $type->name, array( 'post', 'page' ), true ) ? $type->name : 'pt_' . $type->name;
				foreach ( array( 'noindex', 'nofollow' ) as $field ) {
					if ( 'noindex' === $field && in_array( (string) $robots_type, array_map( 'strval', $settings['robots_noindex'] ), true ) ) {
						continue;
					}
					$value = isset( $_POST[ 'emiano_seo_' . $field ] ) && is_string( $_POST[ 'emiano_seo_' . $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'emiano_seo_' . $field ] ) ) : '';
					if ( '1' === $value ) {
						update_post_meta( $post_id, '_emiano_seo_' . $field, '1' );
					} else {
						delete_post_meta( $post_id, '_emiano_seo_' . $field );
					}
					if ( 'noindex' === $field ) {
						EMIANO_SEO_Sitemap::update_noindex_id( $post_id, '1' === get_post_meta( $post_id, '_emiano_seo_noindex', true ) );
					}
				}
			}
			if ( isset( $_POST['emiano_seo_article_type'] ) && is_string( $_POST['emiano_seo_article_type'] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST['emiano_seo_article_type'] ) );
				if ( '' === $value ) {
					delete_post_meta( $post_id, '_emiano_seo_article_type' );
				} elseif ( isset( EMIANO_SEO_Settings::article_types()[ $value ] ) ) {
					update_post_meta( $post_id, '_emiano_seo_article_type', $value );
				}
			}

			foreach ( array( 'og_title', 'og_description', 'og_image' ) as $field ) {
				if ( ! isset( $_POST[ 'emiano_seo_' . $field ] ) || ! is_string( $_POST[ 'emiano_seo_' . $field ] ) ) {
					continue;
				}
				if ( 'og_image' === $field ) {
					$value = EMIANO_SEO_Settings::image_id( sanitize_text_field( wp_unslash( $_POST[ 'emiano_seo_' . $field ] ) ) );
				} else {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_template() sanitizes unslashed text while preserving percent signs.
					$value = EMIANO_SEO_Settings::sanitize_template( wp_unslash( $_POST[ 'emiano_seo_' . $field ] ), 'og_description' === $field );
				}
				if ( 0 === $value || '' === trim( (string) $value ) ) {
					delete_post_meta( $post_id, '_emiano_seo_' . $field );
				} else {
					update_post_meta( $post_id, '_emiano_seo_' . $field, $value );
				}
			}
		}
	}

	/** Register existing-term edit hooks. */
	public function register_terms() {
		foreach ( EMIANO_SEO_Settings::taxonomies() as $taxonomy => $object ) {
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render_term' ) );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_term' ) );
		}
	}

	/** Render term fields.
	 * @param WP_Term $term Edited term.
	 */
	public function render_term( $term ) {
		wp_nonce_field( 'emiano_seo_save_term', 'emiano_seo_term_nonce' );
		foreach ( array( 'title' => __( 'Title', 'emiano-seo' ), 'description' => __( 'Description', 'emiano-seo' ) ) as $field => $label ) {
			?>
			<tr class="form-field"><th scope="row"><label for="emiano-seo-field-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th><td>
			<?php $this->input( $field, get_term_meta( $term->term_id, '_emiano_seo_' . $field, true ), true ); ?>
			<p class="description" id="emiano-seo-field-<?php echo esc_attr( $field ); ?>-help"><?php esc_html_e( 'Variables are supported. Leave empty to use the template.', 'emiano-seo' ); ?></p>
			</td></tr>
			<?php
		}
	}

	/** Save term fields.
	 * @param int $term_id Term ID.
	 */
	public function save_term( $term_id ) {
		if ( ! isset( $_POST['emiano_seo_term_nonce'] ) || ! is_string( $_POST['emiano_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['emiano_seo_term_nonce'] ) ), 'emiano_seo_save_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$this->save_fields( $term_id, true );
	}

	/** Sanitize metadata after caller authorization.
	 * @param int  $id Object ID.
	 * @param bool $term Whether this is a term.
	 */
	private function save_fields( $id, $term ) {
		foreach ( array( 'title', 'description' ) as $field ) {
			// Nonce and permissions are verified by save_post() or save_term().
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Caller verifies authorization; sanitize_template() sanitizes unslashed text while preserving percent signs.
			$value = isset( $_POST[ 'emiano_seo_' . $field ] ) && is_string( $_POST[ 'emiano_seo_' . $field ] ) ? EMIANO_SEO_Settings::sanitize_template( wp_unslash( $_POST[ 'emiano_seo_' . $field ] ), 'description' === $field ) : null;
			if ( null === $value ) {
				continue;
			}
			if ( '' === trim( $value ) ) {
				if ( $term ) {
					delete_term_meta( $id, '_emiano_seo_' . $field );
				} else {
					delete_post_meta( $id, '_emiano_seo_' . $field );
				}
			} elseif ( $term ) {
				update_term_meta( $id, '_emiano_seo_' . $field, $value );
			} else {
				update_post_meta( $id, '_emiano_seo_' . $field, $value );
			}
		}
	}
}
