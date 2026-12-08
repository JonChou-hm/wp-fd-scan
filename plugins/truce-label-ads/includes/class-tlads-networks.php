<?php
/**
 * Ad network templates.
 *
 * This is the only place ad markup is produced, and it is produced entirely
 * from fixed templates defined in this file. The only values that vary are the
 * identifiers the user entered, each of which was validated in TLAds_Settings.
 * No user-supplied markup or script is ever emitted.
 *
 * All JavaScript is added through the WordPress dependency API:
 *  - External network loaders via wp_register_script() / wp_enqueue_script().
 *  - The small fixed per-unit initialiser/activation snippets via
 *    wp_add_inline_script(), attached to the loader they belong to.
 * The render methods themselves return only HTML (the ad container).
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Networks {

	/**
	 * Handles enqueued by this plugin, so the tag filter can mark them async.
	 *
	 * @var array
	 */
	protected static $external = array();

	/**
	 * Whether the GPT initialiser was already added this request.
	 *
	 * @var bool
	 */
	protected static $gpt_init = false;

	/**
	 * Media.net initialisers already added, keyed by customer id.
	 *
	 * @var array
	 */
	protected static $medianet_init = array();

	/**
	 * Human labels for the supported networks.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'adsense'      => __( 'Google AdSense', 'truce-label-ads' ),
			'adsense_auto' => __( 'Google AdSense — Auto Ads', 'truce-label-ads' ),
			'gam'          => __( 'Google Ad Manager (GPT)', 'truce-label-ads' ),
			'medianet'     => __( 'Media.net', 'truce-label-ads' ),
			'ezoic'        => __( 'Ezoic', 'truce-label-ads' ),
			'direct'       => __( 'Direct banner (image)', 'truce-label-ads' ),
			'affiliate'    => __( 'Affiliate banner (image)', 'truce-label-ads' ),
		);
	}

	/**
	 * Whether a unit has the identifiers it needs to render.
	 *
	 * @param array $u Unit.
	 * @return bool
	 */
	public static function is_configured( array $u ) {
		switch ( $u['network'] ) {
			case 'adsense':
				return '' !== $u['adsense_pub'] && '' !== $u['adsense_slot'];
			case 'adsense_auto':
				return '' !== $u['adsense_pub'];
			case 'gam':
				return '' !== $u['gam_network'] && '' !== $u['gam_path'] && '' !== $u['gam_sizes'];
			case 'medianet':
				return '' !== $u['medianet_cid'] && '' !== $u['medianet_tag'];
			case 'ezoic':
				return '' !== $u['ezoic_id'];
			case 'direct':
			case 'affiliate':
				return '' !== $u['banner_img'];
		}
		return false;
	}

	/**
	 * Whether this network is meant for the document head (Auto Ads).
	 *
	 * @param array $u Unit.
	 * @return bool
	 */
	public static function is_head_network( array $u ) {
		return 'adsense_auto' === $u['network'];
	}

	/**
	 * Produce the ad container markup for a unit from its template.
	 *
	 * Any JavaScript the unit needs is registered/enqueued and attached as an
	 * inline script here; this method returns only HTML.
	 *
	 * @param array $u Unit.
	 * @return string
	 */
	public static function render_inner( array $u ) {
		if ( ! self::is_configured( $u ) ) {
			return '';
		}

		switch ( $u['network'] ) {
			case 'adsense':
				return self::adsense( $u );
			case 'adsense_auto':
				return self::adsense_auto( $u );
			case 'gam':
				return self::gam( $u );
			case 'medianet':
				return self::medianet( $u );
			case 'ezoic':
				return self::ezoic( $u );
			case 'direct':
			case 'affiliate':
				return self::banner( $u );
		}
		return '';
	}

	/* --------------------------------------------------------------------- */
	/* External loader enqueueing                                             */
	/* --------------------------------------------------------------------- */

	/**
	 * Register and enqueue an external network loader script.
	 *
	 * Called while ads render (during the_content, shortcode, widget or head
	 * output), which lands the loader in the footer where async ad scripts run.
	 *
	 * @param string $handle Script handle.
	 * @param string $src    Script URL.
	 * @return void
	 */
	protected static function enqueue_external( $handle, $src ) {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			// Version is intentionally null: these are third-party ad network scripts served from provider-controlled URLs, and appending a plugin version would needlessly alter the vendor's prescribed URL (notably Google AdSense). Caching is handled by the provider.
			// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion -- See note above; no plugin version applies to a third-party, provider-versioned URL.
			wp_register_script(
				$handle,
				$src,
				array(),
				null,
				array(
					'in_footer' => true,
					'strategy'  => 'async',
				)
			);
			// phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
		self::$external[ $handle ] = true;
		wp_enqueue_script( $handle );
	}

	/**
	 * Add async/crossorigin to this plugin's external loader tags.
	 *
	 * Hooked to script_loader_tag by TLAds_Plugin.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script handle.
	 * @return string
	 */
	public static function filter_loader_tag( $tag, $handle ) {
		if ( ! isset( self::$external[ $handle ] ) ) {
			return $tag;
		}
		// WordPress 6.3+ adds async through the 'strategy' argument; this keeps older sites covered.
		if ( false === strpos( $tag, ' async' ) ) {
			$tag = str_replace( '<script ', '<script async ', $tag );
		}
		if ( false === strpos( $tag, 'crossorigin=' ) ) {
			$tag = str_replace( '<script ', '<script crossorigin="anonymous" ', $tag );
		}
		return $tag;
	}

	/**
	 * Build the AdSense loader handle for a publisher client id.
	 *
	 * @param string $client Full ca-pub-XXXX client id.
	 * @return string
	 */
	protected static function adsense_handle( $client ) {
		return 'tlads-adsense-' . substr( md5( $client ), 0, 12 );
	}

	/**
	 * Attach an inline script to a handle (no-op if the API is unavailable).
	 *
	 * @param string $handle   Registered handle.
	 * @param string $js       JavaScript to attach.
	 * @param string $position 'before' or 'after'.
	 * @return void
	 */
	protected static function add_inline( $handle, $js, $position = 'after' ) {
		if ( function_exists( 'wp_add_inline_script' ) ) {
			wp_add_inline_script( $handle, $js, $position );
		}
	}

	/* --------------------------------------------------------------------- */
	/* Google AdSense                                                         */
	/* --------------------------------------------------------------------- */

	protected static function adsense( array $u ) {
		$client = 'ca-pub-' . $u['adsense_pub'];
		$slot   = $u['adsense_slot'];
		$handle = self::adsense_handle( $client );

		self::enqueue_external(
			$handle,
			'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . rawurlencode( $client )
		);
		self::add_inline( $handle, '(adsbygoogle = window.adsbygoogle || []).push({});' );

		if ( 'in_article' === $u['adsense_format'] ) {
			return '<ins class="adsbygoogle" style="display:block;text-align:center;" data-ad-layout="in-article" data-ad-format="fluid" data-ad-client="' . esc_attr( $client ) . '" data-ad-slot="' . esc_attr( $slot ) . '"></ins>';
		}

		if ( 'auto' === $u['adsense_format'] ) {
			return '<ins class="adsbygoogle" style="display:block;" data-ad-client="' . esc_attr( $client ) . '" data-ad-slot="' . esc_attr( $slot ) . '" data-ad-format="auto" data-full-width-responsive="true"></ins>';
		}

		$dims = array(
			'rectangle'   => array( 336, 280 ),
			'leaderboard' => array( 728, 90 ),
			'skyscraper'  => array( 160, 600 ),
		);
		$d = isset( $dims[ $u['adsense_format'] ] ) ? $dims[ $u['adsense_format'] ] : array( 300, 250 );

		return '<ins class="adsbygoogle" style="display:inline-block;width:' . (int) $d[0] . 'px;height:' . (int) $d[1] . 'px;" data-ad-client="' . esc_attr( $client ) . '" data-ad-slot="' . esc_attr( $slot ) . '"></ins>';
	}

	protected static function adsense_auto( array $u ) {
		$client = 'ca-pub-' . $u['adsense_pub'];
		self::enqueue_external(
			self::adsense_handle( $client ),
			'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . rawurlencode( $client )
		);
		return '';
	}

	/* --------------------------------------------------------------------- */
	/* Google Ad Manager (GPT)                                                */
	/* --------------------------------------------------------------------- */

	protected static function gam( array $u ) {
		self::enqueue_external( 'tlads-gpt', 'https://securepubads.g.doubleclick.net/tag/js/gpt.js' );

		if ( ! self::$gpt_init ) {
			self::$gpt_init = true;
			self::add_inline( 'tlads-gpt', 'window.googletag = window.googletag || {cmd: []};', 'before' );
		}

		$path   = '/' . $u['gam_network'] . '/' . ltrim( $u['gam_path'], '/' );
		$sizes  = self::sizes_to_js( $u['gam_sizes'] );
		$div_id = 'div-gpt-ad-tlads-' . (int) $u['id'];

		$push = 'googletag.cmd.push(function(){'
			. 'var s=googletag.defineSlot(' . wp_json_encode( $path ) . ',' . $sizes . ',' . wp_json_encode( $div_id ) . ');'
			. 'if(s){s.addService(googletag.pubads());googletag.enableServices();googletag.display(' . wp_json_encode( $div_id ) . ');}'
			. '});';
		self::add_inline( 'tlads-gpt', $push );

		return '<div id="' . esc_attr( $div_id ) . '"></div>';
	}

	/**
	 * Convert "300x250,728x90" to a safe JS array literal [[300,250],[728,90]].
	 *
	 * @param string $sizes Validated sizes string.
	 * @return string
	 */
	protected static function sizes_to_js( $sizes ) {
		$pairs = array();
		foreach ( explode( ',', $sizes ) as $s ) {
			if ( preg_match( '/^(\d{1,4})x(\d{1,4})$/', trim( $s ), $m ) ) {
				$pairs[] = array( (int) $m[1], (int) $m[2] );
			}
		}
		if ( empty( $pairs ) ) {
			$pairs[] = array( 300, 250 );
		}
		if ( 1 === count( $pairs ) ) {
			return wp_json_encode( $pairs[0] );
		}
		return wp_json_encode( $pairs );
	}

	/* --------------------------------------------------------------------- */
	/* Media.net                                                              */
	/* --------------------------------------------------------------------- */

	protected static function medianet( array $u ) {
		$cid    = $u['medianet_cid'];
		$handle = 'tlads-medianet-' . substr( md5( $cid ), 0, 12 );

		self::enqueue_external( $handle, 'https://contextual.media.net/dmedianet.js?cid=' . rawurlencode( $cid ) );

		if ( ! isset( self::$medianet_init[ $cid ] ) ) {
			self::$medianet_init[ $cid ] = true;
			self::add_inline( $handle, 'window._mNHandle=window._mNHandle||{};window._mNHandle.queue=window._mNHandle.queue||[];medianet_versionId="3121199";', 'before' );
		}

		$tag  = $u['medianet_tag'];
		$size = $u['medianet_size'];

		$push = 'try{window._mNHandle.queue.push(function(){window._mNDetails.loadTag("' . esc_js( $tag ) . '","' . esc_js( $size ) . '","' . esc_js( $tag ) . '");});}catch(e){}';
		self::add_inline( $handle, $push );

		return '<div id="' . esc_attr( $tag ) . '"></div>';
	}

	/* --------------------------------------------------------------------- */
	/* Ezoic                                                                  */
	/* --------------------------------------------------------------------- */

	protected static function ezoic( array $u ) {
		// Ezoic fills this placeholder through the publisher's Ezoic integration.
		return '<div id="ezoic-pub-ad-placeholder-' . esc_attr( $u['ezoic_id'] ) . '"></div>';
	}

	/* --------------------------------------------------------------------- */
	/* Direct / affiliate banner (no scripts)                                 */
	/* --------------------------------------------------------------------- */

	protected static function banner( array $u ) {
		$img = '<img src="' . esc_url( $u['banner_img'] ) . '" alt="' . esc_attr( $u['banner_alt'] ) . '"';
		if ( $u['banner_w'] > 0 ) {
			$img .= ' width="' . (int) $u['banner_w'] . '"';
		}
		if ( $u['banner_h'] > 0 ) {
			$img .= ' height="' . (int) $u['banner_h'] . '"';
		}
		$img .= ' loading="lazy" decoding="async" />';

		if ( '' === $u['banner_url'] ) {
			return $img;
		}

		if ( 'sponsored' === $u['banner_rel'] ) {
			$rel = 'sponsored noopener nofollow';
		} elseif ( 'nofollow' === $u['banner_rel'] ) {
			$rel = 'nofollow noopener';
		} else {
			$rel = 'noopener';
		}

		return '<a href="' . esc_url( $u['banner_url'] ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">' . $img . '</a>';
	}
}
