<?php defined( 'WPINC' ) || exit;

/**
 * The class return the Settings page of the plugin Envelope Go.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.5.2 (02-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/admin/partials/statistics-page
 */

/**
 * The class return the Statistics page of the plugin Envelope Go.
 * 
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/admin/partials/statistics-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Statistics_Page {

	/**
	 * The name of the current tab.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $current_display = 'list_mails';

	/**
	 * Current mail ID.
	 * 
	 * @since 0.1.0
	 * @access private
	 * @var string
	 */
	private $campaign_id = null;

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

		if ( isset( $_GET['campaign_id'] ) ) {
			$this->campaign_id = sanitize_key( $_GET['campaign_id'] );
		}

		if ( isset( $_GET['tab'] ) ) {
			$this->current_tab = sanitize_text_field( $_GET['tab'] );
		}

	}

	/**
	 * Render the statistics page.
	 * 
	 * @return void
	 */
	public function render() {

		$view_arr = [
			'campaign_id' => $this->get_current_campaign_id(),
			'current_display' => $this->get_current_display(),
			'tab_name' => $this->get_current_tab_name(),
			'tabs_arr' => $this->get_tabs_arr()
		];

		switch ( $this->get_current_display() ) {
			case 'statistics_details':

				// страница подробной статистки по конкретной рассылке
				include_once __DIR__ . '/class-engo-statistics-details-list-table.php';
				include_once __DIR__ . '/views/html-admin-statistics-details.php';

				break;
			default: // 'list_mails'

				// страница со списком рассылок
				include_once __DIR__ . '/class-engo-statistics-list-table.php';
				include_once __DIR__ . '/views/html-admin-statistics.php';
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
	 * Get the current `mail ID`.
	 * 
	 * @return string
	 */
	private function get_current_campaign_id() {
		return $this->campaign_id;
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
	 * @return array `['main_tab' => 'Main statistics', TAB_NAME => TAB_LABEL...]`
	 */
	private function get_tabs_arr() {

		$tabs_arr = [
			'main_tab' => sprintf( '%s',
				__( 'Main statistics', 'envelope-go' )
			)
		];
		$tabs_arr = apply_filters(
			'engo_f_tabs_arr',
			$tabs_arr,
			[ 'campaign_id' => $this->get_current_campaign_id() ]
		);
		return $tabs_arr;

	}

}
