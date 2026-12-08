<?php
/**
 * WhatsApp order confirmation, as seen from wp-admin.
 *
 * STAB-WP-005. Order confirmation is why most merchants install this plugin,
 * and after installing it there was nothing in WordPress that said whether it
 * was on, whether their WhatsApp channel was connected, or whether Meta had
 * approved their template. The merchant placed a test order, no message
 * arrived, and the plugin gave them no way to find out which of those three
 * was missing — three failures that look identical from a storefront.
 *
 * A WINDOW, NOT A SECOND EDITOR
 * -----------------------------
 * The engine is Inboxy's. This reads its state and flips its two
 * merchant-facing switches; the template, the market, the header image, the
 * status triggers and the write-back target stay in Inboxy, and the API
 * enforces that with a 403 rather than trusting this code. Two editors for one
 * message is the failure this avoids, not the one it creates.
 *
 * WHY THE STATE IS CACHED
 * -----------------------
 * Every read is two HTTP calls to another host. Drawing the tab on a cold
 * cache is fine — a merchant opened it and can wait — but re-fetching on every
 * admin page load would put Inboxy's availability in the path of wp-admin. So
 * the last good answer is kept in a transient and refreshed on demand, and a
 * failed refresh shows the previous answer with an honest note rather than an
 * empty screen.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the order-confirmation feature on the merchant's behalf.
 */
class Inboxy_Order_Confirmation {

	/**
	 * Transient holding the last successful read.
	 */
	const CACHE_KEY = 'inboxy_oc_state';

	/**
	 * How long that read is trusted.
	 *
	 * Five minutes: long enough that clicking between tabs is instant, short
	 * enough that a merchant who has just had a template approved in Inboxy
	 * sees it without wondering why the page disagrees with the other one.
	 */
	const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Where the merchant configures everything this tab does not.
	 */
	const SETTINGS_URL = 'https://app.inboxy.chat/e-commerce/orders/settings';

	/**
	 * Read the feature's state, from cache when it is fresh.
	 *
	 * @param bool $force True to bypass the cache, e.g. after a write or an explicit refresh.
	 * @return array {
	 *     @type bool        $ok        Whether a live or cached answer is available at all.
	 *     @type string      $error     Why not, when $ok is false.
	 *     @type bool        $stale     True when this came from cache after a failed refresh.
	 *     @type bool        $enabled   Whether order confirmation is switched on.
	 *     @type bool        $autoSend  Whether it sends without a human.
	 *     @type string|null $template  Meta's status for the active template, or null when none is active.
	 *     @type bool        $sending   Whether Inboxy's managed sender is live.
	 *     @type int         $storeCount How many connected stores the configuration covers, company-wide.
	 *     @type array|null  $store     THIS WooCommerce store as Inboxy sees it, or null when Inboxy has none:
	 *                                  `array( 'covered' => bool, 'writeBack' => string|null )`.
	 * }
	 */
	public static function state( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$security = new Inboxy_Security();
		$token    = $security->get_api_token();

		if ( ! $token ) {
			return self::failure( __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) );
		}

		$api    = new Inboxy_API( $token );
		$config = $api->get_order_confirmation_config();

		if ( is_wp_error( $config ) ) {
			return self::failure( $config->get_error_message() );
		}

		$settings = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();

		$state = array(
			'ok'         => true,
			'error'      => '',
			'stale'      => false,
			'enabled'    => ! empty( $settings['enabled'] ),
			'autoSend'   => ! empty( $settings['autoSend'] ),
			'template'   => null,
			'sending'    => ! empty( $config['automation']['sending'] ),
			'storeCount' => isset( $config['storeCount'] ) ? (int) $config['storeCount'] : 0,
			'store'      => self::this_store( isset( $config['stores'] ) && is_array( $config['stores'] ) ? $config['stores'] : array() ),
		);

		// The template listing is a separate call and a separate failure. A
		// merchant should still see whether the feature is on when only the
		// template statuses are unavailable.
		$templates = $api->get_order_confirmation_templates();
		if ( is_wp_error( $templates ) ) {
			// Not "no template": we could not ask. Keep the last known template
			// status, say why, and do not cache, or a passing error would show
			// "No WhatsApp template is active yet" and lock the switches for
			// the whole cache lifetime.
			$cached            = get_transient( self::CACHE_KEY );
			$state['template'] = is_array( $cached ) && array_key_exists( 'template', $cached ) ? $cached['template'] : null;
			$state['stale']    = true;
			$state['error']    = $templates->get_error_message();
			return $state;
		}
		if ( isset( $templates['designs'] ) && is_array( $templates['designs'] ) ) {
			foreach ( $templates['designs'] as $design ) {
				if ( ! empty( $design['active'] ) ) {
					$state['template'] = isset( $design['status'] ) ? (string) $design['status'] : null;
					break;
				}
			}
		}

		set_transient( self::CACHE_KEY, $state, self::CACHE_TTL );

		return $state;
	}

	/**
	 * Forget the cached state, so the next read is live.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * A read that could not be completed, falling back to the last good answer.
	 *
	 * Showing a stale answer with a note beats showing nothing: the merchant
	 * still learns whether the feature was on, and learns that we could not
	 * check just now, which are two different facts.
	 *
	 * @param string $message Why the live read failed.
	 * @return array A state array, possibly the previous one marked stale.
	 */
	private static function failure( $message ) {
		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			$cached['stale'] = true;
			$cached['error'] = $message;
			return $cached;
		}

		return array(
			'ok'         => false,
			'error'      => $message,
			'stale'      => false,
			'enabled'    => false,
			'autoSend'   => false,
			'template'   => null,
			'sending'    => false,
			'storeCount' => 0,
			'store'      => null,
		);
	}

	/**
	 * This WooCommerce store among the company's stores.
	 *
	 * The configuration is company-wide, but what a merchant in wp-admin needs
	 * to know is about THIS store: the live run on abayamodern.com (2026-10-18)
	 * showed «Stores Inboxy can see: 4» and promised an order note and a tag,
	 * while this store had inherited confirmation with write-back off. Matched
	 * by host, else the company's only WooCommerce store (a company has one
	 * WooCommerce connection).
	 *
	 * @param array $stores The `stores` list from Inboxy's config (disconnected ones excluded).
	 * @return array|null `array( 'covered' => bool, 'writeBack' => string|null )`, or null.
	 */
	public static function this_store( array $stores ) {
		$woo = array_values(
			array_filter(
				$stores,
				function ( $store ) {
					return is_array( $store ) && isset( $store['platform'] ) && 'WOOCOMMERCE' === $store['platform'];
				}
			)
		);
		if ( empty( $woo ) ) {
			return null;
		}

		$site  = self::host( function_exists( 'get_site_url' ) ? get_site_url() : '' );
		$match = null;
		foreach ( $woo as $store ) {
			if ( '' !== $site && isset( $store['domain'] ) && self::host( (string) $store['domain'] ) === $site ) {
				$match = $store;
				break;
			}
		}
		if ( null === $match && 1 === count( $woo ) ) {
			$match = $woo[0];
		}
		if ( null === $match ) {
			return null;
		}

		return array(
			'covered'   => ! empty( $match['covered'] ),
			'writeBack' => isset( $match['writeBack'] ) && is_string( $match['writeBack'] ) && '' !== $match['writeBack'] ? $match['writeBack'] : null,
		);
	}

	/**
	 * A URL's host, lower-cased and without `www.`, for comparing two spellings of one site.
	 *
	 * @param string $url A URL or a bare domain.
	 * @return string The host, or '' when there is none.
	 */
	private static function host( $url ) {
		$url  = trim( (string) $url );
		$host = wp_parse_url( false === strpos( $url, '://' ) ? 'https://' . $url : $url, PHP_URL_HOST );
		return is_string( $host ) ? preg_replace( '/^www\./', '', strtolower( $host ) ) : '';
	}

	/**
	 * The merchant's own name for a WooCommerce order status slug.
	 *
	 * @param string $slug A status slug as Inboxy stores it, e.g. `processing`.
	 * @return string The store's label for it, or the slug itself.
	 */
	public static function status_label( $slug ) {
		$slug = (string) $slug;
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$statuses = wc_get_order_statuses();
			$key      = 0 === strpos( $slug, 'wc-' ) ? $slug : 'wc-' . $slug;
			if ( isset( $statuses[ $key ] ) ) {
				return (string) $statuses[ $key ];
			}
		}
		return $slug;
	}

	/**
	 * Whether the two switches can be turned on at all.
	 *
	 * A toggle a merchant can flip while nothing will actually send is worse
	 * than a disabled one, because it looks like it worked.
	 *
	 * Defined as "nothing is blocking", deliberately, rather than as its own
	 * list of conditions. The first version of this checked the template and
	 * forgot the store count, so a merchant with no connected store was shown
	 * the sentence "Inboxy does not see a connected store" above two switches
	 * they could happily turn on — the exact contradiction this tab exists to
	 * remove. One condition, read two ways, cannot drift.
	 *
	 * @param array $state A state array from state().
	 * @return bool True when the switches are safe to offer.
	 */
	public static function can_enable( array $state ) {
		return '' === self::blocker( $state );
	}

	/**
	 * The sentence explaining why the switches are disabled, if they are.
	 *
	 * Each case names the ONE thing the merchant has to go and do, because
	 * "it did not send" with three possible causes is what this whole tab
	 * exists to replace.
	 *
	 * @param array $state A state array from state().
	 * @return string A sentence, or '' when nothing is blocking.
	 */
	public static function blocker( array $state ) {
		if ( ! $state['ok'] ) {
			return $state['error'];
		}
		// A state cached by an older plugin version has no `store`; fall back to
		// the company-wide count it did have rather than claiming the store is gone.
		$sees_store = array_key_exists( 'store', $state ) ? null !== $state['store'] : $state['storeCount'] > 0;
		if ( ! $sees_store ) {
			return __( 'Inboxy does not see this store yet. Finish connecting on the Connection tab.', 'inboxy-for-woocommerce' );
		}
		if ( null === $state['template'] && ! empty( $state['stale'] ) && '' !== (string) $state['error'] ) {
			// The template status could not be read; that is the reason, not a missing template.
			return (string) $state['error'];
		}
		if ( null === $state['template'] ) {
			return __( 'No WhatsApp template is active yet. Choose and submit one in Inboxy — WhatsApp requires an approved template before a business can message a customer first.', 'inboxy-for-woocommerce' );
		}
		if ( 'APPROVED' !== $state['template'] ) {
			return sprintf(
				/* translators: %s: Meta's own status for the template, e.g. PENDING or REJECTED. */
				__( 'Your WhatsApp template is %s. Meta has to approve it before any confirmation can be sent.', 'inboxy-for-woocommerce' ),
				strtolower( (string) $state['template'] )
			);
		}

		return '';
	}
}
