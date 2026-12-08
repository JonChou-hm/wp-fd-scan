<?php
/** Load only the assets required by the active admin tab. */

namespace CepCerto\Presentation\Admin;

final class AdminAssetController {
	public function enqueue( $hook ) {
		$menu_style = CEPCERTO_PLUGIN_DIR . 'assets/admin-menu.css';
		wp_enqueue_style( 'cepcerto-admin-menu', CEPCERTO_PLUGIN_URL . 'assets/admin-menu.css', array(), is_readable( $menu_style ) ? (string) filemtime( $menu_style ) : CEPCERTO_VERSION );

		if ( 'toplevel_page_cepcerto' !== $hook ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'sender'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		$this->script( 'cepcerto-admin-header', 'admin-header', $suffix, 'CepCertoAdmin', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonceSaldo' => wp_create_nonce( 'cepcerto_consultar_saldo' ),
			'balanceCacheKey' => 'cepcerto:balance:' . wp_hash( get_current_user_id() . '|' . wp_get_session_token() . '|' . cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' ) ),
		) );
		$sender_style = CEPCERTO_PLUGIN_DIR . 'assets/admin-sender.css';
		wp_enqueue_style( 'cepcerto-admin-sender', CEPCERTO_PLUGIN_URL . 'assets/admin-sender.css', array(), is_readable( $sender_style ) ? (string) filemtime( $sender_style ) : CEPCERTO_VERSION );

		if ( 'sender' === $tab ) {
			$this->script( 'cepcerto-admin-sender', 'admin-sender', $suffix, 'CepCertoSender', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonceCep' => wp_create_nonce( 'cepcerto_consultar_cep_origem' ),
				'nonceSave' => wp_create_nonce( 'cepcerto_salvar_remetente' ), 'cepError' => __( 'Não foi possível consultar o CEP.', 'cepcerto' ),
				'saving' => __( 'Salvando…', 'cepcerto' ), 'saved' => __( 'Dados salvos com sucesso.', 'cepcerto' ), 'saveError' => __( 'Não foi possível salvar os dados.', 'cepcerto' ),
			) );
		} elseif ( 'pedidos' === $tab ) {
			$this->script( 'cepcerto-admin-orders', 'admin-orders', $suffix, 'CepCertoOrders', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'cepcerto_etiqueta' ), 'urlRastreio' => \CEPCERTO_Api::URL_RASTREIO_ENCOMENDA,
				'nonceSaldo' => wp_create_nonce( 'cepcerto_consultar_saldo' ), 'nonceCredito' => wp_create_nonce( 'cepcerto_adicionar_credito' ),
			) );
		} elseif ( in_array( $tab, array( 'saldo', 'extrato' ), true ) ) {
			$this->script( 'cepcerto-admin-saldo', 'admin-saldo', $suffix, 'CepCertoSaldo', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonceSaldo' => wp_create_nonce( 'cepcerto_consultar_saldo' ),
				'nonceCredito' => wp_create_nonce( 'cepcerto_adicionar_credito' ), 'nonceFinanceiro' => wp_create_nonce( 'cepcerto_financeiro' ),
			) );
		} elseif ( 'settings' === $tab ) {
			$this->script( 'cepcerto-admin-settings', 'admin-settings', $suffix, 'CepCertoPackages', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'deleteConfirm' => __( 'Excluir esta embalagem?', 'cepcerto' ),
				'deleteNonce' => wp_create_nonce( 'cepcerto_delete_package' ), 'defaultNonce' => wp_create_nonce( 'cepcerto_default_package' ),
				'saving' => __( 'Salvando…', 'cepcerto' ), 'saveError' => __( 'Não foi possível salvar a embalagem.', 'cepcerto' ),
			) );
		} elseif ( 'logs' === $tab ) {
			$this->script( 'cepcerto-admin-logs', 'admin-logs', $suffix );
		}
	}

	private function script( $handle, $file, $suffix, $object = '', array $data = array() ) {
		$relative = 'assets/' . $file . $suffix . '.js';
		$path     = CEPCERTO_PLUGIN_DIR . $relative;
		$version  = is_readable( $path ) ? (string) filemtime( $path ) : CEPCERTO_VERSION;
		wp_enqueue_script( $handle, CEPCERTO_PLUGIN_URL . $relative, array(), $version, true );
		if ( '' !== $object ) {
			wp_localize_script( $handle, $object, $data );
		}
	}
}
