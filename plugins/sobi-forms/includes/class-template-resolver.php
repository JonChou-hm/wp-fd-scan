<?php
/**
 * Context-aware placeholder resolver for emails, webhooks, and automations.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves {{token}} placeholders with format-specific escaping.
 *
 * Value tokens (e.g. {{field.email}}) are escaped per output format.
 * Block tokens (e.g. {{all_fields}}) emit trusted generated HTML and must not
 * be globally escaped after substitution.
 */
class Sobiforms_Template_Resolver {

	const FORMAT_PLAIN_TEXT  = 'plain_text';
	const FORMAT_HTML_BODY   = 'html_body';
	const FORMAT_URL         = 'url';
	const FORMAT_HTTP_HEADER = 'http_header';
	const FORMAT_JSON        = 'json';

	/**
	 * Resolve placeholders in a template string.
	 *
	 * @param string               $template Template string.
	 * @param array<string, mixed> $context  Runtime context (see build_resolver_context()).
	 * @param string               $format   Output format constant.
	 * @return string
	 */
	public static function resolve( $template, $context, $format = self::FORMAT_PLAIN_TEXT ) {
		$template = (string) $template;

		if ( '' === $template || false === strpos( $template, '{{' ) ) {
			return $template;
		}

		$context = self::normalize_context( $context );
		$format  = self::normalize_format( $format );

		return (string) preg_replace_callback(
			'/\{\{\s*([a-z0-9_.]+)\s*\}\}/i',
			static function ( $matches ) use ( $context, $format ) {
				$token = strtolower( (string) ( $matches[1] ?? '' ) );
				return self::resolve_token( $token, $context, $format );
			},
			$template
		);
	}

	/**
	 * Build a normalized resolver context for email sends.
	 *
	 * @param string               $audience      admin|visitor.
	 * @param array<string, mixed> $form          Form row.
	 * @param array<string, mixed> $validated     Validated submission.
	 * @param int                  $submission_id Stored submission ID (0 when ephemeral).
	 * @param array<string, mixed> $source_meta   Source page metadata.
	 * @return array<string, mixed>
	 */
	public static function build_resolver_context( $audience, $form, $validated, $submission_id, $source_meta ) {
		$validated   = is_array( $validated ) ? $validated : array();
		$source_meta = is_array( $source_meta ) ? $source_meta : array();

		$fields = is_array( $validated['values'] ?? null ) ? $validated['values'] : array();
		$page_meta = self::extract_page_meta( $source_meta, $fields );

		return array(
			'audience'     => in_array( $audience, array( 'admin', 'visitor' ), true ) ? $audience : 'admin',
			'form'         => is_array( $form ) ? $form : array(),
			'submission'   => array(
				'id' => absint( $submission_id ),
			),
			'fields'       => $fields,
			'source_meta'  => $source_meta,
			'page_meta'    => $page_meta,
			'validated'    => $validated,
			'submission_id'=> absint( $submission_id ),
		);
	}

	/**
	 * Map automation / webhook runtime context to the resolver shape.
	 *
	 * @param array<string, mixed> $form    Form row.
	 * @param array<string, mixed> $context Automation runtime context.
	 * @return array<string, mixed>
	 */
	public static function build_context_from_runtime( $form, $context ) {
		$context = is_array( $context ) ? $context : array();
		$validated = array();

		if ( ! empty( $context['validated'] ) && is_array( $context['validated'] ) ) {
			$validated = $context['validated'];
		} elseif ( ! empty( $context['row']['values'] ) && is_array( $context['row']['values'] ) ) {
			$validated = array( 'values' => $context['row']['values'] );
		}

		$submission_id = absint( $context['submission_id'] ?? $context['row']['id'] ?? 0 );
		$source_meta   = is_array( $context['source_meta'] ?? null ) ? $context['source_meta'] : array();

		if ( empty( $source_meta ) && ! empty( $context['row'] ) && is_array( $context['row'] ) ) {
			$row = $context['row'];
			$source_meta = array(
				'source_path'    => (string) ( $row['source_path'] ?? '' ),
				'source_title'   => (string) ( $row['source_title'] ?? '' ),
				'source_post_id' => absint( $row['source_post_id'] ?? 0 ),
			);
			if ( ! empty( $row['page_meta'] ) && is_array( $row['page_meta'] ) ) {
				$source_meta['page_meta'] = $row['page_meta'];
			} elseif ( ! empty( $row['values']['_page_meta'] ) && is_array( $row['values']['_page_meta'] ) ) {
				$source_meta['page_meta'] = $row['values']['_page_meta'];
			}
		}

		return self::build_resolver_context(
			'admin',
			is_array( $form ) ? $form : array(),
			$validated,
			$submission_id,
			$source_meta
		);
	}

	/**
	 * Flatten submission values to strings (conditions, JSON mapping, plain tokens).
	 *
	 * @param array<string, mixed>|null $context Runtime context.
	 * @return array<string, string>
	 */
	public static function extract_field_values( $context ) {
		if ( ! is_array( $context ) ) {
			return array();
		}

		if ( ! empty( $context['row']['values'] ) && is_array( $context['row']['values'] ) ) {
			return self::flatten_submission_values( $context['row']['values'] );
		}

		if ( ! empty( $context['validated']['values'] ) && is_array( $context['validated']['values'] ) ) {
			return self::flatten_submission_values( $context['validated']['values'] );
		}

		if ( ! empty( $context['fields'] ) && is_array( $context['fields'] ) ) {
			return self::flatten_submission_values( $context['fields'] );
		}

		return array();
	}

	/**
	 * Flatten a raw field value to a plain string.
	 *
	 * @param mixed $value Raw field value.
	 * @return string
	 */
	public static function flatten_field_value( $value ) {
		if ( is_array( $value ) ) {
			$parts = array();

			foreach ( $value as $part ) {
				if ( is_scalar( $part ) ) {
					$parts[] = (string) $part;
				}
			}

			return implode( ', ', $parts );
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return wp_json_encode( $value );
	}

	/**
	 * @param array<string, mixed> $context Resolver context.
	 * @return array<string, mixed>
	 */
	private static function normalize_context( $context ) {
		if ( ! is_array( $context ) ) {
			$context = array();
		}

		$validated = is_array( $context['validated'] ?? null ) ? $context['validated'] : array();
		$fields    = is_array( $context['fields'] ?? null ) ? $context['fields'] : array();

		if ( empty( $fields ) && ! empty( $validated['values'] ) && is_array( $validated['values'] ) ) {
			$fields = $validated['values'];
		}

		$submission_id = absint( $context['submission']['id'] ?? $context['submission_id'] ?? 0 );

		$source_meta = is_array( $context['source_meta'] ?? null ) ? $context['source_meta'] : array();
		$page_meta   = is_array( $context['page_meta'] ?? null ) ? $context['page_meta'] : array();
		if ( empty( $page_meta ) ) {
			$page_meta = self::extract_page_meta( $source_meta, $fields );
		}

		return array(
			'audience'      => in_array( $context['audience'] ?? '', array( 'admin', 'visitor' ), true ) ? $context['audience'] : 'admin',
			'form'          => is_array( $context['form'] ?? null ) ? $context['form'] : array(),
			'submission'    => array( 'id' => $submission_id ),
			'fields'        => $fields,
			'source_meta'   => $source_meta,
			'page_meta'     => $page_meta,
			'validated'     => $validated,
			'submission_id' => $submission_id,
		);
	}

	/**
	 * @param string $format Requested format.
	 * @return string
	 */
	private static function normalize_format( $format ) {
		$allowed = array(
			self::FORMAT_PLAIN_TEXT,
			self::FORMAT_HTML_BODY,
			self::FORMAT_URL,
			self::FORMAT_HTTP_HEADER,
			self::FORMAT_JSON,
		);

		return in_array( $format, $allowed, true ) ? $format : self::FORMAT_PLAIN_TEXT;
	}

	/**
	 * @param string               $token   Token key without braces.
	 * @param array<string, mixed> $context Normalized context.
	 * @param string               $format  Output format.
	 * @return string
	 */
	private static function resolve_token( $token, $context, $format ) {
		if ( 'all_fields' === $token ) {
			if ( self::FORMAT_HTML_BODY !== $format ) {
				return '';
			}

			return self::render_all_fields_block( $context );
		}

		if ( 0 === strpos( $token, 'field.' ) ) {
			$field_id = sanitize_key( substr( $token, 6 ) );
			if ( '' === $field_id ) {
				return '';
			}

			$item = $context['fields'][ $field_id ] ?? null;
			if ( ! is_array( $item ) ) {
				return '';
			}

			return self::format_field_item( $item, $format, $context['audience'] );
		}

		if ( 'form.title' === $token ) {
			return self::format_scalar( (string) ( $context['form']['title'] ?? '' ), $format );
		}

		if ( 'form.slug' === $token ) {
			return self::format_scalar( (string) ( $context['form']['slug'] ?? '' ), $format );
		}

		if ( 'submission.id' === $token ) {
			$id = absint( $context['submission']['id'] ?? 0 );
			return self::format_scalar( $id > 0 ? (string) $id : '', $format );
		}

		if ( 'meta.source_page' === $token ) {
			$path = (string) ( $context['source_meta']['source_path'] ?? '' );
			return self::format_scalar( $path, $format );
		}

		if ( 0 === strpos( $token, 'meta.post.' ) ) {
			$key = substr( $token, strlen( 'meta.post.' ) );
			return self::format_scalar( self::lookup_page_meta_value( $context, 'meta', $key ), $format );
		}

		if ( 0 === strpos( $token, 'acf.' ) ) {
			$key = substr( $token, strlen( 'acf.' ) );
			return self::format_scalar( self::lookup_page_meta_value( $context, 'acf', $key ), $format );
		}

		/**
		 * Filter unresolved template tokens (Pro / extensions).
		 *
		 * Return a string to use as the replacement; null/empty keeps the default empty string.
		 *
		 * @param string|null          $value   Resolved value or null.
		 * @param string               $token   Token without braces (lowercased).
		 * @param array<string, mixed> $context Normalized resolver context.
		 * @param string               $format  Output format constant.
		 */
		$filtered = apply_filters( 'sobiforms_resolve_template_token', null, $token, $context, $format );
		if ( null !== $filtered && is_scalar( $filtered ) ) {
			return self::format_scalar( (string) $filtered, $format );
		}

		return '';
	}

	/**
	 * Pull frozen page_meta snapshot from source_meta or reserved submission values key.
	 *
	 * @param array<string, mixed> $source_meta Source metadata.
	 * @param array<string, mixed> $fields      Submission field values.
	 * @return array<string, mixed>
	 */
	private static function extract_page_meta( $source_meta, $fields ) {
		if ( ! empty( $source_meta['page_meta'] ) && is_array( $source_meta['page_meta'] ) ) {
			return $source_meta['page_meta'];
		}

		if ( ! empty( $fields['_page_meta'] ) && is_array( $fields['_page_meta'] ) ) {
			return $fields['_page_meta'];
		}

		return array();
	}

	/**
	 * @param array<string, mixed> $context Normalized context.
	 * @param string               $bucket  meta|acf.
	 * @param string               $key     Field / meta key (may contain dots for nested names — not used in v1).
	 * @return string
	 */
	private static function lookup_page_meta_value( $context, $bucket, $key ) {
		$key = strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
		if ( '' === $key ) {
			return '';
		}

		$page_meta = is_array( $context['page_meta'] ?? null ) ? $context['page_meta'] : array();
		$bucket_map = is_array( $page_meta[ $bucket ] ?? null ) ? $page_meta[ $bucket ] : array();

		if ( ! array_key_exists( $key, $bucket_map ) ) {
			// Case-insensitive fallback.
			foreach ( $bucket_map as $stored_key => $stored_value ) {
				if ( strtolower( (string) $stored_key ) === $key ) {
					return self::stringify_page_meta_value( $stored_value );
				}
			}
			return '';
		}

		return self::stringify_page_meta_value( $bucket_map[ $key ] );
	}

	/**
	 * @param mixed $value Raw snapshot value.
	 * @return string
	 */
	private static function stringify_page_meta_value( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		if ( is_scalar( $value ) || null === $value ) {
			return null === $value ? '' : (string) $value;
		}

		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $part ) {
				if ( is_scalar( $part ) ) {
					$parts[] = (string) $part;
				}
			}
			if ( ! empty( $parts ) ) {
				return implode( ', ', $parts );
			}
		}

		$encoded = wp_json_encode( $value );
		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * @param array<string, mixed> $values Submission values map.
	 * @return array<string, string>
	 */
	private static function flatten_submission_values( $values ) {
		$out = array();

		foreach ( $values as $field_id => $item ) {
			$field_id = (string) $field_id;
			if ( '' === $field_id || '_' === $field_id[0] ) {
				continue;
			}
			$field_id = sanitize_key( $field_id );
			if ( '' === $field_id ) {
				continue;
			}

			if ( is_array( $item ) ) {
				if ( 'file' === ( $item['type'] ?? '' ) ) {
					$out[ $field_id ] = (string) ( $item['original_name'] ?? '' );
					continue;
				}

				if ( array_key_exists( 'value', $item ) ) {
					$out[ $field_id ] = self::flatten_field_value( $item['value'] );
					continue;
				}
			}

			$out[ $field_id ] = self::flatten_field_value( $item );
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $item     Value row from validated submission.
	 * @param string               $format   Output format.
	 * @param string               $audience admin|visitor.
	 * @return string
	 */
	private static function format_field_item( $item, $format, $audience ) {
		$type = sanitize_key( (string) ( $item['type'] ?? 'text' ) );

		if ( self::FORMAT_HTML_BODY === $format ) {
			return self::format_field_html( $item, $type, $audience );
		}

		if ( 'checkbox' === $type ) {
			$checked = ! empty( $item['value'] );
			$plain   = $checked ? __( 'Yes', 'sobi-forms' ) : __( 'No', 'sobi-forms' );
			return self::format_scalar( $plain, $format );
		}

		if ( 'file' === $type ) {
			return self::format_scalar( (string) ( $item['original_name'] ?? '' ), $format );
		}

		return self::format_scalar( self::flatten_field_value( $item['value'] ?? '' ), $format );
	}

	/**
	 * @param array<string, mixed> $item     Value row.
	 * @param string               $type     Field type.
	 * @param string               $audience admin|visitor.
	 * @return string
	 */
	private static function format_field_html( $item, $type, $audience ) {
		if ( is_array( $item['value'] ?? null ) ) {
			$html = '<ul>';
			foreach ( $item['value'] as $part ) {
				$html .= '<li>' . esc_html( (string) $part ) . '</li>';
			}
			$html .= '</ul>';
			return $html;
		}

		if ( 'file' === $type ) {
			$file_name = (string) ( $item['original_name'] ?? '' );
			$html      = esc_html( $file_name );
			if ( 'admin' === $audience && '' !== $file_name ) {
				$inbox_url = admin_url( 'admin.php?page=sobiforms-submissions' );
				$html     .= '<br /><a href="' . esc_url( $inbox_url ) . '">' . esc_html__( 'View in inbox', 'sobi-forms' ) . '</a>';
			}
			return $html;
		}

		if ( 'checkbox' === $type ) {
			return esc_html( ! empty( $item['value'] ) ? __( 'Yes', 'sobi-forms' ) : __( 'No', 'sobi-forms' ) );
		}

		if ( 'textarea' === $type ) {
			return nl2br( esc_html( (string) ( $item['value'] ?? '' ) ) );
		}

		return esc_html( (string) ( $item['value'] ?? '' ) );
	}

	/**
	 * Trusted HTML block for {{all_fields}} — field values escaped inside the loop.
	 *
	 * @param array<string, mixed> $context Normalized context.
	 * @return string
	 */
	private static function render_all_fields_block( $context ) {
		$fields   = is_array( $context['fields'] ?? null ) ? $context['fields'] : array();
		$audience = $context['audience'] ?? 'admin';

		if ( empty( $fields ) ) {
			return '';
		}

		$inner = '';

		$form = is_array( $context['form'] ?? null ) ? $context['form'] : array();

		foreach ( $fields as $field_id => $item ) {
			$field_id = (string) $field_id;
			if ( '' === $field_id || '_' === $field_id[0] || ! is_array( $item ) ) {
				continue;
			}

			$type = sanitize_key( (string) ( $item['type'] ?? 'text' ) );
			if ( Sobiforms_Form_Repository::is_layout_field( $type ) ) {
				continue;
			}

			$form_field   = Sobiforms_Form_Repository::get_field_by_id( $form, (string) $field_id );
			$label_source = is_array( $form_field ) ? $form_field : $item;
			$field_label  = Sobiforms_Form_Repository::submission_field_label( $label_source );
			$value_html   = self::format_field_item( $item, self::FORMAT_HTML_BODY, $audience );

			$inner .= '<p><strong>' . esc_html( $field_label ) . ':</strong> ' . $value_html . '</p>';
		}

		if ( '' === $inner ) {
			return '';
		}

		return '<div class="sobiforms-email-all-fields" style="margin:1em 0">' . $inner . '</div>';
	}

	/**
	 * Escape or encode a scalar token value for the target format.
	 *
	 * @param string $value  Raw scalar.
	 * @param string $format Output format.
	 * @return string
	 */
	private static function format_scalar( $value, $format ) {
		$value = (string) $value;

		switch ( $format ) {
			case self::FORMAT_HTML_BODY:
				return esc_html( $value );

			case self::FORMAT_URL:
				return rawurlencode( $value );

			case self::FORMAT_HTTP_HEADER:
				return preg_replace( '/[\r\n\x00-\x1F\x7F]/u', '', $value );

			case self::FORMAT_JSON:
			case self::FORMAT_PLAIN_TEXT:
			default:
				return wp_strip_all_tags( $value );
		}
	}
}
