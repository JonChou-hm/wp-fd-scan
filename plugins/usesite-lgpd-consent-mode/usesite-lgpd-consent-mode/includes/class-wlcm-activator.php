<?php
/**
 * Rotinas de ativação e atualização do banco de dados.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Cria/atualiza a tabela de logs de consentimento e as opções padrão.
 */
final class WLCM_Activator {

	/** Nome da opção que guarda a versão do schema instalada. */
	private const DB_VERSION_OPTION = 'wlcm_db_version';

	/**
	 * Callback do register_activation_hook.
	 *
	 * Em multisite com ativação de rede, instala a tabela em todos os sites.
	 *
	 * @param bool $network_wide Se o plugin foi ativado para a rede inteira.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install();
				restore_current_blog();
			}

			return;
		}

		self::install();
	}

	/**
	 * Executa o install apenas se a versão do schema mudou.
	 *
	 * Chamado em todo carregamento: cobre atualizações do plugin (que não
	 * disparam o hook de ativação) e sites novos em multisite.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== WLCM_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Cria a tabela via dbDelta() e registra as opções padrão.
	 */
	public static function install(): void {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		/*
		 * Atenção: o dbDelta() é sensível à formatação.
		 * - Cada campo em sua própria linha;
		 * - Dois espaços entre "PRIMARY KEY" e a definição;
		 * - Use "KEY" em vez de "INDEX".
		 *
		 * consent_date é gravado em UTC (GMT) e convertido para o fuso do site
		 * apenas na exibição.
		 */
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_token varchar(64) NOT NULL,
			consent_date datetime NOT NULL,
			analytics_status varchar(20) NOT NULL,
			marketing_status varchar(20) NOT NULL,
			page_url varchar(2048) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY user_token (user_token),
			KEY consent_date (consent_date)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// add_option() não sobrescreve configurações já existentes.
		add_option( WLCM_OPTION, WLCM_Plugin::default_options() );

		update_option( self::DB_VERSION_OPTION, WLCM_DB_VERSION, true );
	}

	/**
	 * Nome completo da tabela de logs, com o prefixo do site atual.
	 */
	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'lgpd_consent_logs';
	}
}
