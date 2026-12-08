<?php
/**
 * Classe responsável pela interface de administração da aba de manutenção
 *
 * @package Codirun_R2_Media_Static_CDN
 */

// Evitar acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe CODIR2ME_Admin_UI_Maintenance
 *
 * Gerencia a interface de administração da aba de manutenção do plugin
 */
class CODIR2ME_Admin_UI_Maintenance {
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
	 * Renderiza a aba de manutenção
	 */
	public function codir2me_render() {
		// Verificar permissões.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'codirun-codir2me-cdn' ) );
		}

		// Verificar nonce para segurança.
		if ( isset( $_POST['codir2me_maintenance_action'] ) ) {
			// Verificar se o nonce existe, depois sanitizar e verificar.
			if ( ! isset( $_POST['codir2me_maintenance_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codir2me_maintenance_nonce'] ) ), 'codir2me_maintenance_action' ) ) {
				wp_die( esc_html__( 'Erro de segurança. Tente novamente.', 'codirun-codir2me-cdn' ) );
			}
		}

		?>
		<div class="wrap codir2me-admin-wrapper">
			<!-- Banner promocional principal -->
			<div class="codir2me-promotion-banner">
				<div class="codir2me-promotion-content">
					<div class="codir2me-promotion-icon">
						<span class="dashicons dashicons-admin-tools"></span>
					</div>
					<div class="codir2me-promotion-text">
						<h2><?php esc_html_e( 'Funcionalidade Premium: Manutenção Avançada', 'codirun-codir2me-cdn' ); ?></h2>
						<p><?php esc_html_e( 'Esta funcionalidade premium oferece ferramentas avançadas para manutenção e gerenciamento do seu bucket R2.', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Benefícios da versão completa -->
			<div class="codir2me-benefits-section">
				<h3><?php esc_html_e( 'Benefícios da Versão Premium:', 'codirun-codir2me-cdn' ); ?></h3>
				<div class="codir2me-benefits-grid">
					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-database"></span>
						</div>
						<h4><?php esc_html_e( 'Resolver Inconsistências', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Resolva inconsistências entre os registros locais e os arquivos reais no R2', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-chart-bar"></span>
						</div>
						<h4><?php esc_html_e( 'Reconstruir Estatísticas', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Reconstrua estatísticas e metadados para corrigir problemas de contagem', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-trash"></span>
						</div>
						<h4><?php esc_html_e( 'Limpar Registros', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Limpe registros de imagens que não existem mais na biblioteca de mídia', 'codirun-codir2me-cdn' ); ?></p>
					</div>

					<div class="codir2me-benefit-card">
						<div class="codir2me-benefit-icon">
							<span class="dashicons dashicons-yes"></span>
						</div>
						<h4><?php esc_html_e( 'Marcar como Enviadas', 'codirun-codir2me-cdn' ); ?></h4>
						<p><?php esc_html_e( 'Marque facilmente todas as imagens como enviadas para corrigir problemas de status', 'codirun-codir2me-cdn' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Seção de call to action -->
			<div class="codir2me-cta-section">
				<h3><?php esc_html_e( 'Obtenha Acesso Completo', 'codirun-codir2me-cdn' ); ?></h3>
				<p><?php esc_html_e( 'Tenha controle total sobre a manutenção do seu bucket R2 com ferramentas avançadas de correção e otimização.', 'codirun-codir2me-cdn' ); ?></p>
				<a href="https://codirun.com/plugin/r2cdn" class="button button-primary button-hero" target="_blank">
					<?php esc_html_e( 'Adquirir Versão Completa', 'codirun-codir2me-cdn' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}