<?php
/**
 * Builds a mapping CSV to fill in, from an analysed form.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Import;

defined( 'ABSPATH' ) || exit;

/**
 * One row per field the form collects, in the format {@see MappingCsv} imports.
 *
 * Where a field is unmistakably one of Salesforce's standard Lead fields -- an email
 * input, a "Last name" part, a field labelled City -- the Salesforce column is filled
 * in as a suggestion and the row says so. Everything else is left blank for the
 * person to complete or delete. The importer refuses a row with no Salesforce field,
 * so a template row that is left blank cannot slip through as a half-mapping; and an
 * imported feed arrives switched off and in Test Mode regardless, so a suggestion
 * that was wrong is seen on the Activity screen before anything reaches Salesforce.
 *
 * Two extra columns, `form_field_label` and `note`, carry the guidance. The importer
 * reads columns by name and ignores the ones it does not know, so they travel with
 * the file and cost nothing.
 */
final class MappingCsvTemplate {

	/**
	 * Standard Lead fields suggested from a label, matched as whole words in order.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const BY_LABEL = array(
		'FirstName'         => array( 'first name', 'first', 'given name', 'forename' ),
		'LastName'          => array( 'last name', 'last', 'surname', 'family name' ),
		'Company'           => array( 'company', 'business name', 'business', 'organisation', 'organization', 'employer' ),
		'Email'             => array( 'email', 'e-mail' ),
		'Phone'             => array( 'phone', 'telephone', 'mobile', 'cell' ),
		'Website'           => array( 'website', 'web site', 'url' ),
		'Title'             => array( 'job title', 'title', 'role', 'position' ),
		'Street'            => array( 'street', 'street address', 'address line 1', 'line 1' ),
		'City'              => array( 'city', 'town' ),
		'State'             => array( 'state', 'province', 'state/province', 'region' ),
		'PostalCode'        => array( 'zip', 'zip code', 'postcode', 'postal code', 'zip/postal' ),
		'Country'           => array( 'country' ),
		'Industry'          => array( 'industry' ),
		'AnnualRevenue'     => array( 'annual revenue', 'revenue' ),
		'NumberOfEmployees' => array( 'employees', 'number of employees', 'staff' ),
		'Description'       => array( 'message', 'comments', 'notes', 'description', 'details' ),
	);

	/**
	 * Standard Lead fields suggested from the control type, when the label said nothing.
	 *
	 * @var array<string, string>
	 */
	private const BY_TYPE = array(
		'email' => 'Email',
		'tel'   => 'Phone',
		'url'   => 'Website',
	);

	/**
	 * Build the CSV.
	 *
	 * @param array{plugin: string, form_id: string, title: string, fields: array<string, array{label: string, type: string}>} $form       An analysed, supported form.
	 * @param string                                                                                                           $feed_name  Name for the feed.
	 * @param string                                                                                                           $connection Connection label to pre-fill, or empty.
	 * @return string
	 */
	public static function build( array $form, string $feed_name, string $connection = '' ): string {
		$columns = array_merge( MappingCsv::REQUIRED_COLUMNS, MappingCsv::OPTIONAL_COLUMNS, array( 'form_field_label', 'note' ) );
		$rows    = array( $columns );
		$used    = array();

		foreach ( $form['fields'] as $key => $field ) {
			$target = self::suggest( $field['label'], $field['type'], (string) $key );

			if ( '' !== $target && isset( $used[ $target ] ) ) {
				$note   = sprintf( 'Also looks like %s, which field %s already has. Fill in a different Salesforce field, or delete this row.', $target, $used[ $target ] );
				$target = '';
			} elseif ( '' !== $target ) {
				$note            = 'Suggested from the field label. Check it, change it, or delete the row.';
				$used[ $target ] = (string) $key;
			} else {
				$note = 'Fill in the Salesforce field this should go to, or delete this row.';
			}

			$rows[] = self::row( $form, $feed_name, $connection, $target, 'field', (string) $key, $field['label'], $note );
		}

		if ( ! isset( $used['Company'] ) && isset( $used['FirstName'], $used['LastName'] ) ) {
			// Salesforce insists on a Company; most people filling in a form are not one.
			// Their name is the honest value, with a fixed word for the rare blank name.
			$rows[] = self::row( $form, $feed_name, $connection, 'Company', 'template', '{' . $used['FirstName'] . '} {' . $used['LastName'] . '}||Individual', '', 'Salesforce requires Company on a Lead and the form has no company field, so the person\'s name is sent, or "Individual" when even that is blank. Change it or point it at a field.' );
		} elseif ( ! isset( $used['Company'] ) ) {
			$rows[] = self::row( $form, $feed_name, $connection, 'Company', 'literal', '' !== $form['title'] ? $form['title'] : 'Website enquiry', '', 'Salesforce requires Company on a Lead and the form has no company field, so a fixed value is set. Change it or point it at a field.' );
		}

		$rows[] = self::row( $form, $feed_name, $connection, 'LeadSource', 'literal', 'Web', '', 'Optional. Must match a value in the Lead Source picklist, or delete this row.' );

		return implode( "\r\n", array_map( array( __CLASS__, 'line' ), $rows ) ) . "\r\n";
	}

	/**
	 * Build the CSV for Web-to-Lead delivery, from the form and the Web-to-Lead HTML
	 * Salesforce generated for it.
	 *
	 * The destination side comes from Salesforce's own form, so every custom field
	 * arrives with its `00N…` id and the hidden inputs become fixed-value rows. Each
	 * destination is paired with a form field by label, or by what the form field
	 * plainly is; a destination nothing on the form matches is left with a blank
	 * value, which the importer refuses by name, so nothing half-mapped slips in.
	 *
	 * @param array{plugin: string, form_id: string, title: string, fields: array<string, array{label: string, type: string}>} $form       An analysed, supported form.
	 * @param array{oid: string, fields: array<string, array{label: string, type: string}>, fixed: array<string, string>}      $w2l        The Web-to-Lead form, as {@see WebToLeadFormReader} reads it.
	 * @param string                                                                                                           $feed_name  Name for the feed.
	 * @param string                                                                                                           $connection Connection label to pre-fill, or empty.
	 * @return string
	 */
	public static function build_for_web_to_lead( array $form, array $w2l, string $feed_name, string $connection = '' ): string {
		$columns = array_merge( MappingCsv::REQUIRED_COLUMNS, MappingCsv::OPTIONAL_COLUMNS, array( 'form_field_label', 'note' ) );
		$rows    = array( $columns );
		$taken   = array();

		$feed = array(
			'plugin'  => $form['plugin'],
			'form_id' => $form['form_id'],
			'title'   => $form['title'],
			'fields'  => $form['fields'],
		);

		foreach ( $w2l['fields'] as $target => $destination ) {
			$source = self::source_for( (string) $target, $destination['label'], $form['fields'], $taken );

			if ( '' !== $source ) {
				$taken[ $source ] = (string) $target;
				$note             = sprintf( 'Paired with the form\'s "%s". Check it, change it, or delete the row.', $form['fields'][ $source ]['label'] );
				$label            = $form['fields'][ $source ]['label'];
			} else {
				$note  = sprintf( 'Salesforce\'s form has "%s" but nothing on the WordPress form matches it. Put a form field key in the value column, or delete this row.', $destination['label'] );
				$label = '';
			}

			$rows[] = self::web_to_lead_row( $feed, $w2l['oid'], $feed_name, $connection, (string) $target, 'field', $source, $label, $note );
		}

		foreach ( $w2l['fixed'] as $target => $value ) {
			$rows[] = self::web_to_lead_row( $feed, $w2l['oid'], $feed_name, $connection, (string) $target, 'literal', $value, '', 'A fixed value from a hidden input on Salesforce\'s form, sent with every lead.' );
		}

		foreach ( $form['fields'] as $key => $field ) {
			if ( isset( $taken[ (string) $key ] ) ) {
				continue;
			}

			$rows[] = self::web_to_lead_row( $feed, $w2l['oid'], $feed_name, $connection, '', 'field', (string) $key, $field['label'], 'The WordPress form collects this but Salesforce\'s form has no field for it. Fill in a Web-to-Lead parameter or 00N… id, or delete this row.' );
		}

		return implode( "\r\n", array_map( array( __CLASS__, 'line' ), $rows ) ) . "\r\n";
	}

	/**
	 * The form field a Web-to-Lead destination corresponds to, or nothing.
	 *
	 * Three ways to agree, tried in order: the labels are the same words; the form
	 * field is plainly a standard Lead field whose Web-to-Lead parameter is this one;
	 * the form field's own key is this parameter (a hand-built form that already used
	 * Salesforce's names).
	 *
	 * @param string                                            $target  Web-to-Lead parameter or 00N id.
	 * @param string                                            $label   Its label on Salesforce's form.
	 * @param array<string, array{label: string, type: string}> $sources Form fields.
	 * @param array<string, string>                             $taken   Form fields already paired.
	 * @return string Form field key, or empty.
	 */
	public static function source_for( string $target, string $label, array $sources, array $taken ): string {
		$wanted = self::normalise( $label );

		foreach ( $sources as $key => $source ) {
			if ( isset( $taken[ (string) $key ] ) ) {
				continue;
			}

			$source_label = $source['label'];
			$dash         = strrpos( $source_label, ' — ' );
			$part_label   = false !== $dash ? (string) substr( $source_label, $dash + 5 ) : $source_label;

			if ( '' !== $wanted && ( self::normalise( $source_label ) === $wanted || self::normalise( $part_label ) === $wanted ) ) {
				return (string) $key;
			}
		}

		$lower = strtolower( $target );

		foreach ( $sources as $key => $source ) {
			if ( isset( $taken[ (string) $key ] ) ) {
				continue;
			}

			if ( strtolower( (string) $key ) === $lower ) {
				return (string) $key;
			}

			$api = self::suggest( $source['label'], $source['type'], (string) $key );

			if ( '' !== $api && strtolower( \OddevenLeadRouting\Salesforce\WebToLeadTransport::API_NAME_ALIASES[ strtolower( $api ) ] ?? '' ) === $lower ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * A label reduced to the words that matter.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	private static function normalise( string $label ): string {
		$words = preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $label ) );

		return trim( is_string( $words ) ? $words : '' );
	}

	/**
	 * One Web-to-Lead CSV row.
	 *
	 * @param array{plugin: string, form_id: string, title: string, fields: array<string, array{label: string, type: string}>} $form       Analysed form.
	 * @param string                                                                                                           $oid        Salesforce org id.
	 * @param string                                                                                                           $feed_name  Feed name.
	 * @param string                                                                                                           $connection Connection label.
	 * @param string                                                                                                           $target     Web-to-Lead parameter.
	 * @param string                                                                                                           $source     field or literal.
	 * @param string                                                                                                           $value      Field key or literal value.
	 * @param string                                                                                                           $label      Form field label.
	 * @param string                                                                                                           $note       Guidance.
	 * @return array<int, string>
	 */
	private static function web_to_lead_row( array $form, string $oid, string $feed_name, string $connection, string $target, string $source, string $value, string $label, string $note ): array {
		return array(
			$feed_name,
			$form['plugin'],
			$form['form_id'],
			'Lead',
			$target,
			$source,
			$value,
			$connection,
			'web_to_lead',
			$oid,
			'',
			$label,
			$note,
		);
	}

	/**
	 * One CSV line, quoted the way RFC 4180 and every spreadsheet expect.
	 *
	 * Built by hand rather than with fputcsv() so that no stream is opened: the file
	 * is a string handed to the download response, never something on disk.
	 *
	 * @param array<int, string> $cells Cells.
	 * @return string
	 */
	private static function line( array $cells ): string {
		return implode(
			',',
			array_map(
				static function ( string $cell ): string {
					return 1 === preg_match( '/[",\r\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
				},
				$cells
			)
		);
	}

	/**
	 * One CSV row.
	 *
	 * @param array{plugin: string, form_id: string, title: string, fields: array<string, array{label: string, type: string}>} $form       Analysed form.
	 * @param string                                                                                                           $feed_name  Feed name.
	 * @param string                                                                                                           $connection Connection label.
	 * @param string                                                                                                           $target     Salesforce field.
	 * @param string                                                                                                           $source     field or literal.
	 * @param string                                                                                                           $value      Field key or literal value.
	 * @param string                                                                                                           $label      Form field label.
	 * @param string                                                                                                           $note       Guidance.
	 * @return array<int, string>
	 */
	private static function row( array $form, string $feed_name, string $connection, string $target, string $source, string $value, string $label, string $note ): array {
		return array(
			$feed_name,
			$form['plugin'],
			$form['form_id'],
			'Lead',
			$target,
			$source,
			$value,
			$connection,
			'rest',
			'',
			'',
			$label,
			$note,
		);
	}

	/**
	 * A standard Lead field this form field plainly is, or nothing.
	 *
	 * The label decides first, then the control type. Name parts win over label words
	 * because "Name — First Name" contains "name" and nothing else that matters.
	 *
	 * @param string $label Field label.
	 * @param string $type  Control type.
	 * @param string $key   Field key, checked for a combo part.
	 * @return string Salesforce field API name, or empty.
	 */
	public static function suggest( string $label, string $type, string $key ): string {
		$dot  = strrpos( $key, '.' );
		$part = false === $dot ? '' : strtolower( substr( $key, $dot + 1 ) );

		if ( 'first' === $part ) {
			return 'FirstName';
		}

		if ( 'last' === $part ) {
			return 'LastName';
		}

		if ( 'middle' === $part ) {
			return '';
		}

		$haystack = strtolower( trim( $label ) );

		// A combo part label reads "Address — City"; the part after the dash is what
		// says which field it is.
		if ( false !== strpos( $haystack, ' — ' ) ) {
			$haystack = trim( (string) substr( $haystack, (int) strrpos( $haystack, ' — ' ) + 3 ) );
		}

		foreach ( self::BY_LABEL as $target => $words ) {
			foreach ( $words as $word ) {
				if ( $haystack === $word || 1 === preg_match( '/(^|[^a-z])' . preg_quote( $word, '/' ) . '([^a-z]|$)/', $haystack ) ) {
					return $target;
				}
			}
		}

		return self::BY_TYPE[ $type ] ?? '';
	}
}
