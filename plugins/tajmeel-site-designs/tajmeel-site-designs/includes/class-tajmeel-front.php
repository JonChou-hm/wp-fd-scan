<?php
/**
 * Front end: shows the chosen design (or an admin's private preview) on every page.
 *
 * It only adds body classes, CSS variables, the pack's fonts and stylesheets. It never writes anything.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class Tajmeel_Front {

	/** Preview parameters (administrators only). */
	const PREVIEW = 'tajmeel_preview';
	const TONE    = 'tajmeel_tone';

	/** Demo site only: the look a visitor asks to see (with TONE). */
	const LOOK = 'tajmeel_look';

	/** Demo site only: parts a visitor hides in the address (f = design fonts, p = design pictures and ornaments). */
	const HIDE = 'tajmeel_hide';

	/** Demo site only: the browser cookie that keeps a visitor's chosen look (set by the visitor's own browser, 30 days). */
	const COOKIE = 'tajmeel_demo_look';

	/**
	 * The look of this request.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/** Unicode ranges of the font subsets packs use. */
	const RANGES = array(
		'latin'     => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
		'latin-ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF',
		'arabic'    => 'U+0600-06FF,U+0750-077F,U+0870-088E,U+0890-0891,U+0897-08E1,U+08E3-08FF,U+200C-200E,U+2010-2011,U+204F,U+2E41,U+FB50-FDFF,U+FE70-FE74,U+FE76-FEFC',
	);

	/** Hooks. */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_no_cache' ), 0 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 120 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'wp_footer', array( __CLASS__, 'preview_badge' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'preview_assets' ) );
		add_shortcode( 'tajmeel_image', array( __CLASS__, 'sc_image' ) );
		if ( self::demo_site() ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'demo_assets' ), 121 );
			add_action( 'wp_footer', array( __CLASS__, 'demo_panel' ), 6 );
		}
	}

	/**
	 * Whether this is a demo site. Only one line in wp-config.php turns it on:
	 * define( 'TAJMEEL_DEMO_SITE', true );
	 * There is no screen switch, so a client site can never turn it on by mistake.
	 *
	 * @return bool
	 */
	public static function demo_site() {
		return defined( 'TAJMEEL_DEMO_SITE' ) && true === TAJMEEL_DEMO_SITE;
	}

	/**
	 * Whether this person may preview designs.
	 *
	 * @return bool
	 */
	public static function can_preview() {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Whether the plugin is switched off (emergency switch, or Baytroots Pro designs on the same site).
	 *
	 * @return string '' when on, else the reason: constant|baytroots.
	 */
	public static function paused() {
		if ( defined( 'TAJMEEL_DISABLE' ) && TAJMEEL_DISABLE ) {
			return 'constant';
		}
		if ( Tajmeel_Check::baytroots_designs() ) {
			return 'baytroots';
		}
		return '';
	}

	/**
	 * The look of this request.
	 *
	 * @return array pack (array|null), tone (light|dark), preview (bool), demo (bool), source (''|url|cookie),
	 *               fonts and pictures (bool: show the design's fonts / pictures and ornaments).
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}
		$pack    = null;
		$tone    = '';
		$preview = false;
		$demo    = false;
		$source  = '';
		$hide    = '';
		if ( '' === self::paused() ) {
			$s = Tajmeel_Settings::get();
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only preview for administrators; it saves nothing.
			if ( isset( $_GET[ self::PREVIEW ] ) && self::can_preview() ) {
				$slug    = sanitize_key( wp_unslash( $_GET[ self::PREVIEW ] ) );
				$pack    = 'off' === $slug ? null : Tajmeel_Registry::get( $slug );
				$preview = 'off' === $slug || null !== $pack;
				$want    = isset( $_GET[ self::TONE ] ) ? sanitize_key( wp_unslash( $_GET[ self::TONE ] ) ) : '';
				$tone    = in_array( $want, array( 'light', 'dark' ), true ) ? $want : '';
			}
			// Demo site: any visitor may ask for a look in the address. Read only: nothing is saved on the site.
			if ( ! $preview && self::demo_site() && isset( $_GET[ self::LOOK ] ) ) {
				$slug = sanitize_key( wp_unslash( $_GET[ self::LOOK ] ) );
				$pack = 'off' === $slug ? null : Tajmeel_Registry::get( $slug );
				$demo = 'off' === $slug || null !== $pack;
				$want = isset( $_GET[ self::TONE ] ) ? sanitize_key( wp_unslash( $_GET[ self::TONE ] ) ) : '';
				$tone = in_array( $want, array( 'light', 'dark' ), true ) ? $want : '';
				$hide = isset( $_GET[ self::HIDE ] ) ? sanitize_key( wp_unslash( $_GET[ self::HIDE ] ) ) : '';
				// The panel's form sent without JavaScript: read its two "Show" ticks.
				if ( isset( $_GET['tajmeel_set'] ) ) {
					$hide = ( isset( $_GET['tajmeel_fonts'] ) ? '' : 'f' ) . ( isset( $_GET['tajmeel_pics'] ) ? '' : 'p' );
				}
				$source = $demo ? 'url' : '';
			}
			// phpcs:enable
			// Demo site: the look this visitor chose in the "Customize the look" panel (their own browser cookie).
			if ( ! $preview && ! $demo && self::demo_site() ) {
				$saved = self::demo_cookie();
				if ( $saved ) {
					$pack   = 'off' === $saved['slug'] ? null : Tajmeel_Registry::get( $saved['slug'] );
					$demo   = 'off' === $saved['slug'] || null !== $pack;
					$tone   = 'pack' === $saved['tone'] ? '' : $saved['tone'];
					$hide   = $saved['hide'];
					$source = $demo ? 'cookie' : '';
				}
			}
			if ( ! $preview && ! $demo && '' !== $s['design'] ) {
				$pack = Tajmeel_Registry::get( $s['design'] );
				$tone = 'pack' === $s['tone'] ? '' : $s['tone'];
			}
			if ( $pack ) {
				if ( '' === $tone ) {
					$tone = $pack['tone'];
				}
				if ( empty( $pack['palette'][ $tone ] ) ) {
					$tone = 'light' === $tone ? 'dark' : 'light';
				}
			}
		}
		self::$current = array(
			'pack'     => $pack,
			'tone'     => $tone ? $tone : 'light',
			'preview'  => $preview,
			'demo'     => $demo,
			'source'   => $source,
			'fonts'    => ! ( $demo && false !== strpos( $hide, 'f' ) ),
			'pictures' => ! ( $demo && false !== strpos( $hide, 'p' ) ),
		);
		return self::$current;
	}

	/**
	 * Demo site: the visitor's saved choice, read from their cookie. Strict format "slug.tone.parts",
	 * for example "tuscan-terracotta.dark.fp". Anything else is ignored.
	 *
	 * @return array|null slug, tone (pack|light|dark), hide ('' or letters f/p).
	 */
	public static function demo_cookie() {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return null;
		}
		$raw = wp_unslash( $_COOKIE[ self::COOKIE ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by the strict pattern below.
		if ( strlen( $raw ) > 80 || ! preg_match( '/^([a-z0-9_-]{1,60})\.(pack|light|dark)\.(fp|f|p|n)$/', $raw, $m ) ) {
			return null;
		}
		$hide = '';
		if ( false === strpos( $m[3], 'f' ) ) {
			$hide .= 'f';
		}
		if ( false === strpos( $m[3], 'p' ) ) {
			$hide .= 'p';
		}
		return array(
			'slug' => $m[1],
			'tone' => $m[2],
			'hide' => $hide,
		);
	}

	/** Previews are personal, and on the demo site every visitor may see another look: never cached. */
	public static function maybe_no_cache() {
		$c = self::current();
		if ( $c['preview'] || self::demo_site() ) {
			Tajmeel_Cache::no_cache();
		}
	}

	/** Demo site: the panel's own small stylesheet and script. */
	public static function demo_assets() {
		if ( '' !== self::paused() ) {
			return;
		}
		wp_enqueue_style( 'tajmeel-demo', TAJMEEL_URL . 'assets/css/demo-panel.css', array(), TAJMEEL_VERSION );
		$c     = self::current();
		$carry = array();
		if ( 'url' === $c['source'] ) {
			// A look that came in the address stays on links to other pages of this site.
			$carry[ self::LOOK ] = $c['pack'] ? $c['pack']['slug'] : 'off';
			if ( $c['pack'] ) {
				$carry[ self::TONE ] = $c['tone'];
			}
			$hide = ( $c['fonts'] ? '' : 'f' ) . ( $c['pictures'] ? '' : 'p' );
			if ( '' !== $hide ) {
				$carry[ self::HIDE ] = $hide;
			}
		}
		$cfg = array(
			'cookie' => self::COOKIE,
			'look'   => self::LOOK,
			'tone'   => self::TONE,
			'params' => array( self::LOOK, self::TONE, self::HIDE, 'tajmeel_set', 'tajmeel_fonts', 'tajmeel_pics' ),
			'carry'  => $carry ? $carry : null,
		);
		wp_register_script( 'tajmeel-demo', TAJMEEL_URL . 'assets/js/demo-panel.js', array(), TAJMEEL_VERSION, true );
		wp_enqueue_script( 'tajmeel-demo' );
		wp_add_inline_script( 'tajmeel-demo', 'window.tajmeelDemo=' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * Demo site: the floating "Customize the look" button and its panel. The visitor's choice is kept in
	 * their own browser (a cookie the browser sets, 30 days). The site's settings never change.
	 */
	public static function demo_panel() {
		if ( '' !== self::paused() ) {
			return;
		}
		$c     = self::current();
		$packs = Tajmeel_Registry::packs();
		$now   = $c['demo'] || $c['preview'] ? ( $c['pack'] ? $c['pack']['slug'] : 'off' ) : '';
		if ( '' === $now ) {
			$s   = Tajmeel_Settings::get();
			$now = '' !== $s['design'] && isset( $packs[ $s['design'] ] ) ? $s['design'] : 'off';
		}
		$tone  = 'pack';
		$saved = self::demo_cookie();
		if ( 'cookie' === $c['source'] && $saved ) {
			$tone = $saved['tone'];
		} elseif ( 'url' === $c['source'] && $c['pack'] && $c['tone'] !== $c['pack']['tone'] ) {
			$tone = $c['tone'];
		}
		uasort(
			$packs,
			function ( $a, $b ) {
				return strcasecmp( Tajmeel_Registry::text( $a['name'] ), Tajmeel_Registry::text( $b['name'] ) );
			}
		);
		?>
		<div id="tajmeel-demo" class="tajmeel-demo" dir="<?php echo esc_attr( is_rtl() ? 'rtl' : 'ltr' ); ?>">
			<p class="tajmeel-demo__hint" aria-hidden="true" hidden>
				<span class="tajmeel-demo__hint-text"><?php esc_html_e( 'Try a new look', 'tajmeel-site-designs' ); ?></span>
				<svg class="tajmeel-demo__hint-arrow" focusable="false" width="40" height="40" viewBox="0 0 40 40"><path d="M6 6 C 16 8, 26 16, 32 30" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"/><path d="M23 27 L 32.5 31.5 L 35 21" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
			</p>
			<button type="button" class="tajmeel-demo__open tajmeel-no-design" aria-expanded="false" aria-controls="tajmeel-demo-panel">
				<svg class="tajmeel-demo__icon" aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24"><path d="M12 2.5C6.5 2.5 2 6.6 2 11.7c0 4.6 3.7 8.3 8.3 8.3h1.3c1 0 1.7-.8 1.7-1.7 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.9.8-1.7 1.7-1.7h2c2.6 0 4.8-2.1 4.8-4.8C21 5.9 17 2.5 12 2.5z" fill="#F2B880" stroke="#2A1B4A" stroke-width="1.2"/><circle cx="7" cy="11" r="1.6" fill="#FF5A5F"/><circle cx="9.5" cy="7" r="1.6" fill="#FFD23F"/><circle cx="14.5" cy="7" r="1.6" fill="#2EC4B6"/><circle cx="17.5" cy="10.5" r="1.6" fill="#2A1B4A"/></svg>
				<?php esc_html_e( 'Customize the look', 'tajmeel-site-designs' ); ?>
			</button>
			<div id="tajmeel-demo-panel" class="tajmeel-demo__panel" role="dialog" aria-modal="false" aria-labelledby="tajmeel-demo-title" hidden>
				<button type="button" class="tajmeel-demo__close tajmeel-no-design" aria-label="<?php esc_attr_e( 'Close', 'tajmeel-site-designs' ); ?>">&#10005;</button>
				<p class="tajmeel-demo__eyebrow"><?php esc_html_e( 'Tajmeel Demo Site', 'tajmeel-site-designs' ); ?></p>
				<h2 id="tajmeel-demo-title" class="tajmeel-demo__title"><?php esc_html_e( 'Customize the look', 'tajmeel-site-designs' ); ?></h2>
				<p class="tajmeel-demo__lead"><?php esc_html_e( 'Kept in this browser for 30 days. The site’s settings do not change.', 'tajmeel-site-designs' ); ?></p>
				<form class="tajmeel-demo__form" method="get" action="">
					<input type="hidden" name="tajmeel_set" value="1">
					<div class="tajmeel-demo__row">
						<label class="tajmeel-demo__field">
							<span><?php esc_html_e( 'Installed designs', 'tajmeel-site-designs' ); ?></span>
							<select class="tajmeel-no-design" name="<?php echo esc_attr( self::LOOK ); ?>">
								<?php foreach ( $packs as $slug => $pack ) : ?>
									<?php
									$name    = Tajmeel_Registry::text( $pack['name'] );
									$culture = Tajmeel_Registry::text( $pack['culture'] );
									/* translators: 1: design name, 2: the country or region it comes from. */
									$label = '' !== $culture ? sprintf( __( '%1$s — %2$s', 'tajmeel-site-designs' ), $name, $culture ) : $name;
									?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $now, $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
								<option value="off" <?php selected( $now, 'off' ); ?>><?php esc_html_e( 'Without Tajmeel', 'tajmeel-site-designs' ); ?></option>
							</select>
						</label>
						<label class="tajmeel-demo__field">
							<span><?php esc_html_e( 'Light or dark', 'tajmeel-site-designs' ); ?></span>
							<select class="tajmeel-no-design" name="<?php echo esc_attr( self::TONE ); ?>">
								<option value="pack" <?php selected( $tone, 'pack' ); ?>><?php esc_html_e( 'As the design comes', 'tajmeel-site-designs' ); ?></option>
								<option value="light" <?php selected( $tone, 'light' ); ?>><?php echo esc_html( self::tone_label( 'light' ) ); ?></option>
								<option value="dark" <?php selected( $tone, 'dark' ); ?>><?php echo esc_html( self::tone_label( 'dark' ) ); ?></option>
							</select>
						</label>
					</div>
					<fieldset class="tajmeel-demo__show">
						<legend><?php esc_html_e( 'Show', 'tajmeel-site-designs' ); ?></legend>
						<label><input type="checkbox" class="tajmeel-no-design" name="tajmeel_fonts" value="1" <?php checked( $c['fonts'] ); ?>> <?php esc_html_e( 'Design fonts', 'tajmeel-site-designs' ); ?></label>
						<label><input type="checkbox" class="tajmeel-no-design" name="tajmeel_pics" value="1" <?php checked( $c['pictures'] ); ?>> <?php esc_html_e( 'Design pictures and ornaments', 'tajmeel-site-designs' ); ?></label>
					</fieldset>
					<div class="tajmeel-demo__actions">
						<button type="submit" class="tajmeel-demo__apply tajmeel-no-design"><?php esc_html_e( 'Apply', 'tajmeel-site-designs' ); ?></button>
						<button type="button" class="tajmeel-demo__reset tajmeel-no-design"><?php esc_html_e( 'Reset', 'tajmeel-site-designs' ); ?></button>
					</div>
				</form>
				<?php
				/**
				 * Bottom of the demo panel (demo site only). The demo bundle adds its "Get Tajmeel" link here.
				 * Anything printed here must be escaped by the code that prints it.
				 */
				do_action( 'tajmeel_demo_panel_bottom' );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Body classes. bt-design / bt-design-<slug> are the pack format's own classes (its design.css is scoped to them).
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		$c = self::current();
		if ( ! $c['pack'] ) {
			return $classes;
		}
		$slug      = $c['pack']['slug'];
		$classes[] = 'bt-design';
		$classes[] = 'bt-design-' . $slug;
		$classes[] = 'bt-design-tone-' . $c['tone'];
		$classes[] = 'tajmeel-site';
		$classes[] = 'tajmeel-design-' . $slug;
		$classes[] = 'tajmeel-tone-' . $c['tone'];
		if ( Tajmeel_Check::is_avada() ) {
			$classes[] = 'tajmeel-avada';
		}
		return $classes;
	}

	/** Fonts, the whole-site kit, the pack's stylesheet and the colour variables. */
	public static function assets() {
		$c = self::current();
		if ( ! $c['pack'] ) {
			return;
		}
		$pack = $c['pack'];
		wp_enqueue_style( 'tajmeel-site-kit', TAJMEEL_URL . 'assets/css/site-kit.css', array(), TAJMEEL_VERSION );
		wp_add_inline_style( 'tajmeel-site-kit', self::css_vars( $pack, $c['tone'], $c['fonts'], $c['pictures'] ) );
		if ( $c['fonts'] ) {
			// The design's fonts: the font files, then the rules that use them (a separate file, so the demo can switch fonts off).
			wp_register_style( 'tajmeel-fonts', false, array( 'tajmeel-site-kit' ), TAJMEEL_VERSION );
			wp_enqueue_style( 'tajmeel-fonts' );
			wp_add_inline_style( 'tajmeel-fonts', self::font_faces( $pack ) );
			wp_enqueue_style( 'tajmeel-site-kit-fonts', TAJMEEL_URL . 'assets/css/site-kit-fonts.css', array( 'tajmeel-fonts' ), TAJMEEL_VERSION );
		}
		if ( '' !== $pack['css'] ) {
			// The URL already carries the pack version; WordPress adds no second one.
			wp_enqueue_style( 'tajmeel-pack-' . $pack['slug'], Tajmeel_Registry::url( $pack, $pack['css'] ), array( 'tajmeel-site-kit' ), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/**
	 * Font-face rules for the pack's bundled fonts.
	 *
	 * @param array $pack Pack.
	 * @return string
	 */
	public static function font_faces( array $pack ) {
		$css = '';
		foreach ( $pack['fonts']['faces'] as $f ) {
			$css .= '@font-face{font-family:"' . $f['family'] . '";font-style:' . $f['style'] . ';font-weight:' . (int) $f['weight']
				. ';font-display:swap;src:url("' . esc_url_raw( Tajmeel_Registry::url( $pack, $f['file'] ) ) . '") format("woff2")';
			if ( '' !== $f['subset'] && isset( self::RANGES[ $f['subset'] ] ) ) {
				$css .= ';unicode-range:' . self::RANGES[ $f['subset'] ];
			}
			$css .= '}';
		}
		return $css;
	}

	/**
	 * The design as CSS variables: the pack's --bt-* names, Avada's own colour and font variables,
	 * and the block editor's colour presets. Every value was checked by the registry.
	 *
	 * @param array  $pack     Pack.
	 * @param string $tone     light|dark.
	 * @param bool   $fonts    Include the design's fonts (demo site visitors may switch them off).
	 * @param bool   $pictures Include the design's pictures and ornaments (demo site visitors may switch them off).
	 * @return string
	 */
	public static function css_vars( array $pack, $tone, $fonts = true, $pictures = true ) {
		$pal  = $pack['palette'][ $tone ];
		$vars = array();
		foreach ( $pal as $k => $v ) {
			$vars[ '--bt-' . $k ] = $v;
		}
		$get    = function ( $k, $fallback = '' ) use ( $pal ) {
			return isset( $pal[ $k ] ) ? $pal[ $k ] : $fallback;
		};
		$accent = $get( 'accent' );
		$hover  = $get( 'accent-hover', $accent );
		$map    = array(
			// Avada colours.
			'primary_color'                      => $accent,
			'link_color'                         => $accent,
			'link_hover_color'                   => $hover,
			'menu_hover_first_color'             => $hover,
			'button_gradient_top_color'          => $accent,
			'button_gradient_bottom_color'       => $accent,
			'button_gradient_top_color_hover'    => $hover,
			'button_gradient_bottom_color_hover' => $hover,
			'button_accent_color'                => $get( 'on-accent', '#FFFFFF' ),
			'button_accent_hover_color'          => $get( 'on-accent', '#FFFFFF' ),
			'bg_color'                           => $get( 'surface' ),
			'content_bg_color'                   => 'transparent',
			'body_typography-color'              => $get( 'ink' ),
			// Avada's classic header, menu, footer and copyright bar (sites without header/footer layouts).
			'header_bg_color'                    => $get( 'surface' ),
			'header_top_bg_color'                => $get( 'panel' ),
			'header_border_color'                => $get( 'line' ),
			'snav_color'                         => $get( 'ink' ),
			'nav_typography-color'               => $get( 'ink' ),
			'menu_sub_bg_color'                  => $get( 'surface-raised', $get( 'surface' ) ),
			'menu_sub_color'                     => $get( 'ink' ),
			'menu_sub_sep_color'                 => $get( 'line' ),
			'menu_bg_hover_color'                => $get( 'panel' ),
			'mobile_menu_background_color'       => $get( 'surface-raised', $get( 'surface' ) ),
			'mobile_menu_typography-color'       => $get( 'ink' ),
			'mobile_menu_font_hover_color'       => $accent,
			'mobile_menu_toggle_color'           => $get( 'ink' ),
			'mobile_menu_border_color'           => $get( 'line' ),
			'page_title_bg_color'                => $get( 'panel' ),
			'page_title_color'                   => $get( 'ink' ),
			'breadcrumbs_text_color'             => $get( 'muted', $get( 'ink' ) ),
			'footer_bg_color'                    => $get( 'panel' ),
			'footer_text_color'                  => $get( 'ink' ),
			'footer_headings_typography-color'   => $get( 'ink' ),
			'footer_link_color'                  => $accent,
			'footer_link_color_hover'            => $hover,
			'footer_divider_color'               => $get( 'line' ),
			'copyright_bg_color'                 => $get( 'panel' ),
			'copyright_text_color'               => $get( 'ink' ),
			'copyright_link_color'               => $accent,
			'copyright_link_color_hover'         => $hover,
			'form_bg_color'                      => $get( 'surface-raised', $get( 'surface' ) ),
			'form_text_color'                    => $get( 'ink' ),
			'form_border_color'                  => $get( 'line' ),
			'form_focus_border_color'            => $accent,
			'sep_color'                          => $get( 'line' ),
		);
		foreach ( array( 1, 2, 3, 4, 5, 6 ) as $n ) {
			$map[ 'h' . $n . '_typography-color' ] = $get( 'ink' );
		}
		foreach ( $map as $k => $v ) {
			if ( '' !== $v ) {
				$vars[ '--' . $k ] = $v;
			}
		}
		// Avada's 8 global colour slots and the block editor presets, so content built with them follows the design.
		$awb = array(
			1 => 'surface',
			2 => 'panel',
			3 => 'line',
			4 => 'accent',
			5 => 'accent-hover',
			6 => 'muted',
			7 => 'surface-raised',
			8 => 'ink',
		);
		foreach ( $awb as $n => $key ) {
			if ( isset( $pal[ $key ] ) ) {
				$vars[ '--awb-color' . $n ]                     = $pal[ $key ];
				$vars[ '--wp--preset--color--awb-color-' . $n ] = $pal[ $key ];
			}
		}
		// Ink for sections the owner coloured themselves (see the dark tone in site-kit.css).
		$light                          = isset( $pack['palette']['light'] ) ? $pack['palette']['light'] : $pal;
		$vars['--tajmeel-light-ink']    = isset( $light['ink'] ) ? $light['ink'] : '#1C1C1C';
		$vars['--tajmeel-light-accent'] = isset( $light['accent'] ) ? $light['accent'] : $accent;
		// Other themes' own colour settings, so their headers, title bands and boxes follow the design too.
		$vars += self::theme_palettes( $pal );
		// Art.
		foreach ( $pictures ? $pack['art'] : array() as $k => $files ) {
			$file = isset( $files[ $tone ] ) ? $files[ $tone ] : ( isset( $files['light'] ) ? $files['light'] : '' );
			if ( '' !== $file ) {
				$vars[ '--bt-design-' . $k ] = 'url("' . esc_url_raw( Tajmeel_Registry::url( $pack, $file ) ) . '")';
			}
		}
		// Style kit.
		foreach ( $pack['style'] as $k => $v ) {
			if ( 'hero' !== $k && ( $pictures || false === stripos( $v, 'url(' ) ) ) {
				$vars[ '--bt-s-' . $k ] = $v;
			}
		}
		$sel = 'html body.tajmeel-site.tajmeel-design-' . $pack['slug'];
		if ( ! $fonts ) {
			$css = $sel . '{';
			foreach ( $vars as $k => $v ) {
				$css .= $k . ':' . $v . ';';
			}
			return wp_strip_all_tags( $css . '}' );
		}
		// Fonts.
		$f     = $pack['fonts'];
		$stack = function ( $name, $fallback ) {
			return '' !== $name ? '"' . $name . '",' . $fallback : $fallback;
		};
		$head  = $stack( $f['display'], 'Georgia,serif' );
		$body  = $stack( $f['body'], 'system-ui,sans-serif' );
		// Arabic pages: Arabic fonts first; Latin words on the same page still get the design's Latin fonts.
		$head_ar = $stack( $f['arabic-display'], $stack( $f['arabic'], $head ) );
		$body_ar = $stack( $f['arabic'], $body );
		// Latin text keeps the Latin font; Arabic letters fall through to the Arabic font (unicode-range).
		$vars['--bt-font-heading']             = $stack( $f['display'], '' ) . $stack( $f['arabic-display'], $stack( $f['arabic'], 'serif' ) );
		$vars['--bt-font-body']                = $stack( $f['body'], '' ) . $stack( $f['arabic'], 'sans-serif' );
		$vars['--bt-font-heading-ar']          = $head_ar;
		$vars['--bt-font-body-ar']             = $body_ar;
		$vars['--body_typography-font-family'] = $body;
		foreach ( array( 1, 2, 3, 4, 5, 6 ) as $n ) {
			$vars[ '--h' . $n . '_typography-font-family' ] = $head;
		}
		$vars['--nav_typography-font-family'] = $head;

		$css = $sel . '{';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		$css .= '}';
		// Arabic pages: Arabic fonts first.
		$ar = array( '--body_typography-font-family' => $body_ar );
		foreach ( array( 1, 2, 3, 4, 5, 6 ) as $n ) {
			$ar[ '--h' . $n . '_typography-font-family' ] = $head_ar;
		}
		$ar['--nav_typography-font-family'] = $head_ar;
		$ar['--bt-font-heading']            = $head_ar;
		$ar['--bt-font-body']               = $body_ar;
		$css                               .= 'html:lang(ar) body.tajmeel-site.tajmeel-design-' . $pack['slug'] . '{';
		foreach ( $ar as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		$css .= '}';
		return wp_strip_all_tags( $css );
	}

	/**
	 * The design's colours in the colour settings of popular free themes (Astra, Kadence, Blocksy).
	 * These themes paint their header rows, title bands and content boxes from these variables.
	 *
	 * @param array $pal Palette of the tone shown.
	 * @return array CSS variable => value.
	 */
	public static function theme_palettes( array $pal ) {
		$get    = function ( $k, $fallback = '' ) use ( $pal ) {
			return isset( $pal[ $k ] ) ? $pal[ $k ] : $fallback;
		};
		$accent = $get( 'accent' );
		$hover  = $get( 'accent-hover', $accent );
		$ink    = $get( 'ink' );
		$muted  = $get( 'muted', $ink );
		$surf   = $get( 'surface' );
		$raised = $get( 'surface-raised', $surf );
		$panel  = $get( 'panel', $surf );
		$line   = $get( 'line', $muted );
		$order  = array(
			// Astra: 0 primary, 1 secondary, 2 headings, 3 text, 4 page, 5 boxes and header, 6 light, 7 border, 8 dark.
			'--ast-global-color-'    => array(
				0 => $accent,
				1 => $hover,
				2 => $ink,
				3 => $ink,
				4 => $surf,
				5 => $raised,
				6 => $panel,
				7 => $line,
				8 => $ink,
			),
			// Kadence: 1 accent, 2 accent alt, 3 strongest text, 4 text, 5 and 6 soft text, 7 title band, 8 page, 9 boxes.
			'--global-palette'       => array(
				1 => $accent,
				2 => $hover,
				3 => $ink,
				4 => $ink,
				5 => $muted,
				6 => $muted,
				7 => $panel,
				8 => $surf,
				9 => $raised,
			),
			// Blocksy: 1 accent, 2 accent hover, 3 text, 4 headings, 5 borders, 6 light, 7 page, 8 boxes and header.
			'--theme-palette-color-' => array(
				1 => $accent,
				2 => $hover,
				3 => $ink,
				4 => $ink,
				5 => $line,
				6 => $panel,
				7 => $surf,
				8 => $raised,
			),
		);
		$out = array();
		foreach ( $order as $prefix => $list ) {
			foreach ( $list as $n => $v ) {
				if ( '' !== $v ) {
					$out[ $prefix . $n ] = $v;
				}
			}
		}
		$out['--global-palette-btn-bg']       = $accent;
		$out['--global-palette-btn-bg-hover'] = $hover;
		$out['--global-palette-btn']          = $get( 'on-accent', '#FFFFFF' );
		$out['--global-palette-btn-hover']    = $get( 'on-accent', '#FFFFFF' );
		return $out;
	}

	/**
	 * Admin bar: what the site shows, and the preview controls.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! self::can_preview() ) {
			return;
		}
		$c     = self::current();
		$admin = admin_url( 'admin.php?page=tajmeel' );
		if ( $c['preview'] ) {
			$title = $c['pack']
				/* translators: 1: design name, 2: Light or Dark. */
				? sprintf( __( 'Preview: %1$s (%2$s)', 'tajmeel-site-designs' ), Tajmeel_Registry::text( $c['pack']['name'] ), self::tone_label( $c['tone'] ) )
				: __( 'Preview: your own look', 'tajmeel-site-designs' );
			$bar->add_node(
				array(
					'id'    => 'tajmeel',
					'title' => esc_html( $title ),
					'href'  => esc_url( $admin ),
					'meta'  => array( 'class' => 'tajmeel-bar-preview' ),
				)
			);
			if ( $c['pack'] ) {
				$bar->add_node(
					array(
						'parent' => 'tajmeel',
						'id'     => 'tajmeel-use',
						'title'  => esc_html__( 'Use this look…', 'tajmeel-site-designs' ),
						'href'   => esc_url(
							add_query_arg(
								array(
									'confirm' => $c['pack']['slug'],
									'tone'    => $c['tone'],
								),
								$admin
							)
						),
					)
				);
			}
			$bar->add_node(
				array(
					'parent' => 'tajmeel',
					'id'     => 'tajmeel-stop',
					'title'  => esc_html__( 'Stop preview', 'tajmeel-site-designs' ),
					'href'   => esc_url( remove_query_arg( array( self::PREVIEW, self::TONE ) ) ),
				)
			);
			return;
		}
		$title = $c['pack']
			/* translators: %s: design name. */
			? sprintf( __( 'Site design: %s', 'tajmeel-site-designs' ), Tajmeel_Registry::text( $c['pack']['name'] ) )
			: __( 'Site design: your own look', 'tajmeel-site-designs' );
		$bar->add_node(
			array(
				'id'    => 'tajmeel',
				'title' => esc_html( $title ),
				'href'  => esc_url( $admin ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'tajmeel',
				'id'     => 'tajmeel-change',
				'title'  => esc_html__( 'Change the design', 'tajmeel-site-designs' ),
				'href'   => esc_url( $admin ),
			)
		);
		if ( $c['pack'] ) {
			$bar->add_node(
				array(
					'parent' => 'tajmeel',
					'id'     => 'tajmeel-old',
					'title'  => esc_html__( 'Return to my old look…', 'tajmeel-site-designs' ),
					'href'   => esc_url( add_query_arg( 'confirm', 'off', $admin ) ),
				)
			);
		}
	}

	/** Style of the preview notice (preview pages only). */
	public static function preview_assets() {
		$c = self::current();
		if ( ! $c['preview'] ) {
			return;
		}
		wp_register_style( 'tajmeel-preview', false, array(), TAJMEEL_VERSION );
		wp_enqueue_style( 'tajmeel-preview' );
		wp_add_inline_style( 'tajmeel-preview', '.tajmeel-preview-badge{position:fixed;inset-block-end:12px;inset-inline-start:12px;z-index:99999;background:#2F3439;color:#fff;padding:8px 14px;border-radius:8px;font:14px/1.4 system-ui,sans-serif;box-shadow:0 4px 12px rgba(0,0,0,.25)}.tajmeel-preview-badge a{color:#fff;text-decoration:underline}' );
	}

	/** A small notice on preview pages, so the admin always knows only they see it. */
	public static function preview_badge() {
		$c = self::current();
		if ( ! $c['preview'] ) {
			return;
		}
		printf(
			'<div class="tajmeel-preview-badge" role="status">%1$s <a href="%2$s">%3$s</a></div>',
			esc_html__( 'Preview: only you can see this.', 'tajmeel-site-designs' ),
			esc_url( remove_query_arg( array( self::PREVIEW, self::TONE ) ) ),
			esc_html__( 'Stop preview', 'tajmeel-site-designs' )
		);
	}

	/**
	 * Light or Dark, translated.
	 *
	 * @param string $tone Tone.
	 * @return string
	 */
	public static function tone_label( $tone ) {
		return 'dark' === $tone ? __( 'Dark', 'tajmeel-site-designs' ) : __( 'Light', 'tajmeel-site-designs' );
	}

	/**
	 * [tajmeel_image slot="hero"]: the design's picture for a website slot.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function sc_image( $atts ) {
		$a    = shortcode_atts(
			array(
				'slot' => 'hero',
				'alt'  => '',
			),
			$atts,
			'tajmeel_image'
		);
		$c    = self::current();
		$slot = sanitize_key( $a['slot'] );
		if ( ! $c['pack'] || ! $c['pictures'] || ! in_array( $slot, Tajmeel_Registry::SLOTS, true ) || empty( $c['pack']['slots'][ $slot ] ) ) {
			return '';
		}
		return sprintf(
			'<img class="tajmeel-slot tajmeel-slot-%1$s" src="%2$s" alt="%3$s" loading="lazy" decoding="async" />',
			esc_attr( $slot ),
			esc_url( Tajmeel_Registry::url( $c['pack'], $c['pack']['slots'][ $slot ] ) ),
			esc_attr( $a['alt'] )
		);
	}
}
