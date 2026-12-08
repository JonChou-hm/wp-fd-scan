<?php
/**
 * Feeds screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Contracts\FormAdapterInterface;
use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Mapping\MappingEngine;
use OddevenLeadRouting\Mapping\MappingValidator;
use OddevenLeadRouting\Salesforce\ObjectDescriber;
use OddevenLeadRouting\Import\MappingCsv;
use OddevenLeadRouting\Import\MappingImporter;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\Salesforce\TransportRegistry;
use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Create and edit the mappings between a form and a Salesforce object.
 *
 * A feed is the whole configuration surface of this plugin: which form, which
 * connection, which sObject, which fields, and under what conditions. Everything else
 * is machinery.
 *
 * Mapping rows are submitted as parallel arrays and reassembled here, which keeps the
 * form free of JavaScript. Blank rows are discarded, so adding a mapping is a matter
 * of filling in the empty row at the bottom and saving.
 */
final class FeedsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-feeds';

	/**
	 * Action name used by the admin-post save handler.
	 */
	private const ACTION_SAVE = 'lbsf_save_feed';

	/**
	 * Action name used by the admin-post delete handler.
	 */
	private const ACTION_DELETE = 'lbsf_delete_feed';

	/**
	 * Action name used by the mapping import handler.
	 */
	private const ACTION_IMPORT = 'lbsf_import_mappings';

	/**
	 * Transient holding a parsed file between preview and confirmation.
	 */
	private const IMPORT_TRANSIENT = 'lbsf_import_preview_';

	/**
	 * Transient carrying rejected-mapping problems across the redirect.
	 */
	private const PROBLEM_TRANSIENT = 'lbsf_mapping_problems_';

	/**
	 * Blank mapping rows offered on top of the existing ones.
	 */
	private const BLANK_ROWS = 3;

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Connection store, for the connection selector.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Transports, for the transport selector.
	 *
	 * @var TransportRegistry
	 */
	private $transports;

	/**
	 * Detector for another plugin also delivering to Salesforce.
	 *
	 * @var IncumbentDetector
	 */
	private $incumbents;

	/**
	 * Salesforce object metadata, for checking a mapping can actually work.
	 *
	 * @var ObjectDescriber
	 */
	private $describer;

	/**
	 * Start-from-a-live-form panel, rendered beside the importer.
	 *
	 * @var LiveFormPanel
	 */
	private $live_form;

	/**
	 * Registered form adapters, keyed by source id.
	 *
	 * @var array<string, FormAdapterInterface>
	 */
	private $adapters;

	/**
	 * Constructor.
	 *
	 * @param FeedRepository                      $feeds       Feed store.
	 * @param ConnectionRepository                $connections Connection store.
	 * @param TransportRegistry                   $transports  Transport registry.
	 * @param array<string, FormAdapterInterface> $adapters   Registered adapters.
	 * @param IncumbentDetector                   $incumbents Conflicting plugin detector.
	 * @param ObjectDescriber                     $describer  Salesforce object metadata.
	 * @param LiveFormPanel                       $live_form  Start-from-a-live-form panel.
	 */
	public function __construct(
		FeedRepository $feeds,
		ConnectionRepository $connections,
		TransportRegistry $transports,
		array $adapters,
		IncumbentDetector $incumbents,
		ObjectDescriber $describer,
		LiveFormPanel $live_form
	) {
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->transports  = $transports;
		$this->adapters    = $adapters;
		$this->incumbents  = $incumbents;
		$this->describer   = $describer;
		$this->live_form   = $live_form;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( $this, 'handle_import' ) );
		$this->live_form->register();
	}

	/**
	 * Register the submenu page.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		// Registered without a parent, so the editor keeps a working URL while
		// FormsPage owns the menu entry. "Feeds" was our noun for it; the menu says
		// "Forms", which is what the person reading it has.
		add_submenu_page(
			'',
			__( 'Edit form', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Edit form', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_FEEDS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the list and the editor.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_FEEDS ) ) {
			wp_die( esc_html__( 'You do not have permission to view feeds.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selecting which row to edit changes nothing.
		$edit_id = isset( $_GET['feed'] ) && is_numeric( $_GET['feed'] ) ? (int) $_GET['feed'] : 0;
		$editing = $edit_id > 0 ? $this->feeds->find( $edit_id ) : null;

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Connected forms', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';
		printf(
			'<p><a href="%1$s">&larr; %2$s</a></p>',
			esc_url( add_query_arg( 'page', FormsPage::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Back to forms', 'oddeven-lead-routing-for-salesforce' )
		);

		$this->render_result_notice();
		$this->render_rejected_mapping();
		$this->render_conflict_warning();
		$this->render_test_mode_banner();
		$this->render_list();

		if ( Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			$this->render_form( $editing );
			$this->render_import();
			$this->live_form->render();
		}

		echo '</div>';
	}

	/**
	 * Save a feed.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_SAVE );

		$id       = isset( $_POST['id'] ) && is_numeric( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$existing = $id > 0 ? $this->feeds->find( $id ) : null;

		$attributes = array(
			'name'                   => $this->post_text( 'name' ),
			'source'                 => $this->post_text( 'source' ),
			'source_form_id'         => $this->post_text( 'source_form_id' ),
			'connection_external_id' => $this->post_text( 'connection_external_id' ),
			'transport'              => $this->post_text( 'transport' ),
			'sobject'                => $this->post_text( 'sobject' ),
			'org_id'                 => $this->post_text( 'org_id' ),
			'mapping'                => $this->post_mapping(),
			'conditions'             => $this->post_conditions(),
			'is_active'              => isset( $_POST['is_active'] ),
			'options'                => array( 'test_mode' => isset( $_POST['test_mode'] ) ),
		);

		if ( $existing instanceof Feed ) {
			$attributes['id']         = $existing->get_id();
			$attributes['created_at'] = $existing->get_created_at();
		}

		// The Salesforce org id decides where leads go, so it is governed by
		// lbsf_edit_connections. A feed editor without that capability cannot set or
		// change it: whatever the feed already carries is kept, and the connection's
		// own org id is what the transport uses anyway.
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			$attributes['org_id'] = $existing instanceof Feed ? (string) $existing->get_org_id() : '';
		}

		$feed = new Feed( $attributes );

		// Web-to-Lead delivery is bound to a connection, which is where the org id and
		// the notification address live under the credentials capability. A feed with
		// no connection would otherwise carry its own org id, which a feed editor could
		// point anywhere.
		if ( Feed::TRANSPORT_WEB_TO_LEAD === $feed->get_transport() && null === $this->find_connection( (string) $feed->get_connection_external_id() ) ) {
			$this->redirect( 'web_to_lead_needs_connection' );

			return;
		}

		// A Web-to-Lead connection has no sign-in, so Confirmed delivery through it
		// fails on every submission. Refused here, where the two settings are side by
		// side, rather than discovered in the dead-letter queue.
		if ( Feed::TRANSPORT_REST === $feed->get_transport() && $this->connection_is_web_to_lead_only( (string) $feed->get_connection_external_id() ) ) {
			$this->redirect( 'connection_web_to_lead_only' );

			return;
		}

		// Checked before writing, because a mapping that cannot succeed is not worth
		// storing. Only the REST path can be checked: Web-to-Lead field names belong to
		// an endpoint rather than an object, and there is nothing to describe.
		$blocking = $this->blocking_problems( $feed );

		if ( array() !== $blocking ) {
			set_transient( self::PROBLEM_TRANSIENT . get_current_user_id(), $blocking, 5 * MINUTE_IN_SECONDS );
			$this->redirect( 'mapping_rejected' );

			return;
		}

		$saved = $this->feeds->save( $feed );

		$this->redirect( $saved->is_ok() ? 'saved' : $saved->get_error_code() );
	}

	/**
	 * Delete a feed.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_DELETE );

		$id = isset( $_POST['feed'] ) && is_numeric( $_POST['feed'] ) ? (int) $_POST['feed'] : 0;

		if ( $id > 0 ) {
			$this->feeds->delete( $id );
		}

		$this->redirect( 'deleted' );
	}

	/**
	 * Render the feed list.
	 *
	 * @return void
	 */
	private function render_list(): void {
		$feeds = $this->feeds->find_all( array( 'limit' => 100 ) );

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Name', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Sends to', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Active', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th></th></tr></thead><tbody>';

		if ( array() === $feeds ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No feeds yet. Add one below.', 'oddeven-lead-routing-for-salesforce' ) . '</td></tr>';
		}

		foreach ( $feeds as $feed ) {
			$id = (int) $feed->get_id();

			echo '<tr>';
			echo '<td><strong>' . esc_html( $feed->get_name() ) . '</strong></td>';
			echo '<td>' . esc_html( $this->source_label( $feed->get_source() ) . ' #' . $feed->get_source_form_id() ) . '</td>';
			echo '<td>' . esc_html( (string) $feed->get_sobject() )
				. '<br><span class="description">' . esc_html( Labels::transport( $feed->get_transport() ) ) . '</span></td>';
			echo '<td>';

			if ( $feed->is_test_mode() ) {
				echo '<strong style="color:#8a4b00">' . esc_html__( 'TEST MODE — not sending', 'oddeven-lead-routing-for-salesforce' ) . '</strong>';
			} else {
				echo esc_html( $feed->is_active() ? __( 'Yes', 'oddeven-lead-routing-for-salesforce' ) : __( 'No', 'oddeven-lead-routing-for-salesforce' ) );
			}

			echo '</td>';
			echo '<td>';

			if ( Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
				printf(
					'<a class="button button-small" href="%1$s">%2$s</a> ',
					esc_url( add_query_arg( 'feed', $id, admin_url( 'admin.php?page=' . self::SLUG ) ) ),
					esc_html__( 'Edit', 'oddeven-lead-routing-for-salesforce' )
				);

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( self::ACTION_DELETE );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_DELETE ) . '">';
				echo '<input type="hidden" name="feed" value="' . esc_attr( (string) $id ) . '">';
				printf(
					'<button type="submit" class="button button-small" onclick="return confirm(\'%1$s\')">%2$s</button>',
					esc_js( __( 'Delete this feed? Submissions already delivered are kept.', 'oddeven-lead-routing-for-salesforce' ) ),
					esc_html__( 'Delete', 'oddeven-lead-routing-for-salesforce' )
				);
				echo '</form>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render the add or edit form.
	 *
	 * @param Feed|null $feed Feed being edited, or null to add.
	 * @return void
	 */
	private function render_form( ?Feed $feed ): void {
		$is_edit = $feed instanceof Feed;

		echo '<h2>' . esc_html( $is_edit ? __( 'Edit connected form', 'oddeven-lead-routing-for-salesforce' ) : __( 'Connect a form', 'oddeven-lead-routing-for-salesforce' ) ) . '</h2>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">';

		if ( $is_edit ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( (string) $feed->get_id() ) . '">';
		}

		echo '<table class="form-table"><tbody>';

		$this->text_row( 'name', __( 'Name', 'oddeven-lead-routing-for-salesforce' ), $is_edit ? $feed->get_name() : '', __( 'What to call this connection between a form and Salesforce, so you can tell it from the others.', 'oddeven-lead-routing-for-salesforce' ) );
		$this->source_row( $is_edit ? $feed->get_source() : '' );
		$this->text_row(
			'source_form_id',
			__( 'Form id', 'oddeven-lead-routing-for-salesforce' ),
			$is_edit ? $feed->get_source_form_id() : '',
			__( 'The host plugin id of the form. For Contact Form 7 this is the post id shown in its shortcode. For Formidable Forms it is the ID column on its Forms list, also in its shortcode. For a custom form it is the id your own code passes, listed on the Custom forms screen.', 'oddeven-lead-routing-for-salesforce' )
		);
		$this->connection_row( $is_edit ? (string) $feed->get_connection_external_id() : '' );
		$this->transport_row( $is_edit ? $feed->get_transport() : '' );
		$this->text_row(
			'sobject',
			__( 'Salesforce object', 'oddeven-lead-routing-for-salesforce' ),
			$is_edit ? (string) $feed->get_sobject() : 'Lead',
			__( 'The API name, for example Lead, Contact, or My_Object__c.', 'oddeven-lead-routing-for-salesforce' )
		);
		if ( Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			$this->text_row(
				'org_id',
				__( 'Salesforce org id', 'oddeven-lead-routing-for-salesforce' ),
				$is_edit ? (string) $feed->get_org_id() : '',
				__( 'Web-to-Lead only. Normally left blank: the org id on the connection is used. It is the "oid" value in the Web-to-Lead form Salesforce generates. The REST delivery method ignores this.', 'oddeven-lead-routing-for-salesforce' )
			);
		} else {
			// Where leads go is decided by whoever holds the credentials capability;
			// a feed editor sees that it is set elsewhere rather than an editable box.
			echo '<tr><th scope="row">' . esc_html__( 'Salesforce org id', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
			echo '<p class="description">' . esc_html__( 'Taken from the connection. Changing it needs permission to edit connections.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</td></tr>';
		}

		echo '<tr><th scope="row">' . esc_html__( 'Active', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		printf(
			'<label><input type="checkbox" name="is_active" value="1"%s> %s</label>',
			checked( ! $is_edit || $feed->is_active(), true, false ),
			esc_html__( 'Send submissions from this form to Salesforce', 'oddeven-lead-routing-for-salesforce' )
		);
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Test Mode', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		printf(
			'<label><input type="checkbox" name="test_mode" value="1"%s> <strong>%s</strong></label>',
			checked( $is_edit && $feed->is_test_mode(), true, false ),
			esc_html__( 'Process submissions but send nothing to Salesforce', 'oddeven-lead-routing-for-salesforce' )
		);
		echo '<p class="description">';
		esc_html_e( 'Everything runs except the outbound call: conditions are evaluated, fields are mapped, and the exact payload that would have been sent is recorded against each submission so you can check it. Use this to validate a mapping against real traffic before trusting it. Nothing reaches Salesforce while this is on.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></td></tr>';

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Field mapping', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		$this->render_mapping_rows( $is_edit ? $feed->get_mapping() : array(), $is_edit ? $feed : null );
		$this->render_conditions_editor( $is_edit ? $feed->get_conditions() : array() );

		submit_button( $is_edit ? __( 'Save changes', 'oddeven-lead-routing-for-salesforce' ) : __( 'Connect this form', 'oddeven-lead-routing-for-salesforce' ) );
		echo '</form>';
	}

	/**
	 * Render the field mapping.
	 *
	 * Where Salesforce can be asked, this is a list of that object's real fields with
	 * its required ones first and flagged, rather than a column of empty text boxes.
	 * The plugin this replaces offers free text and accepts whatever is typed, which is
	 * how a client came to point a subject field at a restricted picklist and lose
	 * every lead behind an HTTP 200.
	 *
	 * Where Salesforce cannot be asked -- no connection yet, an org that is unreachable,
	 * or Web-to-Lead, whose field names belong to an endpoint rather than an object --
	 * it falls back to free text. An editor that refuses to open because a connection
	 * is broken is an editor nobody can use to fix the connection.
	 *
	 * @param array<string, mixed> $mapping Current mapping.
	 * @param Feed|null            $feed    Feed being edited.
	 * @return void
	 */
	private function render_mapping_rows( array $mapping, ?Feed $feed = null ): void {
		$fields = $this->describe_fields( $feed );
		$form   = $this->form_fields( $feed );

		echo '<table class="widefat striped" style="max-width:70em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Take this', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'From', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Send it to', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		$rows    = array();
		$covered = array();

		// Required Salesforce fields first, whether or not they are mapped yet. They
		// are the ones that decide whether this feed can work at all.
		foreach ( $fields as $name => $field ) {
			if ( empty( $field['required'] ) ) {
				continue;
			}

			$rule      = self::rule_for( $name, $mapping );
			$covered[] = strtolower( (string) $name );

			$rows[] = array(
				'target'   => (string) $name,
				'source'   => $rule['source'],
				'value'    => $rule['value'],
				'required' => true,
			);
		}

		foreach ( $mapping as $target => $rule ) {
			if ( in_array( strtolower( (string) $target ), $covered, true ) ) {
				continue;
			}

			$rows[] = array(
				'target'   => (string) $target,
				'source'   => is_array( $rule ) && isset( $rule['source'] ) && is_string( $rule['source'] ) ? $rule['source'] : 'field',
				'value'    => is_array( $rule )
					? ( isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '' )
					: (string) $rule,
				'required' => false,
			);
		}

		for ( $i = 0; $i < self::BLANK_ROWS; $i++ ) {
			$rows[] = array(
				'target'   => '',
				'source'   => 'field',
				'value'    => '',
				'required' => false,
			);
		}

		foreach ( $rows as $row ) {
			$this->render_mapping_row( $row, $fields );
		}

		echo '</tbody></table>';

		$this->render_form_field_list( $form, $mapping );
		$this->render_value_maps( $mapping, $fields, $form );
	}

	/**
	 * One mapping row.
	 *
	 * @param array<string, mixed>                $row    Row state.
	 * @param array<string, array<string, mixed>> $fields Salesforce field descriptions.
	 * @return void
	 */
	private function render_mapping_row( array $row, array $fields ): void {
		$target = (string) $row['target'];
		$field  = $fields[ $target ] ?? null;

		echo '<tr>';

		// Value first, because the sentence reads left to right: take this, from there,
		// send it to that.
		echo '<td>';
		printf(
			'<input type="text" name="mapping_value[]" value="%1$s" list="lbsf-form-fields" class="regular-text" style="max-width:16em">',
			esc_attr( (string) $row['value'] )
		);

		if ( null !== $field && ! empty( $field['restricted'] ) && array() !== $field['values'] ) {
			echo '<br><span class="description">';
			printf(
				/* translators: %s: comma separated accepted values. */
				esc_html__( 'Salesforce only accepts: %s', 'oddeven-lead-routing-for-salesforce' ),
				esc_html( implode( ', ', array_map( 'strval', (array) $field['values'] ) ) )
			);
			echo '</span>';
		}

		echo '</td>';

		echo '<td><select name="mapping_source[]">';

		foreach ( array(
			'field'    => __( 'a form field', 'oddeven-lead-routing-for-salesforce' ),
			'literal'  => __( 'a fixed value', 'oddeven-lead-routing-for-salesforce' ),
			'context'  => __( 'submission context', 'oddeven-lead-routing-for-salesforce' ),
			'template' => __( 'fields combined', 'oddeven-lead-routing-for-salesforce' ),
		) as $value => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $value ),
				selected( (string) $row['source'], $value, false ),
				esc_html( $label )
			);
		}

		echo '</select></td>';

		echo '<td>';

		if ( array() === $fields ) {
			printf(
				'<input type="text" name="mapping_target[]" value="%1$s" placeholder="LastName" class="regular-text" style="max-width:16em">',
				esc_attr( $target )
			);
		} else {
			echo '<select name="mapping_target[]">';
			echo '<option value="">' . esc_html__( '— not mapped —', 'oddeven-lead-routing-for-salesforce' ) . '</option>';

			$resolved = self::target_groups( $fields, $target );
			$target   = $resolved['target'];

			foreach ( $resolved['groups'] as $group_data ) {
				$group = $group_data['fields'];

				if ( array() === $group ) {
					continue;
				}

				printf( '<optgroup label="%s">', esc_attr( $group_data['label'] ) );

				foreach ( $group as $name => $description ) {
					printf(
						'<option value="%1$s"%2$s>%3$s%4$s</option>',
						esc_attr( (string) $name ),
						selected( $target, (string) $name, false ),
						esc_html( (string) ( $description['label'] ?? $name ) . ' (' . $name . ')' ),
						esc_html( empty( $description['required'] ) ? '' : ' *' )
					);
				}

				echo '</optgroup>';
			}

			echo '</select>';
		}

		if ( ! empty( $row['required'] ) ) {
			echo '<br><strong style="color:#b32d2e">' . esc_html__( 'Required by Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</strong>';
		}

		echo '</td></tr>';
	}

	/**
	 * Group the target dropdown's options, keeping the row's current target among them.
	 *
	 * The dropdown is built from the cached describe, and a `<select>` can only submit
	 * an option it contains. So a saved target that is not in that list -- a field
	 * added in Salesforce inside the cache's lifetime, one typed in a different case
	 * through the CSV import, or one the describe omitted -- rendered with nothing
	 * selected, and the next save posted the row as "not mapped" and discarded it
	 * without a word. That is the one path by which a mapping row could vanish, and it
	 * had nothing to do with the field's name: RecordTypeId, OwnerId, a custom lookup,
	 * anything.
	 *
	 * A target that matches a described field case-insensitively is corrected to the
	 * field's own casing. One that matches nothing is offered in its own group, so
	 * that it survives the save and the check on save can refuse it out loud instead.
	 *
	 * @param array<string, array<string, mixed>> $fields Field descriptions keyed by API name.
	 * @param string                              $target The row's current target, possibly empty.
	 * @return array{groups: array<string, array{label: string, fields: array<string, array<string, mixed>>}>, target: string}
	 */
	public static function target_groups( array $fields, string $target ): array {
		// Required first, then standard, then custom. Salesforce returns fields in
		// its own order and a Lead describe runs to dozens, so emitting that order
		// verbatim buries the two or three a record cannot be created without.
		// Required is its own group rather than a sort key because "what must I
		// fill in" is the question somebody opens this editor asking.
		$groups = array(
			'required' => array(
				'label'  => __( 'Required by Salesforce', 'oddeven-lead-routing-for-salesforce' ),
				'fields' => array(),
			),
			'standard' => array(
				'label'  => __( 'Standard fields', 'oddeven-lead-routing-for-salesforce' ),
				'fields' => array(),
			),
			'custom'   => array(
				'label'  => __( 'Custom fields', 'oddeven-lead-routing-for-salesforce' ),
				'fields' => array(),
			),
			'unlisted' => array(
				'label'  => __( 'Not in the Salesforce field list', 'oddeven-lead-routing-for-salesforce' ),
				'fields' => array(),
			),
		);

		foreach ( $fields as $name => $description ) {
			if ( ! empty( $description['required'] ) ) {
				$key = 'required';
			} elseif ( ! empty( $description['custom'] ) ) {
				$key = 'custom';
			} else {
				$key = 'standard';
			}

			$groups[ $key ]['fields'][ (string) $name ] = $description;
		}

		if ( '' !== $target && ! isset( $fields[ $target ] ) ) {
			$canonical = '';

			foreach ( array_keys( $fields ) as $name ) {
				if ( 0 === strcasecmp( (string) $name, $target ) ) {
					$canonical = (string) $name;
					break;
				}
			}

			if ( '' !== $canonical ) {
				$target = $canonical;
			} else {
				$groups['unlisted']['fields'][ $target ] = array(
					'name'  => $target,
					'label' => $target,
				);
			}
		}

		return array(
			'groups' => $groups,
			'target' => $target,
		);
	}

	/**
	 * Every field this form collects, so nothing is silently left behind.
	 *
	 * The datalist makes them autocomplete in the value box without any JavaScript of
	 * ours; the visible list answers "what else could I be sending?", which the
	 * incumbent never shows.
	 *
	 * @param array<int|string, string> $form    Form fields.
	 * @param array<string, mixed>      $mapping Current mapping.
	 * @return void
	 */
	private function render_form_field_list( array $form, array $mapping ): void {
		if ( array() === $form ) {
			return;
		}

		echo '<datalist id="lbsf-form-fields">';

		// The label is shown beside the value in the browser's suggestion list, which
		// is what makes a numeric key -- Formidable's field id -- recognisable. For a
		// plugin whose keys are already the names, there is nothing to add.
		foreach ( $form as $key => $label ) {
			printf(
				'<option value="%1$s">%2$s</option>',
				esc_attr( (string) $key ),
				esc_html( (string) $label === (string) $key ? '' : (string) $label )
			);
		}

		echo '</datalist>';

		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'To send several fields as one value, choose "fields combined" and write the field keys in braces: {82.first} {82.last}. Separate fallbacks with two bars: {70}||{82.first} {82.last}||Individual sends the company when the form has one, the person\'s name when it does not, and "Individual" when it has neither — which is what Salesforce\'s mandatory Company field needs from a form most people fill in as individuals.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		$used = array();

		foreach ( $mapping as $rule ) {
			if ( is_array( $rule ) && 'field' === ( $rule['source'] ?? 'field' ) && isset( $rule['value'] ) ) {
				$used[] = strtolower( (string) $rule['value'] );
			} elseif ( is_array( $rule ) && 'template' === ( $rule['source'] ?? '' ) && isset( $rule['value'] ) ) {
				foreach ( MappingEngine::template_keys( (string) $rule['value'] ) as $key ) {
					$used[] = strtolower( $key );
				}
			} elseif ( is_string( $rule ) ) {
				$used[] = strtolower( $rule );
			}
		}

		$unmapped = array();

		foreach ( $form as $key => $label ) {
			if ( in_array( strtolower( (string) $key ), $used, true ) ) {
				continue;
			}

			// Name the field as the person sees it and as the mapping needs it typed,
			// when those differ.
			$unmapped[] = (string) $label === (string) $key
				? (string) $key
				: sprintf( '%1$s (%2$s)', (string) $label, (string) $key );
		}

		if ( array() === $unmapped ) {
			return;
		}

		echo '<p class="description" style="max-width:46em">';
		printf(
			/* translators: %s: comma separated form field names. */
			esc_html__( 'This form also collects %s. Nothing is being sent for those — which is fine if you do not want them in Salesforce, but worth knowing.', 'oddeven-lead-routing-for-salesforce' ),
			esc_html( implode( ', ', $unmapped ) )
		);
		echo '</p>';
	}

	/**
	 * Value translation for restricted picklists.
	 *
	 * Shown for a mapped picklist once the field is chosen and saved, because the set
	 * of values to translate is not known until then. A form says "Call me back"; the
	 * picklist says "Phone". Without somewhere to say so, the only options are editing
	 * the form to match Salesforce or watching records be rejected -- and the absence of
	 * this is precisely why somebody was able to point a subject field at a picklist.
	 *
	 * @param array<string, mixed>                $mapping Current mapping.
	 * @param array<string, array<string, mixed>> $fields  Salesforce field descriptions.
	 * @param array<int|string, string>           $form    Form fields.
	 * @return void
	 */
	private function render_value_maps( array $mapping, array $fields, array $form ): void {
		$picklists = array();

		foreach ( $mapping as $target => $rule ) {
			$field = $fields[ (string) $target ] ?? null;

			if ( null === $field || empty( $field['restricted'] ) || array() === ( $field['values'] ?? array() ) ) {
				continue;
			}

			if ( 'field' !== ( is_array( $rule ) ? ( $rule['source'] ?? 'field' ) : 'field' ) ) {
				continue;
			}

			$picklists[ (string) $target ] = array( $field, $rule );
		}

		if ( array() === $picklists ) {
			return;
		}

		echo '<h3>' . esc_html__( 'Value translation', 'oddeven-lead-routing-for-salesforce' ) . '</h3>';
		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'These Salesforce fields only accept certain values, and your form almost certainly words things differently. Say which form answer becomes which Salesforce value. Anything not listed is sent through unchanged, and will be rejected if Salesforce does not recognise it.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		foreach ( $picklists as $target => $pair ) {
			list( $field, $rule ) = $pair;

			$existing = is_array( $rule ) && isset( $rule['values'] ) && is_array( $rule['values'] ) ? $rule['values'] : array();

			printf( '<h4>%s</h4>', esc_html( (string) ( $field['label'] ?? $target ) . ' (' . $target . ')' ) );
			echo '<table class="widefat striped" style="max-width:50em"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'When the form says', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Send this to Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '</tr></thead><tbody>';

			$pairs = $existing;

			for ( $i = 0; $i < 3; $i++ ) {
				$pairs[] = '';
			}

			$index = 0;

			foreach ( $pairs as $from => $to ) {
				$from = is_int( $from ) ? '' : (string) $from;

				echo '<tr><td>';
				printf(
					'<input type="text" name="value_map[%1$s][from][]" value="%2$s" list="lbsf-form-fields-values">',
					esc_attr( (string) $target ),
					esc_attr( $from )
				);
				echo '</td><td>';
				printf( '<select name="value_map[%s][to][]">', esc_attr( (string) $target ) );
				echo '<option value="">' . esc_html__( '— send nothing —', 'oddeven-lead-routing-for-salesforce' ) . '</option>';

				foreach ( (array) $field['values'] as $value ) {
					printf(
						'<option value="%1$s"%2$s>%3$s</option>',
						esc_attr( (string) $value ),
						selected( is_scalar( $to ) ? (string) $to : '', (string) $value, false ),
						esc_html( (string) $value )
					);
				}

				echo '</select></td></tr>';
				++$index;
			}

			echo '</tbody></table>';
		}

		unset( $form );
	}

	/**
	 * The mapping rule currently targeting a field.
	 *
	 * @param string               $name    Salesforce field name.
	 * @param array<string, mixed> $mapping Mapping.
	 * @return array{source: string, value: string}
	 */
	private static function rule_for( string $name, array $mapping ): array {
		foreach ( $mapping as $target => $rule ) {
			if ( 0 !== strcasecmp( (string) $target, $name ) ) {
				continue;
			}

			if ( is_string( $rule ) ) {
				return array(
					'source' => 'field',
					'value'  => $rule,
				);
			}

			return array(
				'source' => is_array( $rule ) && isset( $rule['source'] ) && is_string( $rule['source'] ) ? $rule['source'] : 'field',
				'value'  => is_array( $rule ) && isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '',
			);
		}

		return array(
			'source' => 'field',
			'value'  => '',
		);
	}

	/**
	 * Salesforce field descriptions for a feed, or an empty list when unavailable.
	 *
	 * @param Feed|null $feed Feed being edited.
	 * @return array<string, array<string, mixed>>
	 */
	private function describe_fields( ?Feed $feed ): array {
		if ( null === $feed || Feed::TRANSPORT_REST !== $feed->get_transport() ) {
			return array();
		}

		$described = $this->describer->for_feed( $feed );

		return $described->is_ok() ? (array) $described->get_value() : array();
	}

	/**
	 * The fields a feed's form collects.
	 *
	 * @param Feed|null $feed Feed being edited.
	 * @return array<int|string, string>
	 */
	private function form_fields( ?Feed $feed ): array {
		if ( null === $feed ) {
			return array();
		}

		$adapter = $this->adapters[ $feed->get_source() ] ?? null;

		return null === $adapter ? array() : $adapter->get_available_fields( $feed->get_source_form_id() );
	}
	/**
	 * Value translations posted for one Salesforce field.
	 *
	 * A row whose "from" is blank is a blank row and is dropped. A row whose "to" is
	 * blank is kept, because "send nothing when the form says this" is a real
	 * instruction and differs from having no rule at all.
	 *
	 * @param string $target Salesforce field name.
	 * @return array<string, string>
	 */
	private function post_value_map( string $target ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs in handle_save() before this is reached.
		if ( ! isset( $_POST['value_map'] ) || ! is_array( $_POST['value_map'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		$posted = map_deep( wp_unslash( $_POST['value_map'] ), 'sanitize_text_field' );

		if ( ! isset( $posted[ $target ] ) || ! is_array( $posted[ $target ] ) ) {
			return array();
		}

		$from = isset( $posted[ $target ]['from'] ) && is_array( $posted[ $target ]['from'] ) ? $posted[ $target ]['from'] : array();
		$to   = isset( $posted[ $target ]['to'] ) && is_array( $posted[ $target ]['to'] ) ? $posted[ $target ]['to'] : array();

		$map = array();

		foreach ( $from as $index => $raw ) {
			$key = sanitize_text_field( trim( (string) $raw ) );

			if ( '' === $key ) {
				continue;
			}

			$map[ $key ] = sanitize_text_field( (string) ( $to[ $index ] ?? '' ) );
		}

		return $map;
	}

	/**
	 * Render the conditional logic rows.
	 *
	 * @param array<string, mixed> $conditions Current conditions.
	 * @return void
	 */
	private function render_conditions_editor( array $conditions ): void {
		echo '<h3>' . esc_html__( 'Conditions', 'oddeven-lead-routing-for-salesforce' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Leave empty to send every submission of this form.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

		$logic = isset( $conditions['logic'] ) && 'any' === $conditions['logic'] ? 'any' : 'all';
		$rules = isset( $conditions['rules'] ) && is_array( $conditions['rules'] ) ? $conditions['rules'] : array();

		echo '<p><label>' . esc_html__( 'Send when', 'oddeven-lead-routing-for-salesforce' ) . ' <select name="conditions_logic">';

		foreach ( array(
			'all' => __( 'all rules match', 'oddeven-lead-routing-for-salesforce' ),
			'any' => __( 'any rule matches', 'oddeven-lead-routing-for-salesforce' ),
		) as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $logic, $value, false ), esc_html( $label ) );
		}

		echo '</select></label></p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Form field', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Operator', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Value', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		$rows = array();

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$rows[] = array(
				'field'    => isset( $rule['field'] ) && is_string( $rule['field'] ) ? $rule['field'] : '',
				'operator' => isset( $rule['operator'] ) && is_string( $rule['operator'] ) ? $rule['operator'] : 'is',
				'value'    => isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? (string) $rule['value'] : '',
			);
		}

		$rows[] = array(
			'field'    => '',
			'operator' => 'is',
			'value'    => '',
		);

		foreach ( $rows as $row ) {
			echo '<tr><td><input type="text" name="condition_field[]" value="' . esc_attr( $row['field'] ) . '"></td><td>';
			echo '<select name="condition_operator[]">';

			foreach ( array(
				'is'           => __( 'is', 'oddeven-lead-routing-for-salesforce' ),
				'is_not'       => __( 'is not', 'oddeven-lead-routing-for-salesforce' ),
				'contains'     => __( 'contains', 'oddeven-lead-routing-for-salesforce' ),
				'not_contains' => __( 'does not contain', 'oddeven-lead-routing-for-salesforce' ),
				'not_empty'    => __( 'is not empty', 'oddeven-lead-routing-for-salesforce' ),
				'empty'        => __( 'is empty', 'oddeven-lead-routing-for-salesforce' ),
			) as $value => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $row['operator'], $value, false ), esc_html( $label ) );
			}

			echo '</select></td>';
			echo '<td><input type="text" name="condition_value[]" value="' . esc_attr( $row['value'] ) . '"></td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Reassemble the mapping from the submitted rows.
	 *
	 * @return array<string, array<string, mixed>> Rules keyed by Salesforce field. A
	 *                                              rule's `values` entry, when present,
	 *                                              is the picklist translation table.
	 */
	private function post_mapping(): array {
		$targets = $this->post_list( 'mapping_target' );
		$sources = $this->post_list( 'mapping_source' );
		$values  = $this->post_list( 'mapping_value' );
		$mapping = array();

		foreach ( $targets as $index => $target ) {
			$target = trim( $target );
			$value  = trim( $values[ $index ] ?? '' );

			// A row with no target, or no value to put in it, is a blank row.
			if ( '' === $target || '' === $value ) {
				continue;
			}

			$source = $sources[ $index ] ?? 'field';

			$rule = array(
				'source' => in_array( $source, array( 'field', 'literal', 'context', 'template' ), true ) ? $source : 'field',
				'value'  => $value,
			);

			$translations = $this->post_value_map( $target );

			if ( array() !== $translations ) {
				$rule['values'] = $translations;
			}

			$mapping[ $target ] = $rule;
		}

		return $mapping;
	}

	/**
	 * Reassemble the conditions from the submitted rows.
	 *
	 * @return array<string, mixed>
	 */
	private function post_conditions(): array {
		$fields    = $this->post_list( 'condition_field' );
		$operators = $this->post_list( 'condition_operator' );
		$values    = $this->post_list( 'condition_value' );
		$rules     = array();

		foreach ( $fields as $index => $field ) {
			$field = trim( $field );

			if ( '' === $field ) {
				continue;
			}

			$rules[] = array(
				'field'    => $field,
				'operator' => $operators[ $index ] ?? 'is',
				'value'    => $values[ $index ] ?? '',
			);
		}

		if ( array() === $rules ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller checks the nonce before reading input.
		$logic = isset( $_POST['conditions_logic'] ) && 'any' === $_POST['conditions_logic'] ? 'any' : 'all';

		return array(
			'logic' => $logic,
			'rules' => $rules,
		);
	}


	/**
	 * Human readable name of a source.
	 *
	 * @param string $source Adapter source id.
	 * @return string
	 */
	private function source_label( string $source ): string {
		return isset( $this->adapters[ $source ] ) ? $this->adapters[ $source ]->get_label() : $source;
	}

	/**
	 * Render the source selector.
	 *
	 * @param string $current Current source.
	 * @return void
	 */
	private function source_row( string $current ): void {
		echo '<tr><th scope="row"><label for="lbsf-source">' . esc_html__( 'Form plugin', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';

		if ( array() === $this->adapters ) {
			echo '<p>' . esc_html__( 'No supported form plugin is active. Install Contact Form 7 to create a feed.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '<input type="hidden" name="source" value="' . esc_attr( $current ) . '">';
			echo '</td></tr>';

			return;
		}

		echo '<select id="lbsf-source" name="source">';

		foreach ( $this->adapters as $id => $adapter ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $id ),
				selected( $current, (string) $id, false ),
				esc_html( $adapter->get_label() )
			);
		}

		echo '</select></td></tr>';
	}

	/**
	 * Render the connection selector.
	 *
	 * @param string $current Current connection external id.
	 * @return void
	 */
	private function connection_row( string $current ): void {
		$connections = $this->connections->find_all( array( 'limit' => 100 ) );

		echo '<tr><th scope="row"><label for="lbsf-connection">' . esc_html__( 'Connection', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';

		if ( array() === $connections ) {
			echo '<p>' . esc_html__( 'No connections yet. Add one on the Connections screen first.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</td></tr>';

			return;
		}

		echo '<select id="lbsf-connection" name="connection_external_id">';

		foreach ( $connections as $connection ) {
			$label = $connection->get_label() . ' (' . $connection->get_environment() . ')';

			if ( $connection->is_credential_free() ) {
				$label .= ' — ' . __( 'Web-to-Lead only, no sign-in', 'oddeven-lead-routing-for-salesforce' );
			}

			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $connection->get_external_id() ),
				selected( $current, $connection->get_external_id(), false ),
				esc_html( $label )
			);
		}

		echo '</select>';
		echo '<p class="description">' . esc_html__( 'A connection marked "Web-to-Lead only" has no Salesforce sign-in, so it works with the "Not confirmed" delivery method and not with "Confirmed".', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * Whether a connection carries no credentials, so cannot serve Confirmed delivery.
	 *
	 * @param string $external_id Connection external id.
	 * @return bool False when the connection is not found: a missing connection is a
	 *              different problem with its own message.
	 */
	private function connection_is_web_to_lead_only( string $external_id ): bool {
		$connection = $this->find_connection( $external_id );

		return null !== $connection && $connection->is_credential_free();
	}

	/**
	 * A connection by external id, without its secrets.
	 *
	 * @param string $external_id Connection external id.
	 * @return \OddevenLeadRouting\DTO\Connection|null Null when empty or not found.
	 */
	private function find_connection( string $external_id ) {
		if ( '' === $external_id ) {
			return null;
		}

		foreach ( $this->connections->find_all( array( 'limit' => 100 ) ) as $connection ) {
			if ( $connection->get_external_id() === $external_id ) {
				return $connection;
			}
		}

		return null;
	}

	/**
	 * Handle a mapping file upload, and the confirmation that follows it.
	 *
	 * Two phases through one handler. An upload with no `confirm` produces a plan and
	 * shows it; a `confirm` re-parses the file held in a transient and writes. Nothing
	 * reaches the database on the first pass, which is the whole point: an import onto
	 * a live site is not something to discover the shape of afterwards.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_IMPORT );

		$key = self::IMPORT_TRANSIENT . get_current_user_id();

		if ( isset( $_POST['confirm'] ) ) {
			$stored = get_transient( $key );

			if ( ! is_string( $stored ) || '' === $stored ) {
				$this->redirect( 'import_expired' );

				return;
			}

			$result = $this->importer()->import( MappingCsv::parse( $stored ) );
			delete_transient( $key );

			$this->redirect( $result->is_ok() ? 'imported' : $result->get_error_code() );

			return;
		}

		$upload = $this->uploaded_csv();

		if ( ! $upload->is_ok() ) {
			$this->redirect( $upload->get_error_code() );

			return;
		}

		$csv = (string) $upload->get_value();

		// Parsed before it is stored, never after. Storing bytes and discovering their
		// shape at the confirmation step would put an unread file into storage on the
		// word of the request that sent it; parsing here means the transient only ever
		// holds something this plugin has already read as a CSV. Problems found are
		// deliberately not fatal -- a mistyped column heading is exactly what the
		// preview screen exists to name -- but a file that yielded neither a row nor a
		// feed was never a mapping file and is refused now.
		$parsed = MappingCsv::parse( $csv );

		if ( 0 === $parsed->get_row_count() && array() === $parsed->get_feeds() ) {
			$this->redirect( 'import_not_a_mapping_file' );

			return;
		}

		// Held for ten minutes, keyed by user, so the confirmation acts on exactly the
		// bytes that were previewed rather than on a second upload.
		set_transient( $key, $csv, 10 * MINUTE_IN_SECONDS );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => self::SLUG,
					'lbsf_import' => 'preview',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Read the uploaded file, having established that it could be a mapping file.
	 *
	 * The members of `$_FILES['mapping_file']` are read one at a time and sanitised
	 * for what each one is -- `error` and `size` are integers, `name` is a filename,
	 * `tmp_name` is a path -- rather than taken as an array and trusted wholesale.
	 * Nothing else in the array is used.
	 *
	 * Everything that can be decided without opening the file is decided first, so a
	 * file that was never going to be importable is refused before it is read: the
	 * cheapest rejection is the one that never touches the disk. `is_uploaded_file()`
	 * is the check that actually matters, because a `tmp_name` is otherwise just a
	 * path the request asked us to read.
	 *
	 * @return Result Ok with the file contents, or a failure naming which check refused it.
	 */
	private function uploaded_csv(): Result {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs in handle_import() before this is called; the sniff cannot follow a call into another method.
		if ( ! isset( $_FILES['mapping_file'] ) || ! is_array( $_FILES['mapping_file'] ) ) {
			return Result::fail( 'import_unreadable' );
		}

		$error = isset( $_FILES['mapping_file']['error'] ) ? absint( wp_unslash( $_FILES['mapping_file']['error'] ) ) : UPLOAD_ERR_NO_FILE;
		$size  = isset( $_FILES['mapping_file']['size'] ) ? absint( wp_unslash( $_FILES['mapping_file']['size'] ) ) : 0;
		$name  = isset( $_FILES['mapping_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['mapping_file']['name'] ) ) : '';
		$tmp   = isset( $_FILES['mapping_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['mapping_file']['tmp_name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || 0 === $size ) {
			return Result::fail( 'import_unreadable' );
		}

		if ( $size > MappingCsv::MAX_BYTES ) {
			return Result::fail( 'import_too_large' );
		}

		// Checked against the extension, not against the type the browser declared,
		// which is supplied by the same request as the file and is evidence of nothing.
		$filetype = wp_check_filetype( $name, array( 'csv' => 'text/csv' ) );

		if ( 'csv' !== $filetype['ext'] ) {
			return Result::fail( 'import_not_csv' );
		}

		if ( ! is_uploaded_file( $tmp ) ) {
			return Result::fail( 'import_unreadable' );
		}

		$contents = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a PHP upload from its temp path; the WP_Filesystem API does not cover $_FILES.

		if ( ! is_string( $contents ) || '' === trim( $contents ) ) {
			return Result::fail( 'import_unreadable' );
		}

		// A mapping file is text. A null byte or a broken encoding means it is not,
		// whatever it was named, and refusing here is cheaper than every consumer
		// downstream having to remember that it might not be.
		//
		// The UTF-8 test is PCRE's rather than a WordPress helper's: `seems_utf8()` is
		// deprecated from 6.9 and its replacement does not exist on the 6.8 this plugin
		// still supports, so neither one works across the whole supported range.
		if ( false !== strpos( $contents, "\0" ) || 1 !== preg_match( '//u', $contents ) ) {
			return Result::fail( 'import_not_csv' );
		}

		return Result::ok( $contents );
	}

	/**
	 * Importer, built from the services this screen already holds.
	 *
	 * @return MappingImporter
	 */
	private function importer(): MappingImporter {
		return new MappingImporter(
			$this->feeds,
			$this->connections,
			$this->transports,
			array_keys( $this->adapters )
		);
	}

	/**
	 * Render the import panel, and the preview when one is pending.
	 *
	 * @return void
	 */
	private function render_import(): void {
		echo '<h2>' . esc_html__( 'Import mappings', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Choosing to view a pending preview changes nothing.
		$pending = isset( $_GET['lbsf_import'] ) && 'preview' === $_GET['lbsf_import'];
		$stored  = $pending ? get_transient( self::IMPORT_TRANSIENT . get_current_user_id() ) : false;

		if ( is_string( $stored ) && '' !== $stored ) {
			$this->render_import_preview( $stored );

			return;
		}

		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'Upload a CSV of field mappings. Nothing is written until you have seen what it would do. Imported feeds arrive switched off and in Test Mode, so you can watch what they would send before anything reaches Salesforce.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		echo '<p><code>' . esc_html( implode( ',', array_merge( MappingCsv::REQUIRED_COLUMNS, MappingCsv::OPTIONAL_COLUMNS ) ) ) . '</code></p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_IMPORT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_IMPORT ) . '">';
		echo '<input type="file" name="mapping_file" accept=".csv,text/csv" required> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Preview import', 'oddeven-lead-routing-for-salesforce' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Show what an uploaded file would do.
	 *
	 * @param string $csv Raw file contents.
	 * @return void
	 */
	private function render_import_preview( string $csv ): void {
		$parsed = MappingCsv::parse( $csv );
		$plan   = $this->importer()->plan( $parsed );

		printf(
			'<p><strong>%s</strong></p>',
			esc_html(
				sprintf(
					/* translators: 1: number of feeds, 2: number of mappings, 3: number of rows read. */
					__( 'Found %1$d feeds and %2$d field mappings across %3$d rows.', 'oddeven-lead-routing-for-salesforce' ),
					count( $plan['feeds'] ),
					(int) $plan['mappings'],
					(int) $plan['rows']
				)
			)
		);

		if ( array() !== $plan['problems'] ) {
			echo '<div class="notice notice-error inline"><p><strong>';
			esc_html_e( 'This file cannot be imported until these are fixed. Nothing has been written.', 'oddeven-lead-routing-for-salesforce' );
			echo '</strong></p><ul style="list-style:disc;margin-left:2em">';

			foreach ( $plan['problems'] as $problem ) {
				echo '<li>' . esc_html( (string) $problem ) . '</li>';
			}

			echo '</ul></div>';
		}

		if ( array() !== $plan['warnings'] ) {
			echo '<div class="notice notice-warning inline"><p><strong>';
			esc_html_e( 'These feeds will import, but will not work until you fix the following.', 'oddeven-lead-routing-for-salesforce' );
			echo '</strong></p><ul style="list-style:disc;margin-left:2em">';

			foreach ( $plan['warnings'] as $warning ) {
				echo '<li>' . esc_html( (string) $warning ) . '</li>';
			}

			echo '</ul></div>';
		}

		if ( array() !== $plan['feeds'] ) {
			echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
			echo '<th>' . esc_html__( 'Feed', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '<th>' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '<th>' . esc_html__( 'Object', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '<th>' . esc_html__( 'Mappings', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '<th>' . esc_html__( 'Action', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $plan['feeds'] as $entry ) {
				echo '<tr>';
				echo '<td><strong>' . esc_html( (string) $entry['name'] ) . '</strong></td>';
				echo '<td>' . esc_html( (string) $entry['form'] ) . '</td>';
				echo '<td>' . esc_html( (string) $entry['sobject'] . ' (' . (string) $entry['transport'] . ')' ) . '</td>';
				echo '<td>' . esc_html( (string) $entry['mappings'] ) . '</td>';
				echo '<td>' . esc_html(
					'replace' === $entry['action']
						? __( 'Replaces an existing feed of the same name', 'oddeven-lead-routing-for-salesforce' )
						: __( 'New feed', 'oddeven-lead-routing-for-salesforce' )
				) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		echo '<p>';

		if ( $parsed->is_importable() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
			wp_nonce_field( self::ACTION_IMPORT );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_IMPORT ) . '">';
			echo '<input type="hidden" name="confirm" value="1">';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Import, switched off and in Test Mode', 'oddeven-lead-routing-for-salesforce' ) . '</button>';
			echo '</form> ';
		}

		printf(
			'<a class="button" href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			esc_html__( 'Cancel', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '</p>';
	}

	/**
	 * Reasons a mapping cannot be saved.
	 *
	 * Silent when Salesforce cannot be asked. An org that is unreachable, a connection
	 * that is not set up yet, a transport with no metadata to offer -- none of those
	 * mean the mapping is wrong, and refusing to save on the strength of not knowing
	 * would make the editor unusable exactly when somebody is trying to fix things.
	 *
	 * @param Feed $feed Feed about to be saved.
	 * @return array<int, string>
	 */
	private function blocking_problems( Feed $feed ): array {
		if ( Feed::TRANSPORT_WEB_TO_LEAD === $feed->get_transport() ) {
			// Web-to-Lead identifies a custom field by its 00N… id, which only
			// Salesforce knows. An API name would be posted, ignored, and never
			// reported -- the exact failure this delivery method cannot see.
			$problems = array();

			foreach ( array_keys( $feed->get_mapping() ) as $target ) {
				if ( 1 === preg_match( '/__c$/i', (string) $target ) ) {
					$problems[] = sprintf(
						/* translators: %s: Salesforce field API name. */
						__( '"%s" is a custom field API name. Web-to-Lead needs the field\'s id instead — it starts with 00N and is shown in the Web-to-Lead form Salesforce generates — or switch this form to Confirmed delivery, which uses API names.', 'oddeven-lead-routing-for-salesforce' ),
						(string) $target
					);
				}
			}

			return $problems;
		}

		if ( Feed::TRANSPORT_REST !== $feed->get_transport() ) {
			return array();
		}

		$described = $this->describer->for_feed( $feed );

		if ( $described->is_error() ) {
			return array();
		}

		$checked = MappingValidator::check( $feed, (array) $described->get_value() );

		return $checked['blocking'];
	}

	/**
	 * Show what a rejected save objected to.
	 *
	 * @return void
	 */
	private function render_rejected_mapping(): void {
		$key      = self::PROBLEM_TRANSIENT . get_current_user_id();
		$problems = get_transient( $key );

		if ( ! is_array( $problems ) || array() === $problems ) {
			return;
		}

		delete_transient( $key );

		echo '<div class="notice notice-error"><p><strong>';
		esc_html_e( 'This mapping was not saved, because Salesforce would reject every submission it produced.', 'oddeven-lead-routing-for-salesforce' );
		echo '</strong></p><ul style="list-style:disc;margin-left:2em">';

		foreach ( $problems as $problem ) {
			echo '<li>' . esc_html( (string) $problem ) . '</li>';
		}

		echo '</ul></div>';
	}

	/**
	 * Warn that another plugin is also sending this site's forms to Salesforce.
	 *
	 * A status region rather than an admin notice: it describes present state on our
	 * own screen and disappears the moment the other plugin is deactivated. It is not
	 * dismissible, because duplicate leads in a CRM are not a preference.
	 *
	 * @return void
	 */
	private function render_conflict_warning(): void {
		$conflicting = $this->incumbents->conflicting_plugins();

		if ( array() === $conflicting ) {
			return;
		}

		echo '<div class="notice notice-error inline" style="margin:1em 0"><p><strong>';
		esc_html_e( 'Another plugin is also sending this site to Salesforce.', 'oddeven-lead-routing-for-salesforce' );
		echo '</strong></p><p>';

		printf(
			/* translators: %s: comma separated plugin names. */
			esc_html__( 'Still active: %s. While both are running, a single form submission is sent twice and Salesforce receives duplicate records. Oddeven Lead Routing cannot prevent this — the other plugin has its own copy of the submission and knows nothing about ours.', 'oddeven-lead-routing-for-salesforce' ),
			'<strong>' . esc_html( implode( ', ', $conflicting ) ) . '</strong>'
		);

		echo '</p><p>';
		esc_html_e( 'Use Test Mode below to validate the mapping first, then deactivate the other plugin and switch this feed off Test Mode in the same sitting.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></div>';
	}

	/**
	 * State plainly that feeds are in Test Mode and nothing is being delivered.
	 *
	 * The failure this prevents is somebody leaving Test Mode on, seeing submissions
	 * arriving in the queue, and believing leads are reaching Salesforce. That belief
	 * is worse than an outage, because nobody investigates it.
	 *
	 * @return void
	 */
	private function render_test_mode_banner(): void {
		$testing = array();

		foreach ( $this->feeds->find_all() as $feed ) {
			if ( $feed->is_test_mode() && $feed->is_active() ) {
				$testing[] = $feed->get_name();
			}
		}

		if ( array() === $testing ) {
			return;
		}

		echo '<div class="notice notice-warning inline" style="margin:1em 0;border-left-width:6px"><p><strong>';
		printf(
			/* translators: %s: comma separated feed names. */
			esc_html__( 'TEST MODE: nothing is being sent to Salesforce by %s.', 'oddeven-lead-routing-for-salesforce' ),
			esc_html( implode( ', ', $testing ) )
		);
		echo '</strong></p><p>';
		esc_html_e( 'Submissions are being captured, mapped and recorded, and the payload that would have been sent is stored against each one. No records are being created in Salesforce. Turn Test Mode off on the feed to go live, then replay the tested submissions to deliver them.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></div>';
	}

	/**
	 * Render the transport selector.
	 *
	 * @param string $current Current transport id.
	 * @return void
	 */
	private function transport_row( string $current ): void {
		echo '<tr><th scope="row"><label for="lbsf-transport">' . esc_html__( 'Delivery method', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';
		echo '<select id="lbsf-transport" name="transport">';

		foreach ( $this->transports->ids() as $id ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $id ),
				selected( $current, $id, false ),
				esc_html( Labels::transport_choice( $id ) )
			);
		}

		echo '</select>';
		echo '<p class="description" style="max-width:46em">';
		esc_html_e( 'Confirmed delivery reports the record Salesforce created, so this plugin can tell you a lead arrived. The unconfirmed method cannot, and Oddeven Lead Routing will never claim otherwise — it needs no Salesforce administrator, which is the reason to choose it.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></td></tr>';
	}

	/**
	 * Render one text input row.
	 *
	 * @param string $name        Field name.
	 * @param string $label       Field label.
	 * @param string $value       Current value.
	 * @param string $description Optional help text.
	 * @return void
	 */
	private function text_row( string $name, string $label, string $value, string $description = '' ): void {
		printf(
			'<tr><th scope="row"><label for="lbsf-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="lbsf-%1$s" name="%1$s" value="%3$s">',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $value )
		);

		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Show the outcome of the last action.
	 *
	 * @return void
	 */
	private function render_result_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displaying the outcome of a request that was itself nonce checked.
		$code = isset( $_GET['lbsf_result'] ) && is_string( $_GET['lbsf_result'] ) ? sanitize_key( wp_unslash( $_GET['lbsf_result'] ) ) : '';

		if ( '' === $code ) {
			return;
		}

		$success  = in_array( $code, array( 'saved', 'deleted', 'imported' ), true );
		$messages = array(
			'saved'                        => __( 'Feed saved.', 'oddeven-lead-routing-for-salesforce' ),
			'deleted'                      => __( 'Feed deleted. Submissions already delivered are kept.', 'oddeven-lead-routing-for-salesforce' ),
			'imported'                     => __( 'Mappings imported. The connected forms they created are switched off and in Test Mode until you turn them on.', 'oddeven-lead-routing-for-salesforce' ),
			'import_unreadable'            => __( 'That file did not arrive. Choose the file again and retry — an upload larger than this server accepts is silently discarded before the plugin ever sees it.', 'oddeven-lead-routing-for-salesforce' ),
			'import_too_large'             => sprintf(
				/* translators: %s: file size, already formatted for display. */
				__( 'That file is larger than %s, which is far larger than a mapping file. Export the mappings again, or split the file.', 'oddeven-lead-routing-for-salesforce' ),
				size_format( MappingCsv::MAX_BYTES )
			),
			'import_not_csv'               => __( 'That is not a CSV file. Save it from your spreadsheet as CSV, with UTF-8 encoding, and upload it again.', 'oddeven-lead-routing-for-salesforce' ),
			'import_not_a_mapping_file'    => sprintf(
				/* translators: %s: comma separated list of column names. */
				__( 'That CSV has no mapping rows this plugin can read. The first row must name the columns: %s.', 'oddeven-lead-routing-for-salesforce' ),
				implode( ', ', MappingCsv::REQUIRED_COLUMNS )
			),
			'import_expired'               => __( 'The preview expired before it was confirmed. Uploads are held for ten minutes. Upload the file again.', 'oddeven-lead-routing-for-salesforce' ),
			'connection_web_to_lead_only'  => __( 'Not saved. That connection was set up for Web-to-Lead and has no Salesforce sign-in, so it cannot serve the "Confirmed" delivery method. Either choose "Not confirmed" as the delivery method, or connect Salesforce with client credentials on the Connections screen and choose that connection.', 'oddeven-lead-routing-for-salesforce' ),
			'web_to_lead_needs_connection' => __( 'Not saved. Web-to-Lead delivery needs a connection, because the connection is where the Salesforce org id and the notification address are kept. Add a Web-to-Lead connection on the Connections screen, then choose it here.', 'oddeven-lead-routing-for-salesforce' ),
			'import_not_clean'             => __( 'That file still has problems that must be fixed first. Nothing was imported.', 'oddeven-lead-routing-for-salesforce' ),
		);

		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			$success ? 'success' : 'error',
			esc_html(
				$messages[ $code ] ?? sprintf(
					/* translators: %s: machine readable error code. */
					__( 'That did not work (%s).', 'oddeven-lead-routing-for-salesforce' ),
					$code
				)
			)
		);
	}

	/**
	 * Read a sanitised text field from the request.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private function post_text( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller checks the nonce before reading input.
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Read a sanitised list of strings from the request.
	 *
	 * @param string $name Field name.
	 * @return array<int, string>
	 */
	private function post_list( string $name ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller checks the nonce before reading input.
		if ( ! isset( $_POST[ $name ] ) || ! is_array( $_POST[ $name ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		$raw = map_deep( wp_unslash( $_POST[ $name ] ), 'sanitize_text_field' );

		$clean = array();

		foreach ( (array) $raw as $value ) {
			$clean[] = is_scalar( $value ) ? (string) $value : '';
		}

		return $clean;
	}

	/**
	 * Stop unless the current user may edit feeds.
	 *
	 * @return void
	 */
	private function require_edit_capability(): void {
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to change feeds.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Redirect back to the screen with an outcome.
	 *
	 * @param string $code Outcome code.
	 * @return void
	 */
	private function redirect( string $code ): void {
		wp_safe_redirect( add_query_arg( 'lbsf_result', $code, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}
}
