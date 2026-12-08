<?php
/**
 * Retenção: apaga automaticamente registros de consentimento antigos.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Agenda (WP-Cron, diário) e executa a limpeza da tabela de logs.
 *
 * O prazo é definido em "Manter registros de consentimento por" no painel.
 * Com "Nunca apagar" (0) nada é removido.
 */
final class WLCM_Retention {

	/** Nome do evento do WP-Cron. */
	public const CRON_HOOK = 'wlcm_purge_logs';

	/** Registros apagados por consulta, para não travar tabelas grandes. */
	private const BATCH_SIZE = 5000;

	/** Máximo de lotes por execução (o restante fica para o dia seguinte). */
	private const MAX_BATCHES = 20;

	/**
	 * Registra o callback do cron e garante que o evento esteja agendado.
	 */
	public function register_hooks(): void {
		add_action( self::CRON_HOOK, array( self::class, 'purge' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Agenda a limpeza diária, se ainda não estiver agendada.
	 *
	 * Chamado no "init" para cobrir atualizações do plugin (que não disparam
	 * o hook de ativação) e sites novos em multisite.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove o agendamento (desativação/desinstalação).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Apaga os registros mais antigos que o prazo configurado.
	 *
	 * @return int Quantidade de registros apagados.
	 */
	public static function purge(): int {
		global $wpdb;

		$months = (int) WLCM_Plugin::get_options()['log_retention'];

		if ( $months <= 0 ) {
			return 0;
		}

		// consent_date é gravado em UTC.
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - WLCM_Plugin::months_to_days( $months ) * DAY_IN_SECONDS );
		$deleted = 0;

		for ( $i = 0; $i < self::MAX_BATCHES; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = (int) $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE consent_date < %s LIMIT %d',
					WLCM_Activator::table_name(),
					$cutoff,
					self::BATCH_SIZE
				)
			);

			$deleted += $rows;

			if ( $rows < self::BATCH_SIZE ) {
				break;
			}
		}

		/**
		 * Disparado após a limpeza automática dos registros.
		 *
		 * @param int    $deleted Quantidade de registros apagados.
		 * @param string $cutoff  Data limite (UTC); registros anteriores foram apagados.
		 */
		do_action( 'wlcm_logs_purged', $deleted, $cutoff );

		return $deleted;
	}
}
