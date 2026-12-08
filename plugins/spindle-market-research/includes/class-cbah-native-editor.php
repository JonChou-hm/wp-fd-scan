<?php
/** Native WordPress field editor. Existing ACF storage is retained verbatim. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CBAH_Native_Editor {

	/** @var array Field definitions keyed by post type. */
	private $schema;

	/** @var CBAH_Native_Field_Renderer */
	private $renderer;

	public function __construct() {
		$this->schema = require __DIR__ . '/cbah-native-schema.php';
		// Legacy fixed_income data is retained, but administered only in Fixed Income.
		// Never render/save that repeater from Daily Market (prevents accidental data loss).
		if ( isset( $this->schema['cbah_market_report'] ) ) {
			$this->schema['cbah_market_report'] = array_values( array_filter( $this->schema['cbah_market_report'], static function( $field ) {
				return isset( $field['name'] ) && 'fixed_income' !== $field['name'];
			} ) );
		}
		$this->renderer = new CBAH_Native_Field_Renderer( $this->schema );
		add_action( 'add_meta_boxes', array( $this, 'register_boxes' ) );
		add_action( 'save_post', array( $this, 'save' ), 15, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue() {
		if ( cbah_acf_pro_ready() ) { return; }
		$screen = get_current_screen();
		if ( $screen && isset( $this->schema[ $screen->post_type ] ) ) {
			wp_enqueue_style( 'cbah-native-editor', CBAH_PLUGIN_URL . 'admin/css/cbah-native-editor.css', array(), cbah_asset_version( 'admin/css/cbah-native-editor.css' ) );
			wp_enqueue_media();
			wp_enqueue_editor();
			wp_enqueue_script( 'cbah-native-editor', CBAH_PLUGIN_URL . 'admin/js/cbah-native-editor.js', array(), cbah_asset_version( 'admin/js/cbah-native-editor.js' ), true );
			// Strings used by cbah-native-editor.js. %d is replaced by the script with a number.
			wp_localize_script(
				'cbah-native-editor',
				'CBAH_NATIVE_I18N',
				array(
					'confirmRemove'      => __( 'Remove this row from the report? Stored historical metadata is retained for recovery.', 'spindle-market-research' ),
					'confirmBulkOne'     => __( 'Remove the selected row from the report? Stored historical metadata is retained for recovery.', 'spindle-market-research' ),
					/* translators: %d: number of rows. */
					'confirmBulkMany'    => __( 'Remove %d selected rows from the report? Stored historical metadata is retained for recovery.', 'spindle-market-research' ),
					'removedOne'         => __( 'Removed 1 row. Click Update to save the change.', 'spindle-market-research' ),
					/* translators: %d: number of rows. */
					'removedMany'        => __( 'Removed %d rows. Click Update to save the changes.', 'spindle-market-research' ),
					'selectAll'          => __( 'Select all', 'spindle-market-research' ),
					'clearSelection'     => __( 'Clear selection', 'spindle-market-research' ),
					'deleteSelected'     => __( 'Delete selected', 'spindle-market-research' ),
					/* translators: %d: number of rows. */
					'deleteSelectedMany' => __( 'Delete selected (%d)', 'spindle-market-research' ),
					'rowOne'             => __( '1 row', 'spindle-market-research' ),
					/* translators: %d: number of rows. */
					'rowMany'            => __( '%d rows', 'spindle-market-research' ),
					'mediaTitle'         => __( 'Select research file', 'spindle-market-research' ),
					'mediaButton'        => __( 'Use this file', 'spindle-market-research' ),
					'editText'           => __( 'Edit text', 'spindle-market-research' ),
					'hideEditor'         => __( 'Hide text editor', 'spindle-market-research' ),
					/* translators: %d: number of rows. */
					'csvAdded'           => __( '%d CSV rows added. Save the post to persist changes.', 'spindle-market-research' ),
				)
			);
		}
	}
	public function register_boxes() {
		if ( cbah_acf_pro_ready() ) { return; }
		foreach ( $this->schema as $type => $fields ) {
			add_meta_box( 'cbah_native_fields', __( 'Research Data', 'spindle-market-research' ), array( $this, 'render' ), $type, 'normal', 'high' );
		}
	}
	public function render( $post ) {
		$this->renderer->render_box( $post );
	}

	public function save( $post_id, $post ) {
		if ( cbah_acf_pro_ready() || ! $post || ! isset( $this->schema[ $post->post_type ] ) ) { return; }
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( ! isset( $_POST['cbah_native_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cbah_native_nonce'] ) ), 'cbah_native_save_' . $post_id ) ) { return; }
		$input = isset( $_POST['cbah_native'] ) && is_array( $_POST['cbah_native'] ) ? wp_unslash( $_POST['cbah_native'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed here; every value is sanitized field by field below.
		$fields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
		$repeaters = isset( $input['rows'] ) && is_array( $input['rows'] ) ? $input['rows'] : array();
		$present = isset( $input['present'] ) && is_array( $input['present'] ) ? $input['present'] : array();
		foreach ( $this->schema[ $post->post_type ] as $field ) {
			$name = $field['name'];
			if ( 'repeater' !== $field['type'] ) {
				if ( ! array_key_exists( $name, $fields ) ) { continue; }
				update_post_meta( $post_id, $name, wp_slash( CBAH_Native_Field_Sanitizer::sanitize_value( $fields[ $name ], $field ) ) );
				update_post_meta( $post_id, '_' . $name, $field['key'] );
				continue;
			}
			// Never clear a repeater when its fieldset was omitted or the form is partial.
			if ( ! isset( $present[ $name ] ) || '1' !== (string) $present[ $name ] ) { continue; }
			if ( absint( get_post_meta( $post_id, $name, true ) ) > 2000 ) { continue; } // Do not truncate unusually large historical repeaters.
			$rawrows = isset( $repeaters[ $name ] ) && is_array( $repeaters[ $name ] ) ? $repeaters[ $name ] : array();
			$index = 0;
			foreach ( array_slice( array_values( $rawrows ), 0, 2000 ) as $row ) {
				if ( ! is_array( $row ) ) { continue; }
				$prior_tenor = get_post_meta( $post_id, $name . '_' . $index . '_tenor', true );
				foreach ( $field['sub_fields'] as $sub ) {
					$subname = $sub['name'];
					$key = $name . '_' . $index . '_' . $subname;
					$value = isset( $row[ $subname ] ) ? $row[ $subname ] : '';
					// Preserve a previously assigned sync ID when the post form is stale but the row did not change.
					if ( 'fixed_income' === $name && 'legacy_sync_id' === $subname && '' === (string) $value &&
						(string) $prior_tenor === (string) ( isset( $row['tenor'] ) ? $row['tenor'] : '' ) ) {
						$value = get_post_meta( $post_id, $key, true );
					}
					update_post_meta( $post_id, $key, wp_slash( CBAH_Native_Field_Sanitizer::sanitize_value( $value, $sub ) ) );
					update_post_meta( $post_id, '_' . $key, $sub['key'] );
				}
				$index++;
			}
			update_post_meta( $post_id, $name, $index );
			update_post_meta( $post_id, '_' . $name, $field['key'] );
			// Deliberately retain orphaned row metadata on shrink to guarantee recoverability.
		}
		update_option( 'cbah_list_cache_ver', (string) microtime( true ), false );
		// Daily Market no longer manages legacy Fixed Income. Never create or
		// update instruments when saving unrelated market-report fields.
		if ( 'cbah_fixed_income' === $post->post_type ) {
			CBAH_Migration::sync_native_instrument( $post_id );
		}
	}
}
