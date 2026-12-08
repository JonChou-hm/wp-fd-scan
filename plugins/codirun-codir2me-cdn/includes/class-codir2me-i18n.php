<?php
/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 *
 * @package    Codirun_R2_Media_Static_CDN
 * @subpackage Codirun_R2_Media_Static_CDN/includes
 */

// Prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Codirun_R2_Media_Static_CDN
 * @subpackage Codirun_R2_Media_Static_CDN/includes
 */
class CODIR2ME_I18n {

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		// Adicionar suporte para internacionalização de JavaScript.
		add_action( 'admin_enqueue_scripts', array( $this, 'codir2me_localize_admin_scripts' ), 20 );

		// Filtro para personalizar o carregamento de arquivos de tradução.
		add_filter( 'load_textdomain_mofile', array( $this, 'codir2me_load_simplified_locale_mofile' ), 10, 2 );

		// Hook para forçar locale específico do plugin.
		add_filter( 'plugin_locale', array( $this, 'codir2me_force_plugin_locale' ), 10, 2 );
	}

	/**
	 * Força o locale do plugin para inglês, exceto para pt_BR
	 *
	 * @param string $locale Locale atual.
	 * @param string $domain Text domain.
	 * @return string Locale modificado.
	 */
	public function codir2me_force_plugin_locale( $locale, $domain ) {
		// Verificar se é nosso plugin.
		if ( 'codirun-codir2me-cdn' !== $domain ) {
			return $locale;
		}

		// Se for português brasileiro, manter como está.
		if ( 'pt_BR' === $locale ) {
			return $locale;
		}

		// Para todos os outros idiomas, forçar inglês americano.
		return 'en_US';
	}

	/**
	 * Filtro customizado para carregar arquivo .mo com lógica específica.
	 *
	 * @param string $mofile Caminho para o arquivo .mo.
	 * @param string $domain Text domain.
	 * @return string Caminho modificado para o arquivo .mo.
	 */
	public function codir2me_load_simplified_locale_mofile( $mofile, $domain ) {
		// Verificar se é nosso plugin.
		if ( 'codirun-codir2me-cdn' !== $domain ) {
			return $mofile;
		}

		// Obter o locale atual.
		$current_locale = get_locale();

		// Determinar qual arquivo usar baseado na lógica customizada.
		if ( 'pt_BR' === $current_locale ) {
			$target_locale = 'pt_BR';
		} else {
			$target_locale = 'en_US';
		}

		// Construir o caminho do arquivo desejado.
		$plugin_dir    = dirname( $mofile );
		$target_mofile = $plugin_dir . '/codirun-codir2me-cdn-' . $target_locale . '.mo';

		// Verificar se o arquivo alvo existe.
		if ( file_exists( $target_mofile ) ) {
			return $target_mofile;
		}

		// Fallback para versões simplificadas.
		$simplified_locale = ( 'pt_BR' === $target_locale ) ? 'pt' : 'en';
		$simplified_mofile = $plugin_dir . '/codirun-codir2me-cdn-' . $simplified_locale . '.mo';

		if ( file_exists( $simplified_mofile ) ) {
			return $simplified_mofile;
		}

		// Retornar arquivo original se nada funcionar.
		return $mofile;
	}

	/**
	 * Localiza scripts do admin com strings traduzíveis.
	 *
	 * @param string $hook Hook da tela atual no admin.
	 * @since 1.0.0
	 */
	public function codir2me_localize_admin_scripts( $hook ) {
		// Verificar se estamos em uma página do plugin.
		if ( strpos( $hook, 'codirun-codir2me-cdn' ) === false ) {
			return;
		}

		// Strings traduzíveis para JavaScript.
		$i18n_strings = array(
			// Status e mensagens gerais.
			'active'                      => __( 'Ativo', 'codirun-codir2me-cdn' ),
			'inactive'                    => __( 'Inativo', 'codirun-codir2me-cdn' ),

			// Confirmações.
			'confirm_clear_logs'          => __( 'Tem certeza que deseja limpar todos os logs? Esta ação não pode ser desfeita.', 'codirun-codir2me-cdn' ),
			'confirm_reset_stats'         => __( 'Tem certeza que deseja redefinir todas as estatísticas de otimização? Esta ação não pode ser desfeita.', 'codirun-codir2me-cdn' ),
			'confirm_delete_batch'        => __( 'ATENÇÃO: Esta ação excluirá permanentemente os arquivos selecionados do seu bucket R2. O processo será executado em lotes.\n\nDeseja continuar?', 'codirun-codir2me-cdn' ),
			'confirm_stop_reprocess'      => __( 'Tem certeza que deseja parar o processo de reprocessamento? O progresso será perdido e você terá que recomeçar.', 'codirun-codir2me-cdn' ),

			// Logs e depuração.
			'log_details'                 => __( 'Detalhes do Log:', 'codirun-codir2me-cdn' ),
			'error_details'               => __( 'Detalhes do Erro:', 'codirun-codir2me-cdn' ),
			'connection_error'            => __( 'Erro de conexão. Por favor, tente novamente.', 'codirun-codir2me-cdn' ),
			'load_more_logs_error'        => __( 'Erro ao carregar mais logs:', 'codirun-codir2me-cdn' ),
			'load_more_logs_error_msg'    => __( 'Erro ao carregar mais logs. Por favor, tente novamente.', 'codirun-codir2me-cdn' ),

			// Upload automático.
			'upload_auto_success'         => __( 'Upload automático configurado com sucesso!', 'codirun-codir2me-cdn' ),
			'upload_auto_error'           => __( 'Erro ao configurar upload automático. Por favor, tente novamente.', 'codirun-codir2me-cdn' ),

			// Reprocessamento.
			'confirm_stop_title'          => __( 'Confirmar Interrupção', 'codirun-codir2me-cdn' ),
			'confirm_stop_message'        => __( 'Tem certeza que deseja parar o processo de reprocessamento? O processo será cancelado e você precisará recomeçar do início se quiser continuar.', 'codirun-codir2me-cdn' ),
			'confirm_button'              => __( 'Sim, Parar Reprocessamento', 'codirun-codir2me-cdn' ),
			'cancel_button'               => __( 'Não, Continuar Processando', 'codirun-codir2me-cdn' ),
			'stop_canceled'               => __( 'Operação cancelada. O reprocessamento continua.', 'codirun-codir2me-cdn' ),
			'loading_images'              => __( 'Carregando imagens processadas recentemente...', 'codirun-codir2me-cdn' ),
			'no_images_selected'          => __( 'Nenhuma imagem selecionada. Clique em "Selecionar Imagens" para escolher quais imagens processar.', 'codirun-codir2me-cdn' ),
			/* translators: %d: número de imagens selecionadas */
			'x_images_selected'           => __( '%d imagens selecionadas', 'codirun-codir2me-cdn' ),
			'remove'                      => __( 'Remover', 'codirun-codir2me-cdn' ),
			'select_images_title'         => __( 'Selecionar Imagens para Upload', 'codirun-codir2me-cdn' ),
			'select_images_button'        => __( 'Selecionar Imagens', 'codirun-codir2me-cdn' ),
			'error_loading_preview'       => __( 'Erro ao carregar visualização das imagens.', 'codirun-codir2me-cdn' ),
			'error_loading_preview_retry' => __( 'Erro ao carregar visualização das imagens. Tente novamente.', 'codirun-codir2me-cdn' ),
			'paused'                      => __( 'Pausado', 'codirun-codir2me-cdn' ),
			'running'                     => __( 'Executando', 'codirun-codir2me-cdn' ),

			// Strings relacionadas à otimização.
			'apply_preset_values'         => __( 'Aplicar Valores do Nível Selecionado', 'codirun-codir2me-cdn' ),
			'apply_preset_description'    => __( 'Isso aplicará os valores predefinidos do nível selecionado às configurações avançadas.', 'codirun-codir2me-cdn' ),
			'hide_advanced_settings'      => __( 'Esconder Configurações Avançadas', 'codirun-codir2me-cdn' ),
			'show_advanced_settings'      => __( 'Mostrar Configurações Avançadas', 'codirun-codir2me-cdn' ),
			'values_applied'              => __( 'Valores aplicados!', 'codirun-codir2me-cdn' ),
			'order_changed_notice'        => __( 'Ordem alterada. Clique em "Salvar Prioridade de Formatos" para aplicar as mudanças.', 'codirun-codir2me-cdn' ),
		);

		// Localizar o script de administração.
		wp_localize_script(
			'codir2me-admin-scripts', // O handle do seu script principal.
			'codir2me_i18n',          // Nome da variável JavaScript global.
			$i18n_strings            // Array de strings traduzíveis.
		);
	}
}
