<?php


/**
 * Class Kintpv_Tools
 */
class Kintpv_Tools {
	/**
	 * Crée un dossier s'il n'existe pas.
	 *
	 * @param string $dossier Chemin du dossier à créer.
	 *
	 * @return int 0 si le dossier a été créé correctement, KINTPV_ERROR_FOLDER_CREATION sinon.
	 */
	public static function creer_dossier( $dossier ) {
		static $dossiers_en_cours = array();

		if ( ! is_string( $dossier ) || '' === trim( $dossier ) ) {
			error_log( 'Chemin de dossier invalide.' );
			return KINTPV_ERROR_FOLDER_CREATION;
		}

		if ( strlen( $dossier ) > 4096 ) {
			error_log( 'Chemin de dossier anormalement long : ' . strlen( $dossier ) );
			return KINTPV_ERROR_FOLDER_CREATION;
		}

		$cle = md5( $dossier );

		if ( isset( $dossiers_en_cours[ $cle ] ) ) {
			error_log( 'Appel récursif détecté pour le dossier : ' . $dossier );
			return KINTPV_ERROR_FOLDER_CREATION;
		}

		$dossiers_en_cours[ $cle ] = true;

		try {
			if ( ! is_dir( $dossier ) && ! wp_mkdir_p( $dossier ) ) {
				error_log( 'Impossible de créer le dossier : ' . $dossier );
				return KINTPV_ERROR_FOLDER_CREATION;
			}

			return 0;
		} finally {
			unset( $dossiers_en_cours[ $cle ] );
		}
	}
}
