<?php
/**
 * Classe que gerencia a interface de usuário para a otimização de imagens - Versão Promocional
 *
 * @package Codirun_R2_Media_Static_CDN
 */

// Evitar acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe responsável pela interface de usuário do otimizador de imagens.
 */
class CODIR2ME_Admin_UI_Optimizer {
	/**
	 * Instância da classe de administração.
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
	 * Renderiza a aba de otimização de imagens
	 */
	public function codir2me_render() {
		// Verificar permissões.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'codirun-codir2me-cdn' ) );
		}

		// Verificar nonce para segurança.
		if ( isset( $_POST['codir2me_optimization_action'] ) ) {
			if ( ! isset( $_POST['codir2me_optimization_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codir2me_optimization_nonce'] ) ), 'codir2me_optimization_action' ) ) {
				wp_die( esc_html__( 'Erro de segurança. Tente novamente.', 'codirun-codir2me-cdn' ) );
			}
		}

		?>
		<div class="wrap codir2me-admin-wrapper">
			<!-- Banner promocional principal -->
			<div class="codir2me-promotion-banner">
				<div class="codir2me-promotion-content">
					<div class="codir2me-promotion-icon">
						<span class="dashicons dashicons-images-alt2"></span>
					</div>
					<div class="codir2me-promotion-text">
						<h2><?php esc_html_e( 'Funcionalidade Premium: Otimização de Imagens', 'codirun-codir2me-cdn' ); ?></h2>
						<p><?php esc_html_e( 'Esta funcionalidade premium permite comprimir e converter automaticamente suas imagens para formatos modernos, reduzindo o tamanho dos arquivos sem perder qualidade.', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Benefícios da versão completa -->
			<div class="codir2me-benefits-section">
				<h3><?php esc_html_e( 'Benefícios da Versão Premium:', 'codirun-codir2me-cdn' ); ?></h3>
				<div class="codir2me-benefits-grid">
					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-performance"></span>
						</div>
						<h4><?php esc_html_e( 'Compressão Inteligente', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Compressão de imagens para reduzir o tamanho sem perder qualidade', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-update"></span>
						</div>
						<h4><?php esc_html_e( 'Formatos Modernos', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Conversão automática para formatos modernos como WebP e AVIF', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-admin-settings"></span>
						</div>
						<h4><?php esc_html_e( 'Configurações Personalizáveis', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Configurações personalizáveis de qualidade e compressão', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-clock"></span>
						</div>
						<h4><?php esc_html_e( 'Performance Melhorada', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Economize largura de banda e acelere o carregamento do seu site', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Seção de call to action -->
			<div class="codir2me-cta-section">
				<h3><?php esc_html_e( 'Obtenha Acesso Completo', 'codirun-codir2me-cdn' ); ?></h3>
				<p><?php esc_html_e( 'Otimize suas imagens automaticamente com compressão inteligente e formatos modernos para uma performance excepcional.', 'codirun-codir2me-cdn' ); ?></p>
				<a href="https://codirun.com/plugin/r2cdn" class="button button-primary button-hero" target="_blank">
					<?php esc_html_e( 'Adquirir Versão Completa', 'codirun-codir2me-cdn' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}