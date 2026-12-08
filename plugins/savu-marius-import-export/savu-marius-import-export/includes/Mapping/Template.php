<?php
/**
 * Șabloanele (PRD §5 — Șabloane, §13): la import, maparea, transformările și opțiunile pasului 3; la export, filtrele,
 * coloanele și opțiunile fișierului. Salvate cu un nume, în același tabel, separate prin coloana `kind`.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Mapping;

use SavuMarius\ImportExport\Export\Exporter;
use SavuMarius\ImportExport\Install\Migration;
use SavuMarius\ImportExport\Install\Schema;
use SavuMarius\ImportExport\Jobs\Pipeline;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD pentru `{prefix}smie_templates`, pentru un singur tip de șabloane (import sau export).
 */
class Template {

	/**
	 * Identificatorul fișierelor JSON exportate.
	 */
	const FORMAT = 'smie-template';

	/**
	 * Identificatorul fișierelor JSON cu toate șabloanele („Exportă toate”).
	 */
	const FORMAT_ALL = 'smie-templates';

	/**
	 * Identificatorul fișierelor JSON cu un șablon de export.
	 */
	const EXPORT_FORMAT = 'smie-export-template';

	/**
	 * Identificatorul fișierelor JSON cu toate șabloanele de export.
	 */
	const EXPORT_FORMAT_ALL = 'smie-export-templates';

	/**
	 * Versiunea formatului JSON.
	 */
	const FORMAT_VERSION = 1;

	/**
	 * Opțiunile care țin de un singur fișier sau de un import de test și nu intră în șablon.
	 */
	const RUN_OPTIONS = array( 'only', 'only_rows', 'limit', 'delimiter' );

	/**
	 * Lungimea maximă a numelui.
	 */
	const NAME_MAX = 191;

	/**
	 * Tipul șabloanelor: import | export.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * Constructor.
	 *
	 * @param string $kind import | export.
	 */
	public function __construct( $kind = 'import' ) {
		$this->kind = 'export' === $kind ? 'export' : 'import';
	}

	/**
	 * Tipul șabloanelor.
	 *
	 * @return string
	 */
	public function kind() {
		return $this->kind;
	}

	/**
	 * Identificatorul fișierelor JSON: un șablon sau toate („Exportă toate”).
	 *
	 * @param string $kind import | export.
	 * @param bool   $all  Fișierul cu toate șabloanele.
	 * @return string
	 */
	public static function format( $kind, $all = false ) {
		if ( 'export' === $kind ) {
			return $all ? self::EXPORT_FORMAT_ALL : self::EXPORT_FORMAT;
		}
		return $all ? self::FORMAT_ALL : self::FORMAT;
	}

	/**
	 * Lista, cele modificate recent primele.
	 *
	 * @return array[]
	 */
	public function all() {
		global $wpdb;
		$table = Schema::tables()['templates'];
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s ORDER BY updated_at DESC, id DESC', $table, $this->kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Un șablon după ID (doar de tipul acestui depozit).
	 *
	 * @param int $id ID-ul.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = Schema::tables()['templates'];
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND kind = %s', $table, $id, $this->kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Creează un șablon.
	 *
	 * @param string $name    Numele.
	 * @param array  $mapping Maparea (ignorată la export).
	 * @param array  $options Opțiunile pasului 3 (la export: opțiunile exportului).
	 * @return int ID-ul (0 la eroare).
	 */
	public function create( $name, array $mapping, array $options ) {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::tables()['templates'],
			array(
				'kind'       => $this->kind,
				'name'       => self::clean_name( $name ),
				'mapping'    => wp_json_encode( $this->clean_mapping( $mapping ) ),
				'options'    => wp_json_encode( $this->options_for( $options ) ),
				'created_by' => get_current_user_id(),
				'updated_at' => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Modifică un șablon: numele, maparea și / sau opțiunile.
	 *
	 * @param int   $id   ID-ul.
	 * @param array $data name, mapping, options.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$row = array( 'updated_at' => current_time( 'mysql', true ) );
		if ( isset( $data['name'] ) ) {
			$row['name'] = self::clean_name( $data['name'] );
		}
		if ( isset( $data['mapping'] ) && is_array( $data['mapping'] ) ) {
			$row['mapping'] = wp_json_encode( $this->clean_mapping( $data['mapping'] ) );
		}
		if ( isset( $data['options'] ) && is_array( $data['options'] ) ) {
			$row['options'] = wp_json_encode( $this->options_for( $data['options'] ) );
		}
		return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::tables()['templates'],
			$row,
			array(
				'id'   => (int) $id,
				'kind' => $this->kind,
			)
		);
	}

	/**
	 * Șterge un șablon (nu atinge produsele, importurile sau exporturile).
	 *
	 * @param int $id ID-ul.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::tables()['templates'],
			array(
				'id'   => (int) $id,
				'kind' => $this->kind,
			)
		);
	}

	/**
	 * Un șablon cu același nume (fără majuscule), pentru întrebarea „îl înlocuiești?”.
	 *
	 * @param string $name Numele.
	 * @return array|null
	 */
	public function find_by_name( $name ) {
		$name = self::lower( self::clean_name( $name ) );
		foreach ( $this->all() as $t ) {
			if ( self::lower( $t['name'] ) === $name ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * Opțiunile pasului 3, fără cele care țin de un singur import.
	 *
	 * @param array $options Opțiunile.
	 * @return array
	 */
	public static function clean_options( array $options ) {
		return array_diff_key( Pipeline::options( $options ), array_flip( self::RUN_OPTIONS ) );
	}

	/**
	 * Opțiunile curățate, după tipul șablonului.
	 *
	 * @param array $options Opțiunile.
	 * @return array
	 */
	private function options_for( array $options ) {
		return 'export' === $this->kind ? Exporter::options( $options ) : self::clean_options( $options );
	}

	/**
	 * Maparea curățată (un șablon de export nu are mapare).
	 *
	 * @param array $mapping Maparea.
	 * @return array
	 */
	private function clean_mapping( array $mapping ) {
		return 'export' === $this->kind ? array() : Mapper::normalize( $mapping );
	}

	/**
	 * Numele curățat.
	 *
	 * @param string $name Numele.
	 * @return string
	 */
	public static function clean_name( $name ) {
		$name = trim( sanitize_text_field( (string) $name ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, self::NAME_MAX ) : substr( $name, 0, self::NAME_MAX );
	}

	/**
	 * Un nume care nu există încă: „Nume”, altfel „Nume (2)”, „Nume (3)” …
	 *
	 * @param string $name Numele dorit.
	 * @return string
	 */
	public function unique_name( $name ) {
		$name  = self::clean_name( $name );
		$taken = array();
		foreach ( $this->all() as $t ) {
			$taken[ self::lower( $t['name'] ) ] = true;
		}
		if ( ! isset( $taken[ self::lower( $name ) ] ) ) {
			return $name;
		}
		// „Nume (2)” duplicat devine „Nume (3)”, nu „Nume (2) (2)”.
		$base = preg_replace( '/\s\(\d+\)$/u', '', $name );
		for ( $i = 2; ; $i++ ) {
			$suffix    = ' (' . $i . ')';
			$candidate = self::clean_name( ( function_exists( 'mb_substr' ) ? mb_substr( $base, 0, self::NAME_MAX - strlen( $suffix ) ) : substr( $base, 0, self::NAME_MAX - strlen( $suffix ) ) ) . $suffix );
			if ( ! isset( $taken[ self::lower( $candidate ) ] ) ) {
				return $candidate;
			}
		}
	}

	/**
	 * Copie a unui șablon, cu nume nou.
	 *
	 * @param int $id ID-ul.
	 * @return int ID-ul copiei (0 la eroare).
	 */
	public function duplicate( $id ) {
		$t = $this->get( $id );
		if ( ! $t ) {
			return 0;
		}
		return $this->create( $this->unique_name( $t['name'] ), $t['mapping'], $t['options'] );
	}

	/**
	 * Eroarea „nu e un fișier de șabloane”.
	 *
	 * @return WP_Error
	 */
	public function invalid_file() {
		$message = 'export' === $this->kind
			? __( 'This file is not an export template of this plugin. Choose a .json file exported from the “Export” tab of Templates.', 'savu-marius-import-export' )
			: __( 'This file is not a template of this plugin. Choose a .json file exported from “Export template” or “Export all”.', 'savu-marius-import-export' );
		return new WP_Error( 'smie_template_format', $message, array( 'status' => 400 ) );
	}

	/**
	 * Importă un fișier JSON exportat: un șablon sau toate. La nume existent, adaugă „(2)”.
	 *
	 * @param mixed $data Conținutul decodificat al fișierului.
	 * @return int[]|WP_Error ID-urile șabloanelor create.
	 */
	public function import( $data ) {
		$invalid = $this->invalid_file();
		if ( ! is_array( $data ) || ! isset( $data['format'] ) ) {
			return $invalid;
		}
		if ( isset( $data['version'] ) && (int) $data['version'] > self::FORMAT_VERSION ) {
			return new WP_Error( 'smie_template_version', __( 'This template was exported by a newer version of the plugin. Update the plugin, then import it again.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		// Fișierele exportate de versiunea veche a plugin-ului au alt identificator.
		$format = Migration::template_format( (string) $data['format'] );
		if ( self::format( $this->kind ) === $format ) {
			$items = array( $data );
		} elseif ( self::format( $this->kind, true ) === $format && isset( $data['templates'] ) && is_array( $data['templates'] ) ) {
			$items = $data['templates'];
		} else {
			return $invalid;
		}
		// Întâi se verifică toate, ca un fișier stricat să nu fie importat pe jumătate.
		$needed = 'export' === $this->kind ? 'options' : 'mapping';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[ $needed ] ) || ! is_array( $item[ $needed ] ) || '' === self::clean_name( isset( $item['name'] ) ? (string) $item['name'] : '' ) ) {
				return $invalid;
			}
		}
		$ids = array();
		foreach ( $items as $item ) {
			$id = $this->create(
				$this->unique_name( (string) $item['name'] ),
				isset( $item['mapping'] ) && is_array( $item['mapping'] ) ? $item['mapping'] : array(),
				isset( $item['options'] ) && is_array( $item['options'] ) ? $item['options'] : array()
			);
			if ( ! $id ) {
				return new WP_Error( 'smie_template_save', __( 'The template could not be saved (database error). Deactivate and reactivate the plugin, then try again.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/**
	 * Conținutul fișierului JSON exportat (un șablon de export nu are mapare).
	 *
	 * @param array $template Șablonul.
	 * @return array
	 */
	public static function export( array $template ) {
		$kind = isset( $template['kind'] ) ? $template['kind'] : 'import';
		$out  = array(
			'format'  => self::format( $kind ),
			'version' => self::FORMAT_VERSION,
			'name'    => $template['name'],
			'mapping' => $template['mapping'],
			'options' => $template['options'],
		);
		if ( 'export' === $kind ) {
			unset( $out['mapping'] );
		}
		return $out;
	}

	/**
	 * Conținutul fișierului JSON cu toate șabloanele.
	 *
	 * @param array[] $templates Șabloanele.
	 * @param string  $kind      import | export.
	 * @return array
	 */
	public static function export_all( array $templates, $kind = 'import' ) {
		return array(
			'format'    => self::format( $kind, true ),
			'version'   => self::FORMAT_VERSION,
			'templates' => array_map(
				static function ( $t ) {
					$e = self::export( $t );
					unset( $e['format'], $e['version'] );
					return $e;
				},
				array_values( $templates )
			),
		);
	}

	/**
	 * Decodifică JSON-ul și tipurile.
	 *
	 * @param array $row Rândul din DB.
	 * @return array
	 */
	private function hydrate( array $row ) {
		$mapping = json_decode( (string) $row['mapping'], true );
		$options = json_decode( (string) $row['options'], true );
		return array(
			'id'         => (int) $row['id'],
			'kind'       => $this->kind,
			'name'       => (string) $row['name'],
			'mapping'    => $this->clean_mapping( is_array( $mapping ) ? $mapping : array() ),
			'options'    => $this->options_for( is_array( $options ) ? $options : array() ),
			'created_by' => (int) $row['created_by'],
			'updated_at' => (string) $row['updated_at'],
		);
	}

	/**
	 * Minuscule, cu diacritice.
	 *
	 * @param string $s Textul.
	 * @return string
	 */
	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}
}
