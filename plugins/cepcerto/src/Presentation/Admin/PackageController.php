<?php
/** Administrative endpoints for package presets. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Package\PackagePresetException;
use CepCerto\Application\Package\PackagePresetService;

final class PackageController {
	/** @var PackagePresetService */
	private $service;

	/** @var PackageListView */
	private $view;

	public function __construct( PackagePresetService $service, PackageListView $view ) {
		$this->service = $service;
		$this->view    = $view;
	}

	public function register() {
		add_action( 'admin_post_cepcerto_save_package', array( $this, 'save' ) );
		add_action( 'wp_ajax_cepcerto_save_package', array( $this, 'save' ) );
		add_action( 'admin_post_cepcerto_delete_package', array( $this, 'delete' ) );
		add_action( 'wp_ajax_cepcerto_delete_package', array( $this, 'delete' ) );
		add_action( 'admin_post_cepcerto_default_package', array( $this, 'make_default' ) );
		add_action( 'wp_ajax_cepcerto_default_package', array( $this, 'make_default' ) );
	}

	public function render() {
		$packages   = $this->service->all();
		$edit_id    = isset( $_GET['edit_package'] ) ? sanitize_key( wp_unslash( $_GET['edit_package'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_index = '' !== $edit_id ? $this->service->find_index( $packages, $edit_id ) : false;
		$model      = array(
			'packages' => $packages,
			'editing' => false !== $edit_index ? $packages[ $edit_index ] : array( 'id' => '', 'name' => '', 'width' => 15.2, 'height' => 10.5, 'length' => 20, 'weight' => 1 ),
			'is_editing' => false !== $edit_index,
			'limit_reached' => false === $edit_index && count( $packages ) >= PackagePresetService::MAX_PACKAGES,
			'list_html' => $this->view->render( $packages ),
			'notice' => isset( $_GET['package_notice'] ) ? sanitize_key( wp_unslash( $_GET['package_notice'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'notice_type' => isset( $_GET['notice_type'] ) ? sanitize_key( wp_unslash( $_GET['notice_type'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$view = CEPCERTO_PLUGIN_DIR . 'views/admin/packages.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}

	public function save() {
		$this->authorize( 'cepcerto_save_package' );
		$id = isset( $_POST['package_id'] ) ? sanitize_key( wp_unslash( $_POST['package_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().

		try {
			$result = $this->service->save(
				array(
					'id'     => $id,
					'name'   => isset( $_POST['package_name'] ) ? sanitize_text_field( wp_unslash( $_POST['package_name'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
					'width'  => $this->decimal_input( 'package_width' ),
					'height' => $this->decimal_input( 'package_height' ),
					'length' => $this->decimal_input( 'package_length' ),
					'weight' => $this->decimal_input( 'package_weight' ),
				)
			);
		} catch ( PackagePresetException $exception ) {
			$notice = $exception->getMessage();
			$message = 'limit' === $notice ? 'O limite de 20 embalagens foi atingido.' : 'Revise o nome, as medidas e o peso informados.';
			$this->error( $notice, $message, 422 );
		}

		$this->success( $result['packages'], $result['created'] ? 'created' : 'updated' );
	}

	public function delete() {
		$this->authorize( 'cepcerto_delete_package' );
		$id = isset( $_REQUEST['package_id'] ) ? sanitize_key( wp_unslash( $_REQUEST['package_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.

		try {
			$packages = $this->service->delete( $id );
		} catch ( PackagePresetException $exception ) {
			$notice = $exception->getMessage();
			$this->error( $notice, 'last' === $notice ? 'É necessário manter pelo menos uma embalagem.' : 'Embalagem não encontrada.', 'last' === $notice ? 422 : 404 );
		}

		$this->success( $packages, 'deleted' );
	}

	public function make_default() {
		$this->authorize( 'cepcerto_default_package' );
		$id = isset( $_REQUEST['package_id'] ) ? sanitize_key( wp_unslash( $_REQUEST['package_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.

		try {
			$packages = $this->service->make_default( $id );
		} catch ( PackagePresetException $exception ) {
			$this->error( 'missing', 'Embalagem não encontrada.', 404 );
		}

		$this->success( $packages, 'default' );
	}

	private function authorize( $nonce_action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'cepcerto' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private function decimal_input( $key ) {
		$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
		$value = preg_replace( '/[^0-9,.-]+/', '', trim( $value ) );
		if ( false !== strpos( $value, ',' ) ) {
			$value = str_replace( '.', '', $value );
			$value = str_replace( ',', '.', $value );
		}
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	private function success( array $packages, $notice ) {
		if ( wp_doing_ajax() ) {
			wp_send_json_success( array( 'count' => count( $packages ), 'html' => $this->view->render( $packages ) ) );
		}
		$this->redirect( $notice );
	}

	private function error( $notice, $message, $status ) {
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => $message ), $status );
		}
		$this->redirect( $notice, 'error' );
	}

	private function redirect( $notice, $type = 'success' ) {
		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'cepcerto', 'tab' => 'settings', 'package_notice' => sanitize_key( $notice ), 'notice_type' => sanitize_key( $type ) ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
