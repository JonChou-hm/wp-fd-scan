<?php

/**
 * Class Kintpv_Prefs
 */
class Kintpv_Prefs {

	/**
	 * Tableau des préférences WooConnect.
	 *
	 * @var array
	 */
	protected $prefs;

	/**
	 * Constructeur de l'objet Kintpv_Prefs.
	 *
	 * @param string $serialized_string la chaine de caract res  serialis e contenant les pr f rences.
	 */
	public function __construct( $serialized_string ) {
		$this->prefs = unserialize( $serialized_string );
	}

	/**
	 * Sets a preference in the list
	 *
	 * @param Kintpv_Pref $kpref the preference to set.
	 *
	 * @return void
	 */
	public function set( $kpref ) {
		$indice = $this->find( $kpref->id );
		if ( $indice >= 0 ) {
			$this->prefs[ $indice ] = $kpref;
		} else {
			$this->prefs[] = $kpref;
		}
	}

	/**
	 * Retrieve the value of a preference given its id and name
	 *
	 * @param string $id The preference id.
	 * @param string $name The preference name.
	 *
	 * @return string The value of the preference
	 */
	public function get_value( $id, $name ) {
		$indice = $this->find( $id );

		if ( $indice >= 0 ) {
			$obj = $this->prefs[ $indice ];
			if ( isset( $obj->$name ) ) {
				return $obj->$name;
			}
		}
		return '';
	}

	/**
	 * Find the preference with the given id
	 *
	 * @param string $id The preference id.
	 *
	 * @return Kintpv_Pref|false The preference if found or false if not found
	 */
	public function get( $id ) {
		$indice = $this->find( $id );

		if ( $indice >= 0 ) {
			return $this->prefs[ $indice ];
		} else {
			return false;
		}
	}

	/**
	 * Find the index of the preference with the given id
	 *
	 * @param string $id KinTPV pref id.
	 *
	 * @return int The index of the preference in the array or -1 if not found
	 */
	protected function find( $id ) {
		$indice = -1;

		if ( is_countable( $this->prefs ) ) {
			$nb_prefs = count( $this->prefs );

			for ( $i = 0; $i < $nb_prefs; $i++ ) {
				if ( $this->prefs[ $i ]->id === $id ) {
					$indice = $i;
				}
			}
		}

		return $indice;
	}

	/**
	 * Search for a preference by name and value
	 *
	 * @param string $name Name of the preference.
	 * @param string $value Value of the preference.
	 *
	 * @return int Preference ID if found, 0 otherwise
	 */
	public function search( $name, $value ) {
		$id = 0;

		if ( is_countable( $this->prefs ) ) {
			$nb_prefs = count( $this->prefs );

			for ( $i = 0; $i < $nb_prefs && 0 === $id; $i++ ) {
				if ( isset( $this->prefs[ $i ]->$name ) ) {
					if ( $this->prefs[ $i ]->$name === $value ) {
						$id = $this->prefs[ $i ]->id;
					}
				}
			}
		}
		return $id;
	}

	/**
	 * Serializes the preferences array into a string
	 *
	 * @return string Serialized string representation of preferences
	 */
	public function serialize() {
		return serialize( $this->prefs );
	}

	/**
	 * Get the list of all preferences
	 *
	 * @return array List of all preferences
	 */
	public function get_liste() {
		return $this->prefs;
	}
}
