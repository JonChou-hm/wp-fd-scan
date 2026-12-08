<?php
/**
 * The block checkout validates fields in the browser, and says so with its own strings. One of them,
 * the general "Please enter a valid %s", is missing from WooCommerce's Bulgarian pack - the pack has
 * the e-mail, postcode and password wordings, just not this one. So a Bulgarian shop shows the buyer
 * a half-English sentence with a Bulgarian field name in it: "Please enter a valid телефон".
 *
 * Nothing in PHP can reach it: the sentence is built in JavaScript, where the gettext filters do not
 * apply. What does reach it is wp.i18n's own store, which the page fills from the language pack and
 * which takes a later addition. So the wording is added there, after the pack has had its say, and
 * only if the pack really left the string in English - the day WooCommerce translates it, its own
 * wording wins and this does nothing.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

final class BlockBulgarian {

	/** The script the block cart and checkout share; its validation messages live here. */
	private const HANDLE = 'wc-cart-checkout-base';

	/**
	 * What WooCommerce leaves in English, and what it should say in Bulgarian. The field name arrives
	 * lower-cased and in whatever case the shop named it, so the sentence is written to read correctly
	 * around any of them rather than agreeing with a gender it cannot know.
	 */
	/**
	 * A string of the same script that WooCommerce's Bulgarian pack does translate. On a site where the
	 * pack never installed, the whole checkout speaks English, and writing three Bulgarian sentences into
	 * it would only turn the mixed language around. So nothing is written unless this one came back
	 * translated. Should WooCommerce one day reword it, the gaps simply stop being filled.
	 */
	private const PACK_PROBE = 'Please enter a valid email address';

	private const MISSING = array(
		'Please enter a valid %s'                      => 'Моля, проверете полето "%s".',
		'Please check this box if you want to proceed.' => 'Моля, отметнете полето, за да продължите.',
		'Please select a valid option.'                => 'Моля, изберете една от възможностите.',
	);

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'fill_gaps' ), 20 );
	}

	public function fill_gaps(): void {
		if ( ! str_starts_with( determine_locale(), 'bg' ) || ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		$data = wp_json_encode( self::MISSING );
		if ( false === $data ) {
			return;
		}
		// Each wording is written only where the page still shows the English original, so a pack that
		// has caught up, or a shop that translated it itself, is never overwritten. setLocaleData merges
		// into the domain, leaving every other string of WooCommerce's as it was.
		wp_add_inline_script(
			self::HANDLE,
			'( function ( i18n, missing, probe ) {'
			. ' if ( ! i18n || ! i18n.setLocaleData ) { return; }'
			. ' if ( i18n.__( probe, "woocommerce" ) === probe ) { return; }'
			. ' var add = {};'
			. ' Object.keys( missing ).forEach( function ( key ) {'
			. ' if ( i18n.__( key, "woocommerce" ) === key ) { add[ key ] = [ missing[ key ] ]; }'
			. ' } );'
			. ' if ( Object.keys( add ).length ) { i18n.setLocaleData( add, "woocommerce" ); }'
			. ' } )( window.wp && window.wp.i18n, ' . $data . ', ' . wp_json_encode( self::PACK_PROBE ) . ' );',
			'after'
		);
	}
}
