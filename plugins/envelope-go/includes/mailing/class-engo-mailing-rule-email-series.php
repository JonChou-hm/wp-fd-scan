<?php defined( 'WPINC' ) || exit;

/**
 * Возвращает план для серии писем: по одному CRON-событию на каждое письмо.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.7.1 (25-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Возвращает план для серии писем: по одному CRON-событию на каждое письмо.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Rule_Email_Series {

	use ENGO_T_Skip_Reasons;

	/**
	 * Mailing ID.
	 * 
	 * @access private
	 * @var string
	 */
	private $mailing_id; // или public, если нужно

	/**
	 * Constructor.
	 *
	 * @param string $mailing_id Mailing ID.
	 */
	public function __construct( string $mailing_id ) {
		$this->mailing_id = $mailing_id;
	}

	/**
	 * Возвращает массив задач для серии писем.
	 *
	 * @return array Массив вида [
	 *     ['timestamp' => 1234567890, 'template_id' => 45, 'step' => 1],
	 *     ...
	 * ]
	 */
	public function get_schedule_plan() {

		$plan = [];

		for ( $i = 1; $i <= 5; $i++ ) {
			$status = ENGO_Options::settings_get(
				"engo_email_template_status_{$i}",
				'disabled',
				$this->get_mailing_id(),
				'engo'
			);
			if ( $status !== 'enabled' ) {
				continue;
			}

			$email_template_id = (int) ENGO_Options::settings_get(
				"engo_email_template_{$i}",
				0,
				$this->get_mailing_id(),
				'engo'
			);
			if ( $email_template_id <= 0 ) {
				continue;
			}

			$delay_days = (int) ENGO_Options::settings_get(
				"engo_email_delay_{$i}",
				0,
				$this->get_mailing_id(),
				'engo'
			);

			$plan[] = [
				'delay_seconds' => $delay_days * DAY_IN_SECONDS,
				'template_id' => $email_template_id,
				'step' => $i
			];
		}

		return $plan;

	}

	/**
	 * Get mailing ID.
	 * 
	 * @return string
	 */
	public function get_mailing_id() {
		return $this->mailing_id;
	}

}
