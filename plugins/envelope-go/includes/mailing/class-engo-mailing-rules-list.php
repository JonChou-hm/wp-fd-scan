<?php defined( 'WPINC' ) || exit;

/**
 * Sets the list of settings depending on the type of mailing list.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Sets the list of settings depending on the type of mailing list.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Rules_List {

	/**
	 * The rules of mailing array.
	 *
	 * @var array
	 */
	private $rules_arr;

	/**
	 * Сonstructor.
	 * 
	 * @param array $rules_arr
	 */
	public function __construct( array $rules_arr = [] ) {

		if ( empty( $rules_arr ) ) {
			$this->rules_arr = [
				'one_time_email' => [
					'email_recipients', 'email_template'
				],
				'email_series' => [
					'email_recipients', 'email_template_series_1', 'email_template_series_2',
					'email_template_series_3', 'email_template_series_4', 'email_template_series_5'
				],
				'post_purchase_automated_email' => [
					'email_recipients', 'email_template', 'email_trigger'
				]
			];
		} else {
			$this->rules_arr = $rules_arr;
		}

		$this->rules_arr = apply_filters( 'engo_f_set_rules_arr', $this->get_rules_arr() );

	}

	/**
	 * Get the rules of mailing array.
	 * 
	 * @return array
	 */
	public function get_rules_arr() {
		return $this->rules_arr;
	}

}