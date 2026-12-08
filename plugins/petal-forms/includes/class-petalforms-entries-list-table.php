<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class PetalForms_Entries_List_Table extends WP_List_Table {

	private $form;
	private $field_labels = array();

	public function __construct( $form ) {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
		$this->form = $form;
		foreach ( $form['fields'] as $field ) {
			if ( in_array( $field['type'], array( 'html' ), true ) ) {
				continue;
			}
			$this->field_labels[ $field['id'] ] = $field['label'];
		}
	}

	public function get_columns() {
		$columns = array( 'cb' => '<input type="checkbox" />' );
		$i       = 0;
		foreach ( $this->field_labels as $key => $label ) {
			if ( $i >= 4 ) {
				break; // Keep the table readable; full data is on the single-entry view.
			}
			$columns[ 'field_' . $key ] = $label;
			$i++;
		}
		$columns['created_at'] = __( 'Submitted', 'petal-forms' );
		return $columns;
	}

	protected function get_sortable_columns() {
		return array( 'created_at' => array( 'created_at', true ) );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="entry[]" value="%d" />', $item['id'] );
	}

	protected function column_default( $item, $column_name ) {
		if ( 'created_at' === $column_name ) {
			return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created_at'] ) );
		}

		if ( 0 === strpos( $column_name, 'field_' ) ) {
			$key   = substr( $column_name, 6 );
			$value = $item['entry_data'][ $key ] ?? '';
			$flat  = is_array( $value ) ? implode( ', ', $value ) : $value;
			$out   = esc_html( wp_trim_words( $flat, 12 ) );

			$columns = array_keys( $this->get_columns() );
			$first_field_column = null;
			foreach ( $columns as $col ) {
				if ( 0 === strpos( $col, 'field_' ) ) {
					$first_field_column = $col;
					break;
				}
			}

			if ( $column_name === $first_field_column ) {
				$view_url = add_query_arg(
					array(
						'page'     => 'petalforms-entries',
						'form_id'  => $this->form['id'],
						'entry_id' => $item['id'],
					),
					admin_url( 'admin.php' )
				);
				$delete_url = wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'petalforms_delete_entry',
							'entry_id' => $item['id'],
							'form_id'  => $this->form['id'],
						),
						admin_url( 'admin-post.php' )
					),
					'petalforms_delete_entry_' . $item['id']
				);
				$actions = array(
					'view'   => sprintf( '<a href="%s">%s</a>', esc_url( $view_url ), __( 'View', 'petal-forms' ) ),
					'delete' => sprintf(
						'<a href="%s" class="petalforms-delete-entry" onclick="return confirm(\'%s\');">%s</a>',
						esc_url( $delete_url ),
						esc_js( __( 'Delete this entry?', 'petal-forms' ) ),
						__( 'Delete', 'petal-forms' )
					),
				);
				$out .= $this->row_actions( $actions );
			}

			return $out;
		}

		return '';
	}

	public function prepare_items() {
		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$total_items  = PetalForms_DB::count_entries( $this->form['id'] );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items            = PetalForms_DB::get_entries( $this->form['id'], $current_page, $per_page );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
