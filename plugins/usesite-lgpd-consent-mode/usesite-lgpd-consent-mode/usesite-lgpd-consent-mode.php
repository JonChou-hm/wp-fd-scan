<?php
/**
 * Plugin Name:       UseSite LGPD Consent Mode
 * Description:       Gerencia o Google Consent Mode v2 e a conformidade com a LGPD: banner de consentimento, estado padrão "denied" no <head> e registro de consentimentos para auditoria.
 * Version:           1.7.1
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Thiago Ortega
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       usesite-lgpd-consent-mode
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

// Impede o acesso direto ao arquivo.
defined( 'ABSPATH' ) || exit;

/*
 * Proteção contra a versão antiga ("WP LGPD Consent Mode", pasta
 * wp-lgpd-consent-mode) ativa ao mesmo tempo: as duas usam as mesmas classes
 * e constantes. Isso só acontece ao ativar este plugin com o antigo ainda
 * ativo; interromper aqui impede a ativação e evita um erro fatal no site.
 */
if ( defined( 'WLCM_PLUGIN_FILE' ) ) {
	wp_die(
		esc_html__( 'Desative o plugin antigo "WP LGPD Consent Mode" antes de ativar o "UseSite LGPD Consent Mode". As configurações e os registros de consentimento são mantidos. Atenção: remova a pasta antiga pelo FTP/gerenciador de arquivos, não pelo botão "Excluir", para não apagar as configurações.', 'usesite-lgpd-consent-mode' ),
		esc_html__( 'Plugin antigo ativo', 'usesite-lgpd-consent-mode' ),
		array( 'back_link' => true )
	);
}

/*
 * -------------------------------------------------------------------------
 * Constantes do plugin
 * -------------------------------------------------------------------------
 */
define( 'WLCM_VERSION', '1.7.1' );
define( 'WLCM_DB_VERSION', '1.0.0' );
define( 'WLCM_PLUGIN_FILE', __FILE__ );
define( 'WLCM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WLCM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/** Nome da opção (array) que guarda as configurações do plugin. */
define( 'WLCM_OPTION', 'wlcm_options' );

/** Nome do cookie de consentimento gravado no navegador do visitante. */
define( 'WLCM_COOKIE', 'wlcm_consent' );

/*
 * -------------------------------------------------------------------------
 * Carregamento das classes
 * -------------------------------------------------------------------------
 */
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-activator.php';
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-plugin.php';
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-admin.php';
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-frontend.php';
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-ajax.php';
require_once WLCM_PLUGIN_DIR . 'includes/class-wlcm-retention.php';

/*
 * -------------------------------------------------------------------------
 * Ativação: cria a tabela {prefixo}lgpd_consent_logs
 * -------------------------------------------------------------------------
 */
register_activation_hook( __FILE__, array( WLCM_Activator::class, 'activate' ) );

// Desativação: remove o agendamento da limpeza automática de registros.
register_deactivation_hook( __FILE__, array( WLCM_Retention::class, 'unschedule' ) );

/*
 * -------------------------------------------------------------------------
 * Inicialização do plugin
 * -------------------------------------------------------------------------
 */
add_action( 'plugins_loaded', array( WLCM_Plugin::class, 'boot' ) );
