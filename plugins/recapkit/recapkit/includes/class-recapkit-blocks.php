<?php
/**
 * Block types: the pieces a template is built from.
 *
 * Every block has an id, a type, a label, optional help, and a config set in the template builder. A report stores
 * one value per block (meta _recapkit_values, keyed by block id). For each type this class cleans the config and the
 * value, draws the input on the report screen and the output in the report.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block types.
 */
final class RecapKit_Blocks {

	/** Size limits, so a stored template or report can't grow without bound. */
	const LIMITS = array(
		'items'  => 60,  // list entries in a config (rows, items, metrics…)
		'rows'   => 100, // table rows in a report
		'images' => 30,
		'links'  => 30,
		'text'   => 500, // short text fields
		'html'   => 50000,
		'code'   => 20000,
	);

	/**
	 * The block types: key => [ label, description, icon ].
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'text'      => array( __( 'Text', 'recapkit' ), __( 'Written per report, with basic formatting.', 'recapkit' ), 'editor-paragraph' ),
			'note'      => array( __( 'Fixed text', 'recapkit' ), __( 'The same text in every report, set here.', 'recapkit' ), 'text-page' ),
			'facts'     => array( __( 'Details', 'recapkit' ), __( 'Label and value pairs, such as plan, period or contact.', 'recapkit' ), 'list-view' ),
			'checklist' => array( __( 'Checklist', 'recapkit' ), __( 'Tasks marked done, not done or not applicable. Unanswered items are left out.', 'recapkit' ), 'yes-alt' ),
			'table'     => array( __( 'Table', 'recapkit' ), __( 'Rows filled in per report under the columns you set.', 'recapkit' ), 'editor-table' ),
			'metrics'   => array( __( 'Before & after', 'recapkit' ), __( 'Numbers compared, with the change worked out.', 'recapkit' ), 'chart-bar' ),
			'images'    => array( __( 'Images', 'recapkit' ), __( 'Screenshots or photos from the media library, with captions.', 'recapkit' ), 'format-gallery' ),
			'links'     => array( __( 'Links', 'recapkit' ), __( 'Useful links: docs, dashboards, recordings.', 'recapkit' ), 'admin-links' ),
			'callout'   => array( __( 'Highlight', 'recapkit' ), __( 'A short, coloured box for the key point.', 'recapkit' ), 'megaphone' ),
			'code'      => array( __( 'Code', 'recapkit' ), __( 'Code, commands or settings, kept exactly as typed in a monospace font.', 'recapkit' ), 'editor-code' ),
			'signoff'   => array( __( 'Sign-off', 'recapkit' ), __( 'Names and dates of the people signing off.', 'recapkit' ), 'edit' ),
		);
	}

	/** Is $type a block type? */
	public static function exists( $type ) {
		return isset( self::types()[ $type ] );
	}

	/* ------------------------------------------------------------------ ids and small cleaners */

	/** A block, row or item id: lowercase letters, digits and underscores, up to 24. */
	public static function id( $value ) {
		return substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $value ) ), 0, 24 );
	}

	/** A new random id with a prefix. */
	public static function new_id( $prefix = 'b' ) {
		return $prefix . strtolower( wp_generate_password( 7, false ) );
	}

	/** One line of plain text, trimmed to a length. */
	public static function line( $value, $max = 200 ) {
		return mb_substr( sanitize_text_field( (string) $value ), 0, $max );
	}

	/** Plain text with line breaks. */
	public static function para( $value, $max = 2000 ) {
		return mb_substr( sanitize_textarea_field( (string) $value ), 0, $max );
	}

	/** Formatted text: what a post's content may hold, limited in size. */
	public static function html( $value ) {
		return wp_kses_post( mb_substr( (string) $value, 0, self::LIMITS['html'] ) );
	}

	/**
	 * A list of config entries, each with a unique id and a label, plus extra keys cleaned by $extra.
	 *
	 * @param mixed    $entries Posted entries.
	 * @param string   $prefix Prefix for ids made up for entries that have none.
	 * @param callable $extra  Optional: fn( array $raw ) => array of extra cleaned keys.
	 * @return array
	 */
	private static function entries( $entries, $prefix, $extra = null ) {
		$out  = array();
		$used = array();
		foreach ( array_slice( is_array( $entries ) ? array_values( $entries ) : array(), 0, self::LIMITS['items'] ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$label = self::line( $raw['label'] ?? '', 160 );
			if ( '' === $label ) {
				continue;
			}
			$id = self::id( $raw['id'] ?? '' );
			if ( '' === $id || isset( $used[ $id ] ) ) {
				do {
					$id = self::new_id( $prefix );
				} while ( isset( $used[ $id ] ) );
			}
			$used[ $id ] = true;
			$entry       = array(
				'id'    => $id,
				'label' => $label,
			);
			if ( $extra ) {
				$entry += call_user_func( $extra, $raw );
			}
			$out[] = $entry;
		}
		return $out;
	}

	/** A URL for a link: http(s) only. */
	public static function url( $value ) {
		$url = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		return strlen( $url ) > 2000 ? '' : $url;
	}

	/* ------------------------------------------------------------------ config */

	/**
	 * A block's config, cleaned for its type.
	 *
	 * @param string $type Block type.
	 * @param mixed  $raw  Posted config.
	 * @return array
	 */
	public static function sanitize_config( $type, $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		switch ( $type ) {
			case 'text':
				return array(
					'placeholder' => self::line( $raw['placeholder'] ?? '' ),
					'default'     => self::html( $raw['default'] ?? '' ),
				);
			case 'note':
				return array( 'content' => self::html( $raw['content'] ?? '' ) );
			case 'facts':
				return array(
					'rows' => self::entries(
						$raw['rows'] ?? array(),
						'r',
						static function ( $r ) {
							return array( 'placeholder' => self::line( $r['placeholder'] ?? '' ) );
						}
					),
				);
			case 'checklist':
				return array(
					'items' => self::entries( $raw['items'] ?? array(), 'i' ),
					'notes' => ! empty( $raw['notes'] ),
				);
			case 'table':
				$columns = self::entries( $raw['columns'] ?? array(), 'c' );
				return array( 'columns' => array_slice( $columns, 0, 8 ) );
			case 'metrics':
				return array(
					'metrics' => self::entries(
						$raw['metrics'] ?? array(),
						'm',
						static function ( $m ) {
							return array(
								'unit'   => self::line( $m['unit'] ?? '', 12 ),
								'better' => in_array( $m['better'] ?? '', array( 'up', 'down', 'none' ), true ) ? $m['better'] : 'up',
							);
						}
					),
					'before'  => self::line( $raw['before'] ?? '', 40 ),
					'after'   => self::line( $raw['after'] ?? '', 40 ),
				);
			case 'images':
				return array( 'columns' => in_array( (int) ( $raw['columns'] ?? 1 ), array( 1, 2 ), true ) ? (int) $raw['columns'] : 1 );
			case 'links':
				return array( 'defaults' => self::sanitize_links( $raw['defaults'] ?? array() ) );
			case 'callout':
				return array(
					'tone'        => in_array( $raw['tone'] ?? '', array( 'info', 'success', 'warning', 'danger' ), true ) ? $raw['tone'] : 'info',
					'placeholder' => self::line( $raw['placeholder'] ?? '' ),
				);
			case 'signoff':
				return array( 'parties' => array_slice( self::entries( $raw['parties'] ?? array(), 'p' ), 0, 4 ) );
			case 'code':
				return array( 'placeholder' => self::line( $raw['placeholder'] ?? '' ) );
		}
		return array();
	}

	/** Links: [ [ t => title, u => url ] ], only those with a valid URL. */
	private static function sanitize_links( $links ) {
		$out = array();
		foreach ( array_slice( is_array( $links ) ? array_values( $links ) : array(), 0, self::LIMITS['links'] ) as $raw ) {
			$url = is_array( $raw ) ? self::url( $raw['u'] ?? '' ) : '';
			if ( '' !== $url ) {
				$out[] = array(
					't' => self::line( $raw['t'] ?? '' ),
					'u' => $url,
				);
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ values */

	/**
	 * A block's value in a report, cleaned against the block's config.
	 *
	 * @param array $block Block definition.
	 * @param mixed $raw   Posted value.
	 * @return mixed
	 */
	public static function sanitize_value( array $block, $raw ) {
		$config = $block['config'];
		switch ( $block['type'] ) {
			case 'text':
				return self::html( is_string( $raw ) ? $raw : '' );
			case 'facts':
				$out = array();
				foreach ( $config['rows'] as $row ) {
					$value = self::line( $raw[ $row['id'] ] ?? '', self::LIMITS['text'] );
					if ( '' !== $value ) {
						$out[ $row['id'] ] = $value;
					}
				}
				return $out;
			case 'checklist':
				$out = array();
				foreach ( $config['items'] as $item ) {
					$state = (string) ( $raw[ $item['id'] ]['s'] ?? '' );
					$note  = $config['notes'] ? self::line( $raw[ $item['id'] ]['n'] ?? '', self::LIMITS['text'] ) : '';
					if ( in_array( $state, array( 'done', 'todo', 'na' ), true ) || '' !== $note ) {
						$out[ $item['id'] ] = array(
							's' => in_array( $state, array( 'done', 'todo', 'na' ), true ) ? $state : '',
							'n' => $note,
						);
					}
				}
				return $out;
			case 'table':
				$out = array();
				foreach ( array_slice( is_array( $raw ) ? array_values( $raw ) : array(), 0, self::LIMITS['rows'] ) as $row ) {
					$clean = array();
					foreach ( $config['columns'] as $col ) {
						$cell = self::line( is_array( $row ) ? ( $row[ $col['id'] ] ?? '' ) : '', self::LIMITS['text'] );
						if ( '' !== $cell ) {
							$clean[ $col['id'] ] = $cell;
						}
					}
					if ( $clean ) {
						$out[] = $clean;
					}
				}
				return $out;
			case 'metrics':
				$out = array();
				foreach ( $config['metrics'] as $metric ) {
					$before = self::line( $raw[ $metric['id'] ]['b'] ?? '', 40 );
					$after  = self::line( $raw[ $metric['id'] ]['a'] ?? '', 40 );
					if ( '' !== $before || '' !== $after ) {
						$out[ $metric['id'] ] = array(
							'b' => $before,
							'a' => $after,
						);
					}
				}
				return $out;
			case 'images':
				$out = array();
				foreach ( array_slice( is_array( $raw ) ? array_values( $raw ) : array(), 0, self::LIMITS['images'] ) as $image ) {
					$id = is_array( $image ) ? absint( $image['id'] ?? 0 ) : 0;
					if ( $id && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ) {
						$out[] = array(
							'id' => $id,
							'c'  => self::line( $image['c'] ?? '', 300 ),
						);
					}
				}
				return $out;
			case 'links':
				return self::sanitize_links( $raw );
			case 'callout':
				return self::para( is_string( $raw ) ? $raw : '' );
			case 'signoff':
				$out = array();
				foreach ( $config['parties'] as $party ) {
					$name = self::line( $raw[ $party['id'] ]['name'] ?? '' );
					$date = self::date( $raw[ $party['id'] ]['date'] ?? '' );
					if ( '' !== $name || '' !== $date ) {
						$out[ $party['id'] ] = array(
							'name' => $name,
							'date' => $date,
						);
					}
				}
				return $out;
			case 'code':
				return self::code( is_string( $raw ) ? $raw : '' );
		}
		return null; // note: nothing to store
	}

	/** Code as typed: line breaks and spacing kept, no HTML handling (it's escaped when printed), limited in size. */
	public static function code( $value ) {
		$value = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), wp_check_invalid_utf8( (string) $value ) );
		return '' === trim( $value ) ? '' : rtrim( mb_substr( $value, 0, self::LIMITS['code'] ) );
	}

	/** A date as Y-m-d, or ''. */
	public static function date( $value ) {
		$value = (string) $value;
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ) ? $value : '';
	}

	/** The value a new report starts with for a block. */
	public static function default_value( array $block ) {
		switch ( $block['type'] ) {
			case 'text':
				return $block['config']['default'];
			case 'links':
				return $block['config']['defaults'];
		}
		return null;
	}

	/** Does a value hold anything to print? */
	public static function is_empty( array $block, $value ) {
		if ( 'note' === $block['type'] ) {
			return '' === trim( wp_strip_all_tags( $block['config']['content'] ) ) && false === strpos( $block['config']['content'], '<img' );
		}
		if ( 'signoff' === $block['type'] ) {
			return empty( $block['config']['parties'] ); // printed with blank lines to sign on paper
		}
		if ( 'text' === $block['type'] ) {
			return '' === trim( wp_strip_all_tags( (string) $value ) ) && false === strpos( (string) $value, '<img' );
		}
		if ( 'checklist' === $block['type'] ) {
			return ! array_filter(
				(array) $value,
				static function ( $v ) {
					return '' !== $v['s'];
				}
			);
		}
		return empty( $value );
	}

	/* ------------------------------------------------------------------ input (report screen) */

	/**
	 * Draws a block's input on the report screen.
	 *
	 * @param array  $block Block definition.
	 * @param mixed  $value Saved value.
	 * @param string $name  Field name prefix.
	 */
	public static function input( array $block, $value, $name ) {
		$config = $block['config'];
		$uid    = 'recapkit-' . $block['id'];
		switch ( $block['type'] ) {
			case 'text':
				wp_editor(
					(string) $value,
					$uid,
					array(
						'textarea_name' => $name,
						'textarea_rows' => 6,
						'media_buttons' => false,
						'teeny'         => true,
						'quicktags'     => array( 'buttons' => 'strong,em,link,ul,ol,li' ),
						'tinymce'       => array( 'toolbar1' => 'bold,italic,bullist,numlist,link,unlink,undo,redo' ),
					)
				);
				break;

			case 'note':
				echo '<div class="recapkit-fixed">' . wp_kses_post( wpautop( $config['content'] ) ) . '</div>';
				echo '<p class="description">' . esc_html__( 'Fixed text from the template: the same in every report.', 'recapkit' ) . '</p>';
				break;

			case 'facts':
				echo '<table class="recapkit-facts-input"><tbody>';
				foreach ( $config['rows'] as $row ) {
					printf(
						'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s" value="%4$s" placeholder="%5$s" maxlength="500"></td></tr>',
						esc_attr( $uid . '-' . $row['id'] ),
						esc_html( $row['label'] ),
						esc_attr( $name . '[' . $row['id'] . ']' ),
						esc_attr( $value[ $row['id'] ] ?? '' ),
						esc_attr( $row['placeholder'] )
					);
				}
				echo '</tbody></table>';
				break;

			case 'checklist':
				$states = self::states();
				echo '<table class="widefat striped recapkit-checklist-input"><thead><tr><th>' . esc_html__( 'Item', 'recapkit' ) . '</th><th>' . esc_html__( 'Status', 'recapkit' ) . '</th>';
				if ( $config['notes'] ) {
					echo '<th>' . esc_html__( 'Note', 'recapkit' ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $config['items'] as $item ) {
					$saved = $value[ $item['id'] ] ?? array(
						's' => '',
						'n' => '',
					);
					echo '<tr><td><label for="' . esc_attr( $uid . '-' . $item['id'] ) . '">' . esc_html( $item['label'] ) . '</label></td><td>';
					echo '<select id="' . esc_attr( $uid . '-' . $item['id'] ) . '" name="' . esc_attr( $name . '[' . $item['id'] . '][s]' ) . '">';
					echo '<option value="">' . esc_html__( '— Leave out —', 'recapkit' ) . '</option>';
					foreach ( $states as $key => $label ) {
						echo '<option value="' . esc_attr( $key ) . '"' . selected( $saved['s'], $key, false ) . '>' . esc_html( $label ) . '</option>';
					}
					echo '</select></td>';
					if ( $config['notes'] ) {
						/* translators: %s: checklist item */
						echo '<td><input type="text" class="widefat" name="' . esc_attr( $name . '[' . $item['id'] . '][n]' ) . '" value="' . esc_attr( $saved['n'] ) . '" maxlength="500" aria-label="' . esc_attr( sprintf( __( 'Note for %s', 'recapkit' ), $item['label'] ) ) . '"></td>';
					}
					echo '</tr>';
				}
				echo '</tbody></table>';
				break;

			case 'table':
				$rows = $value ? (array) $value : array( array() );
				echo '<table class="widefat recapkit-table-input" data-name="' . esc_attr( $name ) . '"><thead><tr>';
				foreach ( $config['columns'] as $col ) {
					echo '<th scope="col">' . esc_html( $col['label'] ) . '</th>';
				}
				echo '<th class="recapkit-row-actions"><span class="screen-reader-text">' . esc_html__( 'Actions', 'recapkit' ) . '</span></th></tr></thead><tbody>';
				foreach ( array_values( $rows ) as $i => $row ) {
					self::table_row( $config['columns'], $name, $i, $row );
				}
				echo '</tbody></table>';
				echo '<template class="recapkit-row-template">';
				self::table_row( $config['columns'], $name, '__i__', array() );
				echo '</template>';
				echo '<p><button type="button" class="button recapkit-add-row">' . esc_html__( 'Add row', 'recapkit' ) . '</button></p>';
				break;

			case 'metrics':
				$before = $config['before'] ? $config['before'] : __( 'Before', 'recapkit' );
				$after  = $config['after'] ? $config['after'] : __( 'After', 'recapkit' );
				echo '<table class="widefat striped recapkit-metrics-input"><thead><tr><th>' . esc_html__( 'Measure', 'recapkit' ) . '</th><th>' . esc_html( $before ) . '</th><th>' . esc_html( $after ) . '</th></tr></thead><tbody>';
				foreach ( $config['metrics'] as $metric ) {
					$saved = $value[ $metric['id'] ] ?? array(
						'b' => '',
						'a' => '',
					);
					$label = $metric['label'] . ( $metric['unit'] ? ' (' . $metric['unit'] . ')' : '' );
					echo '<tr><td>' . esc_html( $label ) . '</td>';
					/* translators: 1: measure, 2: "Before" or "After" */
					$aria = __( '%1$s: %2$s', 'recapkit' );
					echo '<td><input type="text" inputmode="decimal" class="small-text" name="' . esc_attr( $name . '[' . $metric['id'] . '][b]' ) . '" value="' . esc_attr( $saved['b'] ) . '" maxlength="40" aria-label="' . esc_attr( sprintf( $aria, $label, $before ) ) . '"></td>';
					echo '<td><input type="text" inputmode="decimal" class="small-text" name="' . esc_attr( $name . '[' . $metric['id'] . '][a]' ) . '" value="' . esc_attr( $saved['a'] ) . '" maxlength="40" aria-label="' . esc_attr( sprintf( $aria, $label, $after ) ) . '"></td></tr>';
				}
				echo '</tbody></table>';
				break;

			case 'images':
				echo '<ul class="recapkit-images-input" data-name="' . esc_attr( $name ) . '">';
				foreach ( array_values( (array) $value ) as $i => $image ) {
					self::image_item( $name, $i, $image );
				}
				echo '</ul>';
				echo '<template class="recapkit-image-template">';
				self::image_item(
					$name,
					'__i__',
					array(
						'id' => 0,
						'c'  => '',
					)
				);
				echo '</template>';
				echo '<p><button type="button" class="button recapkit-add-images">' . esc_html__( 'Add images', 'recapkit' ) . '</button></p>';
				break;

			case 'links':
				$links = $value ? (array) $value : array(
					array(
						't' => '',
						'u' => '',
					),
				);
				echo '<table class="widefat recapkit-links-input" data-name="' . esc_attr( $name ) . '"><thead><tr><th scope="col">' . esc_html__( 'Title', 'recapkit' ) . '</th><th scope="col">' . esc_html__( 'URL', 'recapkit' ) . '</th><th class="recapkit-row-actions"><span class="screen-reader-text">' . esc_html__( 'Actions', 'recapkit' ) . '</span></th></tr></thead><tbody>';
				foreach ( array_values( $links ) as $i => $link ) {
					self::link_row( $name, $i, $link );
				}
				echo '</tbody></table>';
				echo '<template class="recapkit-row-template">';
				self::link_row(
					$name,
					'__i__',
					array(
						't' => '',
						'u' => '',
					)
				);
				echo '</template>';
				echo '<p><button type="button" class="button recapkit-add-row">' . esc_html__( 'Add link', 'recapkit' ) . '</button></p>';
				break;

			case 'callout':
				printf(
					'<textarea class="large-text recapkit-callout-input recapkit-tone-%4$s" id="%1$s" name="%2$s" rows="3" maxlength="2000" placeholder="%5$s">%3$s</textarea>',
					esc_attr( $uid ),
					esc_attr( $name ),
					esc_textarea( (string) $value ),
					esc_attr( $config['tone'] ),
					esc_attr( $config['placeholder'] )
				);
				break;

			case 'code':
				printf(
					'<textarea class="large-text code recapkit-code-input" id="%1$s" name="%2$s" rows="8" spellcheck="false" autocapitalize="off" placeholder="%4$s" aria-label="%5$s">%3$s</textarea>',
					esc_attr( $uid ),
					esc_attr( $name ),
					esc_textarea( (string) $value ),
					esc_attr( $config['placeholder'] ),
					esc_attr( '' !== $block['label'] ? $block['label'] : __( 'Code', 'recapkit' ) )
				);
				break;

			case 'signoff':
				echo '<table class="recapkit-facts-input"><tbody>';
				foreach ( $config['parties'] as $party ) {
					$saved = $value[ $party['id'] ] ?? array(
						'name' => '',
						'date' => '',
					);
					/* translators: %s: who signs, e.g. "Approved by" */
					$date_label = sprintf( __( 'Date for %s', 'recapkit' ), $party['label'] );
					printf(
						'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s" value="%4$s" maxlength="200" placeholder="%5$s"> <input type="date" name="%6$s" value="%7$s" aria-label="%8$s"></td></tr>',
						esc_attr( $uid . '-' . $party['id'] ),
						esc_html( $party['label'] ),
						esc_attr( $name . '[' . $party['id'] . '][name]' ),
						esc_attr( $saved['name'] ),
						esc_attr__( 'Name', 'recapkit' ),
						esc_attr( $name . '[' . $party['id'] . '][date]' ),
						esc_attr( $saved['date'] ),
						esc_attr( $date_label )
					);
				}
				echo '</tbody></table>';
				echo '<p class="description">' . esc_html__( 'Left empty, the report prints blank lines to sign on paper.', 'recapkit' ) . '</p>';
				break;
		}
	}

	/** Checklist states: key => label. */
	public static function states() {
		return array(
			'done' => __( 'Done', 'recapkit' ),
			'todo' => __( 'Not done', 'recapkit' ),
			'na'   => __( 'Not applicable', 'recapkit' ),
		);
	}

	/** One editable table row. */
	private static function table_row( array $columns, $name, $i, array $row ) {
		echo '<tr>';
		foreach ( $columns as $col ) {
			echo '<td><input type="text" class="widefat" name="' . esc_attr( $name . '[' . $i . '][' . $col['id'] . ']' ) . '" value="' . esc_attr( $row[ $col['id'] ] ?? '' ) . '" maxlength="500" aria-label="' . esc_attr( $col['label'] ) . '"></td>';
		}
		echo '<td class="recapkit-row-actions"><button type="button" class="button-link recapkit-remove-row" aria-label="' . esc_attr__( 'Remove row', 'recapkit' ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></td></tr>';
	}

	/** One editable link row. */
	private static function link_row( $name, $i, array $link ) {
		echo '<tr><td><input type="text" class="widefat" name="' . esc_attr( $name . '[' . $i . '][t]' ) . '" value="' . esc_attr( $link['t'] ?? '' ) . '" maxlength="200" aria-label="' . esc_attr__( 'Title', 'recapkit' ) . '"></td>';
		echo '<td><input type="url" class="widefat" name="' . esc_attr( $name . '[' . $i . '][u]' ) . '" value="' . esc_attr( $link['u'] ?? '' ) . '" placeholder="https://" aria-label="' . esc_attr__( 'URL', 'recapkit' ) . '"></td>';
		echo '<td class="recapkit-row-actions"><button type="button" class="button-link recapkit-remove-row" aria-label="' . esc_attr__( 'Remove link', 'recapkit' ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></td></tr>';
	}

	/** One image in the images input. */
	private static function image_item( $name, $i, array $image ) {
		$thumb = $image['id'] ? wp_get_attachment_image_url( $image['id'], 'medium' ) : '';
		echo '<li class="recapkit-image">';
		echo '<img src="' . esc_url( $thumb ? $thumb : '' ) . '" alt="">';
		echo '<input type="hidden" class="recapkit-image-id" name="' . esc_attr( $name . '[' . $i . '][id]' ) . '" value="' . esc_attr( (string) $image['id'] ) . '">';
		echo '<input type="text" class="widefat" name="' . esc_attr( $name . '[' . $i . '][c]' ) . '" value="' . esc_attr( $image['c'] ) . '" maxlength="300" placeholder="' . esc_attr__( 'Caption', 'recapkit' ) . '" aria-label="' . esc_attr__( 'Caption', 'recapkit' ) . '">';
		echo '<button type="button" class="button-link recapkit-remove-row" aria-label="' . esc_attr__( 'Remove image', 'recapkit' ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
		echo '</li>';
	}

	/* ------------------------------------------------------------------ output (report) */

	/**
	 * A block's HTML in the report. Every value was cleaned on save; it's escaped again here.
	 *
	 * @param array $block  Block definition.
	 * @param mixed $value  Saved value.
	 * @param array $images Image boxes prepared by RecapKit_PDF (attachment id => [ src, w, h ]).
	 * @return string
	 */
	public static function output( array $block, $value, array $images ) {
		$config = $block['config'];
		ob_start();
		switch ( $block['type'] ) {
			case 'text':
				echo '<div class="ho-rich">' . wp_kses_post( wpautop( (string) $value ) ) . '</div>';
				break;

			case 'note':
				echo '<div class="ho-rich ho-note">' . wp_kses_post( wpautop( $config['content'] ) ) . '</div>';
				break;

			case 'facts':
				echo '<table class="ho-facts">';
				foreach ( $config['rows'] as $row ) {
					if ( isset( $value[ $row['id'] ] ) ) {
						echo '<tr><th>' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $value[ $row['id'] ] ) . '</td></tr>';
					}
				}
				echo '</table>';
				break;

			case 'checklist':
				$states = self::states();
				echo '<table class="ho-checklist">';
				foreach ( $config['items'] as $item ) {
					$saved = $value[ $item['id'] ] ?? null;
					if ( ! $saved || '' === $saved['s'] ) {
						continue;
					}
					echo '<tr><td class="ho-check-state"><span class="ho-pill ho-pill-' . esc_attr( $saved['s'] ) . '">' . esc_html( $states[ $saved['s'] ] ) . '</span></td>';
					echo '<td class="ho-check-label">' . esc_html( $item['label'] );
					if ( '' !== $saved['n'] ) {
						echo '<div class="ho-check-note">' . esc_html( $saved['n'] ) . '</div>';
					}
					echo '</td></tr>';
				}
				echo '</table>';
				break;

			case 'table':
				echo '<table class="ho-table"><thead><tr>';
				foreach ( $config['columns'] as $col ) {
					echo '<th>' . esc_html( $col['label'] ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( (array) $value as $row ) {
					echo '<tr>';
					foreach ( $config['columns'] as $col ) {
						echo '<td>' . esc_html( $row[ $col['id'] ] ?? '' ) . '</td>';
					}
					echo '</tr>';
				}
				echo '</tbody></table>';
				break;

			case 'metrics':
				$before = $config['before'] ? $config['before'] : __( 'Before', 'recapkit' );
				$after  = $config['after'] ? $config['after'] : __( 'After', 'recapkit' );
				echo '<table class="ho-metrics"><thead><tr><th>' . esc_html__( 'Measure', 'recapkit' ) . '</th><th class="ho-num">' . esc_html( $before ) . '</th><th class="ho-num">' . esc_html( $after ) . '</th><th class="ho-num">' . esc_html__( 'Change', 'recapkit' ) . '</th></tr></thead><tbody>';
				foreach ( $config['metrics'] as $metric ) {
					if ( ! isset( $value[ $metric['id'] ] ) ) {
						continue;
					}
					$saved  = $value[ $metric['id'] ];
					$change = self::change( $saved['b'], $saved['a'], $metric['better'] );
					$unit   = '' === $metric['unit'] ? '' : ( preg_match( '/^[%°‰]/u', $metric['unit'] ) ? '' : ' ' ) . $metric['unit'];
					echo '<tr><td>' . esc_html( $metric['label'] ) . '</td>';
					echo '<td class="ho-num">' . esc_html( '' !== $saved['b'] ? $saved['b'] . $unit : '—' ) . '</td>';
					echo '<td class="ho-num ho-strong">' . esc_html( '' !== $saved['a'] ? $saved['a'] . $unit : '—' ) . '</td>';
					echo '<td class="ho-num"><span class="ho-change ho-change-' . esc_attr( $change['tone'] ) . '">' . esc_html( $change['text'] ) . '</span></td></tr>';
				}
				echo '</tbody></table>';
				break;

			case 'images':
				$cols  = (int) $config['columns'];
				$items = array();
				foreach ( (array) $value as $image ) {
					if ( isset( $images[ $image['id'] ] ) ) {
						$items[] = $image;
					}
				}
				foreach ( array_chunk( $items, $cols ) as $row ) {
					echo '<table class="ho-images ho-images-' . esc_attr( (string) $cols ) . '"><tr>';
					foreach ( $row as $image ) {
						$box = $images[ $image['id'] ];
						$w   = 2 === $cols ? min( $box['w'], (int) floor( RecapKit_PDF::CONTENT_W / 2 ) - 12 ) : $box['w'];
						$h   = $box['w'] ? (int) round( $box['h'] * $w / $box['w'] ) : 0;
						echo '<td><img src="' . esc_attr( $box['src'] ) . '" width="' . esc_attr( (string) $w ) . '"' . ( $h ? ' height="' . esc_attr( (string) $h ) . '"' : '' ) . ' alt="' . esc_attr( $image['c'] ) . '">';
						if ( '' !== $image['c'] ) {
							echo '<div class="ho-caption">' . esc_html( $image['c'] ) . '</div>';
						}
						echo '</td>';
					}
					echo '</tr></table>';
				}
				break;

			case 'links':
				echo '<ul class="ho-links">';
				foreach ( (array) $value as $link ) {
					$title = '' !== $link['t'] ? $link['t'] : $link['u'];
					echo '<li><a href="' . esc_url( $link['u'] ) . '">' . esc_html( $title ) . '</a>';
					if ( '' !== $link['t'] ) {
						echo '<span class="ho-link-url">' . esc_html( preg_replace( '#^https?://#', '', $link['u'] ) ) . '</span>';
					}
					echo '</li>';
				}
				echo '</ul>';
				break;

			case 'callout':
				echo '<div class="ho-callout ho-callout-' . esc_attr( $config['tone'] ) . '">' . nl2br( esc_html( (string) $value ) ) . '</div>';
				break;

			case 'code':
				echo '<pre class="ho-code">' . esc_html( str_replace( "\t", '    ', (string) $value ) ) . '</pre>'; // the PDF font has no tab glyph
				break;

			case 'signoff':
				echo '<table class="ho-signoff"><tr>';
				foreach ( $config['parties'] as $party ) {
					$saved = $value[ $party['id'] ] ?? array(
						'name' => '',
						'date' => '',
					);
					echo '<td><div class="ho-sign-line">' . ( '' !== $saved['name'] ? esc_html( $saved['name'] ) : '&nbsp;' ) . '</div>';
					echo '<div class="ho-sign-label">' . esc_html( $party['label'] ) . ( '' !== $saved['date'] ? ' · ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $saved['date'] ) ) ) : '' ) . '</div></td>';
				}
				echo '</tr></table>';
				break;
		}
		return (string) ob_get_clean();
	}

	/**
	 * The change between two numbers: [ text, tone ] where tone is good, bad or flat.
	 *
	 * @param string $before Before value.
	 * @param string $after  After value.
	 * @param string $better up, down or none.
	 * @return array
	 */
	public static function change( $before, $after, $better ) {
		$num = static function ( $v ) {
			$v = str_replace( array( ',', ' ' ), '', (string) $v );
			return is_numeric( $v ) ? (float) $v : null;
		};
		$b   = $num( $before );
		$a   = $num( $after );
		if ( null === $b || null === $a ) {
			return array(
				'text' => '—',
				'tone' => 'flat',
			);
		}
		$diff = $a - $b;
		if ( abs( $diff ) < 0.0000001 ) {
			return array(
				'text' => __( 'No change', 'recapkit' ),
				'tone' => 'flat',
			);
		}
		$pct  = 0.0 !== $b ? $diff / abs( $b ) * 100 : null;
		$text = ( $diff > 0 ? '+' : '−' ) . self::number( abs( $diff ) );
		if ( null !== $pct ) {
			$text .= ' (' . ( $diff > 0 ? '+' : '−' ) . self::number( abs( $pct ), abs( $pct ) < 10 ? 1 : 0 ) . '%)';
		}
		$good = 'none' === $better ? null : ( 'up' === $better ? $diff > 0 : $diff < 0 );
		return array(
			'text' => $text,
			'tone' => null === $good ? 'flat' : ( $good ? 'good' : 'bad' ),
		);
	}

	/** A number for the change column: up to 2 decimals, no trailing zeros. */
	private static function number( $n, $decimals = 2 ) {
		$s = number_format_i18n( $n, $decimals );
		$d = isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['decimal_point'] : '.';
		return false !== strpos( $s, $d ) ? rtrim( rtrim( $s, '0' ), $d ) : $s;
	}
}
