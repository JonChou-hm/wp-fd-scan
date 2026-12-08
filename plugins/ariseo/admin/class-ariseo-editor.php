<?php
/**
 * The AriSEO box in the post editor (block editor and classic editor).
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post editor box.
 */
class AriSEO_Editor {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_ariseo_kw_check', array( __CLASS__, 'ajax_keyword' ) );
		add_action( 'admin_init', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * One batch of the self-canonical clean-up per admin page load, until it is done.
	 */
	public static function cleanup() {
		if ( current_user_can( 'manage_options' ) && 'done' !== get_option( 'ariseo_canon_cleanup', 0 ) ) {
			AriSEO_Meta::cleanup_self_canonicals();
		}
	}

	/**
	 * Whether the box shows for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function enabled_for( $post_type ) {
		$types = AriSEO_Options::post_types();
		return isset( $types[ $post_type ] ) && (bool) AriSEO_Options::get( 'pt_' . $post_type . '_box' );
	}

	/**
	 * Add the box.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 */
	public static function add_box( $post_type, $post = null ) {
		if ( ! self::enabled_for( $post_type ) || ! AriSEO_Roles::can_edit_seo() ) {
			return;
		}
		add_meta_box( 'ariseo-box', __( 'AriSEO', 'ariseo' ), array( __CLASS__, 'render' ), $post_type, 'normal', 'high', array( '__back_compat_meta_box' => false ) );
	}

	/**
	 * Values of every variable for this post, for the live preview.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function var_values( WP_Post $post ) {
		$ctx = array(
			'post'  => $post,
			'pt'    => get_post_type_object( $post->post_type ),
			'paged' => 1,
		);
		$out = array();
		foreach ( array_keys( AriSEO_Vars::catalogue() ) as $var ) {
			$name = trim( $var, '%' );
			if ( 'cf_name' === $name ) {
				continue;
			}
			$value        = AriSEO_Vars::value( $name, $ctx );
			$out[ $name ] = null === $value ? '' : html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
		}
		return $out;
	}

	/**
	 * Enqueue editor assets.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! self::enabled_for( $post->post_type ) || ! AriSEO_Roles::can_edit_seo() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'ariseo-editor', ARISEO_URL . 'assets/css/editor.css', array(), ARISEO_VERSION );
		$deps = array( 'wp-i18n', 'wp-data', 'wp-dom-ready', 'wp-hooks' );
		// The block editor also gets the sidebar panel and the score in the status panel.
		if ( function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post ) ) {
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-editor' ) );
		}
		wp_enqueue_script( 'ariseo-editor', ARISEO_URL . 'assets/js/editor.js', $deps, ARISEO_VERSION, true );
		wp_set_script_translations( 'ariseo-editor', 'ariseo', ARISEO_DIR . 'languages' );

		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
		$pt       = get_post_type_object( $post->post_type );
		$icon     = get_site_icon_url( 64 );
		$default  = AriSEO_Context::default_image();
		$schema   = (string) AriSEO_Options::get( 'pt_' . $post->post_type . '_schema' );
		$types    = AriSEO_Options::schema_types();
		$tax      = AriSEO_Vars::main_taxonomy( $post->post_type );
		$tax_obj  = $tax ? get_taxonomy( $tax ) : null;

		wp_localize_script(
			'ariseo-editor',
			'ariseoEditor',
			array(
				'postId'        => $post->ID,
				'postType'      => $post->post_type,
				'ptSingular'    => $pt ? $pt->labels->singular_name : '',
				'home'          => home_url( '/' ),
				'host'          => wp_parse_url( home_url(), PHP_URL_HOST ),
				'siteName'      => AriSEO_Vars::site_name(),
				'siteIcon'      => $icon ? $icon : '',
				'sep'           => AriSEO_Options::separator(),
				'titleTemplate' => (string) ( $is_front ? AriSEO_Options::get( 'home_title' ) : AriSEO_Options::get( 'pt_' . $post->post_type . '_title' ) ),
				'descTemplate'  => (string) ( $is_front && '' !== trim( (string) AriSEO_Options::get( 'home_desc' ) ) ? AriSEO_Options::get( 'home_desc' ) : AriSEO_Options::get( 'pt_' . $post->post_type . '_desc' ) ),
				'isFront'       => $is_front,
				'vars'          => self::var_values( $post ),
				'defaultImage'  => $default ? $default['url'] : '',
				'analysis'      => (bool) AriSEO_Options::get( 'analysis_enabled' ),
				'ptNoindex'     => (bool) AriSEO_Options::get( 'pt_' . $post->post_type . '_noindex' ),
				'schemaDefault' => isset( $types[ $schema ] ) ? $types[ $schema ] : $schema,
				'taxonomy'      => $tax,
				'taxRestBase'   => $tax_obj ? ( $tax_obj->rest_base ? $tax_obj->rest_base : $tax ) : '',
				'ajax'          => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'ariseo_kw_check' ),
				'locale'        => get_locale(),
				'editTerms'     => admin_url( 'edit.php?post_type=' . $post->post_type ),
			)
		);
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'ariseo_save_' . $post->ID, 'ariseo_nonce' );
		$v = function ( $key ) use ( $post ) {
			return AriSEO_Meta::post( $post->ID, $key );
		};
		$analysis = (bool) AriSEO_Options::get( 'analysis_enabled' );
		$pt_noidx = (bool) AriSEO_Options::get( 'pt_' . $post->post_type . '_noindex' );
		$tax      = AriSEO_Vars::main_taxonomy( $post->post_type );
		?>
		<div class="ariseo-box" id="ariseo-root">
			<div class="ariseo-box__tabs" role="tablist" aria-label="<?php esc_attr_e( 'AriSEO sections', 'ariseo' ); ?>">
				<button type="button" role="tab" id="ariseo-tab-seo" aria-controls="ariseo-panel-seo" aria-selected="true"><?php esc_html_e( 'SEO', 'ariseo' ); ?> <span class="ariseo-score-pill" data-ariseo-score hidden></span></button>
				<button type="button" role="tab" id="ariseo-tab-social" aria-controls="ariseo-panel-social" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Social', 'ariseo' ); ?></button>
				<button type="button" role="tab" id="ariseo-tab-advanced" aria-controls="ariseo-panel-advanced" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Advanced', 'ariseo' ); ?></button>
			</div>

			<div class="ariseo-box__panel" role="tabpanel" id="ariseo-panel-seo" aria-labelledby="ariseo-tab-seo">
				<div class="ariseo-preview">
					<div class="ariseo-preview__head">
						<span class="ariseo-preview__label"><?php esc_html_e( 'Search result preview', 'ariseo' ); ?></span>
						<div class="ariseo-seg" role="group" aria-label="<?php esc_attr_e( 'Preview device', 'ariseo' ); ?>">
							<button type="button" data-device="mobile" aria-pressed="true"><?php esc_html_e( 'Mobile', 'ariseo' ); ?></button>
							<button type="button" data-device="desktop" aria-pressed="false"><?php esc_html_e( 'Desktop', 'ariseo' ); ?></button>
						</div>
					</div>
					<div class="ariseo-serp is-mobile" aria-hidden="true">
						<div class="ariseo-serp__site"><span class="ariseo-serp__icon"></span><span><span class="ariseo-serp__name"></span><span class="ariseo-serp__url"></span></span></div>
						<div class="ariseo-serp__title"></div>
						<div class="ariseo-serp__desc"><span class="ariseo-serp__date"></span><span class="ariseo-serp__text"></span></div>
					</div>
					<p class="ariseo-preview__noindex" hidden><?php esc_html_e( 'This page is set to noindex, so it will not appear in search results.', 'ariseo' ); ?></p>
				</div>

				<div class="ariseo-row">
					<label for="ariseo-focus"><?php esc_html_e( 'Focus keyphrase', 'ariseo' ); ?></label>
					<input type="text" id="ariseo-focus" name="ariseo[focus]" value="<?php echo esc_attr( $v( 'focus' ) ); ?>" class="widefat" autocomplete="off" aria-describedby="ariseo-focus-help" />
					<p class="description" id="ariseo-focus-help"><?php esc_html_e( 'The main search phrase you want this page to be found for.', 'ariseo' ); ?> <span class="ariseo-kw-used" role="status" aria-live="polite"></span></p>
				</div>
				<?php
				$more = AriSEO_Meta::more_phrases( $post->ID );
				for ( $i = 0; $i < AriSEO_Meta::MORE_PHRASES; $i++ ) :
					$n = $i + 2;
					?>
				<div class="ariseo-row ariseo-more-kw" data-ariseo-more-kw <?php echo isset( $more[ $i ] ) ? '' : 'hidden'; ?>>
					<label for="ariseo-focus-<?php echo (int) $n; ?>">
						<?php
						/* translators: %d: 1 or 2 */
						echo esc_html( sprintf( __( 'Related keyphrase %d', 'ariseo' ), $i + 1 ) );
						?>
					</label>
					<div class="ariseo-more-kw__field">
						<input type="text" id="ariseo-focus-<?php echo (int) $n; ?>" name="ariseo[focus_more][]" value="<?php echo esc_attr( isset( $more[ $i ] ) ? $more[ $i ] : '' ); ?>" class="widefat" autocomplete="off" data-ariseo-kw="<?php echo (int) $n; ?>" aria-describedby="ariseo-more-kw-help" />
						<button type="button" class="button-link ariseo-more-kw__remove" data-ariseo-kw-remove>
							<?php esc_html_e( 'Remove', 'ariseo' ); ?><span class="screen-reader-text">
							<?php
							/* translators: %d: 1 or 2 */
							echo esc_html( sprintf( __( 'related keyphrase %d', 'ariseo' ), $i + 1 ) );
							?>
							</span>
						</button>
					</div>
				</div>
				<?php endfor; ?>
				<div class="ariseo-row ariseo-more-kw__add">
					<button type="button" class="button-link" data-ariseo-kw-add <?php echo count( $more ) >= AriSEO_Meta::MORE_PHRASES ? 'hidden' : ''; ?>><?php esc_html_e( '+ Add a related keyphrase', 'ariseo' ); ?></button>
					<p class="description" id="ariseo-more-kw-help"><?php esc_html_e( 'Other phrases people search for that this page also answers, such as a synonym. Each is checked in the description, the text, the subheadings and the image alt text.', 'ariseo' ); ?></p>
				</div>

				<div class="ariseo-row">
					<div class="ariseo-row__label"><label for="ariseo-title"><?php esc_html_e( 'SEO title', 'ariseo' ); ?></label><span class="ariseo-meter" data-for="title" aria-hidden="true"><span></span></span><span class="ariseo-count" data-count="title"></span></div>
					<input type="text" id="ariseo-title" name="ariseo[title]" value="<?php echo esc_attr( $v( 'title' ) ); ?>" class="widefat" data-ariseo-vars="1" />
					<div class="ariseo-vars" data-target="ariseo-title">
						<?php foreach ( array( '%title%', '%sep%', '%sitename%', '%category%', '%currentyear%' ) as $var ) : ?>
							<button type="button" class="ariseo-var"><?php echo esc_html( $var ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="ariseo-row">
					<div class="ariseo-row__label"><label for="ariseo-desc"><?php esc_html_e( 'Meta description', 'ariseo' ); ?></label><span class="ariseo-meter" data-for="desc" aria-hidden="true"><span></span></span><span class="ariseo-count" data-count="desc"></span></div>
					<textarea id="ariseo-desc" name="ariseo[desc]" rows="3" class="widefat" data-ariseo-vars="1"><?php echo esc_textarea( $v( 'desc' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Leave empty to use the excerpt or the start of the content.', 'ariseo' ); ?></p>
				</div>

				<?php if ( $analysis ) : ?>
				<div class="ariseo-analysis" aria-live="polite">
					<div class="ariseo-analysis__group">
						<h4><?php esc_html_e( 'SEO analysis', 'ariseo' ); ?></h4>
						<ul data-ariseo-results="seo"></ul>
					</div>
					<div class="ariseo-analysis__group">
						<h4><?php esc_html_e( 'Readability', 'ariseo' ); ?></h4>
						<ul data-ariseo-results="read"></ul>
					</div>
					<div class="ariseo-analysis__group ariseo-analysis__more" data-ariseo-more-group hidden>
						<h4><?php esc_html_e( 'Related keyphrases', 'ariseo' ); ?></h4>
						<ul data-ariseo-results="more"></ul>
					</div>
				</div>
				<?php endif; ?>
				<input type="hidden" name="ariseo[score]" id="ariseo-score" value="<?php echo esc_attr( $v( 'score' ) ); ?>" />
			</div>

			<div class="ariseo-box__panel" role="tabpanel" id="ariseo-panel-social" aria-labelledby="ariseo-tab-social" hidden>
				<div class="ariseo-social">
					<div class="ariseo-social__fields">
						<div class="ariseo-row">
							<label for="ariseo-og-title"><?php esc_html_e( 'Social title', 'ariseo' ); ?></label>
							<input type="text" id="ariseo-og-title" name="ariseo[og_title]" value="<?php echo esc_attr( $v( 'og_title' ) ); ?>" class="widefat" />
						</div>
						<div class="ariseo-row">
							<label for="ariseo-og-desc"><?php esc_html_e( 'Social description', 'ariseo' ); ?></label>
							<textarea id="ariseo-og-desc" name="ariseo[og_desc]" rows="3" class="widefat"><?php echo esc_textarea( $v( 'og_desc' ) ); ?></textarea>
						</div>
						<div class="ariseo-row ariseo-image" data-ariseo-image="1">
							<span class="ariseo-label"><?php esc_html_e( 'Social image', 'ariseo' ); ?></span>
							<?php $img = (int) $v( 'og_image_id' ); ?>
							<input type="hidden" name="ariseo[og_image_id]" id="ariseo-og-image" value="<?php echo esc_attr( $img ? (string) $img : '' ); ?>" data-url="<?php echo esc_attr( $img ? (string) wp_get_attachment_image_url( $img, 'large' ) : '' ); ?>" />
							<button type="button" class="button ariseo-image-pick"><?php esc_html_e( 'Choose image', 'ariseo' ); ?></button>
							<button type="button" class="button-link ariseo-image-clear"<?php echo $img ? '' : ' hidden'; ?>><?php esc_html_e( 'Use the featured image', 'ariseo' ); ?></button>
							<p class="description"><?php esc_html_e( 'Defaults to the featured image. 1200 × 630 pixels works everywhere.', 'ariseo' ); ?></p>
						</div>
					</div>
					<div class="ariseo-card-preview" aria-hidden="true">
						<div class="ariseo-card-preview__img"></div>
						<div class="ariseo-card-preview__body">
							<div class="ariseo-card-preview__host"></div>
							<div class="ariseo-card-preview__title"></div>
							<div class="ariseo-card-preview__desc"></div>
						</div>
					</div>
				</div>
			</div>

			<div class="ariseo-box__panel" role="tabpanel" id="ariseo-panel-advanced" aria-labelledby="ariseo-tab-advanced" hidden>
				<div class="ariseo-grid2">
					<div class="ariseo-row">
						<label for="ariseo-noindex"><?php esc_html_e( 'Show in search results?', 'ariseo' ); ?></label>
						<select id="ariseo-noindex" name="ariseo[noindex]">
							<option value=""><?php echo esc_html( $pt_noidx ? __( 'Default for this type (no)', 'ariseo' ) : __( 'Default for this type (yes)', 'ariseo' ) ); ?></option>
							<option value="2" <?php selected( $v( 'noindex' ), '2' ); ?>><?php esc_html_e( 'Yes (index)', 'ariseo' ); ?></option>
							<option value="1" <?php selected( $v( 'noindex' ), '1' ); ?>><?php esc_html_e( 'No (noindex)', 'ariseo' ); ?></option>
						</select>
						<div class="ariseo-check ariseo-check--under">
							<input type="checkbox" id="ariseo-nofollow" name="ariseo[nofollow]" value="1" <?php checked( $v( 'nofollow' ), '1' ); ?> />
							<label for="ariseo-nofollow"><?php esc_html_e( 'Ask search engines not to follow links on this page (nofollow)', 'ariseo' ); ?></label>
						</div>
					</div>
					<div class="ariseo-row">
						<label for="ariseo-schema"><?php esc_html_e( 'Schema type', 'ariseo' ); ?></label>
						<select id="ariseo-schema" name="ariseo[schema]">
							<option value="">
							<?php
							$default = (string) AriSEO_Options::get( 'pt_' . $post->post_type . '_schema' );
							$types   = AriSEO_Options::schema_types();
							/* translators: %s: schema type */
							echo esc_html( sprintf( __( 'Default (%s)', 'ariseo' ), isset( $types[ $default ] ) ? $types[ $default ] : $default ) );
							?>
							</option>
							<?php foreach ( $types as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $v( 'schema' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php self::render_rich( $post ); ?>
					<div class="ariseo-row ariseo-row--wide">
						<label for="ariseo-canonical"><?php esc_html_e( 'Canonical URL', 'ariseo' ); ?></label>
						<input type="url" id="ariseo-canonical" name="ariseo[canonical]" value="<?php echo esc_attr( $v( 'canonical' ) ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Empty: this page’s own address is used', 'ariseo' ); ?>" aria-describedby="ariseo-canonical-help" />
						<p class="description" id="ariseo-canonical-help"><?php esc_html_e( 'Only when this content is a copy of another page: enter that page’s address.', 'ariseo' ); ?></p>
					</div>
					<div class="ariseo-row">
						<label for="ariseo-bc-title"><?php esc_html_e( 'Breadcrumb title', 'ariseo' ); ?></label>
						<input type="text" id="ariseo-bc-title" name="ariseo[bc_title]" value="<?php echo esc_attr( $v( 'bc_title' ) ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Empty: the post title is used', 'ariseo' ); ?>" aria-describedby="ariseo-bc-help" />
						<p class="description" id="ariseo-bc-help"><?php esc_html_e( 'A shorter name for this page in breadcrumb trails.', 'ariseo' ); ?></p>
					</div>
					<?php
					if ( $tax && AriSEO_Options::get( 'primary_term' ) && ! is_post_type_hierarchical( $post->post_type ) ) :
						$tax_obj = get_taxonomy( $tax );
						$assigned = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'ids' ) );
						$assigned = is_wp_error( $assigned ) ? array() : array_map( 'intval', $assigned );
						$include  = array_unique( array_filter( array_merge( $assigned, array( (int) $v( 'primary_term' ) ) ) ) );
						// The post's own terms, the saved choice, and the first 300 others for terms ticked before saving.
						$terms = get_terms(
							array(
								'taxonomy'   => $tax,
								'hide_empty' => false,
								'number'     => 300,
							)
						);
						$terms = is_array( $terms ) ? $terms : array();
						if ( $include ) {
							$own   = get_terms(
								array(
									'taxonomy'   => $tax,
									'hide_empty' => false,
									'include'    => $include,
								)
							);
							$terms = array_merge( is_array( $own ) ? $own : array(), $terms );
						}
						$seen  = array();
						$terms = array_filter(
							$terms,
							function ( $t ) use ( &$seen ) {
								if ( isset( $seen[ $t->term_id ] ) ) {
									return false;
								}
								$seen[ $t->term_id ] = true;
								return true;
							}
						);
						?>
					<div class="ariseo-row">
						<label for="ariseo-primary">
						<?php
						/* translators: %s: taxonomy singular name, for example Category */
						echo esc_html( sprintf( __( 'Primary %s', 'ariseo' ), $tax_obj ? strtolower( $tax_obj->labels->singular_name ) : '' ) );
						?>
						</label>
						<select id="ariseo-primary" name="ariseo[primary_term]" data-assigned="<?php echo esc_attr( implode( ',', $assigned ) ); ?>">
							<option value=""><?php esc_html_e( 'Automatic', 'ariseo' ); ?></option>
							<?php foreach ( is_array( $terms ) ? $terms : array() as $term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( (int) $v( 'primary_term' ), (int) $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Used in breadcrumbs and URLs when the post has more than one.', 'ariseo' ); ?></p>
					</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Fields of the rich result types, one group per type; the script shows the group of the chosen type.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function render_rich( $post ) {
		$default = (string) AriSEO_Options::get( 'pt_' . $post->post_type . '_schema' );
		$current = AriSEO_Rich::type_for( $post );
		$shop    = 'product' === $post->post_type && AriSEO_WooCommerce::active();
		echo '<div class="ariseo-rich" data-default="' . esc_attr( $default ) . '">';
		foreach ( AriSEO_Rich::types() as $type => $label ) {
			if ( 'Product' === $type && $shop ) {
				continue; // WooCommerce builds products.
			}
			$d = AriSEO_Rich::data( $post->ID, $type );
			if ( 'Event' === $type || 'JobPosting' === $type ) {
				$d += array( 'at_business' => '' !== trim( (string) AriSEO_Options::get( 'local_city' ) ) && ! $d ? '1' : '' );
			}
			$problems = $current === $type ? AriSEO_Rich::problems( $post, $type ) : array();
			?>
			<fieldset class="ariseo-rich__group" data-ariseo-rich="<?php echo esc_attr( $type ); ?>" <?php echo $current === $type ? '' : 'hidden'; ?>>
				<legend>
					<?php
					/* translators: %s: schema type, for example Event */
					echo esc_html( sprintf( __( '%s details', 'ariseo' ), $label ) );
					?>
				</legend>
				<?php if ( $problems ) : ?>
					<div class="ariseo-rich__problems" role="status">
						<p><?php esc_html_e( 'Google will not show this as a rich result yet:', 'ariseo' ); ?></p>
						<ul><?php foreach ( $problems as $problem ) : ?><li><?php echo esc_html( $problem ); ?></li><?php endforeach; ?></ul>
					</div>
				<?php endif; ?>
				<div class="ariseo-rich__fields">
				<?php
				foreach ( AriSEO_Rich::fields( $type ) as $key => $def ) {
					$id    = 'ariseo-rich-' . strtolower( $type ) . '-' . $key;
					$name  = 'ariseo_rich[' . $type . '][' . $key . ']';
					$value = isset( $d[ $key ] ) ? $d[ $key ] : '';
					$wide  = in_array( $def[1], array( 'lines', 'checks' ), true ) ? ' ariseo-row--wide' : '';
					$class = in_array( $key, array( 'place', 'street', 'postcode', 'city', 'region', 'country' ), true ) ? ' ariseo-rich__addr' : '';
					echo '<div class="ariseo-row' . esc_attr( $wide . $class ) . '">';
					switch ( $def[1] ) {
						case 'bool':
							echo '<div class="ariseo-check"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $value, '1', false ) . ' /> <label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label></div>';
							break;
						case 'select':
							echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
							foreach ( $def[2] as $opt => $text ) {
								echo '<option value="' . esc_attr( $opt ) . '" ' . selected( $value, $opt, false ) . '>' . esc_html( $text ) . '</option>';
							}
							echo '</select>';
							break;
						case 'checks':
							echo '<fieldset><legend>' . esc_html( $def[0] ) . '</legend>';
							foreach ( $def[2] as $opt => $text ) {
								$cid = $id . '-' . strtolower( $opt );
								echo '<span class="ariseo-check ariseo-check--inline"><input type="checkbox" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $opt ) . '" ' . checked( in_array( $opt, (array) $value, true ), true, false ) . ' /> <label for="' . esc_attr( $cid ) . '">' . esc_html( $text ) . '</label></span>';
							}
							echo '</fieldset>';
							break;
						case 'lines':
							echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label><textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="5" class="widefat">' . esc_textarea( (string) $value ) . '</textarea>';
							break;
						default:
							$types = array(
								'url'      => 'url',
								'datetime' => 'datetime-local',
								'date'     => 'date',
								'number'   => 'text',
								'minutes'  => 'number',
							);
							$input = isset( $types[ $def[1] ] ) ? $types[ $def[1] ] : 'text';
							$extra = 'number' === $def[1] ? ' inputmode="decimal"' : ( 'minutes' === $def[1] ? ' min="0" step="1"' : '' );
							if ( in_array( $def[1], array( 'currency', 'country' ), true ) ) {
								$extra .= ' maxlength="' . ( 'currency' === $def[1] ? 3 : 2 ) . '" autocapitalize="characters"';
								if ( 'currency' === $def[1] && '' === (string) $value && '' !== AriSEO_Rich::default_currency() ) {
									$extra .= ' placeholder="' . esc_attr( AriSEO_Rich::default_currency() ) . '"';
								}
							}
							echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label><input type="' . esc_attr( $input ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="widefat"' . $extra . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built above from fixed strings and esc_attr().
					}
					echo '</div>';
				}
				?>
				</div>
				<?php if ( 'JobPosting' === $type ) : ?>
					<p class="description"><?php esc_html_e( 'The post text is the job description, and the publish date is when it was posted.', 'ariseo' ); ?></p>
				<?php elseif ( 'Recipe' === $type ) : ?>
					<p class="description"><?php esc_html_e( 'The featured image is the photo of the dish.', 'ariseo' ); ?></p>
				<?php endif; ?>
			</fieldset>
			<?php
		}
		echo '</div>';
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['ariseo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ariseo_nonce'] ) ), 'ariseo_save_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! AriSEO_Roles::can_edit_seo( $post_id ) ) {
			return;
		}
		$data = isset( $_POST['ariseo'] ) && is_array( $_POST['ariseo'] ) ? wp_unslash( $_POST['ariseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised in AriSEO_Meta::sanitize().
		foreach ( array( 'title', 'desc', 'focus', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_desc', 'og_image_id', 'schema', 'bc_title', 'primary_term', 'score' ) as $field ) {
			$value = isset( $data[ $field ] ) ? $data[ $field ] : '';
			if ( 'score' === $field ) {
				$value = '' === $value ? '' : min( 100, max( 1, absint( $value ) ) );
			}
			AriSEO_Meta::save_post_field( $post_id, $field, $value );
		}
		// Related keyphrases, without repeats of the focus keyphrase.
		$more = AriSEO_Meta::sanitize_phrases( isset( $data['focus_more'] ) ? $data['focus_more'] : '', AriSEO_Meta::post( $post_id, 'focus' ) );
		AriSEO_Meta::save_post_field( $post_id, 'focus_more', $more );
		// The fields of the rich type that now applies (its own choice, else the post type's default).
		$rich = AriSEO_Rich::type_for( get_post( $post_id ) );
		if ( $rich && isset( $_POST['ariseo_rich'][ $rich ] ) && is_array( $_POST['ariseo_rich'][ $rich ] ) ) {
			AriSEO_Rich::save( $post_id, $rich, wp_unslash( $_POST['ariseo_rich'][ $rich ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in AriSEO_Rich::sanitize().
		}
	}

	/**
	 * AJAX: other posts that use the same focus keyphrase.
	 */
	public static function ajax_keyword() {
		check_ajax_referer( 'ariseo_kw_check', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( null, 403 );
		}
		$kw = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		if ( '' === $kw ) {
			wp_send_json_success( array() );
		}
		$query = new WP_Query(
			array(
				'post_type'              => array_keys( AriSEO_Options::post_types() ),
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 21, // One extra, as this post itself is skipped below.
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'fields'                 => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin lookup.
				'meta_query'             => array(
					array(
						'key'     => '_ariseo_focus',
						'value'   => $kw,
						'compare' => '=',
					),
				),
			)
		);
		// A Duplicate Post copy and its original share a keyphrase by design.
		$related = array( (int) $post_id, (int) get_post_meta( $post_id, '_dp_original', true ) );
		$out     = array();
		foreach ( $query->posts as $id ) {
			if ( in_array( (int) $id, $related, true ) || (int) get_post_meta( $id, '_dp_original', true ) === $post_id ) {
				continue;
			}
			// Only mention posts this user may already see.
			if ( ! current_user_can( 'edit_post', $id ) && ! ( 'publish' === get_post_status( $id ) && current_user_can( 'read_post', $id ) ) ) {
				continue;
			}
			$out[] = array(
				'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' ),
				'edit'  => current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '',
			);
		}
		wp_send_json_success( $out );
	}
}
