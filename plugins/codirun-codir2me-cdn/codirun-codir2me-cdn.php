<?php
/**
 * Plugin Name: Codirun R2 Media & Static CDN
 * Plugin URI: https://codirun.com/r2cdn
 * Description: Uploads static files (JS, CSS, SVG, fonts) and images to Cloudflare R2, changing their URLs to point to the CDN.
 * Version: 1.0.7
 * Author: Codirun
 * Author URI: https://codirun.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: codirun-codir2me-cdn
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.2
 *
 * @package Codirun_R2_Media_Static_CDN
 */

// Evitar acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Verificação de versão do WordPress.
if ( version_compare( get_bloginfo( 'version' ), '6.0', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'O plugin Codirun R2 Media & Static CDN requer WordPress 6.0 ou superior. Por favor, atualize o WordPress para usar este plugin.', 'codirun-codir2me-cdn' ); ?></p>
		</div>
			<?php
		}
	);

	// Desativar plugin.
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	deactivate_plugins( plugin_basename( __FILE__ ) );
	return;
}

// Verificação de versão do PHP.
if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'O plugin Codirun R2 Media & Static CDN requer PHP 8.2 ou superior. Por favor, entre em contato com seu provedor de hospedagem para atualizar sua versão do PHP.', 'codirun-codir2me-cdn' ); ?></p>
		</div>
			<?php
		}
	);

	// Desativar plugin.
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	deactivate_plugins( plugin_basename( __FILE__ ) );
	return;
}

// Definir constantes do plugin.
define( 'CODIR2ME_CDN_VERSION', '1.0.7' );
define( 'CODIR2ME_CDN_PLUGIN_FILE', __FILE__ );
define( 'CODIR2ME_CDN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CODIR2ME_CDN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CODIR2ME_CDN_INCLUDES_DIR', CODIR2ME_CDN_PLUGIN_DIR . 'includes/' );
define( 'CODIR2ME_CDN_ASSETS_DIR', CODIR2ME_CDN_PLUGIN_DIR . 'assets/' );
define( 'CODIR2ME_MAX_BATCH_SIZE', 1000 );
define( 'CODIR2ME_CRON_INTERVAL', 900 );
define( 'CODIR2ME_MEMORY_LIMIT', '512M' );

// Usar wp_upload_dir() para diretório de logs.
$upload_dir = wp_upload_dir();
define( 'CODIR2ME_CDN_LOGS_DIR', $upload_dir['basedir'] . '/codirun-codir2me-cdn-logs/' );

/**
 * Função para registrar logs de depuração
 * Usando WP_Filesystem em vez de file_put_contents direto
 *
 * @param string $message Mensagem a ser registrada.
 * @param string $type Tipo de log (debug, info, error).
 * @return bool Sucesso ou falha.
 */
function codir2me_cdn_log( $message, $type = 'debug' ) {
	// Verificar se o modo de depuração está ativado.
	if ( ! get_option( 'codir2me_debug_mode', false ) ) {
		return false;
	}

	// Inicializar WP_Filesystem.
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();

	// Certificar que o diretório de logs existe.
	if ( ! $wp_filesystem->exists( CODIR2ME_CDN_LOGS_DIR ) ) {
		$wp_filesystem->mkdir( CODIR2ME_CDN_LOGS_DIR, 0755, true );

		// Adicionar arquivo .htaccess para proteção usando WP_Filesystem.
		$htaccess_content = "Order Allow,Deny\nDeny from all\n";
		$wp_filesystem->put_contents( CODIR2ME_CDN_LOGS_DIR . '.htaccess', $htaccess_content, 0644 );

		// Adicionar index.php vazio para proteção usando WP_Filesystem.
		$wp_filesystem->put_contents( CODIR2ME_CDN_LOGS_DIR . 'index.php', '<?php // Silence is golden', 0644 );
	}

	// Formatar a mensagem.
	$timestamp = current_time( 'Y-m-d H:i:s' );
	$log_entry = "[{$timestamp}] [{$type}] {$message}\n";

	// Escrever no arquivo de log usando WP_Filesystem.
	$log_file         = CODIR2ME_CDN_LOGS_DIR . 'debug.log';
	$existing_content = '';

	if ( $wp_filesystem->exists( $log_file ) ) {
		$existing_content = $wp_filesystem->get_contents( $log_file );
	}

	return $wp_filesystem->put_contents( $log_file, $existing_content . $log_entry, 0644 );
}

/**
 * Função para limpar logs de depuração
 * Usando WP_Filesystem
 *
 * @return bool Sucesso ou falha.
 */
function codir2me_cdn_clear_logs() {
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();

	$log_file = CODIR2ME_CDN_LOGS_DIR . 'debug.log';
	if ( $wp_filesystem->exists( $log_file ) ) {
		return $wp_filesystem->delete( $log_file );
	}
	return true;
}

/**
 * Função para obter caminho relativo de forma segura (baseado na URL pública)
 *
 * @param string $file_path Caminho completo do arquivo no servidor.
 * @return string Caminho relativo baseado na estrutura de URL pública do site.
 */
function codir2me_get_relative_path( $file_path ) {
	// Normalizar o caminho do arquivo.
	$file_path = wp_normalize_path( $file_path );

	// Obter diretório base de uploads.
	$upload_dir     = wp_upload_dir();
	$upload_basedir = wp_normalize_path( $upload_dir['basedir'] );

	// Arquivo em /uploads.
	if ( strpos( $file_path, $upload_basedir ) === 0 ) {
		$relative_file_path = substr( $file_path, strlen( $upload_basedir ) );
		$relative_file_path = ltrim( $relative_file_path, '/' );

		$parsed_url = wp_parse_url( $upload_dir['baseurl'] );
		if ( isset( $parsed_url['path'] ) ) {
			return ltrim( $parsed_url['path'], '/' ) . '/' . $relative_file_path;
		}

		return $relative_file_path;
	}

	// Arquivo em /themes.
	$theme_root = wp_normalize_path( get_theme_root() );
	if ( strpos( $file_path, $theme_root ) === 0 ) {
		$relative_file_path = substr( $file_path, strlen( $theme_root ) );
		$relative_file_path = ltrim( $relative_file_path, '/' );

		$theme_root_uri = get_theme_root_uri();
		$parsed_url     = wp_parse_url( $theme_root_uri );

		if ( isset( $parsed_url['path'] ) ) {
			return ltrim( $parsed_url['path'], '/' ) . '/' . $relative_file_path;
		}

		return $relative_file_path;
	}

	// Arquivo em /plugins (dentro deste plugin).
	$plugin_dir = wp_normalize_path( CODIR2ME_CDN_PLUGIN_DIR );
	if ( strpos( $file_path, $plugin_dir ) === 0 ) {
		$relative_file_path = substr( $file_path, strlen( $plugin_dir ) );
		$relative_file_path = ltrim( $relative_file_path, '/' );

		$plugin_url = plugins_url( '', CODIR2ME_CDN_PLUGIN_FILE );
		$parsed_url = wp_parse_url( $plugin_url );

		if ( isset( $parsed_url['path'] ) ) {
			return ltrim( $parsed_url['path'], '/' ) . '/' . $relative_file_path;
		}

		return $relative_file_path;
	}

	// Arquivo dentro do wp-content (não plugins ou temas).
	$wp_content_dir = wp_normalize_path( dirname( CODIR2ME_CDN_PLUGIN_DIR ) );
	if ( strpos( $file_path, $wp_content_dir ) === 0 ) {
		$relative_file_path = substr( $file_path, strlen( $wp_content_dir ) );
		$relative_file_path = ltrim( $relative_file_path, '/' );

		$content_url = content_url();
		$parsed_url  = wp_parse_url( $content_url );

		if ( isset( $parsed_url['path'] ) ) {
			return ltrim( $parsed_url['path'], '/' ) . '/' . $relative_file_path;
		}

		return $relative_file_path;
	}

	// Caso não identifique, retorna o caminho como está.
	return $file_path;
}

/**
 * Função para obter diretório de uploads do plugin
 * Usando wp_upload_dir()
 *
 * @return string Caminho do diretório de uploads do plugin.
 */
function codir2me_get_uploads_dir() {
	$upload_dir = wp_upload_dir();
	return $upload_dir['basedir'] . '/codirun-codir2me-cdn/';
}

/**
 * Função para obter URL do diretório de uploads do plugin
 * Usando wp_upload_dir()
 *
 * @return string URL do diretório de uploads do plugin.
 */
function codir2me_get_uploads_url() {
	$upload_dir = wp_upload_dir();
	return $upload_dir['baseurl'] . '/codirun-codir2me-cdn/';
}

/**
 * Manipulador de erros PHP para registro em log de depuração.
 *
 * @param int    $errno   Nível do erro.
 * @param string $errstr  Mensagem de erro.
 * @param string $errfile Arquivo onde ocorreu o erro.
 * @param int    $errline Linha onde ocorreu o erro.
 * @return bool False para continuar com o manipulador padrão.
 */
function codir2me_php_error_handler( $errno, $errstr, $errfile, $errline ) {
	if ( get_option( 'codir2me_debug_mode', false ) ) {
		$error_type = __( 'PHP ERROR', 'codirun-codir2me-cdn' );
		switch ( $errno ) {
			case E_ERROR:
				$error_type = __( 'Fatal Error', 'codirun-codir2me-cdn' );
				break;
			case E_WARNING:
				$error_type = __( 'Warning', 'codirun-codir2me-cdn' );
				break;
			case E_NOTICE:
				$error_type = __( 'Notice', 'codirun-codir2me-cdn' );
				break;
			case E_DEPRECATED:
				$error_type = __( 'Deprecated', 'codirun-codir2me-cdn' );
				break;
		}

		codir2me_cdn_log( "[$error_type] $errstr in $errfile on line $errline", 'error' );
	}

	// Continuar com o manipulador de erros padrão.
	return false;
}

// Adicionar ação para registrar erros do PHP no log de depuração.
add_action( 'php_error_handler', 'codir2me_php_error_handler', 10, 4 );
add_action( 'upgrader_process_complete', 'codir2me_handle_update_complete', 10, 2 );

// Carregar classes na ordem correta.
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-uploader.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-assets-handler.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-images-handler.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-admin.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-static-media-cdn.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-image-reprocessor.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-i18n.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'class-codir2me-page-assets-auto-handler.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'admin/class-codir2me-admin-ui.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'admin/class-codir2me-admin-ui-delete.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'admin/class-codir2me-admin-ui-optimizer.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'admin/class-codir2me-admin-ui-general.php';
require_once CODIR2ME_CDN_INCLUDES_DIR . 'admin/codir2me-block-notices.php';

/**
 * Inicializar o plugin principal
 *
 * @return void
 */
function codir2me_static_media_cdn_init() {
	$codir2me_i18n = new CODIR2ME_I18n();

	// Verificar e agendar reprocessamento se necessário.
	if ( ! wp_next_scheduled( 'codir2me_background_reprocessing_event' ) && get_option( 'codir2me_reprocessing_status', false ) ) {
		$reprocessing_status = get_option( 'codir2me_reprocessing_status', array() );

		if ( isset( $reprocessing_status['in_progress'] ) &&
			$reprocessing_status['in_progress'] &&
			isset( $reprocessing_status['background_mode'] ) &&
			$reprocessing_status['background_mode'] &&
			( ! isset( $reprocessing_status['paused'] ) || ! $reprocessing_status['paused'] ) ) {

			wp_schedule_single_event( time() + 60, 'codir2me_background_reprocessing_event' );
		}
	}

	// Inicializar o plugin primeiro, antes de usá-lo.
	$plugin = new CODIR2ME_Static_Media_CDN();
	$plugin->codir2me_init();

	// Armazenar a instância em uma variável global para acesso posterior.
	global $codir2me_static_media_cdn;
	$codir2me_static_media_cdn = $plugin;

	// Verificar se todas as classes foram carregadas corretamente.
	$required_classes = array(
		'CODIR2ME_Uploader',
		'CODIR2ME_Assets_Handler',
		'CODIR2ME_Images_Handler',
		'CODIR2ME_Admin_UI',
		'CODIR2ME_Admin',
		'CODIR2ME_Static_Media_CDN',
		'CODIR2ME_Admin_UI_Optimizer',
		'CODIR2ME_Image_Reprocessor',
		'CODIR2ME_Admin_UI_General',
	);

	$all_classes_loaded = true;
	foreach ( $required_classes as $class_name ) {
		if ( ! class_exists( $class_name ) ) {
			$all_classes_loaded = false;
			break;
		}
	}

	if ( $all_classes_loaded ) {
		// Log apenas uma vez por ativação/atualização do plugin.
		$current_version = get_option( 'codir2me_classes_check_version', '' );
		if ( CODIR2ME_CDN_VERSION !== $current_version ) {
			codir2me_cdn_log( __( 'R2 Static & Media CDN: Todas as classes foram carregadas com sucesso.', 'codirun-codir2me-cdn' ), 'info' );
			update_option( 'codir2me_classes_check_version', CODIR2ME_CDN_VERSION );
		}
	} else {
		// Sempre logar erros de carregamento.
		codir2me_cdn_log( __( 'R2 Static & Media CDN: Falha ao carregar uma ou mais classes do plugin.', 'codirun-codir2me-cdn' ), 'error' );
	}
}

/**
 * Inicializa o handler de auto-upload de assets apenas uma vez
 *
 * @return void
 */
function codir2me_init_assets_handler() {
	// Só inicializar se CDN estiver ativo e handler não estiver já inicializado.
	if ( get_option( 'codir2me_is_cdn_active', false ) && ! isset( $GLOBALS['codir2me_page_assets_handler'] ) ) {
		$GLOBALS['codir2me_page_assets_handler'] = CODIR2ME_Page_Assets_Auto_Handler::codir2me_get_instance();

		// Log apenas uma vez por ativação do plugin, não por hora.
		if ( ! get_option( 'codir2me_assets_handler_initialized', false ) ) {
			codir2me_cdn_log( 'Handler de auto-upload de assets inicializado', 'info' );
			update_option( 'codir2me_assets_handler_initialized', true );
		}
	}
}

// Inicializar no admin quando CDN estiver ativo.
add_action(
	'admin_init',
	function () {
		if ( is_admin() && get_option( 'codir2me_is_cdn_active', false ) ) {
			codir2me_init_assets_handler();
		}
	}
);

// Inicializar no frontend quando CDN estiver ativo.
add_action(
	'wp_loaded',
	function () {
		if ( ! is_admin() && get_option( 'codir2me_is_cdn_active', false ) ) {
			codir2me_init_assets_handler();
		}
	}
);

add_action( 'init', 'codir2me_static_media_cdn_init' );

/**
 * Sistema Inteligente de Verificação de Arquivos
 * Hooks para verificação após atualizações
 */

// Hook principal - Só executa após atualizações.
add_action(
	'upgrader_process_complete',
	function ( $upgrader, $hook_extra ) {
		global $codir2me_static_media_cdn;

		if ( ! $codir2me_static_media_cdn ) {
			return;
		}

		$assets_handler = $codir2me_static_media_cdn->codir2me_get_assets_handler();
		if ( $assets_handler && method_exists( $assets_handler, 'codir2me_verify_after_update' ) ) {
			$assets_handler->codir2me_verify_after_update( $hook_extra );
		}
	},
	10,
	2
);

// Hook para verificação em lote (background).
add_action(
	'codir2me_batch_verify_files',
	function ( $files_to_check ) {
		global $codir2me_static_media_cdn;

		if ( ! $codir2me_static_media_cdn ) {
			return;
		}

		$assets_handler = $codir2me_static_media_cdn->codir2me_get_assets_handler();
		if ( $assets_handler && method_exists( $assets_handler, 'codir2me_batch_verify_files' ) ) {
			$assets_handler->codir2me_batch_verify_files( $files_to_check );
		}
	}
);

// Limpar lista quando reenviar arquivos.
add_action(
	'codir2me_files_uploaded',
	function () {
		global $codir2me_static_media_cdn;

		if ( ! $codir2me_static_media_cdn ) {
			return;
		}

		$assets_handler = $codir2me_static_media_cdn->codir2me_get_assets_handler();
		if ( $assets_handler && method_exists( $assets_handler, 'codir2me_clear_broken_files' ) ) {
			$assets_handler->codir2me_clear_broken_files();
		}
	}
);

// Fornece acesso à instância global do plugin.
add_filter(
	'codir2me_cdn_get_instance',
	function ( $instance ) {
		global $codir2me_static_media_cdn;
		if ( isset( $codir2me_static_media_cdn ) && is_object( $codir2me_static_media_cdn ) ) {
			return $codir2me_static_media_cdn;
		}
		return $instance;
	}
);

// Ações de ativação e desativação.
register_activation_hook( __FILE__, 'codir2me_static_media_cdn_activate' );
register_deactivation_hook( __FILE__, 'codir2me_static_media_cdn_deactivate' );

/**
 * Função executada na ativação do plugin.
 *
 * @return void
 */
function codir2me_static_media_cdn_activate() {
	// Iniciar output buffering para capturar qualquer saída indesejada.
	ob_start();

	// Inicializar WP_Filesystem.
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();

	// Criar os diretórios necessários.
	$directories = array(
		CODIR2ME_CDN_PLUGIN_DIR . 'vendor',
		CODIR2ME_CDN_INCLUDES_DIR,
		CODIR2ME_CDN_ASSETS_DIR,
		CODIR2ME_CDN_ASSETS_DIR . 'css',
		CODIR2ME_CDN_ASSETS_DIR . 'js',
		CODIR2ME_CDN_ASSETS_DIR . 'images',
	);

	foreach ( $directories as $dir ) {
		if ( ! $wp_filesystem->exists( $dir ) ) {
			$wp_filesystem->mkdir( $dir, 0755, true );
		}
	}

	// Criar diretório de logs usando WP_Filesystem.
	if ( ! $wp_filesystem->exists( CODIR2ME_CDN_LOGS_DIR ) ) {
		$wp_filesystem->mkdir( CODIR2ME_CDN_LOGS_DIR, 0755, true );

		// Adicionar arquivo .htaccess para proteção usando WP_Filesystem.
		$htaccess_content = "Order Allow,Deny\nDeny from all\n";
		$wp_filesystem->put_contents( CODIR2ME_CDN_LOGS_DIR . '.htaccess', $htaccess_content, 0644 );

		// Adicionar index.php vazio para proteção usando WP_Filesystem.
		$wp_filesystem->put_contents( CODIR2ME_CDN_LOGS_DIR . 'index.php', '<?php // Silence is golden', 0644 );
	}

	// Limpar status de reprocessamento em segundo plano.
	delete_option( 'codir2me_reprocessing_image_ids' );
	$reprocessing_status                = get_option( 'codir2me_reprocessing_status', array() );
	$reprocessing_status['in_progress'] = false;
	$reprocessing_status['paused']      = false;
	update_option( 'codir2me_reprocessing_status', $reprocessing_status );

	// Cancelar quaisquer eventos de reprocessamento agendados.
	$timestamp = wp_next_scheduled( 'codir2me_background_reprocessing_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_background_reprocessing_event' );
	}

	// Limpar qualquer resíduo de uploads anteriores.
	delete_option( 'codir2me_pending_files' );
	delete_option( 'codir2me_upload_status' );
	delete_option( 'codir2me_upload_error' );
	delete_option( 'codir2me_pending_images' );
	delete_option( 'codir2me_images_upload_status' );
	delete_option( 'codir2me_images_upload_error' );

	// Inicializar opções de rastreamento de miniaturas.
	if ( ! get_option( 'codir2me_uploaded_thumbnails_by_size' ) ) {
		add_option( 'codir2me_uploaded_thumbnails_by_size', array() );
	}

	// Inicializar cache de estatísticas de miniaturas.
	if ( ! get_option( 'codir2me_cached_thumbnails_info' ) ) {
		add_option( 'codir2me_cached_thumbnails_info', array() );
	}

	// Remover opção antiga do AWS SDK e adicionar nova do AsyncAws.
	delete_option( 'codir2me_assets_need_aws_sdk' );
	add_option( 'codir2me_assets_need_asyncaws_sdk', true );

	// Definir opções padrão para seleção de miniaturas se não existirem.
	if ( ! get_option( 'codir2me_thumbnail_option' ) ) {
		add_option( 'codir2me_thumbnail_option', 'all' );
	}

	if ( ! get_option( 'codir2me_selected_thumbnails' ) ) {
		add_option( 'codir2me_selected_thumbnails', array() );
	}

	// Inicializar opções de upload automático.
	if ( ! get_option( 'codir2me_auto_upload_static' ) ) {
		add_option( 'codir2me_auto_upload_static', false );
	}

	if ( ! get_option( 'codir2me_auto_upload_frequency' ) ) {
		add_option( 'codir2me_auto_upload_frequency', 'daily' );
	}

	if ( ! get_option( 'codir2me_upload_on_update' ) ) {
		add_option( 'codir2me_upload_on_update', false );
	}

	if ( ! get_option( 'codir2me_enable_versioning' ) ) {
		add_option( 'codir2me_enable_versioning', false );
	}

	if ( ! get_option( 'codir2me_file_upload_timestamps' ) ) {
		add_option( 'codir2me_file_upload_timestamps', array() );
	}

	// Nova configuração para upload automático de miniaturas.
	if ( ! get_option( 'codir2me_auto_upload_thumbnails' ) ) {
		add_option( 'codir2me_auto_upload_thumbnails', false );
	}

	// Migrar configurações do plugin antigo, se existir.
	if ( get_option( 'codir2me_access_key' ) && ! get_option( 'codir2me_is_images_cdn_active' ) ) {
		add_option( 'codir2me_is_images_cdn_active', false );
	}

	// Verificar versão ao atualizar.
	update_option( 'CODIR2ME_CDN_VERSION', CODIR2ME_CDN_VERSION );

	// Inicializar configurações do modo de depuração.
	if ( ! get_option( 'codir2me_debug_mode' ) ) {
		add_option( 'codir2me_debug_mode', false );
	}

	if ( ! get_option( 'codir2me_clean_logs_on_deactivate' ) ) {
		add_option( 'codir2me_clean_logs_on_deactivate', false );
	}

	// Limpar qualquer output capturado.
	ob_end_clean();
}

/**
 * Função executada na desativação do plugin.
 *
 * @return void
 */
function codir2me_static_media_cdn_deactivate() {
	// Limpar flags de inicialização.
	delete_option( 'codir2me_assets_handler_initialized' );
	delete_option( 'codir2me_classes_check_version' );

	// Limpar tarefas de reprocessamento em segundo plano.
	$timestamp = wp_next_scheduled( 'codir2me_background_reprocessing_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_background_reprocessing_event' );
	}

	// Limpar tarefas cron, caso existam.
	$timestamp = wp_next_scheduled( 'codir2me_cdn_cleanup_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_cdn_cleanup_event' );
	}

	// Limpar tarefa de upload automático.
	$timestamp = wp_next_scheduled( 'codir2me_auto_upload_cron' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_auto_upload_cron' );
	}

	// Limpar logs se a opção estiver ativada.
	if ( get_option( 'codir2me_clean_logs_on_deactivate', false ) ) {
		codir2me_cdn_clear_logs();
	}

	codir2me_cleanup_resend_cron();
}

/**
 * Exibir aviso sobre a necessidade do AsyncAws SDK.
 *
 * @return void
 */
function codir2me_static_media_sdk_notice() {
	// Verificar se estamos na página do plugin.
	$screen = get_current_screen();
	if ( ! isset( $screen->id ) || strpos( $screen->id, 'codirun-codir2me-cdn' ) === false ) {
		return;
	}

	if ( get_option( 'codir2me_assets_need_asyncaws_sdk' ) ) {
		?>
		<div class="notice notice-warning is-dismissible">
			<p><?php esc_html_e( 'O plugin R2 Static & Media CDN agora usa AsyncAws S3 para melhor performance. Por favor, instale o AsyncAws S3 executando:', 'codirun-codir2me-cdn' ); ?></p>
			<code>composer require async-aws/s3</code>
			<p><?php esc_html_e( 'Ou baixe e extraia manualmente na pasta vendor/ do plugin.', 'codirun-codir2me-cdn' ); ?></p>
		</div>
		<?php
	}
}

/**
 * Verificar disponibilidade do AsyncAws SDK e remover notificação se disponível.
 *
 * @return void
 */
function codir2me_static_media_check_sdk_availability() {
	if ( get_option( 'codir2me_assets_need_asyncaws_sdk' ) ) {
		if ( file_exists( CODIR2ME_CDN_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			require_once CODIR2ME_CDN_PLUGIN_DIR . 'vendor/autoload.php';
			if ( class_exists( 'AsyncAws\S3\S3Client' ) ) {
				delete_option( 'codir2me_assets_need_asyncaws_sdk' );
			}
		}
	}
}

/**
 * Manipula o hook de atualização completa de plugins/temas
 *
 * @param WP_Upgrader $upgrader  Instância do upgrader.
 * @param array       $hook_extra Array com informações extras sobre a atualização.
 * @return void
 */
function codir2me_handle_update_complete( $upgrader, $hook_extra ) {
	// Verificar se CDN está ativo.
	if ( ! get_option( 'codir2me_is_cdn_active', false ) ) {
		return;
	}

	$paths_to_clear = array();

	// Plugin atualizado.
	if ( isset( $hook_extra['type'] ) && 'plugin' === $hook_extra['type'] ) {
		if ( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
			// Múltiplos plugins.
			foreach ( $hook_extra['plugins'] as $plugin_file ) {
				$plugin_folder = dirname( $plugin_file );
				$relative_path = codir2me_get_plugin_relative_path( $plugin_folder );
				if ( $relative_path ) {
					$paths_to_clear[] = $relative_path;
				}
			}
		} elseif ( isset( $hook_extra['plugin'] ) ) {
			// Plugin único.
			$plugin_folder = dirname( $hook_extra['plugin'] );
			$relative_path = codir2me_get_plugin_relative_path( $plugin_folder );
			if ( $relative_path ) {
				$paths_to_clear[] = $relative_path;
			}
		}
	}

	// Tema atualizado.
	if ( isset( $hook_extra['type'] ) && 'theme' === $hook_extra['type'] ) {
		if ( isset( $hook_extra['themes'] ) && is_array( $hook_extra['themes'] ) ) {
			// Múltiplos temas.
			foreach ( $hook_extra['themes'] as $theme ) {
				$relative_path = codir2me_get_theme_relative_path( $theme );
				if ( $relative_path ) {
					$paths_to_clear[] = $relative_path;
				}
			}
		} elseif ( isset( $hook_extra['theme'] ) ) {
			// Tema único.
			$relative_path = codir2me_get_theme_relative_path( $hook_extra['theme'] );
			if ( $relative_path ) {
				$paths_to_clear[] = $relative_path;
			}
		}
	}

	// Sempre limpar cache se houver caminhos para limpar.
	if ( ! empty( $paths_to_clear ) ) {
		// Log da atualização detectada.
		$paths_str = implode( ', ', $paths_to_clear );
		if ( function_exists( 'codir2me_cdn_log' ) ) {
			codir2me_cdn_log(
				sprintf( 'Atualização detectada para os caminhos: %s', $paths_str ),
				'info'
			);
		}

		// Limpar cache primeiro.
		codir2me_clear_specific_cache( $paths_to_clear );

		// Se "Re-envio Automático" estiver ativo, acumular caminhos para re-envio.
		if ( get_option( 'codir2me_upload_on_update', false ) ) {
			// Acumular caminhos ao invés de sobrescrever.
			$existing_paths = get_option( 'codir2me_pending_resend_paths', array() );
			$all_paths      = array_merge( $existing_paths, $paths_to_clear );
			$all_paths      = array_unique( $all_paths ); // Remover duplicatas.

			// Salvar caminhos acumulados.
			update_option( 'codir2me_pending_resend_paths', $all_paths );

			// Só cancelar e reagendar se não há evento já agendado.
			$timestamp = wp_next_scheduled( 'codir2me_background_resend_event' );
			if ( ! $timestamp ) {
				// Agendar para 30 segundos depois (não bloqueia a atualização).
				wp_schedule_single_event( time() + 30, 'codir2me_background_resend_event' );

				if ( function_exists( 'codir2me_cdn_log' ) ) {
					codir2me_cdn_log(
						sprintf( 'Agendado re-envio em segundo plano para os caminhos: %s', implode( ', ', $all_paths ) ),
						'info'
					);
				}
			} elseif ( function_exists( 'codir2me_cdn_log' ) ) {
					codir2me_cdn_log(
						sprintf( 'Re-envio já agendado. Caminhos adicionados: %s', $paths_str ),
						'info'
					);
			}
		} elseif ( function_exists( 'codir2me_cdn_log' ) ) {
			codir2me_cdn_log(
				'Re-envio automático está desativado. Apenas o cache foi limpo.',
				'info'
			);
		}
	}
}

/**
 * Remove apenas os arquivos dos caminhos especificados do cache
 *
 * @param array $paths_to_clear Array com os caminhos que devem ter seus arquivos removidos do cache.
 * @return void
 */
function codir2me_clear_specific_cache( $paths_to_clear ) {
	$uploaded_files    = get_option( 'codir2me_uploaded_files', array() );
	$upload_timestamps = get_option( 'codir2me_upload_timestamps', array() );

	if ( empty( $uploaded_files ) ) {
		codir2me_cdn_log( 'Cache limpo seletivamente: nenhum arquivo na lista para limpar', 'info' );
		return;
	}

	$files_removed  = 0;
	$original_count = count( $uploaded_files );

	// Log dos caminhos que serão limpos.
	$paths_str = implode( ', ', $paths_to_clear );
	codir2me_cdn_log( "Iniciando limpeza seletiva de cache para os caminhos: {$paths_str}", 'info' );

	// Filtrar arquivos - remover apenas os dos caminhos atualizados.
	$uploaded_files = array_filter(
		$uploaded_files,
		function ( $file_path ) use ( $paths_to_clear, &$files_removed, &$upload_timestamps ) {

			foreach ( $paths_to_clear as $path ) {
				// Normalizar caminhos para comparação.
				$normalized_path = ltrim( str_replace( '\\', '/', $path ), '/' );
				$normalized_file = ltrim( str_replace( '\\', '/', $file_path ), '/' );

				// Verificar se o arquivo está no caminho que deve ser limpo.
				if ( strpos( $normalized_file, $normalized_path ) === 0 ) {
					// Arquivo está no caminho atualizado - remover.
					unset( $upload_timestamps[ $file_path ] );
					$files_removed++;

					// Log de debug para cada arquivo removido.
					codir2me_cdn_log( "Removendo do cache: {$file_path} (caminho: {$path})", 'debug' );

					return false; // Remove do array.
				}
			}

			return true; // Mantém no array.
		}
	);

	// Reindexar array.
	$uploaded_files = array_values( $uploaded_files );

	// Salvar apenas se algo foi removido.
	if ( $files_removed > 0 ) {
		// Atualizar as opções.
		update_option( 'codir2me_uploaded_files', $uploaded_files );
		update_option( 'codir2me_upload_timestamps', $upload_timestamps );

		// Incrementar versão.
		$version = get_option( 'codir2me_assets_version', 1 );
		update_option( 'codir2me_assets_version', $version + 1 );

		// Log detalhado.
		codir2me_cdn_log(
			sprintf(
				'Cache limpo seletivamente: %d arquivos removidos dos caminhos: %s (total anterior: %d, total atual: %d)',
				$files_removed,
				$paths_str,
				$original_count,
				count( $uploaded_files )
			),
			'info'
		);

		// Forçar flush do cache de opções do WordPress.
		wp_cache_delete( 'codir2me_uploaded_files', 'options' );
		wp_cache_delete( 'codir2me_upload_timestamps', 'options' );

	} else {
		codir2me_cdn_log(
			sprintf(
				'Cache limpo seletivamente: nenhum arquivo encontrado nos caminhos especificados: %s',
				$paths_str
			),
			'info'
		);
	}
}

/**
 * Executa o re-envio em segundo plano (via cron)
 */
function codir2me_background_resend_files() {
	// Obter caminhos pendentes.
	$paths_to_clear = get_option( 'codir2me_pending_resend_paths', array() );
	if ( empty( $paths_to_clear ) ) {
		codir2me_cdn_log( 'Re-envio em segundo plano: nenhum caminho pendente', 'info' );
		return;
	}

	codir2me_cdn_log(
		sprintf( 'Iniciando re-envio em segundo plano para: %s', implode( ', ', $paths_to_clear ) ),
		'info'
	);

	// Aumentar limite de memória temporariamente.
	wp_raise_memory_limit( 'admin' );

	try {
		codir2me_resend_updated_files_background( $paths_to_clear );
	} catch ( Exception $e ) {
		codir2me_cdn_log(
			/* translators: %s: mensagem de erro */
			sprintf( 'Erro no re-envio em segundo plano: %s', $e->getMessage() ),
			'error'
		);
	}
}

/**
 * Re-envia arquivos em lotes com controle de tempo
 *
 * @param array $paths_to_clear Array com os caminhos que devem ser reenviados.
 * @return void
 */
function codir2me_resend_updated_files_background( $paths_to_clear ) {
	// Verificar se estamos em contexto de cron ou se o usuário tem permissão.
	$is_cron         = wp_doing_cron();
	$user_can_manage = current_user_can( 'manage_options' );

	// Permitir execução se for cron OU se o usuário tem permissão.
	if ( ! $is_cron && ! $user_can_manage ) {
		codir2me_cdn_log( 'Acesso negado: usuário sem permissão para re-envio', 'error' );
		return;
	}

	// Se não é cron, verificar se o re-envio automático está ativado.
	if ( ! $is_cron && ! get_option( 'codir2me_upload_on_update', false ) ) {
		codir2me_cdn_log( 'Re-envio automático está desativado', 'info' );
		return;
	}

	// Corrigir erro de função não encontrada.
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	// Obter instância do plugin.
	global $codir2me_static_media_cdn;
	if ( ! $codir2me_static_media_cdn ) {
		codir2me_cdn_log( 'Instância do plugin não disponível para re-envio em segundo plano', 'error' );
		return;
	}

	$uploader = $codir2me_static_media_cdn->codir2me_get_uploader();
	if ( ! $uploader ) {
		codir2me_cdn_log( 'Uploader não disponível para re-envio em segundo plano', 'error' );
		return;
	}

	// Controle de tempo de execução.
	$start_time         = time();
	$max_execution_time = 45;
	$batch_size         = 50;
	$files_processed    = 0;
	$files_resent       = 0;
	$files_skipped      = 0;

	// Carregar lista atual uma única vez.
	$uploaded_files      = get_option( 'codir2me_uploaded_files', array() );
	$uploaded_files_hash = array_flip( $uploaded_files );

	// Verificar se já temos lista salva.
	$all_files_to_process = get_option( 'codir2me_resend_files_list', array() );
	$current_position     = get_option( 'codir2me_resend_position', 0 );

	// Se não temos lista salva ou posição é 0, escanear arquivos.
	if ( empty( $all_files_to_process ) || 0 === $current_position ) {
		codir2me_cdn_log( 'Escaneando arquivos para re-envio (primeira execução)...', 'info' );

		$all_files_to_process = array();
		$total_files_found    = 0;

		// Escanear apenas uma vez.
		foreach ( $paths_to_clear as $path ) {
			$full_path = get_home_path() . ltrim( $path, '/' );
			$full_path = wp_normalize_path( $full_path );

			codir2me_cdn_log( "Escaneando para re-envio: {$full_path}", 'debug' );

			if ( is_dir( $full_path ) ) {
				$files = codir2me_scan_directory_for_static_files( $full_path );

				// Filtrar arquivos já enviados durante o escaneamento.
				$files_to_add = array_filter(
					$files,
					function ( $file_info ) use ( $uploaded_files_hash ) {
						return ! isset( $uploaded_files_hash[ $file_info['relative_path'] ] );
					}
				);

				$all_files_to_process = array_merge( $all_files_to_process, $files_to_add );
				$total_files_found   += count( $files_to_add );

				codir2me_cdn_log(
					sprintf(
						'Escaneados %d arquivos em %s, %d novos para enviar',
						count( $files ),
						$path,
						count( $files_to_add )
					),
					'debug'
				);
			} else {
				codir2me_cdn_log( "Diretório não encontrado: {$full_path}", 'warning' );
			}
		}

		// Salvar lista completa apenas uma vez.
		update_option( 'codir2me_resend_files_list', $all_files_to_process );

		codir2me_cdn_log(
			sprintf( 'Total de arquivos novos encontrados para re-envio: %d (processando em lotes de %d)', $total_files_found, $batch_size ),
			'info'
		);

		// Se não encontrou arquivos novos, limpar e sair.
		if ( 0 === $total_files_found ) {
			delete_option( 'codir2me_pending_resend_paths' );
			delete_option( 'codir2me_resend_files_list' );
			delete_option( 'codir2me_resend_position' );
			codir2me_cdn_log( 'Re-envio em segundo plano concluído. 0 arquivos novos encontrados.', 'info' );
			return;
		}
	} else {
		codir2me_cdn_log(
			sprintf( 'Continuando re-envio da posição %d de %d arquivos', $current_position, count( $all_files_to_process ) ),
			'info'
		);
	}

	// Calcular total uma única vez.
	$total_files_to_process = count( $all_files_to_process );

	// Processar arquivos com controle de tempo.
	for ( $i = $current_position; $i < $total_files_to_process; $i++ ) {
		// Verificar limites de tempo e lote.
		if ( ( time() - $start_time ) >= $max_execution_time || $files_processed >= $batch_size ) {
			// Salvar posição atual.
			update_option( 'codir2me_resend_position', $i );

			codir2me_cdn_log(
				sprintf(
					'Lote/Tempo concluído. Processados %d/%d (%d enviados, %d pulados). Posição: %d. Reagendando...',
					$files_processed,
					$total_files_to_process,
					$files_resent,
					$files_skipped,
					$i
				),
				'info'
			);

			wp_schedule_single_event( time() + 120, 'codir2me_background_resend_event' );
			return;
		}

		$file_info = $all_files_to_process[ $i ];
		++$files_processed;

		// Verificar se arquivo ainda existe.
		if ( ! file_exists( $file_info['full_path'] ) ) {
			++$files_skipped;
			codir2me_cdn_log( "Arquivo não existe mais: {$file_info['relative_path']}", 'debug' );
			continue;
		}

		// Verificação dupla mais eficiente usando hash.
		if ( isset( $uploaded_files_hash[ $file_info['relative_path'] ] ) ) {
			++$files_skipped;
			codir2me_cdn_log( "Arquivo já enviado, pulando: {$file_info['relative_path']}", 'debug' );
			continue;
		}

		// Reenviar arquivo.
		try {
			$upload_result = $uploader->codir2me_upload_file( $file_info['full_path'], $file_info['relative_path'] );

			if ( $upload_result ) {
				++$files_resent;

				// Adicionar à lista E ao hash imediatamente para evitar re-envios.
				$uploaded_files[]                                   = $file_info['relative_path'];
				$uploaded_files_hash[ $file_info['relative_path'] ] = true;

				// Atualizar timestamps.
				$upload_timestamps                                = get_option( 'codir2me_upload_timestamps', array() );
				$upload_timestamps[ $file_info['relative_path'] ] = time();
				update_option( 'codir2me_upload_timestamps', $upload_timestamps );
			} else {
				++$files_skipped;
				codir2me_cdn_log( "Falha ao reenviar: {$file_info['relative_path']}", 'warning' );
			}

			usleep( 100000 ); // 0.1 segundos.

		} catch ( Exception $e ) {
			codir2me_cdn_log(
				sprintf( 'Erro ao re-enviar %s: %s', $file_info['relative_path'], $e->getMessage() ),
				'error'
			);
			++$files_skipped;
		}
	}

	// CORREÇÃO: Atualizar lista apenas uma vez ao final.
	if ( $files_resent > 0 ) {
		update_option( 'codir2me_uploaded_files', array_unique( $uploaded_files ) );
	}

	// Limpar todas as opções de controle.
	delete_option( 'codir2me_pending_resend_paths' );
	delete_option( 'codir2me_resend_position' );
	delete_option( 'codir2me_resend_files_list' );

	codir2me_cdn_log(
		sprintf(
			'Re-envio concluído. %d arquivos reenviados, %d pulados de %d total. Cache otimizado.',
			$files_resent,
			$files_skipped,
			$total_files_to_process
		),
		'info'
	);
}

/**
 * Verificar se um arquivo realmente precisa ser reenviado
 *
 * @param string $file_path Caminho relativo do arquivo.
 * @param array  $uploaded_files_hash Hash dos arquivos já enviados.
 * @param array  $upload_timestamps Timestamps dos uploads.
 * @param string $full_path Caminho completo do arquivo.
 * @return bool True se o arquivo precisa ser reenviado
 */
function codir2me_needs_resend( $file_path, $uploaded_files_hash, $upload_timestamps, $full_path ) {
	// Se não foi enviado antes, precisa enviar.
	if ( ! isset( $uploaded_files_hash[ $file_path ] ) ) {
		return true;
	}

	// Se não temos timestamp, assumir que precisa reenviar.
	if ( ! isset( $upload_timestamps[ $file_path ] ) ) {
		return true;
	}

	// Verificar se o arquivo foi modificado após o último upload.
	$file_mtime  = filemtime( $full_path );
	$upload_time = $upload_timestamps[ $file_path ];

	// Se arquivo foi modificado após o upload, precisa reenviar.
	if ( $file_mtime > $upload_time ) {
		codir2me_cdn_log( "Arquivo modificado detectado: {$file_path}", 'debug' );
		return true;
	}

	return false;
}

/**
 * Limpar re-envios duplicados pendentes
 *
 * @return void
 */
function codir2me_cleanup_pending_resends() {
	// Verificar se há evento agendado duplicado.
	$timestamp = wp_next_scheduled( 'codir2me_background_resend_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_background_resend_event' );
		codir2me_cdn_log( 'Evento de re-envio duplicado cancelado', 'info' );
	}

	// Limpar dados órfãos se existirem.
	if ( ! get_option( 'codir2me_pending_resend_paths', false ) ) {
		delete_option( 'codir2me_resend_files_list' );
		delete_option( 'codir2me_resend_position' );
		codir2me_cdn_log( 'Dados de re-envio órfãos limpos', 'debug' );
	}
}

/**
 * Escaneia diretório específico para arquivos estáticos
 *
 * @param string $dir Caminho do diretório a ser escaneado.
 * @return array Array com lista de arquivos encontrados.
 */
function codir2me_scan_directory_for_static_files( $dir ) {
	$files          = array();
	$supported_exts = array( 'js', 'css', 'svg', 'woff', 'woff2', 'ttf', 'eot' );

	if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
		codir2me_cdn_log( "Diretório não encontrado: {$dir}", 'debug' );
		return $files;
	}

	codir2me_cdn_log( "Escaneando diretório: {$dir}", 'debug' );

	$ignore_dirs = array( 'cache', 'uploads', 'tmp', 'temp', 'node_modules', '.git', '.svn', 'tests', 'test', 'vendor' );

	// Usar scandir recursivo.
	try {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$ext = strtolower( $file->getExtension() );

				if ( in_array( $ext, $supported_exts, true ) ) {
					$full_path     = wp_normalize_path( $file->getPathname() );
					$should_ignore = false;
					foreach ( $ignore_dirs as $ignore_dir ) {
						if ( strpos( $full_path, '/' . $ignore_dir . '/' ) !== false ||
							strpos( $full_path, '\\' . $ignore_dir . '\\' ) !== false ) {
							$should_ignore = true;
							break;
						}
					}

					if ( $should_ignore ) {
						continue; // Pular arquivos em diretórios ignorados.
					}

					// Para JS e CSS, verificar se não é arquivo dinâmico.
					if ( in_array( $ext, array( 'js', 'css' ), true ) ) {
						// Verificação básica de conteúdo usando WP_Filesystem.
						global $wp_filesystem;
						if ( ! function_exists( 'WP_Filesystem' ) ) {
							require_once wp_normalize_path( get_home_path() . 'wp-admin/includes/file.php' );
						}
						WP_Filesystem();

						$sample = '';
						if ( $wp_filesystem->exists( $full_path ) && $wp_filesystem->is_readable( $full_path ) ) {
							// Ler apenas os primeiros 500 bytes para verificação.
							$content = $wp_filesystem->get_contents( $full_path );
							if ( false !== $content ) {
								$sample = substr( $content, 0, 500 );
							}
						}

						if ( ! empty( $sample ) && ( strpos( $sample, '.php' ) !== false || strpos( $sample, 'ajax' ) !== false ) ) {
							continue; // Pular arquivos dinâmicos.
						}
					}

					// Obter caminho relativo.
					$home_path     = wp_normalize_path( get_home_path() );
					$relative_path = str_replace( $home_path, '', $full_path );
					$relative_path = ltrim( $relative_path, '/' );

					// Retornar array com informações completas do arquivo.
					$files[] = array(
						'full_path'     => $full_path,
						'relative_path' => $relative_path,
					);

				}
			}
		}
	} catch ( Exception $e ) {
		codir2me_cdn_log( "Erro ao escanear {$dir}: " . $e->getMessage(), 'error' );
	}

	codir2me_cdn_log( "Escaneamento de {$dir} concluído: " . count( $files ) . ' arquivos', 'debug' );
	return $files;
}

/**
 * Valida e corrige inconsistências na lista de arquivos enviados
 * Esta função deve ser chamada antes do escaneamento para garantir dados consistentes
 *
 * @return array Estatísticas da validação
 */
function codir2me_validate_and_fix_uploaded_files_list() {
	$uploaded_files    = get_option( 'codir2me_uploaded_files', array() );
	$upload_timestamps = get_option( 'codir2me_upload_timestamps', array() );

	$stats = array(
		'total_files'        => count( $uploaded_files ),
		'files_removed'      => 0,
		'duplicates_found'   => 0,
		'missing_timestamps' => 0,
	);

	if ( empty( $uploaded_files ) ) {
		return $stats;
	}

	// Remover duplicatas.
	$unique_files              = array_unique( $uploaded_files );
	$stats['duplicates_found'] = count( $uploaded_files ) - count( $unique_files );

	if ( $stats['duplicates_found'] > 0 ) {
		$uploaded_files = array_values( $unique_files );
		codir2me_cdn_log(
			sprintf( 'Removidas %d duplicatas da lista de arquivos enviados', $stats['duplicates_found'] ),
			'info'
		);
	}

	// Verificar se arquivos ainda existem no sistema de arquivos.
	$valid_files = array();
	foreach ( $uploaded_files as $file_path ) {
		// Usar get_home_path() que funciona corretamente com multisite.
		$full_path = get_home_path() . ltrim( $file_path, '/' );
		$full_path = wp_normalize_path( $full_path );

		if ( file_exists( $full_path ) ) {
			$valid_files[] = $file_path;

			// Verificar se há timestamp, se não criar um.
			if ( ! isset( $upload_timestamps[ $file_path ] ) ) {
				$upload_timestamps[ $file_path ] = time();
				++$stats['missing_timestamps'];
			}
		} else {
			++$stats['files_removed'];
			// Remover timestamp de arquivo que não existe mais.
			unset( $upload_timestamps[ $file_path ] );
		}
	}

	// Remover timestamps órfãos (sem arquivo correspondente).
	$orphaned_timestamps = 0;
	foreach ( $upload_timestamps as $file_path => $timestamp ) {
		if ( ! in_array( $file_path, $valid_files, true ) ) {
			unset( $upload_timestamps[ $file_path ] );
			++$orphaned_timestamps;
		}
	}

	// Salvar apenas se houve alterações.
	$total_changes = $stats['files_removed'] + $stats['duplicates_found'] + $stats['missing_timestamps'] + $orphaned_timestamps;

	if ( $total_changes > 0 ) {
		update_option( 'codir2me_uploaded_files', $valid_files );
		update_option( 'codir2me_upload_timestamps', $upload_timestamps );

		codir2me_cdn_log(
			sprintf(
				'Lista de arquivos validada: %d arquivos removidos (não existem), %d duplicatas removidas, %d timestamps corrigidos, %d timestamps órfãos removidos',
				$stats['files_removed'],
				$stats['duplicates_found'],
				$stats['missing_timestamps'],
				$orphaned_timestamps
			),
			'info'
		);
	}

	$stats['final_count'] = count( $valid_files );
	return $stats;
}

/**
 * Executa o escaneamento de arquivos estáticos com validação prévia
 * Esta é uma versão melhorada que valida os dados antes do escaneamento
 *
 * @return array Resultado do escaneamento
 */
function codir2me_scan_static_files_with_validation() {
	// Validar lista de arquivos antes do escaneamento.
	$validation_stats = codir2me_validate_and_fix_uploaded_files_list();

	codir2me_cdn_log( 'Iniciando escaneamento de arquivos estáticos', 'debug' );

	// Executar escaneamento normal.
	$scan_result = codir2me_scan_static_files();

	// Adicionar estatísticas de validação ao resultado.
	if ( isset( $scan_result['stats'] ) ) {
		$scan_result['stats']['validation'] = $validation_stats;
	}

	return $scan_result;
}

/**
 * Obtém o caminho relativo de um plugin baseado na estrutura de URL real
 *
 * @param string $plugin_folder Nome da pasta do plugin.
 * @return string|false Caminho relativo ou false se não encontrado.
 */
function codir2me_get_plugin_relative_path( $plugin_folder ) {
	// Obter URL real dos plugins.
	$plugins_url = plugins_url();
	$site_url    = site_url();

	// Calcular caminho relativo dos plugins baseado na URL.
	$plugins_path_from_url = str_replace( $site_url, '', $plugins_url );
	$plugins_path_from_url = trim( $plugins_path_from_url, '/' );

	if ( empty( $plugins_path_from_url ) ) {
		// Fallback se não conseguir extrair o caminho.
		return $plugin_folder;
	}

	// Retornar caminho relativo completo.
	return $plugins_path_from_url . '/' . $plugin_folder;
}

/**
 * Obtém o caminho relativo de um tema baseado na estrutura de URL real
 *
 * @param string $theme_folder Nome da pasta do tema.
 * @return string|false Caminho relativo ou false se não encontrado.
 */
function codir2me_get_theme_relative_path( $theme_folder ) {
	// Obter URL real dos temas.
	$theme_root_uri = get_theme_root_uri();
	$site_url       = site_url();

	// Calcular caminho relativo dos temas baseado na URL.
	$theme_path_from_url = str_replace( $site_url, '', $theme_root_uri );
	$theme_path_from_url = trim( $theme_path_from_url, '/' );

	if ( empty( $theme_path_from_url ) ) {
		// Fallback se não conseguir extrair o caminho.
		return $theme_folder;
	}

	// Retornar caminho relativo completo.
	return $theme_path_from_url . '/' . $theme_folder;
}

/**
 * Adiciona versão com cache busting às URLs de arquivos estáticos
 *
 * @param string $src URL do arquivo estático.
 * @param string $handle Handle do arquivo (não utilizado na implementação atual).
 * @return string URL com versão de cache busting adicionada.
 */
function codir2me_add_version_to_static_urls( $src, $handle = '' ) {
	// Suprimir warning sobre parâmetro não utilizado.
	unset( $handle );

	// Verificar se versionamento está ativo.
	if ( ! get_option( 'codir2me_enable_versioning', false ) ) {
		return $src;
	}

	// Verificar se é URL do CDN.
	$cdn_url = get_option( 'codir2me_cdn_url', '' );
	if ( empty( $cdn_url ) || strpos( $src, $cdn_url ) === false ) {
		return $src;
	}

	// Extrair informações da URL.
	$parsed_url = wp_parse_url( $src );
	$cdn_base   = rtrim( $cdn_url, '/' );

	// Obter caminho relativo.
	$relative_path = str_replace( $cdn_base . '/', '', $parsed_url['path'] );

	// Obter versão para cache busting.
	$upload_timestamps = get_option( 'codir2me_file_upload_timestamps', array() );

	$version = '';
	if ( isset( $upload_timestamps[ $relative_path ] ) ) {
		// Usar timestamp de upload como versão.
		$version = $upload_timestamps[ $relative_path ];
	} else {
		// Fallback para versão geral.
		$version = get_option( 'codir2me_assets_version', 1 );
	}

	// Preservar query string existente.
	$query_parts = array();
	if ( isset( $parsed_url['query'] ) ) {
		parse_str( $parsed_url['query'], $query_parts );
	}

	// Adicionar versão de cache busting.
	$query_parts['v'] = $version;

	// Reconstruir URL.
	$base_url = $parsed_url['scheme'] . '://' . $parsed_url['host'] . $parsed_url['path'];
	return $base_url . '?' . http_build_query( $query_parts );
}

/**
 * Força cache busting para arquivos específicos
 * Use esta função quando precisar forçar o browser a buscar nova versão
 *
 * @param array $file_paths Lista de caminhos relativos dos arquivos.
 * @return void
 */
function codir2me_force_immediate_cache_busting( $file_paths ) {
	if ( empty( $file_paths ) ) {
		return;
	}

	$upload_timestamps = get_option( 'codir2me_file_upload_timestamps', array() );
	$new_timestamp     = time(); // Timestamp atual força nova versão.

	foreach ( $file_paths as $file_path ) {
		$upload_timestamps[ $file_path ] = $new_timestamp;
	}

	update_option( 'codir2me_file_upload_timestamps', $upload_timestamps );

	// Incrementar versão geral também.
	$current_version = get_option( 'codir2me_assets_version', 1 );
	update_option( 'codir2me_assets_version', $current_version + 1 );

	// Limpar cache de opcodes e objeto.
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}

	if ( function_exists( 'opcache_reset' ) ) {
		opcache_reset();
	}

	codir2me_cdn_log(
		sprintf( 'CACHE BUSTING FORÇADO para %d arquivos. Nova versão: %s', count( $file_paths ), $new_timestamp ),
		'info'
	);
}

/**
 * Limpar eventos cron na desativação
 */
function codir2me_cleanup_resend_cron() {
	$timestamp = wp_next_scheduled( 'codir2me_background_resend_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'codir2me_background_resend_event' );
	}
	delete_option( 'codir2me_pending_resend_paths' );
}

// Adicionar aviso sobre o AsyncAws SDK.
add_action( 'admin_notices', 'codir2me_static_media_sdk_notice' );

// Verificar e remover a notificação SDK quando o AsyncAws estiver disponível.
add_action( 'admin_init', 'codir2me_static_media_check_sdk_availability' );

// Registrar o evento cron.
add_action( 'codir2me_background_resend_event', 'codir2me_background_resend_files' );

// Aplicar versionamento aos scripts e estilos.
add_filter( 'script_loader_src', 'codir2me_add_version_to_static_urls', 10, 2 );
add_filter( 'style_loader_src', 'codir2me_add_version_to_static_urls', 10, 2 );

// Limpar na desativação (se não existir ainda).
register_deactivation_hook( __FILE__, 'codir2me_cleanup_resend_cron' );

// Limpar cache quando arquivo for temporariamente desabilitado.
add_action(
	'init',
	function () {
		// Só executar uma vez por requisição.
		if ( did_action( 'codir2me_clear_cache_done' ) ) {
			return;
		}

		// Verificar se há arquivos recém desabilitados.
		if ( get_transient( 'codir2me_need_cache_clear' ) ) {
			// LiteSpeed.
			if ( class_exists( 'LiteSpeed\Purge' ) ) {
				\LiteSpeed\Purge::purge_all();
			}

			// Cloudflare.
			if ( function_exists( 'cloudflare_purge_everything' ) ) {
				cloudflare_purge_everything();
			}

			delete_transient( 'codir2me_need_cache_clear' );
			do_action( 'codir2me_clear_cache_done' );

			codir2me_cdn_log( 'Cache limpo após desabilitar CDN temporariamente', 'info' );
		}
	}
);