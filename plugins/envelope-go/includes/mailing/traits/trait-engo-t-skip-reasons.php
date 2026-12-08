<?php defined( 'WPINC' ) || exit;

/**
 * The trait adds the `skip_reasons_arr`.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * The trait adds the `skip_reasons_arr` property and `set_skip_reasons_arr`,
 * `get_skip_reasons_arr` methods.
 * 
 * These methods allow you to:
 *    - set(add) skip reasons;
 *    - get skip reasons array.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing/traits
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 * @depends    classes:     
 *             traits:     
 *             methods:     
 *             functions:   
 *             constants:   
 *             variable:    
 */
trait ENGO_T_Skip_Reasons {

	/**
	 * Sip reasons array.
	 * @var array
	 */
	protected $skip_reasons_arr = [];

	/**
	 * Set(add) skip reasons.
	 *
	 * @param string $v
	 * 
	 * @return void
	 */
	public function set_skip_reasons_arr( string $v ) {
		$this->skip_reasons_arr[] = $v;
	}

	/**
	 * Get skip reasons array.
	 * 
	 * @return array
	 */
	public function get_skip_reasons_arr() {
		return $this->skip_reasons_arr;
	}

}
