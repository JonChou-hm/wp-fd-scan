<?php
/**
 * Die Verwaltungsseite.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Admin {

	const SEITE = 'zackii-accessibility-check';

	/** Menue anlegen.
	 *
	 * Laeuft an 'admin_menu' und NICHT an 'init'. Grund: Plugins werden
	 * alphabetisch geladen, das Pro-Plugin also nach diesem hier. Waehrend
	 * 'init' ist seine Konstante noch nicht gesetzt - eine Pruefung darauf
	 * waere zu frueh und wuerde Pro-Hinweise zeigen, obwohl Pro laeuft.
	 */
	public static function menue(): void {
		add_menu_page(
			__( 'Accessibility', 'zackii-accessibility-check' ),
			__( 'Accessibility', 'zackii-accessibility-check' ),
			'manage_options',
			self::SEITE,
			[ __CLASS__, 'seite' ],
			'dashicons-universal-access',
			81
		);

		// Ohne diesen Eintrag heißt der erste Unterpunkt wie das ganze Menü.
		add_submenu_page(
			self::SEITE,
			__( 'Results', 'zackii-accessibility-check' ),
			__( 'Results', 'zackii-accessibility-check' ),
			'manage_options',
			self::SEITE,
			[ __CLASS__, 'seite' ]
		);

		add_submenu_page(
			self::SEITE,
			__( 'Statement', 'zackii-accessibility-check' ),
			__( 'Statement', 'zackii-accessibility-check' ),
			'manage_options',
			self::SEITE . '-erklaerung',
			[ __CLASS__, 'erklaerung_seite' ]
		);
	}

	/**
	 * Messcode für die Kontrastprüfung einbinden.
	 *
	 * Nur auf der Ergebnisseite — ein Skript, das im ganzen Backend mitläuft,
	 * ist unnötige Last und fällt beim Review auf.
	 */
	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, self::SEITE ) || false !== strpos( $hook, '-erklaerung' ) ) {
			return;
		}

		wp_enqueue_script(
			'zacheck-kontrast',
			ZACHECK_URL . 'assets/js/kontrast.js',
			[],
			ZACHECK_VERSION,
			true
		);

		wp_localize_script( 'zacheck-kontrast', 'ZacheckKontrastDaten', [
			'wurzel'   => esc_url_raw( rest_url( 'zacheck/v1' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'adressen' => ZACHECK_Kontrast::adressen(),
			/* translators: 1: gemessener Kontrastwert, 2: geforderter Mindestwert */
			'hinweis'  => __( 'The contrast is %1$s:1, but %2$s:1 is required. Darken the text or lighten the background.', 'zackii-accessibility-check' ),
			/* translators: 1: Nummer der aktuellen Seite, 2: Gesamtzahl der Seiten */
			'laeuft'   => __( 'Checking page %1$d of %2$d ...', 'zackii-accessibility-check' ),
			/* translators: %1$d: Zahl der gefundenen Kontrastprobleme */
			'fertig'   => __( '%1$d contrast issues found. Reloading the page.', 'zackii-accessibility-check' ),
			'zeit'     => __( 'Timed out', 'zackii-accessibility-check' ),
			'gesperrt' => __( 'Page could not be embedded', 'zackii-accessibility-check' ),
			'abbruch'  => __( 'The check was cancelled.', 'zackii-accessibility-check' ),
			'allesGesperrt' => __( 'Not a single page could be embedded. Usually a security plugin or your web host forbids embedding your own pages (X-Frame-Options). The contrast check needs that.', 'zackii-accessibility-check' ),
		] );
	}

	/** Entwurfsseite anlegen. */
	public static function erklaerung_anlegen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'zackii-accessibility-check' ) );
		}

		check_admin_referer( 'zacheck_erklaerung' );

		$vorlage = isset( $_POST['vorlage'] ) ? sanitize_key( wp_unslash( $_POST['vorlage'] ) ) : 'de';
		$ergebnis = ZACHECK_Erklaerung_Generator::seite_anlegen( $vorlage );

		$ziel = add_query_arg( 'page', self::SEITE . '-erklaerung', admin_url( 'admin.php' ) );

		if ( is_wp_error( $ergebnis ) ) {
			$ziel = add_query_arg( 'zacheck_fehler', rawurlencode( $ergebnis->get_error_message() ), $ziel );
		} else {
			$ziel = add_query_arg( 'zacheck_seite', (int) $ergebnis, $ziel );
		}

		wp_safe_redirect( $ziel );
		exit;
	}

	/** Seite „Erklärung". */
	public static function erklaerung_seite(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$letzter = get_option( 'zacheck_letzter_lauf' );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Accessibility statement', 'zackii-accessibility-check' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige einer Rückmeldung nach der Weiterleitung, keine Aktion.
		$neue_seite = isset( $_GET['zacheck_seite'] ) ? (int) $_GET['zacheck_seite'] : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dito.
		$fehler = isset( $_GET['zacheck_fehler'] ) ? sanitize_text_field( wp_unslash( $_GET['zacheck_fehler'] ) ) : '';

		if ( $fehler ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $fehler ) . '</p></div>';
		}

		if ( $neue_seite ) {
			echo '<div class="notice notice-success"><p>'
				. esc_html__( 'The draft has been created. Read it, fill in what is missing and publish it yourself.', 'zackii-accessibility-check' )
				. ' <a href="' . esc_url( get_edit_post_link( $neue_seite ) ) . '">'
				. esc_html__( 'Edit draft', 'zackii-accessibility-check' ) . '</a></p></div>';
		}

		echo '<p>' . esc_html__( 'The accessibility statement is a mandatory page, like a legal notice. It has to name the known shortcomings - they are already listed below, because they come from the last scan.', 'zackii-accessibility-check' ) . '</p>';

		echo '<div class="notice notice-warning inline"><p><strong>'
			. esc_html__( 'This is a draft, not legal advice.', 'zackii-accessibility-check' )
			. '</strong> '
			. esc_html__( 'Check the details, add what is missing, and seek legal advice if in doubt.', 'zackii-accessibility-check' )
			. '</p></div>';

		if ( ! $letzter ) {
			echo '<div class="notice notice-info inline"><p>'
				. esc_html__( 'Run a scan first. Without results the list of shortcomings stays empty - and that list is what makes the statement useful.', 'zackii-accessibility-check' )
				. '</p></div></div>';
			return;
		}

		// Text vorab erzeugen: erst danach weiß der Generator, welche
		// Pflichtangaben gefehlt haben.
		$text    = ZACHECK_Erklaerung_Generator::text();
		$luecken = ZACHECK_Erklaerung_Generator::luecken();

		if ( $luecken ) {
			echo '<div class="notice notice-warning"><p><strong>'
				. esc_html__( 'Required details are missing.', 'zackii-accessibility-check' )
				. '</strong> '
				. esc_html__( 'They appear in the draft as placeholders in square brackets and have to be replaced:', 'zackii-accessibility-check' )
				. '</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $luecken as $luecke ) {
				echo '<li><code>' . esc_html( $luecke ) . '</code></li>';
			}
			echo '</ul><p>'
				. esc_html__( 'You set the provider name under Settings, General as the site title.', 'zackii-accessibility-check' )
				. '</p></div>';
		}

		$vorlagen = ZACHECK_Erklaerung_Generator::vorlagen();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'zacheck_erklaerung' );
		echo '<input type="hidden" name="action" value="zacheck_erklaerung">';

		if ( count( $vorlagen ) > 1 ) {
			echo '<p><label for="zacheck-vorlage">' . esc_html__( 'Jurisdiction', 'zackii-accessibility-check' ) . '</label> ';
			echo '<select name="vorlage" id="zacheck-vorlage">';
			foreach ( $vorlagen as $kennung => $name ) {
				echo '<option value="' . esc_attr( $kennung ) . '">' . esc_html( $name ) . '</option>';
			}
			echo '</select></p>';
		} else {
			echo '<input type="hidden" name="vorlage" value="' . esc_attr( (string) array_key_first( $vorlagen ) ) . '">';
		}

		echo '<p><button type="submit" class="button button-primary">'
			. esc_html__( 'Create draft page', 'zackii-accessibility-check' ) . '</button></p>';
		echo '</form>';

		echo '<h2>' . esc_html__( 'Preview', 'zackii-accessibility-check' ) . '</h2>';
		echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:16px 20px;max-width:50em">';
		echo wp_kses_post( $text );
		echo '</div>';

		echo '</div>';
	}

	/** Scan aus dem Formular heraus starten. */
	public static function scan_ausloesen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'zackii-accessibility-check' ) );
		}

		check_admin_referer( 'zacheck_scan' );

		$ergebnis = ZACHECK_Scanner::lauf();

		set_transient( 'zacheck_letztes_ergebnis', $ergebnis, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'page', self::SEITE, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Seite ausgeben. */
	public static function seite(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$letzter  = get_option( 'zacheck_letzter_lauf' );
		$ergebnis = get_transient( 'zacheck_letztes_ergebnis' );
		$anzahl   = ZACHECK_Ergebnisse::anzahl();
		$seiten   = ZACHECK_Ergebnisse::seiten();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Accessibility', 'zackii-accessibility-check' ) . '</h1>';

		// Fehler eines Laufs zuerst - das ist die wichtigste Information.
		if ( is_array( $ergebnis ) && ! empty( $ergebnis['fehler'] ) ) {
			echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'Some pages could not be checked:', 'zackii-accessibility-check' )
				. '</strong></p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $ergebnis['fehler'] as $zeile ) {
				echo '<li>' . esc_html( $zeile ) . '</li>';
			}
			echo '</ul><p>'
				. esc_html__( 'If your site cannot reach itself, your web host is most likely blocking outgoing connections. This is not a malfunction of this plugin.', 'zackii-accessibility-check' )
				. '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'zacheck_scan' );
		echo '<input type="hidden" name="action" value="zacheck_scan">';
		echo '<p><button type="submit" class="button button-primary">'
			. esc_html__( 'Scan now', 'zackii-accessibility-check' ) . '</button>';

		if ( $letzter ) {
			echo ' <span class="description">' . sprintf(
				/* translators: %s: Zeitpunkt des letzten Laufs */
				esc_html__( 'Last scan: %s', 'zackii-accessibility-check' ),
				esc_html( (string) $letzter )
			) . '</span>';
		}

		echo '</p></form>';

		// Kontraste laufen im Browser, nicht in PHP - deshalb ein eigener
		// Schritt mit eigener Schaltfläche.
		if ( $letzter ) {
			$kontrast = get_option( 'zacheck_kontrast_lauf' );

			echo '<p><button type="button" class="button" id="zacheck-kontrast-start">'
				. esc_html__( 'Check contrast', 'zackii-accessibility-check' ) . '</button> ';
			echo '<span id="zacheck-kontrast-stand" class="description">';

			if ( $kontrast ) {
				echo esc_html( sprintf(
					/* translators: %s: Zeitpunkt */
					__( 'Last checked: %s', 'zackii-accessibility-check' ),
					(string) $kontrast
				) );
			} else {
				echo esc_html__( 'Not checked yet - this runs in your browser and takes a moment. It is due again after every new scan.', 'zackii-accessibility-check' );
			}

			echo '</span></p>';
		}

		if ( ! $letzter ) {
			echo '<p>' . esc_html__( 'Nothing scanned yet. Start the first scan with the button above.', 'zackii-accessibility-check' ) . '</p></div>';
			return;
		}

		if ( 0 === $anzahl ) {
			echo '<div class="notice notice-success inline"><p>'
				. esc_html__( 'Nothing was found for the checks that ran.', 'zackii-accessibility-check' )
				. '</p></div></div>';
			return;
		}

		echo '<h2>' . esc_html( sprintf(
			/* translators: 1: Zahl der Verstöße, 2: Zahl der Seiten */
			_n( '%1$d issue on %2$d pages', '%1$d issues on %2$d pages', $anzahl, 'zackii-accessibility-check' ),
			$anzahl,
			$seiten
		) ) . '</h2>';

		foreach ( ZACHECK_Ergebnisse::nach_seite() as $adresse => $befunde ) {
			echo '<h3><a href="' . esc_url( $adresse ) . '" target="_blank" rel="noreferrer">'
				. esc_html( $adresse ) . '</a> <span class="description">('
				. esc_html( (string) count( $befunde ) ) . ')</span></h3>';

			echo '<table class="widefat striped" style="margin-bottom:20px"><thead><tr>';
			echo '<th style="width:22%">' . esc_html__( 'Check', 'zackii-accessibility-check' ) . '</th>';
			echo '<th style="width:8%">' . esc_html__( 'WCAG', 'zackii-accessibility-check' ) . '</th>';
			echo '<th>' . esc_html__( 'Location', 'zackii-accessibility-check' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $befunde as $b ) {
				echo '<tr>';
				echo '<td>' . esc_html( ZACHECK_Regeln::name( $b->regel ) ) . '</td>';
				echo '<td>' . esc_html( $b->wcag ) . '</td>';
				echo '<td><code style="display:block;overflow-x:auto">' . esc_html( $b->schnipsel ) . '</code>';
				if ( $b->hinweis ) {
					echo '<p class="description">' . esc_html( $b->hinweis ) . '</p>';
				}

				/**
				 * Zusätzliche Schaltflächen zu einem Befund.
				 *
				 * Einhängepunkt für Pro: dort steht hier der Knopf zum
				 * automatischen Beheben. Im Gratis-Plugin bleibt es leer —
				 * es darf hier keine Funktion liegen, die auf eine Lizenz
				 * wartet (Richtlinie 5).
				 *
				 * @param string $html   Bisherige Ausgabe.
				 * @param object $befund Die Datenbankzeile.
				 */
				echo wp_kses_post( apply_filters( 'zacheck_befund_aktionen', '', $b ) );

				echo '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '</div>';
	}

}
