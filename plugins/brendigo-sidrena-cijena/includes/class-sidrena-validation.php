<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only technical readiness checks for SIDRENA features.
 *
 * The checks report configuration and publication state only. They do not make
 * a legal conclusion and they do not silently change administrator settings.
 */
final class Sidrena_Validation {
	// Keep the historical option key so existing installations retain status history.
	const LAST_STATUS_OPTION = 'sidrena_compliance_last_status';

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'sidrena_publication_watch', array( $this, 'watchdog' ), 5 );
		add_action( 'sidrena_daily_generation', array( $this, 'watchdog' ), 5 );
	}

	public static function reference_sources() {
		return array(
			'nn_101_2026_anchor_price' => array(
				'label' => 'NN 101/2026, Odluka o isticanju dodatne cijene kao mjera izravne kontrole cijena',
				'date'  => '2026-09-11',
				'note'  => 'Referentni izvor za dodatnu odnosno sidrenu cijenu. Korisnik treba provjeriti primjenjivost na svoje proizvode i usluge.',
			),
			'nn_101_2026_public_pricelist' => array(
				'label' => 'NN 101/2026, Odluka o objavi cjenika proizvoda i usluga kao mjera izravne kontrole cijena',
				'date'  => '2026-09-11',
				'note'  => 'Referentni izvor za objavu cjenika na mrežnim stranicama kada se obveza primjenjuje.',
			),
			'nn_105_2026_retail_unit_price' => array(
				'label' => 'NN 105/2026, Pravilnik o načinu isticanja maloprodajne cijene i cijene za jedinicu mjere proizvoda',
				'date'  => '2026-09-18',
				'note'  => 'Referentni izvor za maloprodajnu i jediničnu cijenu.',
			),
			'mingo_2026_09_22_clarifications' => array(
				'label' => 'Ministarstvo gospodarstva, pojašnjenja objavljena 22.09.2026.',
				'date'  => '2026-09-22',
				'note'  => 'Informativni izvor za praktična pitanja oko dodatne cijene i digitalnih cjenika.',
			),
			'nn_59_2026_base_price_future' => array(
				'label' => 'NN 59/2026, Zakon o izmjenama i dopunama Zakona o zaštiti potrošača - bazna cijena',
				'date'  => '2026-06-09',
				'note'  => 'Informativni izvor za odvojeni institut bazne cijene i buduće provedbene detalje.',
			),
		);
	}

	public static function technical_profile() {
		$settings = Sidrena_Utils::settings();
		return array(
			'default_reference_date' => $settings['default_ref_date'],
			'fmcg_reference_date'    => $settings['fmcg_ref_date'],
			'generation_time'        => $settings['generation_time'],
			'archive_retention_days' => max( 30, absint( $settings['retention_days'] ) ),
			'public_html_enabled'    => 'yes' === $settings['enable_public_html'],
			'rest_index_enabled'     => 'yes' === $settings['enable_rest_index'],
			'manifest_enabled'       => 'yes' === $settings['publish_manifest'],
			'csv_enabled'            => 'yes' === $settings['generate_csv'],
			'xml_enabled'            => 'yes' === $settings['generate_xml'],
			'strict_publication'     => 'yes' === $settings['strict_publication'],
			'failure_notifications'  => 'yes' === $settings['failure_notifications'],
			'display_anchor'         => 'yes' === $settings['display_anchor'],
			'display_lowest_30'      => 'yes' === $settings['display_lowest_30'],
			'track_price_history'    => 'yes' === $settings['track_price_history'],
			'publication_watch'      => (bool) wp_next_scheduled( 'sidrena_publication_watch' ),
			'daily_generation'       => (bool) wp_next_scheduled( 'sidrena_daily_generation' ),
		);
	}

	public static function readiness() {
		$profile = self::technical_profile();
		$issues  = array();

		if ( '2026-09-10' !== $profile['default_reference_date'] ) {
			$issues[] = 'Zadani opći referentni datum razlikuje se od početnog profila 10.09.2026.; provjerite je li to namjerno za vaše poslovanje.';
		}
		if ( '2025-05-02' !== $profile['fmcg_reference_date'] ) {
			$issues[] = 'FMCG referentni datum razlikuje se od početnog profila 02.05.2025.; provjerite je li to namjerno za vaše poslovanje.';
		}
		if ( ! $profile['csv_enabled'] && ! $profile['xml_enabled'] ) {
			$issues[] = 'Nije uključen nijedan strojno čitljiv izlaz (CSV ili XML).';
		}
		if ( ! $profile['public_html_enabled'] ) {
			$issues[] = 'Javni HTML prikaz cjenika je isključen.';
		}
		if ( ! $profile['strict_publication'] ) {
			$issues[] = 'Zaštita zadnje uspješne objave je isključena.';
		}
		if ( ! $profile['display_anchor'] ) {
			$issues[] = 'Javni prikaz sidrene cijene je isključen.';
		}
		if ( ! $profile['track_price_history'] ) {
			$issues[] = 'Praćenje povijesti cijena je isključeno.';
		}
		$time_parts = array_map( 'absint', explode( ':', (string) $profile['generation_time'] ) );
		if ( count( $time_parts ) >= 2 && ( ( $time_parts[0] * 60 ) + $time_parts[1] ) >= ( 8 * 60 ) ) {
			$issues[] = 'Vrijeme dnevnog generiranja je 08:00 ili kasnije; provjerite odgovara li to rasporedu objave koji se primjenjuje na vaše poslovanje.';
		}
		if ( ! $profile['daily_generation'] ) {
			$issues[] = 'Dnevno generiranje nije zakazano.';
		}
		if ( ! $profile['publication_watch'] ) {
			$issues[] = 'Nadzor objave nije zakazan.';
		}

		return array(
			'ok'      => empty( $issues ),
			'issues'  => $issues,
			'profile' => $profile,
			'sources' => self::reference_sources(),
		);
	}

	public function watchdog() {
		$this->log_watchdog_result( self::readiness() );
	}

	private function log_watchdog_result( $readiness ) {
		$hash = md5( wp_json_encode( array( $readiness['issues'], $readiness['profile'] ) ) );
		$last = get_option( self::LAST_STATUS_OPTION, array() );
		$last = is_array( $last ) ? $last : array();
		$age  = isset( $last['checked_at'] ) ? time() - absint( $last['checked_at'] ) : DAY_IN_SECONDS + 1;

		update_option(
			self::LAST_STATUS_OPTION,
			array(
				'hash'       => $hash,
				'ok'         => (bool) $readiness['ok'],
				'checked_at' => time(),
			),
			false
		);

		if ( isset( $last['hash'] ) && $hash === $last['hash'] && $age < DAY_IN_SECONDS ) {
			return;
		}

		Sidrena_Audit::log(
			'technical_validation_watchdog',
			$readiness['ok'] ? 'success' : 'warning',
			$readiness['ok'] ? 'Sidrena tehnička provjera nema upozorenja.' : 'Sidrena tehnička provjera ima stavke za pregled.',
			array(
				'issues'  => $readiness['issues'],
				'profile' => $readiness['profile'],
			),
			0
		);
	}
}
