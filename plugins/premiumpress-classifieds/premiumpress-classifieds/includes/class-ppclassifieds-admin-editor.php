<?php
/**
 * The listing editor in the PremiumPress theme's style: six steps (Basics,
 * Photos, Details, Location, Contact, Review), a completeness panel and the
 * Featured / Status / Author / Expires toolbar. It replaces WordPress's block
 * editor for listings (a link with ?ppd_wp=1 still opens that one).
 *
 * Saving goes through wp_insert_post() / wp_update_post(), so the plugin's own
 * save_post handlers (PPClassifieds_Meta::save, PPClassifieds_Lifecycle::save_box)
 * clean and store every field exactly as they do from the block editor; the
 * form uses their field names and nonces.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPClassifieds_Admin_Editor {

	const PAGE   = 'ppclassifieds-edit';
	const A_SAVE = 'ppclassifieds_save_listing';
	const MAX_IMAGES = 30;
	const MAX_TAGS   = 20;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 7 );
		add_action( 'load-post.php', array( $this, 'redirect_core' ) );
		add_action( 'load-post-new.php', array( $this, 'redirect_core' ) );
		add_action( 'admin_post_' . self::A_SAVE, array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'get_edit_post_link', array( $this, 'edit_link' ), 10, 2 );
	}

	public static function is_editor(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
		return is_admin() && isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	public static function url( int $id = 0, array $args = array() ): string {
		return PPClassifieds_Admin_UI::url( self::PAGE, array_merge( $id ? array( 'id' => $id ) : array(), $args ) );
	}

	/** WordPress's own editor for this listing (the escape hatch). */
	public static function core_url( int $id = 0 ): string {
		return $id
			? admin_url( 'post.php?post=' . $id . '&action=edit&ppd_wp=1' )
			: admin_url( 'post-new.php?post_type=' . PPClassifieds_Post_Types::TYPE . '&ppd_wp=1' );
	}

	public function menu(): void {
		$hook = add_submenu_page( PPClassifieds_Admin_UI::parent(), sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Edit %s', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ), '', 'edit_posts', self::PAGE, array( $this, 'render' ) );
		// Hidden from the menu only after WordPress has checked access (admin_head).
		add_action(
			'admin_head',
			static function () {
				remove_submenu_page( PPClassifieds_Admin_UI::parent(), self::PAGE );
			}
		);
		if ( $hook ) {
			add_action(
				'load-' . $hook,
				static function () {
					global $title;
					$title = sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Edit %s', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin page title WordPress lost.
				}
			);
		}
	}

	/** Every Edit link for a listing opens this editor. */
	public function edit_link( $link, $post_id ) {
		if ( PPClassifieds_Post_Types::TYPE !== get_post_type( (int) $post_id ) || false !== strpos( (string) $link, 'ppd_wp=1' ) ) {
			return $link;
		}
		return self::url( (int) $post_id );
	}

	/** WordPress's block editor for a listing goes to ours, unless asked for by name. */
	public function redirect_core(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choosing which screen to show.
		if ( isset( $_GET['ppd_wp'] ) ) {
			return;
		}
		global $pagenow;
		if ( 'post-new.php' === $pagenow ) {
			$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
			if ( PPClassifieds_Post_Types::TYPE === $type ) {
				wp_safe_redirect( self::url( 0, array( 'new' => 1 ) ) );
				exit;
			}
			return;
		}
		$id     = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable
		if ( $id && 'edit' === $action && PPClassifieds_Post_Types::TYPE === get_post_type( $id ) ) {
			wp_safe_redirect( self::url( $id ) );
			exit;
		}
	}

	public function assets(): void {
		if ( ! self::is_editor() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'ppclassifieds-admin-editor', PPCLASSIFIEDS_URL . 'assets/js/admin-editor.js', array( 'jquery' ), PPCLASSIFIEDS_VERSION, true );
		$p = PPClassifieds_Profiles::current();
		wp_localize_script(
			'ppclassifieds-admin-editor',
			'ppdEditor',
			array(
				'max'       => self::MAX_IMAGES,
				'pick'      => __( 'Choose photos', 'premiumpress-classifieds' ),
				'use'       => sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Add to %s', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ),
				'main'      => __( 'Main photo', 'premiumpress-classifieds' ),
				'remove'    => __( 'Remove photo', 'premiumpress-classifieds' ),
				'left'      => __( 'Move earlier', 'premiumpress-classifieds' ),
				'right'     => __( 'Move later', 'premiumpress-classifieds' ),
				'onePhoto'  => __( '1 photo', 'premiumpress-classifieds' ),
				/* translators: %d: number of photos */
				'nPhotos'   => __( '%d photos', 'premiumpress-classifieds' ),
				'complete'  => __( 'Complete', 'premiumpress-classifieds' ),
				'attention' => __( 'Needs attention', 'premiumpress-classifieds' ),
				'nothing'   => __( 'Nothing added yet', 'premiumpress-classifieds' ),
				'progress'  => __( 'In progress', 'premiumpress-classifieds' ),
				'leave'     => __( 'You have changes that are not saved yet.', 'premiumpress-classifieds' ),
				'trash'     => sprintf( /* translators: %s: singular item name, lowercase */ __( 'Move this %s to the trash?', 'premiumpress-classifieds' ), mb_strtolower( (string) $p['singular'] ) ),
			)
		);
	}

	/* ===== Screen ===== */

	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which listing to show; access is checked.
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$saved = isset( $_GET['saved'] );
		$err   = isset( $_GET['ppd_err'] ) ? sanitize_key( wp_unslash( $_GET['ppd_err'] ) ) : '';
		$skip  = isset( $_GET['ppd_skip'] ) ? absint( $_GET['ppd_skip'] ) : 0;
		$step  = isset( $_GET['step'] ) ? max( 1, min( 6, absint( $_GET['step'] ) ) ) : 1;
		// phpcs:enable
		$type = get_post_type_object( PPClassifieds_Post_Types::TYPE );
		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || PPClassifieds_Post_Types::TYPE !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				wp_die( esc_html__( 'You are not allowed to edit that.', 'premiumpress-classifieds' ), '', array( 'response' => 403 ) );
			}
		} else {
			if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-classifieds' ), '', array( 'response' => 403 ) );
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			$post = get_default_post_to_edit( PPClassifieds_Post_Types::TYPE, false );
		}
		$p   = PPClassifieds_Profiles::current();
		$one = mb_strtolower( (string) $p['singular'] );
		/* translators: %s: singular item name, lowercase */
		$title = $id ? sprintf( __( 'Edit %s', 'premiumpress-classifieds' ), $one ) : sprintf( __( 'Add %s', 'premiumpress-classifieds' ), $one );
		/* translators: %s: singular item name, lowercase */
		PPClassifieds_Admin_UI::open( 'listings', $title, $id ? (string) get_the_title( $post ) : sprintf( __( 'Create a new %s.', 'premiumpress-classifieds' ), $one ) );
		PPClassifieds_Admin_UI::crumb();

		if ( $saved ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Saved.', 'premiumpress-classifieds' ) . ( 'publish' === $post->post_status ? ' <a href="' . esc_url( (string) get_permalink( $post ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View it', 'premiumpress-classifieds' ) . '</a>' : '' ) . '</div>';
		}
		if ( $skip ) {
			/* translators: %d: number of photos */
			echo '<div class="ppd-a-note ppd-a-note--warn">' . esc_html( sprintf( /* translators: 1: number, 2: singular item name, lowercase */ _n( '%1$d photo already belongs to another %2$s, so it stays there. Upload a copy to use it here too.', '%1$d photos already belong to another %2$s, so they stay there. Upload a copy to use them here too.', $skip, 'premiumpress-classifieds' ), $skip, PPClassifieds_Profiles::one() ) ) . '</div>';
		}
		if ( 'title' === $err ) {
			echo '<div class="ppd-a-note ppd-a-note--warn">' . esc_html__( 'Give it a title first.', 'premiumpress-classifieds' ) . '</div>';
		} elseif ( 'failed' === $err ) {
			echo '<div class="ppd-a-note ppd-a-note--warn">' . esc_html__( 'That could not be saved. Please try again.', 'premiumpress-classifieds' ) . '</div>';
		}

		$hours   = PPClassifieds_Profiles::has_section( 'hours' );
		$contact = PPClassifieds_Profiles::has_section( 'contact' );
		$loc     = PPClassifieds_Profiles::has_section( 'location' );
		$steps   = array(
			1 => array( 'basics', __( 'Basics', 'premiumpress-classifieds' ), __( 'Name and description', 'premiumpress-classifieds' ) ),
			2 => array( 'photos', __( 'Photos', 'premiumpress-classifieds' ), __( 'Pictures', 'premiumpress-classifieds' ) ),
			3 => array( 'details', __( 'Details', 'premiumpress-classifieds' ), __( 'Category and more', 'premiumpress-classifieds' ) ),
			4 => array( 'location', __( 'Location', 'premiumpress-classifieds' ), __( 'Where to find it', 'premiumpress-classifieds' ) ),
			5 => array( 'contact', __( 'Contact', 'premiumpress-classifieds' ), __( 'Phone, website, email', 'premiumpress-classifieds' ) ),
			6 => array( 'review', __( 'Review', 'premiumpress-classifieds' ), __( 'Check and save', 'premiumpress-classifieds' ) ),
		);
		if ( ! $loc ) {
			unset( $steps[4] );
		}
		if ( ! $contact ) {
			unset( $steps[5] );
		}
		$order = array_keys( $steps );
		if ( ! in_array( $step, $order, true ) ) {
			$step = 1;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-ed" data-ppd-editor data-step="' . esc_attr( (string) $step ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::A_SAVE ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="step" value="' . esc_attr( (string) $step ) . '" data-ppd-stepin>';
		wp_nonce_field( self::A_SAVE . '_' . $id );
		wp_nonce_field( PPClassifieds_Meta::NONCE, PPClassifieds_Meta::NONCE, false );
		wp_nonce_field( PPClassifieds_Lifecycle::NONCE, PPClassifieds_Lifecycle::NONCE, false );

		self::toolbar( $post );

		// The step bar.
		echo '<nav class="ppd-a-card ppd-ed-steps" aria-label="' . esc_attr__( 'Steps', 'premiumpress-classifieds' ) . '">';
		$n = 0;
		foreach ( $steps as $num => $s ) {
			++$n;
			echo '<button type="button" class="ppd-ed-step" data-ppd-goto="' . esc_attr( (string) $num ) . '"><span class="ppd-ed-num">' . esc_html( (string) $n ) . '</span><span class="ppd-ed-steptext"><strong>' . esc_html( $s[1] ) . '</strong><small data-ppd-sub="' . esc_attr( $s[2] ) . '">' . esc_html( $s[2] ) . '</small></span></button>';
		}
		echo '</nav>';

		echo '<div class="ppd-a-grid ppd-ed-grid"><div class="ppd-a-col-main">';

		// 1. Basics.
		self::panel_open( 1, 'comment', sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'About your %s', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ), __( 'Give it a clear name and say what makes it stand out.', 'premiumpress-classifieds' ) );
		echo '<label class="ppd-ed-label" for="ppd-ed-title">' . esc_html__( 'Title', 'premiumpress-classifieds' ) . ' <span class="ppd-ed-req">*</span></label><input type="text" id="ppd-ed-title" class="ppd-ed-input ppd-ed-input--big" name="ppd_title" value="' . esc_attr( 'auto-draft' === $post->post_status ? '' : $post->post_title ) . '" maxlength="200" required data-ppd-check="title">';
		echo '<label class="ppd-ed-label" for="ppd_content">' . esc_html__( 'Description', 'premiumpress-classifieds' ) . '</label><div class="ppd-ed-editor" data-ppd-check="content">';
		wp_editor(
			(string) $post->post_content,
			'ppd_content',
			array(
				'textarea_name' => 'ppd_content',
				'media_buttons' => false,
				'teeny'         => true,
				'textarea_rows' => 10,
				'editor_height' => 220,
				'quicktags'     => array( 'buttons' => 'strong,em,ul,ol,li,link' ),
				'tinymce'       => array(
					'toolbar1'      => 'bold,italic,bullist,numlist,link,unlink',
					'content_style' => 'body{font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;font-size:14px;line-height:1.6;color:#111827;}',
				),
			)
		);
		echo '</div>';
		self::panel_close( 1, $order );

		// 2. Photos.
		$imgs = $id ? PPClassifieds_Listing::image_ids( $id ) : array();
		self::panel_open( 2, 'image', __( 'Photos', 'premiumpress-classifieds' ), __( 'Your first photo is the main photo, shown on cards and at the top of your page.', 'premiumpress-classifieds' ), '<span class="ppd-ed-badge" data-ppd-photocount></span>' );
		echo '<input type="hidden" name="ppd_images" value="' . esc_attr( implode( ',', $imgs ) ) . '" data-ppd-images>';
		echo '<div class="ppd-ed-drop"><span class="ppd-ed-drop-ic">';
		PPClassifieds_Admin_UI::e_icon( 'upload', 26 );
		echo '</span><strong>' . esc_html__( 'Add photos from your Media Library or upload new ones', 'premiumpress-classifieds' ) . '</strong><button type="button" class="ppd-a-btn ppd-ed-btn-outline" data-ppd-addphotos>' . esc_html__( 'Add photos', 'premiumpress-classifieds' ) . '</button></div>';
		echo '<div class="ppd-ed-photos" data-ppd-photos>';
		foreach ( $imgs as $i => $aid ) {
			$src = wp_get_attachment_image_url( $aid, 'medium' );
			if ( $src ) {
				echo '<figure class="ppd-ed-photo" data-id="' . esc_attr( (string) $aid ) . '"><img src="' . esc_url( $src ) . '" alt=""></figure>';
			}
		}
		echo '</div>';
		self::panel_close( 2, $order );

		// 3. Details.
		self::panel_open( 3, 'sliders', $hours ? __( 'Category and hours', 'premiumpress-classifieds' ) : __( 'Category', 'premiumpress-classifieds' ), __( 'Pick where it is filed, so people find it.', 'premiumpress-classifieds' ) );
		$cats = wp_get_object_terms( (int) $id, PPClassifieds_Post_Types::TAX_CATEGORY, array( 'fields' => 'ids' ) );
		$cats = $id && is_array( $cats ) ? array_map( 'intval', $cats ) : array();
		echo '<fieldset class="ppd-ed-cats" data-ppd-check="cats"><legend class="ppd-ed-label">' . esc_html__( 'Categories', 'premiumpress-classifieds' ) . '</legend><div class="ppd-ed-catlist">';
		$terms = get_terms(
			array(
				'taxonomy'   => PPClassifieds_Post_Types::TAX_CATEGORY,
				'hide_empty' => false,
				'number'     => 300,
				'orderby'    => 'name',
			)
		);
		if ( is_array( $terms ) && $terms ) {
			foreach ( $terms as $t ) {
				echo '<label class="ppd-ed-chip"><input type="checkbox" name="ppd_cats[]" value="' . esc_attr( (string) $t->term_id ) . '"' . checked( in_array( (int) $t->term_id, $cats, true ), true, false ) . ' data-ppd-cat> <span>' . esc_html( $t->name ) . '</span></label>';
			}
		} else {
			echo '<p class="ppd-a-muted">' . esc_html__( 'No categories yet.', 'premiumpress-classifieds' ) . ' <a href="' . esc_url( PPClassifieds_Admin_UI::url( PPClassifieds_Admin_UI::TAXONOMIES ) ) . '">' . esc_html__( 'Add some', 'premiumpress-classifieds' ) . '</a></p>';
		}
		echo '</div></fieldset>';
		if ( $hours ) {
			echo '<div class="ppd-ed-sub"><span class="ppd-ed-label">' . esc_html__( 'Opening hours', 'premiumpress-classifieds' ) . '</span>';
			( new PPClassifieds_Meta() )->box_hours( $post );
			echo '</div>';
		}
		echo '</section>';
		if ( PPClassifieds_Profiles::fields() ) {
			echo '<section class="ppd-a-card ppd-ed-card" data-ppd-panel="3"><div class="ppd-ed-cardhead"><span class="ppd-ed-cardic">';
			PPClassifieds_Admin_UI::e_icon( 'info', 26 );
			echo '</span><div><h2>' . esc_html__( 'More details', 'premiumpress-classifieds' ) . '</h2><p>' . esc_html__( 'Answer the questions visitors ask about it.', 'premiumpress-classifieds' ) . ' <a href="' . esc_url( PPClassifieds_Admin_UI::url( PPClassifieds_Fields::PAGE ) ) . '">' . esc_html__( 'Change these fields', 'premiumpress-classifieds' ) . '</a></p></div></div><div class="ppd-ed-details">';
			( new PPClassifieds_Meta() )->box_details( $post );
			echo '</div></section>';
		}
		self::panel_close( 3, $order, false );

		// 4. Location.
		if ( $loc ) {
			self::panel_open( 4, 'map', __( 'Find your location', 'premiumpress-classifieds' ), PPClassifieds_Map::enabled() ? __( 'Click the map or drag the pin to set the exact spot.', 'premiumpress-classifieds' ) : __( 'Maps are switched off in Settings, so enter the map position by hand if you have it.', 'premiumpress-classifieds' ) );
			echo '<div id="ppd-location" class="ppd-ed-map"><div class="inside"></div></div><div class="ppd-ed-two">';
			foreach ( array( 'lat' => __( 'Latitude', 'premiumpress-classifieds' ), 'lng' => __( 'Longitude', 'premiumpress-classifieds' ) ) as $k => $label ) {
				echo '<label class="ppd-ed-f"><span class="ppd-ed-label">' . esc_html( $label ) . '</span><input type="text" inputmode="decimal" class="ppd-ed-input" id="ppd-' . esc_attr( $k ) . '" name="ppd[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) get_post_meta( (int) $id, $k, true ) ) . '" data-ppd-check="pin"></label>';
			}
			echo '</div>';
			if ( PPClassifieds_Map::enabled() ) {
				echo '<p class="ppd-ed-tip">';
				PPClassifieds_Admin_UI::e_icon( 'move', 18 );
				echo ' ' . esc_html__( 'Drag the pin to adjust the position. The latitude and longitude update automatically.', 'premiumpress-classifieds' ) . '</p>';
			}
			echo '</section><section class="ppd-a-card ppd-ed-card" data-ppd-panel="4"><div class="ppd-ed-cardhead"><span class="ppd-ed-cardic">';
			PPClassifieds_Admin_UI::e_icon( 'building', 26 );
			echo '</span><div><h2>' . esc_html__( 'Address details', 'premiumpress-classifieds' ) . '</h2><p>' . esc_html__( 'Check the details before you continue.', 'premiumpress-classifieds' ) . '</p></div></div><div class="ppd-ed-addr">';
			foreach ( PPClassifieds_Meta::location_fields() as $k => $def ) {
				echo '<label class="ppd-ed-f ppd-ed-f--' . esc_attr( $k ) . '"><span class="ppd-ed-label">' . esc_html( $def[0] ) . '</span><input type="' . esc_attr( $def[1] ) . '" class="ppd-ed-input" id="ppd-' . esc_attr( $k ) . '" name="ppd[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) get_post_meta( (int) $id, $k, true ) ) . '" placeholder="' . esc_attr( $def[2] ) . '" data-ppd-check="addr"></label>';
			}
			$places = get_terms(
				array(
					'taxonomy'   => PPClassifieds_Post_Types::TAX_LOCATION,
					'hide_empty' => false,
					'number'     => 500,
					'orderby'    => 'name',
				)
			);
			if ( is_array( $places ) && $places ) {
				$now = wp_get_object_terms( (int) $id, PPClassifieds_Post_Types::TAX_LOCATION, array( 'fields' => 'ids' ) );
				$now = $id && is_array( $now ) && $now ? (int) $now[0] : 0;
				echo '<label class="ppd-ed-f"><span class="ppd-ed-label">' . esc_html__( 'Area people browse by', 'premiumpress-classifieds' ) . '</span><select class="ppd-ed-input" name="ppd_place"><option value="0">' . esc_html__( '— None —', 'premiumpress-classifieds' ) . '</option>';
				foreach ( $places as $t ) {
					echo '<option value="' . esc_attr( (string) $t->term_id ) . '"' . selected( $now, (int) $t->term_id, false ) . '>' . esc_html( $t->name ) . '</option>';
				}
				echo '</select></label>';
			}
			echo '</div>';
			self::panel_close( 4, $order );
		}

		// 5. Contact.
		if ( $contact ) {
			self::panel_open( 5, 'phone', __( 'Contact details', 'premiumpress-classifieds' ), __( 'How visitors can reach you.', 'premiumpress-classifieds' ) );
			echo '<div class="ppd-ed-two">';
			foreach ( PPClassifieds_Meta::contact_fields() as $k => $def ) {
				echo '<label class="ppd-ed-f' . ( 'email' === $k ? ' ppd-ed-f--wide' : '' ) . '"><span class="ppd-ed-label">' . esc_html( $def[0] ) . '</span><input type="' . esc_attr( $def[1] ) . '" class="ppd-ed-input" id="ppd-' . esc_attr( $k ) . '" name="ppd[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) get_post_meta( (int) $id, $k, true ) ) . '" placeholder="' . esc_attr( '' !== $def[2] ? $def[2] : ( 'email' === $k ? __( 'Leave empty to hide the Email button', 'premiumpress-classifieds' ) : '' ) ) . '" data-ppd-check="contact"></label>';
			}
			echo '</div><p class="ppd-ed-tip">';
			PPClassifieds_Admin_UI::e_icon( 'info', 18 );
			echo ' ' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Shown as buttons on the %s page. Leave any of them empty to hide its button.', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ) ) . '</p>';
			self::panel_close( 5, $order );
		}

		// 6. Review.
		self::panel_open( 6, 'checkc', __( 'Before you save', 'premiumpress-classifieds' ), __( 'Check the details.', 'premiumpress-classifieds' ) );
		echo '<ul class="ppd-ed-review">';
		$rows = array(
			array( 1, 'file', __( 'Basics', 'premiumpress-classifieds' ) ),
			array( 2, 'image', __( 'Photos', 'premiumpress-classifieds' ) ),
			array( 3, 'person', __( 'Details', 'premiumpress-classifieds' ) ),
			array( 4, 'map', __( 'Location', 'premiumpress-classifieds' ) ),
			array( 5, 'card', __( 'Contact', 'premiumpress-classifieds' ) ),
		);
		foreach ( $rows as $r ) {
			if ( ! isset( $steps[ $r[0] ] ) ) {
				continue;
			}
			echo '<li data-ppd-review="' . esc_attr( (string) $r[0] ) . '"><span class="ppd-ed-review-ic">';
			PPClassifieds_Admin_UI::e_icon( $r[1], 20 );
			echo '</span><span class="ppd-ed-mark"></span><strong>' . esc_html( $r[2] ) . '</strong><span class="ppd-ed-state"></span><button type="button" class="ppd-ed-edit" data-ppd-goto="' . esc_attr( (string) $r[0] ) . '">' . esc_html__( 'Edit', 'premiumpress-classifieds' ) . '</button></li>';
		}
		echo '</ul>';
		self::panel_close( 6, $order );

		echo '</div><div class="ppd-a-col-side">';
		self::side( $post );
		echo '</div></div></form>';
		PPClassifieds_Admin_UI::close();
	}

	/** Back button, Featured, Status, Author, Expires. */
	private static function toolbar( WP_Post $post ): void {
		$id   = (int) $post->ID;
		$type = get_post_type_object( PPClassifieds_Post_Types::TYPE );
		echo '<div class="ppd-ed-bar"><a class="ppd-a-btn" href="' . esc_url( PPClassifieds_Admin_UI::url( PPClassifieds_Admin_UI::LISTINGS ) ) . '">';
		PPClassifieds_Admin_UI::e_icon( 'back', 16 );
		/* translators: %s: plural item name, lowercase */
		echo ' ' . esc_html( sprintf( __( 'Back to %s', 'premiumpress-classifieds' ), mb_strtolower( (string) PPClassifieds_Profiles::current()['plural'] ) ) ) . '</a><div class="ppd-ed-chips">';
		$site = current_user_can( 'edit_others_posts' ); // Featured and expiry are the site's decision.
		if ( $site ) {
		echo '<label class="ppd-ed-chipbox ppd-a-switch"><strong>' . esc_html__( 'Featured', 'premiumpress-classifieds' ) . '</strong><input type="checkbox" name="ppd_featured" value="1"' . checked( $id && PPClassifieds_Lifecycle::is_featured( $id ), true, false ) . '><span class="ppd-a-switch-ui" aria-hidden="true"></span></label>';
		}
		$status = 'auto-draft' === $post->post_status ? ( $type && current_user_can( $type->cap->publish_posts ) ? 'publish' : 'pending' ) : $post->post_status;
		$opts   = array(
			'publish' => __( 'Published (approved)', 'premiumpress-classifieds' ),
			'pending' => __( 'Waiting for approval', 'premiumpress-classifieds' ),
			'draft'   => __( 'Draft', 'premiumpress-classifieds' ),
		);
		if ( ! $type || ! current_user_can( $type->cap->publish_posts ) ) {
			unset( $opts['publish'] );
		}
		echo '<label class="ppd-ed-chipbox"><strong>' . esc_html__( 'Status', 'premiumpress-classifieds' ) . '</strong><select name="ppd_status">';
		foreach ( $opts as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		if ( $type && current_user_can( $type->cap->edit_others_posts ) ) {
			echo '<label class="ppd-ed-chipbox"><strong>' . esc_html__( 'Author', 'premiumpress-classifieds' ) . '</strong>';
			wp_dropdown_users(
				array(
					'name'     => 'ppd_author',
					'selected' => $id ? (int) $post->post_author : get_current_user_id(),
					'number'   => 200,
				)
			);
			echo '</label>';
		}
		$exp = $id ? PPClassifieds_Lifecycle::expires( $id ) : 0;
		if ( $site ) {
		echo '<label class="ppd-ed-chipbox"><strong>' . esc_html__( 'Expires', 'premiumpress-classifieds' ) . '</strong><input type="date" name="ppd_expires" value="' . esc_attr( $exp ? wp_date( 'Y-m-d', $exp ) : '' ) . '" aria-label="' . esc_attr__( 'Expires on (empty = never)', 'premiumpress-classifieds' ) . '"></label>';
		}
		echo '</div></div>';
	}

	private static function panel_open( int $num, string $icon, string $title, string $sub, string $extra = '' ): void {
		echo '<section class="ppd-a-card ppd-ed-card" data-ppd-panel="' . esc_attr( (string) $num ) . '"><div class="ppd-ed-cardhead"><span class="ppd-ed-cardic">';
		PPClassifieds_Admin_UI::e_icon( $icon, 26 );
		echo '</span><div><h2>' . esc_html( $title ) . ' ' . wp_kses_post( $extra ) . '</h2><p>' . esc_html( $sub ) . '</p></div></div>';
	}

	/**
	 * Close a panel's card, then its Back / Continue row.
	 *
	 * @param array<int, int> $order
	 */
	private static function panel_close( int $num, array $order, bool $close_card = true ): void {
		if ( $close_card ) {
			echo '</section>';
		}
		$i    = array_search( $num, $order, true );
		$prev = false !== $i && $i > 0 ? $order[ $i - 1 ] : 0;
		$next = false !== $i && $i < count( $order ) - 1 ? $order[ $i + 1 ] : 0;
		$names = array(
			2 => __( 'Photos', 'premiumpress-classifieds' ),
			3 => __( 'Details', 'premiumpress-classifieds' ),
			4 => __( 'Location', 'premiumpress-classifieds' ),
			5 => __( 'Contact', 'premiumpress-classifieds' ),
			6 => __( 'Review', 'premiumpress-classifieds' ),
		);
		echo '<div class="ppd-ed-nav" data-ppd-panel="' . esc_attr( (string) $num ) . '">';
		if ( $prev ) {
			echo '<button type="button" class="ppd-a-btn" data-ppd-goto="' . esc_attr( (string) $prev ) . '">' . esc_html__( 'Back', 'premiumpress-classifieds' ) . '</button>';
		}
		echo '<span class="ppd-a-push"></span>';
		if ( $next ) {
			/* translators: %s: next step name */
			echo '<button type="button" class="ppd-a-btn ppd-a-btn--primary ppd-ed-next" data-ppd-goto="' . esc_attr( (string) $next ) . '">' . esc_html( sprintf( __( 'Continue to %s', 'premiumpress-classifieds' ), $names[ $next ] ?? '' ) ) . ' ';
			PPClassifieds_Admin_UI::e_icon( 'arrow', 16 );
			echo '</button>';
		} else {
			echo '<button type="submit" class="ppd-a-btn ppd-a-btn--primary ppd-ed-next">' . esc_html__( 'Save changes', 'premiumpress-classifieds' ) . '</button>';
		}
		echo '</div>';
	}

	/** Completeness, Save, Preview, Trash; Slug and Tags. */
	private static function side( WP_Post $post ): void {
		$id = (int) $post->ID;
		echo '<section class="ppd-a-card ppd-a-pad ppd-ed-side"><div class="ppd-ed-ring"><svg viewBox="0 0 36 36" aria-hidden="true" focusable="false"><circle cx="18" cy="18" r="15.5" class="ppd-ed-ring-bg"/><circle cx="18" cy="18" r="15.5" class="ppd-ed-ring-fg" data-ppd-ring pathLength="100" stroke-dasharray="0 100"/></svg><b data-ppd-pct>0%</b></div>';
		echo '<div class="ppd-ed-ringcopy"><strong>' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Your %s', 'premiumpress-classifieds' ), PPClassifieds_Profiles::one() ) ) . '</strong><span>' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Complete %s get more views.', 'premiumpress-classifieds' ), PPClassifieds_Profiles::many() ) ) . '</span></div>';
		echo '<ul class="ppd-ed-checks">';
		$checks = array(
			'basics'   => __( 'Name and description', 'premiumpress-classifieds' ),
			'photo'    => __( 'At least one photo', 'premiumpress-classifieds' ),
			'details'  => __( 'Category and details', 'premiumpress-classifieds' ),
			'location' => __( 'Your address on the map', 'premiumpress-classifieds' ),
			'contact'  => __( 'A way to contact you', 'premiumpress-classifieds' ),
		);
		if ( ! PPClassifieds_Profiles::has_section( 'location' ) ) {
			unset( $checks['location'] );
		}
		if ( ! PPClassifieds_Profiles::has_section( 'contact' ) ) {
			unset( $checks['contact'] );
		}
		foreach ( $checks as $k => $label ) {
			echo '<li data-ppd-checkrow="' . esc_attr( $k ) . '"><span class="ppd-ed-tick"></span>' . esc_html( $label ) . '</li>';
		}
		echo '</ul><button type="submit" class="ppd-ed-save">' . esc_html__( 'Save changes', 'premiumpress-classifieds' ) . '</button><div class="ppd-ed-sidebtns">';
		if ( $id ) {
			$preview = 'publish' === $post->post_status ? (string) get_permalink( $id ) : (string) get_preview_post_link( $id );
			echo '<a class="ppd-a-btn ppd-ed-preview" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview', 'premiumpress-classifieds' ) . '</a>';
			if ( current_user_can( 'delete_post', $id ) ) {
				echo '<a class="ppd-a-iconbtn ppd-ed-trash" data-ppd-trash href="' . esc_url( PPClassifieds_Admin_Listings::one_url( $id, 'trash' ) ) . '" title="' . esc_attr__( 'Move to trash', 'premiumpress-classifieds' ) . '" aria-label="' . esc_attr__( 'Move to trash', 'premiumpress-classifieds' ) . '">';
				PPClassifieds_Admin_UI::e_icon( 'trash', 18 );
				echo '</a>';
			}
		} else {
			echo '<span class="ppd-a-btn ppd-ed-preview is-off" aria-disabled="true">' . esc_html__( 'Preview after saving', 'premiumpress-classifieds' ) . '</span>';
		}
		echo '</div></section>';

		$tags = $id ? wp_get_object_terms( $id, PPClassifieds_Post_Types::TAX_TAG, array( 'fields' => 'names' ) ) : array();
		$tags = is_array( $tags ) ? $tags : array();
		echo '<section class="ppd-a-card ppd-a-pad ppd-ed-side2"><label class="ppd-ed-label" for="ppd-ed-slug">' . esc_html__( 'Slug', 'premiumpress-classifieds' ) . '</label><input type="text" id="ppd-ed-slug" class="ppd-ed-input" name="ppd_slug" value="' . esc_attr( $id ? (string) $post->post_name : '' ) . '" placeholder="' . esc_attr__( 'Made from the title', 'premiumpress-classifieds' ) . '">';
		echo '<label class="ppd-ed-label" for="ppd-ed-tagin">' . esc_html__( 'Tags', 'premiumpress-classifieds' ) . '</label><div class="ppd-ed-tags" data-ppd-tags><input type="hidden" name="ppd_tags" value="' . esc_attr( implode( ',', $tags ) ) . '" data-ppd-tagsval><input type="text" id="ppd-ed-tagin" class="ppd-ed-input" placeholder="' . esc_attr__( 'Add a tag…', 'premiumpress-classifieds' ) . '" data-ppd-tagin maxlength="50"></div><p class="ppd-a-muted">' . esc_html__( 'Press Enter to add. Helps it show up in more searches.', 'premiumpress-classifieds' ) . '</p></section>';
	}

	/* ===== Saving ===== */

	public function save(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( self::A_SAVE . '_' . $id );
		$type = get_post_type_object( PPClassifieds_Post_Types::TYPE );
		if ( ! $type || ( $id && ( PPClassifieds_Post_Types::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) ) || ( ! $id && ! current_user_can( $type->cap->create_posts ) ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-classifieds' ), '', array( 'response' => 403 ) );
		}
		$step  = isset( $_POST['step'] ) ? max( 1, min( 6, absint( $_POST['step'] ) ) ) : 1;
		$title = isset( $_POST['ppd_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ppd_title'] ) ) : '';
		if ( '' === $title ) {
			wp_safe_redirect( self::url( $id, array( 'ppd_err' => 'title', 'step' => 1 ) + ( $id ? array() : array( 'new' => 1 ) ) ) );
			exit;
		}
		$status = isset( $_POST['ppd_status'] ) ? sanitize_key( wp_unslash( $_POST['ppd_status'] ) ) : 'draft';
		if ( ! in_array( $status, array( 'publish', 'pending', 'draft' ), true ) ) {
			$status = 'draft';
		}
		if ( 'publish' === $status && ! current_user_can( $type->cap->publish_posts ) ) {
			$status = 'pending';
		}
		$arr = array(
			'post_type'    => PPClassifieds_Post_Types::TYPE,
			'post_title'   => $title,
			'post_content' => isset( $_POST['ppd_content'] ) ? wp_kses_post( wp_unslash( $_POST['ppd_content'] ) ) : '',
			'post_status'  => $status,
		);
		$slug = isset( $_POST['ppd_slug'] ) ? sanitize_title( wp_unslash( $_POST['ppd_slug'] ) ) : '';
		if ( '' !== $slug ) {
			$arr['post_name'] = $slug;
		}
		if ( isset( $_POST['ppd_author'] ) && current_user_can( $type->cap->edit_others_posts ) ) {
			$author = absint( $_POST['ppd_author'] );
			if ( $author && get_userdata( $author ) ) {
				$arr['post_author'] = $author;
			}
		}
		if ( $id ) {
			$arr['ID'] = $id;
			$res       = wp_update_post( wp_slash( $arr ), true );
		} else {
			$res = wp_insert_post( wp_slash( $arr ), true );
		}
		if ( is_wp_error( $res ) || ! $res ) {
			wp_safe_redirect( self::url( $id, array( 'ppd_err' => 'failed', 'step' => $step ) + ( $id ? array() : array( 'new' => 1 ) ) ) );
			exit;
		}
		$id = (int) $res;

		// Categories, area and tags.
		$cats = array();
		if ( isset( $_POST['ppd_cats'] ) && is_array( $_POST['ppd_cats'] ) ) {
			foreach ( array_map( 'absint', wp_unslash( $_POST['ppd_cats'] ) ) as $cid ) {
				if ( $cid && term_exists( $cid, PPClassifieds_Post_Types::TAX_CATEGORY ) ) {
					$cats[] = $cid;
				}
			}
		}
		wp_set_object_terms( $id, $cats, PPClassifieds_Post_Types::TAX_CATEGORY );
		if ( isset( $_POST['ppd_place'] ) ) {
			$place = absint( $_POST['ppd_place'] );
			wp_set_object_terms( $id, $place && term_exists( $place, PPClassifieds_Post_Types::TAX_LOCATION ) ? array( $place ) : array(), PPClassifieds_Post_Types::TAX_LOCATION );
		}
		if ( isset( $_POST['ppd_tags'] ) ) {
			$tags = array();
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['ppd_tags'] ) ) ) as $tag ) {
				$tag = trim( mb_substr( $tag, 0, 50 ) );
				if ( '' !== $tag && ! in_array( $tag, $tags, true ) ) {
					$tags[] = $tag;
				}
			}
			wp_set_post_terms( $id, array_slice( $tags, 0, self::MAX_TAGS ), PPClassifieds_Post_Types::TAX_TAG );
		}

		// Photos: the first is the main one; the rest are attached in order.
		if ( isset( $_POST['ppd_images'] ) ) {
			$want = array();
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['ppd_images'] ) ) ) as $aid ) {
				$aid = absint( $aid );
				if ( $aid && wp_attachment_is_image( $aid ) && current_user_can( 'edit_post', $aid ) && ! in_array( $aid, $want, true ) ) {
					$want[] = $aid;
				}
			}
			$want    = array_slice( $want, 0, self::MAX_IMAGES );
			$skipped = self::set_images( $id, $want );
		}

		wp_safe_redirect( self::url( $id, array_filter( array( 'saved' => 1, 'step' => $step, 'ppd_skip' => $skipped ?? 0 ) ) ) );
		exit;
	}

	/**
	 * A photo belongs to one listing (the theme's gallery rule). Photos already
	 * attached to another listing are left with it; the count comes back so the
	 * editor can say so.
	 *
	 * @param array<int, int> $ids
	 */
	private static function set_images( int $id, array $ids ): int {
		$before  = PPClassifieds_Listing::image_ids( $id );
		$skipped = 0;
		$ids     = array_values(
			array_filter(
				$ids,
				static function ( $aid ) use ( $id, &$skipped ) {
					$parent = (int) wp_get_post_parent_id( $aid );
					$ok     = 0 === $parent || $id === $parent || PPClassifieds_Post_Types::TYPE !== get_post_type( $parent );
					$skipped += $ok ? 0 : 1;
					return $ok;
				}
			)
		);
		if ( $ids ) {
			set_post_thumbnail( $id, $ids[0] );
		} else {
			delete_post_thumbnail( $id );
		}
		foreach ( $ids as $pos => $aid ) {
			$parent = (int) wp_get_post_parent_id( $aid );
			if ( 0 === $parent || $id === $parent || PPClassifieds_Post_Types::TYPE !== get_post_type( $parent ) ) {
				wp_update_post(
					array(
						'ID'          => $aid,
						'post_parent' => $id,
						'menu_order'  => $pos,
					)
				);
			}
		}
		// Photos taken off the listing stay in the Media Library, just no longer attached.
		foreach ( array_diff( $before, $ids ) as $aid ) {
			if ( (int) wp_get_post_parent_id( $aid ) === $id ) {
				wp_update_post(
					array(
						'ID'          => $aid,
						'post_parent' => 0,
					)
				);
			}
		}
		return $skipped;
	}
}
