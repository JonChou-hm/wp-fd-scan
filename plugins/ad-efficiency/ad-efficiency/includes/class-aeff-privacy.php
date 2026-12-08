<?php
/**
 * Personal data requests for leads, and entries deleted in the form plugins.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * A lead row holds no name, email address or phone number, so it cannot be
 * found by email on its own. What links a lead to a person is the form
 * plugin's entry (WPForms and Gravity Forms store entries; the lead keeps
 * the entry's id) and, as pseudonymous data, a Google Ads click id.
 *
 * - WordPress's personal data exporter and eraser (Tools > Export / Erase
 *   Personal Data) look up the entries that carry the email address in the
 *   form plugin, and export or clear the matching leads: the eraser removes
 *   the click ids and the entry id, and Ad-Efficiency then reads the lead
 *   again without them.
 * - When WPForms or Gravity Forms deletes an entry, the matching lead loses
 *   its click ids and entry id in the same way.
 *
 * The form plugins that store entries are paid products: the calls and
 * hooks used here follow their documentation and public code, are marked
 * UNCONFIRMED where they could not be run, and are all wrapped so that a
 * wrong guess does nothing.
 */
class AEFF_Privacy {

	/**
	 * Most entries looked up per form plugin and request.
	 */
	const MAX_ENTRIES = 200;

	/**
	 * Hook in.
	 */
	public static function hook() {
		add_filter( 'wp_privacy_personal_data_exporters', AEFF_Guard::wrap( array( __CLASS__, 'register_exporter' ), 'privacy_register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', AEFF_Guard::wrap( array( __CLASS__, 'register_eraser' ), 'privacy_register_eraser' ) );
		// Gravity Forms: gform_delete_entry fires with the entry id when an
		// entry is deleted for good. UNCONFIRMED (documented hook, not run here).
		add_action( 'gform_delete_entry', AEFF_Guard::wrap( array( __CLASS__, 'on_gravityforms_delete' ), 'privacy_on_gravityforms_delete' ), 10, 1 );
		// WPForms: WPForms_DB::delete() and delete_by() fire
		// wpforms_pre_delete_{type} with the value and the column (confirmed in
		// WPForms Lite 2.0.4, includes/class-db.php). UNCONFIRMED: that the
		// entries handler of the paid version has the type "entries" and the
		// primary key "entry_id".
		add_action( 'wpforms_pre_delete_entries', AEFF_Guard::wrap( array( __CLASS__, 'on_wpforms_delete' ), 'privacy_on_wpforms_delete' ), 10, 2 );
	}

	/**
	 * Register the exporter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return mixed
	 */
	public static function register_exporter( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters['ad-efficiency-leads'] = array(
				'exporter_friendly_name' => __( 'Ad-Efficiency leads', 'ad-efficiency' ),
				'callback'               => array( __CLASS__, 'export' ),
			);
		}
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return mixed
	 */
	public static function register_eraser( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers['ad-efficiency-leads'] = array(
				'eraser_friendly_name' => __( 'Ad-Efficiency leads', 'ad-efficiency' ),
				'callback'             => array( __CLASS__, 'erase' ),
			);
		}
		return $erasers;
	}

	/**
	 * The form entries that carry an email address, per form source.
	 *
	 * @param string $email Email address.
	 * @return array Form source => entry ids.
	 */
	public static function entries_for( $email ) {
		$entries = array();
		$email   = is_string( $email ) ? trim( $email ) : '';
		if ( '' !== $email && is_email( $email ) ) {
			// Gravity Forms: GFAPI::get_entries() with a field filter without a
			// key searches every field. UNCONFIRMED.
			if ( is_callable( array( 'GFAPI', 'get_entries' ) ) ) {
				$found = AEFF_Guard::attempt(
					static function () use ( $email ) {
						return GFAPI::get_entries(
							0,
							array( 'field_filters' => array( array( 'value' => $email ) ) ),
							null,
							array(
								'offset'    => 0,
								'page_size' => self::MAX_ENTRIES,
							)
						);
					},
					'privacy_gravityforms_entries',
					array()
				);
				foreach ( is_array( $found ) ? $found : array() as $entry ) {
					if ( is_array( $entry ) && isset( $entry['id'] ) && is_scalar( $entry['id'] ) ) {
						$entries['gravityforms'][] = (string) $entry['id'];
					}
				}
			}
			// WPForms (paid version): the entry fields table, by value. UNCONFIRMED.
			if ( function_exists( 'wpforms' ) ) {
				$found = AEFF_Guard::attempt(
					static function () use ( $email ) {
						$fields = is_callable( array( wpforms(), 'obj' ) ) ? wpforms()->obj( 'entry_fields' ) : null;
						if ( ! is_object( $fields ) || ! is_callable( array( $fields, 'get_fields' ) ) ) {
							return array();
						}
						return $fields->get_fields(
							array(
								'value'  => $email,
								'number' => self::MAX_ENTRIES,
							)
						);
					},
					'privacy_wpforms_entries',
					array()
				);
				foreach ( is_array( $found ) ? $found : array() as $field ) {
					$entry_id = is_object( $field ) && isset( $field->entry_id ) ? $field->entry_id : ( is_array( $field ) && isset( $field['entry_id'] ) ? $field['entry_id'] : null );
					if ( is_scalar( $entry_id ) && '' !== (string) $entry_id ) {
						$entries['wpforms'][] = (string) $entry_id;
					}
				}
			}
		}
		/**
		 * Filters the form entries that belong to an email address, for
		 * personal data exports and erasures of leads.
		 *
		 * @param array  $entries Form source (wpforms, gravityforms, cf7,
		 *                        elementor) => list of entry ids.
		 * @param string $email   Email address.
		 */
		$entries = apply_filters( 'aeff_lead_entries_by_email', $entries, $email );
		$clean   = array();
		foreach ( is_array( $entries ) ? $entries : array() as $source => $ids ) {
			if ( in_array( $source, AEFF_Leads::SOURCES, true ) && is_array( $ids ) ) {
				$clean[ $source ] = array_values( array_unique( array_map( 'strval', array_filter( $ids, 'is_scalar' ) ) ) );
			}
		}
		return $clean;
	}

	/**
	 * Exporter callback: the leads of the email address's form entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (everything is on the first).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		if ( 1 === (int) $page ) {
			foreach ( self::entries_for( $email ) as $source => $ids ) {
				foreach ( AEFF_Leads::by_entries( $source, $ids ) as $row ) {
					$items[] = array(
						'group_id'    => 'ad-efficiency-leads',
						'group_label' => __( 'Ad-Efficiency leads', 'ad-efficiency' ),
						'item_id'     => 'aeff-lead-' . $row['lead_id'],
						'data'        => array(
							array(
								'name'  => __( 'Lead recorded (UTC)', 'ad-efficiency' ),
								'value' => (string) $row['created'],
							),
							array(
								'name'  => __( 'Form', 'ad-efficiency' ),
								'value' => (string) $row['form_title'],
							),
							array(
								'name'  => __( 'Page', 'ad-efficiency' ),
								'value' => (string) $row['landing_path'],
							),
							array(
								'name'  => __( 'Google Ads click identifier', 'ad-efficiency' ),
								'value' => implode( ' ', array_filter( array( (string) $row['gclid'], (string) $row['gbraid'], (string) $row['wbraid'] ) ) ),
							),
							array(
								'name'  => __( 'Advertising consent (user data, personalisation)', 'ad-efficiency' ),
								'value' => $row['consent_ad_user_data'] . ', ' . $row['consent_ad_personalization'],
							),
							array(
								'name'  => __( 'Status', 'ad-efficiency' ),
								'value' => (string) $row['status'],
							),
						),
					);
				}
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Eraser callback: the leads of the email address's form entries lose
	 * their click ids and entry id. The rest of the row (which form, when,
	 * status, value) identifies no one and stays for the site's statistics.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (everything is on the first).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$removed = 0;
		if ( 1 === (int) $page ) {
			foreach ( self::entries_for( $email ) as $source => $ids ) {
				foreach ( $ids as $entry_id ) {
					$removed += AEFF_Leads::forget_entry( $source, $entry_id );
				}
			}
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Gravity Forms deleted an entry.
	 *
	 * @param mixed $entry_id Entry id.
	 */
	public static function on_gravityforms_delete( $entry_id ) {
		if ( is_scalar( $entry_id ) && absint( $entry_id ) ) {
			AEFF_Leads::forget_entry( 'gravityforms', (string) absint( $entry_id ) );
		}
	}

	/**
	 * WPForms is about to delete rows of its entries table by a column.
	 * Only a delete by the entry's own id is followed.
	 *
	 * @param mixed $value  Column value.
	 * @param mixed $column Column name.
	 */
	public static function on_wpforms_delete( $value, $column = 'entry_id' ) {
		if ( 'entry_id' === $column && is_scalar( $value ) && absint( $value ) ) {
			AEFF_Leads::forget_entry( 'wpforms', (string) absint( $value ) );
		}
	}
}
