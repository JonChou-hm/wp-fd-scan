<?php
/**
 * Interface de usuário para a aba de exclusão de arquivos - Versão Promocional
 *
 * @package codir2me-cdn
 * @subpackage Admin
 * @since 1.0.0
 */

// Impedir acesso direto.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe para gerenciar a interface de usuário da aba de exclusão de arquivos
 * Versão promocional que direciona para a versão completa do plugin
 */
class CODIR2ME_Admin_UI_Delete {

	/**
	 * Instância da classe de administração
	 *
	 * @var codir2me_Admin
	 */
	private $admin;

	/**
	 * Construtor
	 *
	 * @param codir2me_Admin $admin Instância da classe de administração.
	 */
	public function __construct( $admin ) {
		$this->admin = $admin;
	}

	/**
	 * Renderiza a página de exclusão de arquivos promocional
	 *
	 * @return void
	 */
	public function codir2me_render() {
		// Verificar permissões.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'codirun-codir2me-cdn' ) );
		}

		// Verificar nonce para segurança.
		if ( isset( $_POST['codir2me_delete_action'] ) ) {
			if ( ! isset( $_POST['codir2me_delete_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codir2me_delete_nonce'] ) ), 'codir2me_delete_action' ) ) {
				wp_die( esc_html__( 'Erro de segurança. Tente novamente.', 'codirun-codir2me-cdn' ) );
			}
		}

		?>
		<div class="wrap codir2me-admin-wrapper">
			<!-- Banner promocional principal -->
			<div class="codir2me-promotion-banner">
				<div class="codir2me-promotion-content">
					<div class="codir2me-promotion-icon">
						<span class="dashicons dashicons-trash"></span>
					</div>
					<div class="codir2me-promotion-text">
						<h2><?php esc_html_e( 'Funcionalidade Premium: Exclusão de Arquivos', 'codirun-codir2me-cdn' ); ?></h2>
						<p><?php esc_html_e( 'Esta funcionalidade está disponível apenas na versão completa do plugin.', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Benefícios da versão completa -->
			<div class="codir2me-benefits-section">
				<h3><?php esc_html_e( 'Benefícios da Versão Premium:', 'codirun-codir2me-cdn' ); ?></h3>
				<div class="codir2me-benefits-grid">
					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-update"></span>
						</div>
						<h4><?php esc_html_e( 'Exclusão Automática', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Configure a exclusão automática de imagens no R2 quando removidas do WordPress', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-admin-tools"></span>
						</div>
						<h4><?php esc_html_e( 'Economia de Espaço', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Limpe seu bucket R2 para economizar espaço', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-admin-settings"></span>
						</div>
						<h4><?php esc_html_e( 'Controle Preciso', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Controle precisamente quais miniaturas devem ser excluídas automaticamente', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-performance"></span>
						</div>
						<h4><?php esc_html_e( 'Bucket Organizado', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Mantenha seu bucket R2 organizado e otimizado, evitando acúmulo de arquivos não utilizados', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Seção de call to action -->
			<div class="codir2me-cta-section">
				<h3><?php esc_html_e( 'Obtenha Acesso Completo', 'codirun-codir2me-cdn' ); ?></h3>
				<p><?php esc_html_e( 'Tenha controle total sobre seus arquivos no CDN com exclusão inteligente e segura.', 'codirun-codir2me-cdn' ); ?></p>
				<a href="https://codirun.com/plugin/r2cdn" class="button button-primary button-hero" target="_blank">
					<?php esc_html_e( 'Adquirir Versão Completa', 'codirun-codir2me-cdn' ); ?>
				</a>
			</div>
		</div>

		<?php
	}
}