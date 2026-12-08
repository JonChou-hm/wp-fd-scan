<?php
/**
 * WooCommerce > Wholesale rules screen.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Admin;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Application\RuleRepository;
use WholesaleOrderRules\Application\RuleSerializer;

/**
 * Lists, edits and saves the order-wide rules.
 */
final class SettingsPage {

	const SLUG   = 'wsor-rules';
	const ACTION = 'wsor_save_rules';

	/**
	 * Repository.
	 *
	 * @var RuleRepository
	 */
	private $repository;

	/**
	 * Serializer.
	 *
	 * @var RuleSerializer
	 */
	private $serializer;

	/**
	 * Main plugin file, for the plugins screen link.
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Constructor.
	 *
	 * @param RuleRepository $repository  Repository.
	 * @param RuleSerializer $serializer  Serializer.
	 * @param string         $plugin_file Main plugin file.
	 */
	public function __construct( RuleRepository $repository, RuleSerializer $serializer, string $plugin_file ) {
		$this->repository  = $repository;
		$this->serializer  = $serializer;
		$this->plugin_file = $plugin_file;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $this->plugin_file ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the submenu under WooCommerce.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Wholesale rules', 'palletry-wholesale-order-rules' ),
			__( 'Wholesale rules', 'palletry-wholesale-order-rules' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adds a Settings link on the plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $this->page_url() ), esc_html__( 'Settings', 'palletry-wholesale-order-rules' ) )
		);
		return $links;
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$rules   = array_map( array( $this->serializer, 'to_array' ), $this->repository->all() );
		$rules[] = array(
			'id'      => '',
			'enabled' => true,
			'roles'   => array( 'wholesale_customer' ),
		);

		$view = array(
			'rules'  => $rules,
			'roles'  => wp_roles()->get_names(),
			'saved'  => isset( $_GET['wsor-saved'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only.
			'action' => self::ACTION,
		);

		include __DIR__ . '/views/settings-page.php';
	}

	/**
	 * Saves the submitted rules.
	 *
	 * @return void
	 */
	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change wholesale rules.', 'palletry-wholesale-order-rules' ), 403 );
		}

		check_admin_referer( self::ACTION );

		$submitted = isset( $_POST['wsor_rules'] ) && is_array( $_POST['wsor_rules'] )
			? map_deep( wp_unslash( $_POST['wsor_rules'] ), 'sanitize_text_field' )
			: array();

		$this->repository->save( $this->serializer->many_from_array( self::without_deleted( $submitted ) ) );

		wp_safe_redirect( add_query_arg( 'wsor-saved', '1', $this->page_url() ) );
		exit;
	}

	/**
	 * Drops rows marked for deletion and blank new rows.
	 *
	 * @param array<int|string, mixed> $rows Submitted rows.
	 * @return array<int, mixed>
	 */
	public static function without_deleted( array $rows ): array {
		return array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					if ( ! is_array( $row ) || ! empty( $row['delete'] ) ) {
						return false;
					}
					$is_new = '' === (string) ( $row['id'] ?? '' );
					$blank  = empty( $row['min_quantity'] ) && empty( $row['min_amount'] ) && empty( $row['discount'] );
					return ! ( $is_new && $blank );
				}
			)
		);
	}

	/**
	 * Settings screen URL.
	 *
	 * @return string
	 */
	private function page_url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}
}
