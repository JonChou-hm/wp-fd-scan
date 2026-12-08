<?php

/**
 * Class Kintpv_Log
 */
class Kintpv_Log {
	/**
	 * Accès au fichier de logs.
	 *
	 * @var resource $handle_log Fichier de log.
	 */
	public static $handle_log = null;

	/**
	 * Ouvre le fichier de logs.
	 *
	 * @return boolean Résultat de la création.
	 */
	protected static function open() {
		$retour = false;

		if ( null === self::$handle_log ) {
			$dossier = self::log_path();

			$error = Kintpv_Tools::creer_dossier( $dossier );

			if ( 0 !== $error ) {
				return $error;
			}

			self::$handle_log = fopen( $dossier . '/' . KINTPV_FICHIER_LOG, 'a' );

			if ( self::$handle_log ) {
				$retour = true;
			}
		} else {
			$retour = true;
		}

		return $retour;
	}

	/**
	 * Ferme le fichier de logs.
	 */
	public static function close() {
		if ( self::$handle_log ) {
			fclose( self::$handle_log );
		}
	}

	/**
	 * Ajoute une ligne dans le fichier de logs.
	 *
	 * @param string $content : Contenu à ajouter au fichier.
	 */
	public static function log( $content ) {
		if ( self::open() ) {
			// il faut compléter le contenu.
			// au debut on met la date et l'heure.
			get_option( 'timezone_string' );
			$prefix = gmdate( 'Y-m-d H:i:s' ) . ' : ';
			
			if (self::$handle_log !== null) {
				fwrite( self::$handle_log, $prefix . $content . "\r\n" );
			}
		}
	}


	/**
	 * Retourne le chemin di fichier de log.
	 *
	 * @return string
	 */
	public static function log_path() {
		$plugin_dir = ABSPATH . 'wp-content/plugins/kintpv-connect/';
		return $plugin_dir . KINTPV_DOSSIER_LOG;
	}
}
