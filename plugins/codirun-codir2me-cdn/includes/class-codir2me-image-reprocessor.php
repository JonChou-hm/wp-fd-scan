<?php
/**
 * Classe responsável por gerenciar o reprocessamento e reenvio de imagens para o R2 - Versão Promocional
 *
 * @package Codirun_R2_Media_Static_CDN
 */

// Evitar acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe CODIR2ME_Image_Reprocessor.
 *
 * Responsável por gerenciar o reprocessamento e reenvio de imagens para o R2.
 */
class CODIR2ME_Image_Reprocessor {
	/**
	 * Instância da classe de administração.
	 *
	 * @var object
	 */
	private $admin;

	/**
	 * Construtor.
	 *
	 * @param object $admin Instância da classe de administração.
	 */
	public function __construct( $admin ) {
		$this->admin = $admin;
	}

	/**
	 * Renderiza a interface de reprocessamento de imagens - Versão Promocional
	 */
	public function codir2me_render() {
		// Verificar permissões.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'codirun-codir2me-cdn' ) );
		}

		// Verificar nonce para segurança.
		if ( isset( $_POST['codir2me_reprocess_action'] ) ) {
			if ( ! isset( $_POST['codir2me_reprocess_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codir2me_reprocess_nonce'] ) ), 'codir2me_reprocess_action' ) ) {
				wp_die( esc_html__( 'Erro de segurança. Tente novamente.', 'codirun-codir2me-cdn' ) );
			}
		}

		?>
		<div class="wrap codir2me-admin-wrapper">
			<!-- Banner promocional principal -->
			<div class="codir2me-promotion-banner">
				<div class="codir2me-promotion-content">
					<div class="codir2me-promotion-icon">
						<span class="dashicons dashicons-update"></span>
					</div>
					<div class="codir2me-promotion-text">
						<h2><?php esc_html_e( 'Funcionalidade Premium: Reprocessar Imagens', 'codirun-codir2me-cdn' ); ?></h2>
						<p><?php esc_html_e( 'Esta funcionalidade premium permite reprocessar imagens existentes com novas configurações de otimização sem precisar fazer novo upload de tudo.', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Benefícios da versão completa -->
			<div class="codir2me-benefits-section">
				<h3><?php esc_html_e( 'Benefícios da Versão Premium:', 'codirun-codir2me-cdn' ); ?></h3>
				<div class="codir2me-benefits-grid">
					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-format-image"></span>
						</div>
						<h4><?php esc_html_e( 'Atualize para Novos Formatos', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Atualize facilmente imagens existentes para novos formatos', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-admin-settings"></span>
						</div>
						<h4><?php esc_html_e( 'Novas Configurações', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Aplique diferentes configurações de otimização a imagens já enviadas', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-clock"></span>
						</div>
						<h4><?php esc_html_e( 'Economia de Tempo', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Economize tempo evitando o reenvio completo de todas as imagens', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-yes"></span>
						</div>
						<h4><?php esc_html_e( 'Site Atualizado', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Mantenha seu site atualizado com os formatos de imagem mais recentes', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Seção de call to action -->
			<div class="codir2me-cta-section">
				<h3><?php esc_html_e( 'Obtenha Acesso Completo', 'codirun-codir2me-cdn' ); ?></h3>
				<p><?php esc_html_e( 'Reprocesse suas imagens com configurações avançadas e mantenha seu site sempre atualizado com as melhores práticas.', 'codirun-codir2me-cdn' ); ?></p>
				<a href="https://codirun.com/plugin/r2cdn" class="button button-primary button-hero" target="_blank">
					<?php esc_html_e( 'Adquirir Versão Completa', 'codirun-codir2me-cdn' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}