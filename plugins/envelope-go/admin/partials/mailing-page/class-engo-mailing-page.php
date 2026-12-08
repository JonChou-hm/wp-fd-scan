<?php defined( 'WPINC' ) || exit;

/**
 * The class return the Mailing page of the plugin Envelope Go.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/admin/partials/mailing-page
 */

/**
 * The class return the Mailing page of the plugin Envelope Go.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/admin/partials/mailing-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Page {

	/**
	 * The name of the current tab.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $current_display = 'list_mailings';

	/**
	 * Current mailing ID.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $mailing_id = null;

	/**
	 * The name of the current tab.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $current_tab = 'main_tab';

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since 0.1.0
	 */
	public function __construct() {

		if ( isset( $_GET['current_display'] ) ) {
			$this->current_display = sanitize_text_field( $_GET['current_display'] );
		}

		if ( isset( $_GET['mailing_id'] ) ) {
			if ( preg_match( '/^[0-9]+$/', sanitize_key( $_GET['mailing_id'] ) ) ) {
				$this->mailing_id = sanitize_key( $_GET['mailing_id'] );
			}
		}

		if ( isset( $_GET['tab'] ) ) {
			$this->current_tab = sanitize_text_field( $_GET['tab'] );
		}

	}

	/**
	 * Render the settings page.
	 * 
	 * @return void
	 */
	public function render() {

		$view_arr = [
			'mailing_id' => $this->get_current_mailing_id(),
			'current_display' => $this->get_current_display(),
			'tab_name' => $this->get_current_tab_name(),
			'tabs_arr' => $this->get_tabs_arr()
		];

		switch ( $this->get_current_display() ) {
			case 'settings_mailing':

				// страница редактирования данных рассылки
				include_once __DIR__ . '/views/html-admin-settings-mailing.php';

				break;
			default: // 'list_mailings'

				// страница со списком рассылок
				include_once __DIR__ . '/class-engo-mailings-list-table.php';
				include_once __DIR__ . '/views/html-admin-list-mailings.php';
		}

	}

	/**
	 * Get the current display of the `Settings page` of this plugin.
	 * 
	 * @return string
	 */
	private function get_current_display() {
		return $this->current_display;
	}

	/**
	 * Get the current `mailing ID`.
	 * 
	 * @return string
	 */
	private function get_current_mailing_id() {
		return $this->mailing_id;
	}

	/**
	 * Get the current `tab`.
	 * 
	 * @return string
	 */
	private function get_current_tab_name() {
		return $this->current_tab;
	}

	/**
	 * Get tabs array.
	 * 
	 * @return array `['main_tab' => 'Main settings', TAB_NAME => TAB_LABEL...]`
	 */
	private function get_tabs_arr() {

		$tabs_arr = [
			'main_tab' => sprintf( '%s',
				__( 'Main settings', 'envelope-go' )
			),
			'mailing_rules_tab' => sprintf( '%s',
				__( 'Mailing rules', 'envelope-go' )
			)
		];
		$tabs_arr = apply_filters(
			'engo_f_tabs_arr',
			$tabs_arr,
			[ 'mailing_id' => $this->get_current_mailing_id() ]
		);
		return $tabs_arr;

	}

}