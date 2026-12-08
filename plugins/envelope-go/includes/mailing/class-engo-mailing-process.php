<?php defined( 'WPINC' ) || exit;

/**
 * Отправляет письма в цикле.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.7.1 (27-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Отправляет письма в цикле.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Process {

	/**
	 * Mailing ID.
	 * 
	 * @access private
	 * @var string
	 */
	private $mailing_id; // или public, если нужно

	/**
	 * The maximum number of email messages sent in one minute.
	 * 
	 * @access private
	 * @var int
	 */
	private $emails_per_minute_limit; // или public, если нужно

	/**
	 * Constructor.
	 *
	 * @param string $mailing_id Mailing ID.
	 */
	public function __construct( string $mailing_id ) {

		$this->mailing_id = $mailing_id;
		$this->emails_per_minute_limit = (int) ENGO_Options::settings_get(
			'engo_emails_per_minute_limit',
			'10',
			$this->get_mailing_id(),
			'engo'
		);

	}

	/**
	 * Запускает отправку писем в цикле.
	 * 
	 * @return void
	 */
	public function run() {

		$mailing_rules = ENGO_Options::settings_get(
			'engo_mailing_rules',
			'one_time_email',
			$this->get_mailing_id(),
			'engo'
		);

		switch ( $mailing_rules ) {
			case 'one_time_email':

				$r = new ENGO_Mailing_Rule_One_Time_Email( $this->get_mailing_id(), $this->get_emails_per_minute_limit() );
				$r->run();

				break;
			case 'post_purchase_automated_email':

				$r = new ENGO_Mailing_Rule_Post_Purchase_Automated_Email( $this->get_mailing_id() );
				$r->run();

				break;
			case 'email_series':

				// email_series не требует запуска — каждое письмо само по себе
				// ничего не делаем здесь

				break;
			default:

				ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; ERROR: %2$s "%3$s"; %4$s: %5$s; %6$s: %7$s',
					$this->get_mailing_id(),
					__( 'Unknown rule', 'envelope-go' ),
					$mailing_rules,
					__( 'File', 'envelope-go' ),
					'class-engo-mailing-process.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );
		}

	}

	/**
	 * Get mailing ID.
	 * 
	 * @return string
	 */
	public function get_mailing_id() {
		return $this->mailing_id;
	}

	/**
	 * Get the maximum number of email messages sent in one minute.
	 * 
	 * @return int
	 */
	public function get_emails_per_minute_limit() {
		return (int) $this->emails_per_minute_limit;
	}

}
