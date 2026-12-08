<?php
/**
 * Custom forms screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Adapters\CustomFormAdapter;
use OddevenLeadRouting\Adapters\CustomFormRegistry;
use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Declare the forms a site's own code submits, and the fields they carry.
 *
 * Every other source answers "what fields does this form have?" by asking the form
 * plugin. A hand built form has nobody to ask, so this screen is where the answer
 * comes from -- which is what lets a mapping be configured before the form has ever
 * been submitted, rather than only after a real lead has arrived and been mapped to
 * nothing.
 *
 * It also shows the other half: keys that real submissions carried and nobody
 * declared. That gap is the normal consequence of a developer adding a field and not
 * telling anyone, so it is presented as a list with an Add button rather than as an
 * error, and never as a silence.
 *
 * Like the feed editor, the field rows are parallel arrays reassembled on save, so the
 * screen works with JavaScript disabled.
 */
final class CustomFormsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-custom-forms';

	/**
	 * Action name used by the admin-post save handler.
	 */
	private const ACTION_SAVE = 'lbsf_save_custom_form';

	/**
	 * Action name used by the admin-post delete handler.
	 */
	private const ACTION_DELETE = 'lbsf_delete_custom_form';

	/**
	 * Action name used to adopt observed field keys into a declaration.
	 */
	private const ACTION_ADOPT = 'lbsf_adopt_custom_fields';

	/**
	 * Empty field rows offered when declaring a form.
	 */
	private const BLANK_ROWS = 5;

	/**
	 * Declared forms and observed keys.
	 *
	 * @var CustomFormRegistry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param CustomFormRegistry $registry Declared forms and observed keys.
	 */
	public function __construct( CustomFormRegistry $registry ) {
		$this->registry = $registry;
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
		add_action( 'admin_post_' . self::ACTION_ADOPT, array( $this, 'handle_adopt' ) );
	}

	/**
	 * Register the submenu page.
	 *
	 * Registered without a parent, like the feed editor: Forms owns the menu entry and
	 * links here, so the information architecture stays at five items.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			'',
			__( 'Custom forms', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Custom forms', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_FEEDS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_FEEDS ) ) {
			wp_die( esc_html__( 'You do not have permission to view custom forms.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Choosing which declaration to edit changes nothing.
		$editing = isset( $_GET['form'] ) && is_string( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : '';
		$forms   = $this->registry->all();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Custom forms', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';
		printf(
			'<p><a href="%1$s">&larr; %2$s</a></p>',
			esc_url( add_query_arg( 'page', FormsPage::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Back to forms', 'oddeven-lead-routing-for-salesforce' )
		);

		$this->render_result_notice();

		if ( array() === $forms ) {
			$this->render_empty_state();
		} else {
			$this->render_table( $forms );
		}

		if ( Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			$this->render_form( isset( $forms[ $editing ] ) ? $editing : '' );
		}

		$this->render_snippet();

		echo '</div>';
	}

	/**
	 * Save a declaration.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_SAVE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran on the line above.
		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		$label   = isset( $_POST['label'] ) && is_string( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$keys    = isset( $_POST['field_key'] ) && is_array( $_POST['field_key'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['field_key'] ) ) : array();
		$labels  = isset( $_POST['field_label'] ) && is_array( $_POST['field_label'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['field_label'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$fields = array();

		foreach ( $keys as $index => $key ) {
			$key = is_scalar( $key ) ? sanitize_text_field( (string) $key ) : '';

			if ( '' === $key ) {
				continue;
			}

			$field_label = isset( $labels[ $index ] ) && is_scalar( $labels[ $index ] ) ? sanitize_text_field( (string) $labels[ $index ] ) : '';

			$fields[ $key ] = $field_label;
		}

		$result = $this->registry->save( $form_id, $label, $fields );

		$this->redirect_back( $result->is_ok() ? 'saved' : $result->get_error_code(), $result->is_ok() ? $form_id : '' );
	}

	/**
	 * Delete a declaration.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_DELETE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran on the line above.
		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';

		$result = $this->registry->delete( $form_id );

		$this->redirect_back( $result->is_ok() ? 'deleted' : $result->get_error_code(), '' );
	}

	/**
	 * Add observed keys to a declaration.
	 *
	 * @return void
	 */
	public function handle_adopt(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_ADOPT );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran on the line above.
		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		$keys    = isset( $_POST['adopt'] ) && is_array( $_POST['adopt'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['adopt'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$clean = array();

		foreach ( $keys as $key ) {
			if ( is_scalar( $key ) ) {
				$clean[] = sanitize_text_field( (string) $key );
			}
		}

		$result = $this->registry->adopt( $form_id, $clean );

		$this->redirect_back( $result->is_ok() ? 'adopted' : $result->get_error_code(), $form_id );
	}

	/**
	 * Stop anyone without the feed editing capability.
	 *
	 * @return void
	 */
	private function require_edit_capability(): void {
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			wp_die( esc_html__( 'You do not have permission to change custom forms.', 'oddeven-lead-routing-for-salesforce' ) );
		}
	}

	/**
	 * Return to the screen with an outcome to report.
	 *
	 * @param string $code    Result code.
	 * @param string $form_id Form to reopen for editing, if any.
	 * @return void
	 */
	private function redirect_back( string $code, string $form_id ): void {
		$args = array(
			'page'        => self::SLUG,
			'lbsf_result' => $code,
		);

		if ( '' !== $form_id ) {
			$args['form'] = $form_id;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );

		exit;
	}

	/**
	 * Report the outcome of the last action.
	 *
	 * @return void
	 */
	private function render_result_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displaying the outcome of a request that was itself nonce checked.
		$code = isset( $_GET['lbsf_result'] ) && is_string( $_GET['lbsf_result'] ) ? sanitize_key( wp_unslash( $_GET['lbsf_result'] ) ) : '';

		if ( '' === $code ) {
			return;
		}

		$messages = array(
			'saved'           => array( 'success', __( 'Form saved. It can now be chosen when you connect a form to Salesforce.', 'oddeven-lead-routing-for-salesforce' ) ),
			'deleted'         => array( 'success', __( 'Form deleted. Any feed using it still exists and still receives submissions.', 'oddeven-lead-routing-for-salesforce' ) ),
			'adopted'         => array( 'success', __( 'Fields added. They are now available in the field mapping.', 'oddeven-lead-routing-for-salesforce' ) ),
			'invalid_form_id' => array( 'error', __( 'A form id may contain only letters, numbers, dots, hyphens and underscores, and must be 64 characters or fewer. It has to match the first argument of your do_action call exactly.', 'oddeven-lead-routing-for-salesforce' ) ),
			'too_many_forms'  => array( 'error', __( 'No more custom forms can be declared. Delete one you no longer use.', 'oddeven-lead-routing-for-salesforce' ) ),
			'unknown_form'    => array( 'error', __( 'That form is not declared, so there was nothing to change.', 'oddeven-lead-routing-for-salesforce' ) ),
		);

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $code ][0] ),
			esc_html( $messages[ $code ][1] )
		);
	}

	/**
	 * What to show before anything is declared.
	 *
	 * @return void
	 */
	private function render_empty_state(): void {
		echo '<div class="notice notice-info inline" style="padding:1.5em;margin-top:1em"><h2 style="margin-top:0">';
		esc_html_e( 'No custom forms yet', 'oddeven-lead-routing-for-salesforce' );
		echo '</h2><p>';
		esc_html_e( 'A custom form is one your theme or a developer built, rather than one a form plugin manages. Declare it here so its fields can be mapped to Salesforce, then add one line to the code that already handles the submission.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p><p>';
		esc_html_e( 'If a form is already sending submissions, its fields appear here on their own the first time one arrives.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></div>';
	}

	/**
	 * List the declared forms.
	 *
	 * @param array<string, array{label: string, fields: array<string, string>}> $forms Declared forms.
	 * @return void
	 */
	private function render_table( array $forms ): void {
		$can_edit = Capabilities::current_user_can( Capabilities::EDIT_FEEDS );

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Id used in your code', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Fields', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'oddeven-lead-routing-for-salesforce' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $forms as $form_id => $form ) {
			$undeclared = $this->registry->undeclared( $form_id );

			echo '<tr>';
			echo '<td><strong>' . esc_html( $form['label'] ) . '</strong></td>';
			echo '<td><code>' . esc_html( $form_id ) . '</code></td>';
			echo '<td>';
			printf(
				/* translators: %d: number of declared fields. */
				esc_html( _n( '%d declared', '%d declared', count( $form['fields'] ), 'oddeven-lead-routing-for-salesforce' ) ),
				(int) count( $form['fields'] )
			);

			if ( array() !== $undeclared ) {
				echo '<br><span class="description">';
				printf(
					/* translators: %d: number of field keys seen in submissions but never declared. */
					esc_html( _n( '%d more arrived in a submission', '%d more arrived in submissions', count( $undeclared ), 'oddeven-lead-routing-for-salesforce' ) ),
					(int) count( $undeclared )
				);
				echo '</span>';
			}

			echo '</td><td>';

			if ( $can_edit ) {
				printf(
					'<a class="button button-small" href="%1$s">%2$s</a> ',
					esc_url(
						add_query_arg(
							array(
								'page' => self::SLUG,
								'form' => $form_id,
							),
							admin_url( 'admin.php' )
						)
					),
					esc_html__( 'Edit', 'oddeven-lead-routing-for-salesforce' )
				);

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( self::ACTION_DELETE );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_DELETE ) . '">';
				echo '<input type="hidden" name="form_id" value="' . esc_attr( $form_id ) . '">';
				submit_button( __( 'Delete', 'oddeven-lead-routing-for-salesforce' ), 'small', 'submit', false );
				echo '</form>';
			}

			echo '</td></tr>';

			if ( array() !== $undeclared && $can_edit ) {
				$this->render_undeclared_row( $form_id, $undeclared );
			}
		}

		echo '</tbody></table>';
	}

	/**
	 * Offer the keys that arrived but were never declared.
	 *
	 * @param string                $form_id    Form id.
	 * @param array<string, string> $undeclared Key to first seen UTC datetime.
	 * @return void
	 */
	private function render_undeclared_row( string $form_id, array $undeclared ): void {
		echo '<tr><td colspan="4" style="background:#fcf9e8">';
		echo '<p style="margin-top:0"><strong>';
		esc_html_e( 'These fields arrived in a submission but are not declared', 'oddeven-lead-routing-for-salesforce' );
		echo '</strong><br><span class="description">';
		esc_html_e( 'They can already be mapped. Adding them here gives each one a name you choose, so the mapping screen reads in your words rather than the code\'s.', 'oddeven-lead-routing-for-salesforce' );
		echo '</span></p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_ADOPT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_ADOPT ) . '">';
		echo '<input type="hidden" name="form_id" value="' . esc_attr( $form_id ) . '">';

		foreach ( $undeclared as $key => $first_seen ) {
			printf(
				'<label style="display:inline-block;margin:0 1.5em .5em 0"><input type="checkbox" name="adopt[]" value="%1$s" checked> <code>%2$s</code> <span class="description">%3$s</span></label>',
				esc_attr( $key ),
				esc_html( $key ),
				esc_html(
					sprintf(
						/* translators: %s: date a field key was first received. */
						__( 'first seen %s', 'oddeven-lead-routing-for-salesforce' ),
						$this->local_time( $first_seen )
					)
				)
			);
		}

		echo '<p>';
		submit_button( __( 'Add these fields', 'oddeven-lead-routing-for-salesforce' ), 'secondary', 'submit', false );
		echo '</p></form></td></tr>';
	}

	/**
	 * Render the add or edit form.
	 *
	 * @param string $form_id Form being edited, or an empty string to declare a new one.
	 * @return void
	 */
	private function render_form( string $form_id ): void {
		$existing = '' === $form_id ? null : $this->registry->get( $form_id );
		$fields   = null === $existing ? array() : $existing['fields'];

		echo '<h2>' . esc_html( null === $existing ? __( 'Declare a custom form', 'oddeven-lead-routing-for-salesforce' ) : __( 'Edit custom form', 'oddeven-lead-routing-for-salesforce' ) ) . '</h2>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">';

		echo '<table class="form-table"><tbody>';

		printf(
			'<tr><th scope="row"><label for="lbsf-custom-form-id">%1$s</label></th><td><input type="text" class="regular-text code" id="lbsf-custom-form-id" name="form_id" value="%2$s"%3$s><p class="description">%4$s</p></td></tr>',
			esc_html__( 'Form id', 'oddeven-lead-routing-for-salesforce' ),
			esc_attr( $form_id ),
			null === $existing ? '' : ' readonly',
			esc_html__( 'The identifier your code passes as the first argument. Letters, numbers, dots, hyphens and underscores. It cannot be changed later, because feeds are attached to it.', 'oddeven-lead-routing-for-salesforce' )
		);

		printf(
			'<tr><th scope="row"><label for="lbsf-custom-form-label">%1$s</label></th><td><input type="text" class="regular-text" id="lbsf-custom-form-label" name="label" value="%2$s"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Name', 'oddeven-lead-routing-for-salesforce' ),
			esc_attr( null === $existing ? '' : $existing['label'] ),
			esc_html__( 'What to call this form on screen, for example "Quote request".', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Fields', 'oddeven-lead-routing-for-salesforce' ) . '</h3>';
		echo '<p class="description">';
		esc_html_e( 'The keys of the array your code passes, and what to call each one. Declaring them means the mapping can be set up before this form has ever been submitted. Leave a row blank to ignore it; clear a key to remove that field.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Field key', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Name', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $fields as $key => $label ) {
			$this->render_field_row( $key, $label );
		}

		for ( $row = 0; $row < self::BLANK_ROWS; $row++ ) {
			$this->render_field_row( '', '' );
		}

		echo '</tbody></table>';

		submit_button( null === $existing ? __( 'Declare this form', 'oddeven-lead-routing-for-salesforce' ) : __( 'Save changes', 'oddeven-lead-routing-for-salesforce' ) );
		echo '</form>';
	}

	/**
	 * One field row of the declaration editor.
	 *
	 * @param string $key   Field key.
	 * @param string $label Field label.
	 * @return void
	 */
	private function render_field_row( string $key, string $label ): void {
		printf(
			'<tr><td><input type="text" class="regular-text code" name="field_key[]" value="%1$s"></td><td><input type="text" class="regular-text" name="field_label[]" value="%2$s"></td></tr>',
			esc_attr( $key ),
			esc_attr( $label )
		);
	}

	/**
	 * Show the code a developer has to add.
	 *
	 * On the screen rather than only in the documentation, because the person reading
	 * this is often the one about to paste it, and a snippet that names their own form
	 * id needs no translation into their situation.
	 *
	 * @return void
	 */
	private function render_snippet(): void {
		echo '<h2>' . esc_html__( 'Sending a submission', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<p>';
		esc_html_e( 'Add this to the code that already handles the form, after it has validated the submission. Nothing is sent to Salesforce during the visitor\'s request: the lead is saved first and delivered in the background, so a Salesforce outage cannot break the form.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';

		echo '<pre class="code" style="background:#fff;border:1px solid #c3c4c7;padding:1em;overflow-x:auto">';
		echo esc_html(
			"do_action( '" . CustomFormAdapter::HOOK . "', 'quote-request', array(\n"
			. "\t'first_name' => \$first_name,\n"
			. "\t'email'      => \$email,\n"
			. "\t'company'    => \$company,\n"
			. ') );'
		);
		echo '</pre>';

		echo '<p class="description">';
		esc_html_e( 'The first argument is the form id declared above. The second is your fields. Values may be strings or arrays of strings.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';
	}

	/**
	 * A stored UTC datetime in the site's own timezone and format.
	 *
	 * @param string $utc UTC datetime string.
	 * @return string
	 */
	private function local_time( string $utc ): string {
		$timestamp = strtotime( $utc . ' UTC' );

		if ( false === $timestamp ) {
			return $utc;
		}

		return (string) wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $timestamp );
	}
}
