<?php
/**
 * Universal Form Inspector:
 * Discovers forms across WPForms, Divi 4/5, Contact Form 7, Elementor Pro,
 * Gravity Forms, Fluent Forms, and Forminator, and extracts editable field mappings.
 *
 * @package FairShare\MiaaloConnector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Form_Inspector {

	/**
	 * List all available forms across all supported form builders on the site.
	 *
	 * @return array<int, array{source: string, provider: string, id: string, title: string}>
	 */
	public function get_available_forms() {
		$forms = array();

		// 1. WPForms (post_type: wpforms).
		$wpforms_posts = get_posts(
			array(
				'post_type'        => 'wpforms',
				'post_status'      => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'   => 200,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		if ( empty( $wpforms_posts ) && function_exists( 'wpforms' ) && isset( wpforms()->form ) ) {
			$wpforms_posts = wpforms()->form->get( '', array( 'posts_per_page' => 200 ) );
		}
		if ( ! empty( $wpforms_posts ) && is_array( $wpforms_posts ) ) {
			foreach ( $wpforms_posts as $post ) {
				$title   = ! empty( $post->post_title ) ? $post->post_title : 'Untitled Form #' . $post->ID;
				$forms[] = array(
					'source'   => 'wpforms:' . absint( $post->ID ),
					'provider' => 'wpforms',
					'id'       => (string) absint( $post->ID ),
					'title'    => sprintf( '[WPForms] %s (ID: %d)', sanitize_text_field( $title ), absint( $post->ID ) ),
				);
			}
		}

		// 2. Divi 4 & Divi 5 Contact Forms across ALL post types (pages, posts, Theme Builder layouts, CPTs).
		$divi_seen = array();
		foreach ( array( 'et_pb_contact_form', 'divi/contact-form' ) as $needle ) {
			$divi_posts = get_posts(
				array(
					'post_type'        => 'any',
					'post_status'      => array( 'publish', 'draft', 'private' ),
					'posts_per_page'   => 100,
					's'                => $needle,
					'suppress_filters' => true,
					'no_found_rows'    => true,
				)
			);
			if ( ! empty( $divi_posts ) && is_array( $divi_posts ) ) {
				foreach ( $divi_posts as $post ) {
					$pid = absint( $post->ID );
					if ( isset( $divi_seen[ $pid ] ) ) {
						continue;
					}
					$content = (string) $post->post_content;
					if ( false === strpos( $content, '[et_pb_contact_form' ) && false === strpos( $content, 'wp:divi/contact-form' ) ) {
						continue;
					}
					$divi_seen[ $pid ] = true;
					$title             = ! empty( $post->post_title ) ? $post->post_title : 'Page #' . $pid;
					$forms[]           = array(
						'source'   => 'divi:' . $pid,
						'provider' => 'divi',
						'id'       => (string) $pid,
						'title'    => sprintf( '[Divi Form] %s (Page ID: %d)', sanitize_text_field( $title ), $pid ),
					);
				}
			}
		}

		// 3. Contact Form 7 (post_type: wpcf7_contact_form).
		$cf7_posts = get_posts(
			array(
				'post_type'        => 'wpcf7_contact_form',
				'post_status'      => array( 'publish', 'draft', 'private' ),
				'posts_per_page'   => 200,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		if ( ! empty( $cf7_posts ) && is_array( $cf7_posts ) ) {
			foreach ( $cf7_posts as $post ) {
				$title   = ! empty( $post->post_title ) ? $post->post_title : 'CF7 Form #' . $post->ID;
				$forms[] = array(
					'source'   => 'cf7:' . absint( $post->ID ),
					'provider' => 'cf7',
					'id'       => (string) absint( $post->ID ),
					'title'    => sprintf( '[Contact Form 7] %s (ID: %d)', sanitize_text_field( $title ), absint( $post->ID ) ),
				);
			}
		}

		// 4. Elementor Pro Forms (stored in _elementor_data meta).
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) || did_action( 'elementor_pro/init' ) ) {
			$el_posts = get_posts(
				array(
					'post_type'        => 'any',
					'post_status'      => array( 'publish', 'draft', 'private' ),
					'posts_per_page'   => 100,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only form discovery.
					'meta_query'       => array(
						array(
							'key'     => '_elementor_data',
							'value'   => '"widgetType":"form"',
							'compare' => 'LIKE',
						),
					),
					'suppress_filters' => true,
					'no_found_rows'    => true,
				)
			);
			if ( ! empty( $el_posts ) && is_array( $el_posts ) ) {
				foreach ( $el_posts as $post ) {
					$raw_meta = get_post_meta( $post->ID, '_elementor_data', true );
					$elements = is_string( $raw_meta ) ? json_decode( $raw_meta, true ) : $raw_meta;
					if ( ! is_array( $elements ) ) {
						continue;
					}
					$el_forms = array();
					$this->collect_elementor_forms( $elements, $el_forms );
					foreach ( $el_forms as $ef ) {
						$forms[] = array(
							'source'   => 'elementor:' . absint( $post->ID ) . ':' . sanitize_text_field( $ef['id'] ),
							'provider' => 'elementor',
							'id'       => (string) $ef['id'],
							'title'    => sprintf( '[Elementor] %s — %s', sanitize_text_field( $ef['name'] ), sanitize_text_field( $post->post_title ) ),
						);
					}
				}
			}
		}

		// 5. Forminator Forms (post_type: forminator_forms).
		$forminator_posts = get_posts(
			array(
				'post_type'        => 'forminator_forms',
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => 200,
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		if ( ! empty( $forminator_posts ) && is_array( $forminator_posts ) ) {
			foreach ( $forminator_posts as $post ) {
				$title   = ! empty( $post->post_title ) ? $post->post_title : 'Forminator #' . $post->ID;
				$forms[] = array(
					'source'   => 'forminator:' . absint( $post->ID ),
					'provider' => 'forminator',
					'id'       => (string) absint( $post->ID ),
					'title'    => sprintf( '[Forminator] %s (ID: %d)', sanitize_text_field( $title ), absint( $post->ID ) ),
				);
			}
		}

		// 6. Gravity Forms (via GFAPI).
		if ( class_exists( 'GFAPI' ) ) {
			$gf_forms = \GFAPI::get_forms();
			if ( is_array( $gf_forms ) ) {
				foreach ( $gf_forms as $gf ) {
					$forms[] = array(
						'source'   => 'gf:' . absint( $gf['id'] ),
						'provider' => 'gf',
						'id'       => (string) absint( $gf['id'] ),
						'title'    => sprintf( '[Gravity Forms] %s (ID: %d)', sanitize_text_field( $gf['title'] ?? 'Form' ), absint( $gf['id'] ) ),
					);
				}
			}
		}

		// 7. Fluent Forms (via wpFluent).
		if ( function_exists( 'wpFluent' ) ) {
			try {
				$ff_forms = wpFluent()->table( 'fluentform_forms' )->select( array( 'id', 'title' ) )->get();
				if ( is_array( $ff_forms ) ) {
					foreach ( $ff_forms as $ff ) {
						$forms[] = array(
							'source'   => 'fluentform:' . absint( $ff->id ),
							'provider' => 'fluentform',
							'id'       => (string) absint( $ff->id ),
							'title'    => sprintf( '[Fluent Forms] %s (ID: %d)', sanitize_text_field( $ff->title ?? 'Form' ), absint( $ff->id ) ),
						);
					}
				}
			} catch ( \Throwable $e ) {
				// Ignore if table unavailable.
			}
		}

		return $forms;
	}

	/**
	 * Extract fields from any supported form source.
	 */
	public function extract_form_mappings( $form_source, array $existing_mappings = array() ) {
		$form_source = sanitize_text_field( (string) $form_source );

		if ( 'all' === $form_source || '' === $form_source ) {
			return array(
				'success'  => true,
				'mappings' => array(
					array( 'field_id' => 'name', 'field_label' => 'Auto-Detect Name', 'payload_key' => 'name', 'format' => 'text', 'required' => 0 ),
					array( 'field_id' => 'phone', 'field_label' => 'Auto-Detect Phone', 'payload_key' => 'phone', 'format' => 'digits', 'required' => 0 ),
					array( 'field_id' => 'email', 'field_label' => 'Auto-Detect Email', 'payload_key' => 'email', 'format' => 'email', 'required' => 0 ),
					array( 'field_id' => 'message', 'field_label' => 'Auto-Detect Message', 'payload_key' => 'message', 'format' => 'textarea', 'required' => 0 ),
				),
				'message'  => __( 'Universal All-Forms mode configured. Any form submission on this site will be auto-mapped.', 'miaalo-connector' ),
			);
		}

		if ( ctype_digit( $form_source ) ) {
			$form_source = 'wpforms:' . $form_source;
		}

		$parts    = explode( ':', $form_source, 3 );
		$provider = $parts[0] ?? '';
		$post_id  = isset( $parts[1] ) ? absint( $parts[1] ) : 0;
		$sub_id   = $parts[2] ?? '';

		switch ( $provider ) {
			case 'wpforms':
				return $this->extract_wpforms_mappings( $post_id, $existing_mappings );
			case 'divi':
				return $this->extract_divi_mappings( $post_id, $existing_mappings );
			case 'cf7':
				return $this->extract_cf7_mappings( $post_id, $existing_mappings );
			case 'elementor':
				return $this->extract_elementor_mappings( $post_id, $sub_id, $existing_mappings );
			case 'gf':
				return $this->extract_gf_mappings( $post_id, $existing_mappings );
			case 'fluentform':
				return $this->extract_fluentform_mappings( $post_id, $existing_mappings );
			case 'forminator':
				return $this->extract_forminator_mappings( $post_id, $existing_mappings );
			default:
				return array(
					'success' => false,
					'message' => __( 'Please select a valid form.', 'miaalo-connector' ),
				);
		}
	}

	private function extract_wpforms_mappings( $form_id, array $existing_mappings ) {
		$form_post = get_post( $form_id );
		if ( empty( $form_post ) || 'wpforms' !== $form_post->post_type ) {
			return array( 'success' => false, 'message' => __( 'Selected WPForms form was not found.', 'miaalo-connector' ) );
		}

		$form_data = function_exists( 'wpforms_decode' )
			? wpforms_decode( $form_post->post_content )
			: json_decode( $form_post->post_content, true );

		if ( empty( $form_data['fields'] ) || ! is_array( $form_data['fields'] ) ) {
			return array( 'success' => false, 'message' => __( 'No fields found inside this WPForms form yet.', 'miaalo-connector' ) );
		}

		$ignored_types = array( 'divider', 'html', 'pagebreak', 'captcha', 'layout' );
		$raw_fields    = array();
		foreach ( $form_data['fields'] as $field ) {
			$fid  = isset( $field['id'] ) ? (string) absint( $field['id'] ) : '';
			$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';
			if ( '' === $fid || '0' === $fid || in_array( $type, $ignored_types, true ) ) {
				continue;
			}
			$raw_fields[] = array(
				'id'       => $fid,
				'label'    => ! empty( $field['label'] ) ? sanitize_text_field( $field['label'] ) : 'Field #' . $fid,
				'type'     => $type,
				'required' => ! empty( $field['required'] ) ? 1 : 0,
			);
		}

		return $this->build_mappings_response( $raw_fields, $existing_mappings, $form_post->post_title, 'WPForms' );
	}

	private function extract_divi_mappings( $post_id, array $existing_mappings ) {
		$post = get_post( $post_id );
		if ( empty( $post ) ) {
			return array( 'success' => false, 'message' => __( 'Selected Divi page or layout was not found.', 'miaalo-connector' ) );
		}

		$content    = (string) $post->post_content;
		$raw_fields = array();

		if ( preg_match_all( '/\[et_pb_contact_field\s+([^\]]+)\]/i', $content, $matches ) ) {
			foreach ( $matches[1] as $idx => $attr_str ) {
				$attrs = shortcode_parse_atts( $attr_str );
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				$fid   = isset( $attrs['field_id'] ) && '' !== trim( (string) $attrs['field_id'] )
					? strtolower( sanitize_text_field( $attrs['field_id'] ) )
					: 'et_pb_contact_form_field_' . $idx;
				$label = isset( $attrs['field_title'] ) && '' !== trim( (string) $attrs['field_title'] )
					? sanitize_text_field( $attrs['field_title'] )
					: ucwords( str_replace( '_', ' ', $fid ) );
				$type  = isset( $attrs['field_type'] ) ? sanitize_key( $attrs['field_type'] ) : 'input';
				$req   = ( isset( $attrs['required_mark'] ) && 'off' === $attrs['required_mark'] ) ? 0 : 1;

				$raw_fields[] = array( 'id' => $fid, 'label' => $label, 'type' => $type, 'required' => $req );
			}
		}

		if ( empty( $raw_fields ) && function_exists( 'parse_blocks' ) && false !== strpos( $content, 'wp:divi/contact-field' ) ) {
			$blocks = parse_blocks( $content );
			$this->collect_divi5_fields( $blocks, $raw_fields );
		}

		if ( empty( $raw_fields ) ) {
			return array( 'success' => false, 'message' => __( 'No Divi Contact Form fields found on this page.', 'miaalo-connector' ) );
		}

		return $this->build_mappings_response( $raw_fields, $existing_mappings, $post->post_title, 'Divi' );
	}

	private function extract_cf7_mappings( $form_id, array $existing_mappings ) {
		$post = get_post( $form_id );
		if ( empty( $post ) || 'wpcf7_contact_form' !== $post->post_type ) {
			return array( 'success' => false, 'message' => __( 'Selected Contact Form 7 form was not found.', 'miaalo-connector' ) );
		}

		$raw_fields = array();
		if ( preg_match_all( '/\[(text|email|tel|url|number|textarea|select|checkbox|radio)(\*?)\s+([a-zA-Z0-9_-]+)/i', (string) $post->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$type = strtolower( $m[1] );
				$req  = ( '*' === $m[2] ) ? 1 : 0;
				$name = sanitize_text_field( $m[3] );
				if ( 'tel' === $type ) {
					$type = 'phone';
				}
				$raw_fields[] = array(
					'id'       => strtolower( $name ),
					'label'    => ucwords( str_replace( array( '-', '_' ), ' ', $name ) ),
					'type'     => $type,
					'required' => $req,
				);
			}
		}

		if ( empty( $raw_fields ) ) {
			return array( 'success' => false, 'message' => __( 'No fields found in this Contact Form 7 form.', 'miaalo-connector' ) );
		}

		return $this->build_mappings_response( $raw_fields, $existing_mappings, $post->post_title, 'Contact Form 7' );
	}

	private function extract_elementor_mappings( $post_id, $widget_id, array $existing_mappings ) {
		$raw_meta = get_post_meta( $post_id, '_elementor_data', true );
		$elements = is_string( $raw_meta ) ? json_decode( $raw_meta, true ) : $raw_meta;
		if ( ! is_array( $elements ) ) {
			return array( 'success' => false, 'message' => __( 'Elementor form data not found.', 'miaalo-connector' ) );
		}

		$el_forms = array();
		$this->collect_elementor_forms( $elements, $el_forms );
		foreach ( $el_forms as $ef ) {
			if ( (string) $ef['id'] === (string) $widget_id ) {
				return $this->build_mappings_response( $ef['fields'], $existing_mappings, $ef['name'], 'Elementor' );
			}
		}

		return array( 'success' => false, 'message' => __( 'Selected Elementor form was not found.', 'miaalo-connector' ) );
	}

	private function extract_gf_mappings( $form_id, array $existing_mappings ) {
		if ( ! class_exists( 'GFAPI' ) ) {
			return array( 'success' => false, 'message' => __( 'Gravity Forms is not active.', 'miaalo-connector' ) );
		}
		$form = \GFAPI::get_form( $form_id );
		if ( empty( $form ) || empty( $form['fields'] ) ) {
			return array( 'success' => false, 'message' => __( 'Selected Gravity Form was not found.', 'miaalo-connector' ) );
		}

		$raw_fields = array();
		foreach ( $form['fields'] as $field ) {
			$type = strtolower( (string) ( $field->type ?? 'text' ) );
			if ( in_array( $type, array( 'html', 'section', 'page', 'captcha' ), true ) ) {
				continue;
			}
			$raw_fields[] = array(
				'id'       => (string) $field->id,
				'label'    => sanitize_text_field( $field->label ?: ( 'Field #' . $field->id ) ),
				'type'     => $type,
				'required' => ! empty( $field->isRequired ) ? 1 : 0,
			);
		}

		return $this->build_mappings_response( $raw_fields, $existing_mappings, $form['title'] ?? 'Gravity Form', 'Gravity Forms' );
	}

	private function extract_fluentform_mappings( $form_id, array $existing_mappings ) {
		if ( ! function_exists( 'wpFluent' ) ) {
			return array( 'success' => false, 'message' => __( 'Fluent Forms is not active.', 'miaalo-connector' ) );
		}
		$form = wpFluent()->table( 'fluentform_forms' )->find( $form_id );
		if ( empty( $form ) ) {
			return array( 'success' => false, 'message' => __( 'Selected Fluent Form was not found.', 'miaalo-connector' ) );
		}
		$decoded    = json_decode( (string) $form->form_fields, true );
		$raw_fields = array();
		if ( ! empty( $decoded['fields'] ) && is_array( $decoded['fields'] ) ) {
			foreach ( $decoded['fields'] as $f ) {
				$name  = $f['attributes']['name'] ?? '';
				$label = $f['settings']['label'] ?? $name;
				$type  = strtolower( (string) ( $f['element'] ?? 'text' ) );
				if ( '' === $name ) {
					continue;
				}
				$raw_fields[] = array(
					'id'       => strtolower( sanitize_text_field( $name ) ),
					'label'    => sanitize_text_field( $label ),
					'type'     => false !== strpos( $type, 'phone' ) ? 'phone' : ( false !== strpos( $type, 'email' ) ? 'email' : $type ),
					'required' => ! empty( $f['settings']['validation_rules']['required']['value'] ) ? 1 : 0,
				);
			}
		}
		return $this->build_mappings_response( $raw_fields, $existing_mappings, $form->title ?? 'Fluent Form', 'Fluent Forms' );
	}

	private function extract_forminator_mappings( $form_id, array $existing_mappings ) {
		$meta = get_post_meta( $form_id, 'forminator_form_meta', true );
		$post = get_post( $form_id );
		if ( empty( $meta['fields'] ) || ! is_array( $meta['fields'] ) ) {
			return array( 'success' => false, 'message' => __( 'No fields found in this Forminator form.', 'miaalo-connector' ) );
		}
		$raw_fields = array();
		foreach ( $meta['fields'] as $f ) {
			$fid = $f['id'] ?? '';
			if ( '' === $fid ) {
				continue;
			}
			$raw_fields[] = array(
				'id'       => strtolower( sanitize_text_field( $fid ) ),
				'label'    => sanitize_text_field( $f['field_label'] ?? $fid ),
				'type'     => strtolower( (string) ( $f['type'] ?? 'text' ) ),
				'required' => ! empty( $f['required'] ) ? 1 : 0,
			);
		}
		return $this->build_mappings_response( $raw_fields, $existing_mappings, $post ? $post->post_title : 'Forminator', 'Forminator' );
	}

	private function build_mappings_response( array $raw_fields, array $existing_mappings, $form_title, $provider_label ) {
		$by_field_id = $this->index_existing_mappings( $existing_mappings );
		$mappings    = array();
		$used_keys   = array();

		foreach ( $raw_fields as $field ) {
			$fid = (string) $field['id'];
			if ( isset( $by_field_id[ $fid ] ) ) {
				$preserved                = $by_field_id[ $fid ];
				$preserved['field_label'] = $field['label'];
				$mappings[]               = $preserved;
				$used_keys[]              = $preserved['payload_key'];
				continue;
			}

			$guess       = $this->guess_mapping( $field['type'], $field['label'], $fid, $used_keys );
			$used_keys[] = $guess['payload_key'];

			$mappings[] = array(
				'field_id'    => $fid,
				'field_label' => $field['label'],
				'payload_key' => $guess['payload_key'],
				'format'      => $guess['format'],
				'required'    => ! empty( $field['required'] ) ? 1 : 0,
			);
		}

		return array(
			'success'    => true,
			'form_title' => sanitize_text_field( $form_title ),
			'mappings'   => $mappings,
			'message'    => sprintf(
				/* translators: 1: number of fields, 2: form builder name, 3: form title */
				__( 'Loaded %1$d %2$s fields from "%3$s". Review or edit below, then click Save Settings.', 'miaalo-connector' ),
				count( $mappings ),
				$provider_label,
				$form_title
			),
		);
	}

	private function collect_elementor_forms( array $elements, array &$out ) {
		foreach ( $elements as $el ) {
			if ( ! empty( $el['widgetType'] ) && 'form' === $el['widgetType'] ) {
				$settings = $el['settings'] ?? array();
				$fields   = array();
				if ( ! empty( $settings['form_fields'] ) && is_array( $settings['form_fields'] ) ) {
					foreach ( $settings['form_fields'] as $ff ) {
						$fid = $ff['custom_id'] ?? ( $ff['_id'] ?? '' );
						if ( '' === $fid ) {
							continue;
						}
						$fields[] = array(
							'id'       => strtolower( sanitize_text_field( $fid ) ),
							'label'    => sanitize_text_field( $ff['field_label'] ?? $fid ),
							'type'     => strtolower( (string) ( $ff['field_type'] ?? 'text' ) ),
							'required' => ! empty( $ff['required'] ) ? 1 : 0,
						);
					}
				}
				$out[] = array(
					'id'     => $el['id'] ?? '',
					'name'   => $settings['form_name'] ?? 'Elementor Form',
					'fields' => $fields,
				);
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$this->collect_elementor_forms( $el['elements'], $out );
			}
		}
	}

	private function collect_divi5_fields( array $blocks, array &$out ) {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) && 'divi/contact-field' === $block['blockName'] ) {
				$attrs = $block['attrs'] ?? array();
				$fid   = strtolower( sanitize_text_field( $attrs['fieldItem']['id']['desktop']['value'] ?? ( 'field_' . count( $out ) ) ) );
				$label = sanitize_text_field( $attrs['fieldItem']['title']['desktop']['value'] ?? $fid );
				$type  = sanitize_key( $attrs['fieldItem']['type']['desktop']['value'] ?? 'input' );
				$out[] = array( 'id' => $fid, 'label' => $label, 'type' => $type, 'required' => 1 );
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->collect_divi5_fields( $block['innerBlocks'], $out );
			}
		}
	}

	private function index_existing_mappings( array $existing_mappings ) {
		$indexed = array();
		foreach ( $existing_mappings as $row ) {
			if ( ! empty( $row['field_id'] ) ) {
				$indexed[ strtolower( sanitize_text_field( (string) $row['field_id'] ) ) ] = $row;
			}
		}
		return $indexed;
	}

	private function guess_mapping( $type, $label, $fid, array $used_keys ) {
		$lower  = strtolower( $label );
		$key    = '';
		$format = 'text';

		if ( 'name' === $type || false !== strpos( $lower, 'name' ) ) {
			$key    = 'name';
			$format = 'text';
		} elseif ( 'phone' === $type || 'tel' === $type || false !== strpos( $lower, 'phone' ) || false !== strpos( $lower, 'mobile' ) || false !== strpos( $lower, 'whatsapp' ) ) {
			$key    = 'phone';
			$format = 'digits';
		} elseif ( 'email' === $type || false !== strpos( $lower, 'email' ) ) {
			$key    = 'email';
			$format = 'email';
		} elseif ( 'textarea' === $type || false !== strpos( $lower, 'message' ) || false !== strpos( $lower, 'comment' ) || false !== strpos( $lower, 'enquiry' ) ) {
			$key    = 'message';
			$format = 'textarea';
		} elseif ( 'number' === $type ) {
			$key    = sanitize_key( str_replace( ' ', '_', $lower ) );
			$format = 'number';
		} else {
			$key    = sanitize_key( str_replace( array( ' ', '-' ), '_', $lower ) );
			$format = 'text';
		}

		if ( '' === $key ) {
			$key = 'field_' . sanitize_key( (string) $fid );
		}

		if ( in_array( $key, $used_keys, true ) ) {
			$key .= '_' . sanitize_key( (string) $fid );
		}

		return array(
			'payload_key' => $key,
			'format'      => $format,
		);
	}
}
