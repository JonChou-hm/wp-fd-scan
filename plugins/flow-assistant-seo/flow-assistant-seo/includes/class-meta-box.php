<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Box on the post edit screen with the SEO fields of an article created by
 * the generator (main keyword, SEO title, meta description). They can be
 * edited, copied, then saved and sent to the SEO plugin. The Pro modules add
 * the box on existing articles, the proposal by the AI and the keyword checks.
 */
class Meta_Box {

	const POST_TYPES = array( 'post', 'page' );

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function values( $post_id ) {
		return array(
			'seo_title'   => (string) get_post_meta( $post_id, '_flow_assistant_seo_title', true ),
			'description' => (string) get_post_meta( $post_id, '_flow_assistant_seo_description', true ),
			'keyword'     => (string) get_post_meta( $post_id, '_flow_assistant_seo_keyword', true ),
			'language'    => (string) get_post_meta( $post_id, '_flow_assistant_seo_language', true ),
		);
	}

	public static function has_data( $post_id ) {
		$values = self::values( $post_id );
		return '' !== $values['seo_title'] || '' !== $values['description'] || '' !== $values['keyword'];
	}

	/**
	 * Values shown in the box: those saved by this plugin, or else those of the SEO plugin.
	 */
	private static function shown_values( $post_id ) {
		if ( self::has_data( $post_id ) ) {
			return self::values( $post_id );
		}
		return array_merge( self::values( $post_id ), Seo_Adapter::read( $post_id ) );
	}

	private static function applies( $post ) {
		return $post instanceof \WP_Post
			&& in_array( $post->post_type, self::POST_TYPES, true )
			&& current_user_can( 'edit_post', $post->ID )
			&& apply_filters( 'flow_assistant_seo_box_applies', self::has_data( $post->ID ), $post );
	}

	public static function add( $post_type, $post ) {
		if ( ! in_array( $post_type, self::POST_TYPES, true ) || ! self::applies( $post ) ) {
			return;
		}
		add_meta_box(
			'flow-assistant-seo-box',
			__( 'Flow Assistant SEO', 'flow-assistant-seo' ),
			array( __CLASS__, 'render' ),
			$post_type,
			'normal',
			'high'
		);
	}

	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! self::applies( $post ) ) {
			return;
		}

		$detected = Seo_Adapter::detected();
		if ( $detected && ! Seo_Adapter::fills() ) {
			/* translators: %s: name(s) of the SEO plugin(s) */
			$saved_only = sprintf( __( 'Saved in this box. Copy the values into %s by hand.', 'flow-assistant-seo' ), implode( ', ', $detected ) );
		} else {
			$saved_only = __( 'Saved in this box. No supported SEO plugin is active: copy the values by hand where you need them.', 'flow-assistant-seo' );
		}

		$base = FLOW_ASSISTANT_SEO_URL . 'admin/assets/';
		wp_enqueue_style( 'flow-assistant-seo-admin', $base . 'css/admin.css', array(), FLOW_ASSISTANT_SEO_VERSION );

		wp_enqueue_script( 'flow-assistant-seo-meta-box', $base . 'js/meta-box.js', array(), FLOW_ASSISTANT_SEO_VERSION, true );
		wp_localize_script(
			'flow-assistant-seo-meta-box',
			'FlowAssistantSEOBox',
			array(
				'copied'      => __( 'Copied.', 'flow-assistant-seo' ),
				'copyFailed'  => __( 'Could not copy. Select the text and copy it by hand.', 'flow-assistant-seo' ),
				'sending'     => __( 'Saving...', 'flow-assistant-seo' ),
				/* translators: %s: name(s) of the SEO plugin(s) */
				'applied'     => __( 'Saved and sent to %s. The page reloads to show the new values...', 'flow-assistant-seo' ),
				'savedOnly'   => $saved_only,
				'applyFailed' => __( 'Could not save the values.', 'flow-assistant-seo' ),
				/* translators: 1: number of characters, 2: recommended maximum */
				'count'       => __( '%1$d characters (recommended maximum: %2$d)', 'flow-assistant-seo' ),
				'url'         => Rest_Endpoints::seo_url( $post->ID ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'altFilled'   => __( 'The featured image had no alternative text: it now has the main keyword.', 'flow-assistant-seo' ),
			)
		);

		do_action( 'flow_assistant_seo_box_enqueue', $post );
	}

	private static function row( $id, $label, $value, $max = 0 ) {
		$length = mb_strlen( $value );
		?>
		<div class="fas-box-row">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="fas-box-field">
				<textarea id="<?php echo esc_attr( $id ); ?>" class="<?php echo $max > 100 ? 'fas-multi' : 'fas-single'; ?>" rows="<?php echo $max > 100 ? 3 : 1; ?>" data-max="<?php echo esc_attr( (string) $max ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
				<button type="button" class="button fas-copy" data-target="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'flow-assistant-seo' ); ?></button>
			</div>
			<?php if ( $max > 0 ) : ?>
				<p class="description fas-count" data-for="<?php echo esc_attr( $id ); ?>">
					<?php
					/* translators: 1: number of characters, 2: recommended maximum */
					echo esc_html( sprintf( __( '%1$d characters (recommended maximum: %2$d)', 'flow-assistant-seo' ), $length, $max ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function render( $post ) {
		$values       = self::shown_values( $post->ID );
		$generated    = self::has_data( $post->ID );
		$can_generate = Access::can_generate();
		$pro          = Access::pro();
		$seo_plugins  = Seo_Adapter::labels();
		$detected     = Seo_Adapter::detected();
		$languages    = Settings::languages();
		$language     = isset( $languages[ $values['language'] ] ) ? $languages[ $values['language'] ] : $values['language'];
		?>
		<div class="flow-assistant-seo fas-box">
			<p class="description">
				<?php
				if ( $generated && ! $pro ) {
					esc_html_e( 'These values were saved with the article. You can edit them, copy them or save them again.', 'flow-assistant-seo' );
				} elseif ( $generated ) {
					esc_html_e( 'These values were saved with the article. You can edit them or ask the AI for a new proposal.', 'flow-assistant-seo' );
				} else {
					esc_html_e( 'Main keyword, SEO title and meta description of this article. Ask the AI for a proposal, review it, then save it.', 'flow-assistant-seo' );
				}
				?>
				<?php if ( empty( $seo_plugins ) && $detected ) : ?>
					<?php
					/* translators: %s: name(s) of the SEO plugin(s) */
					echo esc_html( sprintf( __( 'Copy them into %s with the "Copy" buttons. Automatic filling is included in the Pro version.', 'flow-assistant-seo' ), implode( ', ', $detected ) ) );
					?>
				<?php elseif ( empty( $seo_plugins ) ) : ?>
					<?php esc_html_e( 'No supported SEO plugin (Yoast SEO, Rank Math, SEOPress) is active: copy them by hand where you need them.', 'flow-assistant-seo' ); ?>
				<?php endif; ?>
			</p>
			<?php
			self::row( 'fas-box-keyword', __( 'Main keyword', 'flow-assistant-seo' ), $values['keyword'] );
			do_action( 'flow_assistant_seo_box_after_keyword', $post );
			self::row( 'fas-box-title', __( 'SEO title', 'flow-assistant-seo' ), $values['seo_title'], 60 );
			self::row( 'fas-box-description', __( 'Meta description', 'flow-assistant-seo' ), $values['description'], 155 );
			if ( $generated ) {
				self::row( 'fas-box-slug', __( 'Slug (already applied to this article)', 'flow-assistant-seo' ), (string) $post->post_name );
			}
			?>
			<?php if ( $can_generate ) : ?>
				<p class="fas-box-actions">
					<?php do_action( 'flow_assistant_seo_box_actions', $post ); ?>
					<button type="button" class="button button-primary" id="fas-apply">
						<?php
						if ( empty( $seo_plugins ) ) {
							esc_html_e( 'Save', 'flow-assistant-seo' );
						} else {
							/* translators: %s: name(s) of the SEO plugin(s) */
							echo esc_html( sprintf( __( 'Save and send to %s', 'flow-assistant-seo' ), implode( ', ', $seo_plugins ) ) );
						}
						?>
					</button>
				</p>
				<?php if ( $pro ) : ?>
					<p class="description"><?php esc_html_e( 'The AI reads the last saved version of the article: update the article first if you changed it. After saving, the page reloads so that the SEO plugin shows the new values. A featured image without alternative text receives the main keyword.', 'flow-assistant-seo' ); ?></p>
				<?php elseif ( $seo_plugins ) : ?>
					<p class="description"><?php esc_html_e( 'After saving, the page reloads so that the SEO plugin shows the new values. A featured image without alternative text receives the main keyword.', 'flow-assistant-seo' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Saving keeps these values with the article. A featured image without alternative text receives the main keyword.', 'flow-assistant-seo' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( '' !== $language ) : ?>
				<p class="description">
					<?php
					/* translators: %s: article language */
					echo esc_html( sprintf( __( 'Article language: %s', 'flow-assistant-seo' ), $language ) );
					?>
				</p>
			<?php endif; ?>
			<p class="fas-status" id="fas-box-status" role="status" aria-live="polite"></p>
		</div>
		<?php
	}
}
