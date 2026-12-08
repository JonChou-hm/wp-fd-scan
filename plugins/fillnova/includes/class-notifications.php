<?php
/**
 * Email notifications + merge tags.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Notifications
 */
class Fillnova_Notifications {

	/**
	 * Send admin + user notifications.
	 *
	 * @param array $form     Form.
	 * @param array $values   Values.
	 * @param int   $entry_id Entry ID.
	 */
	public static function send( $form, $values, $entry_id ) {
		$s         = $form['settings'];
		$from_name = fillnova_get_setting( 'from_name', get_bloginfo( 'name' ) );
		$from_mail = fillnova_get_setting( 'from_email', '' );
		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $from_mail && is_email( $from_mail ) ) {
			$headers[] = 'From: ' . wp_specialchars_decode( $from_name ) . ' <' . $from_mail . '>';
		}

		if ( ! empty( $s['admin_notify'] ) ) {
			$to = $s['admin_to'] ? $s['admin_to'] : fillnova_get_setting( 'admin_email', get_option( 'admin_email' ) );
			$h  = $headers;
			if ( ! empty( $s['reply_to_field'] ) && ! empty( $values[ $s['reply_to_field'] ] ) && is_email( $values[ $s['reply_to_field'] ] ) ) {
				$h[] = 'Reply-To: ' . $values[ $s['reply_to_field'] ];
			}
			$subject = self::merge_tags( $s['admin_subject'], $form, $values, $entry_id, true );
			$body    = self::wrap( self::merge_tags( $s['admin_message'], $form, $values, $entry_id ), $form, $entry_id, true );
			wp_mail( $to, wp_strip_all_tags( $subject ), $body, apply_filters( 'fillnova_admin_email_headers', $h, $form, $values ) );
		}

		if ( ! empty( $s['user_notify'] ) && ! empty( $s['user_email_field'] ) && ! empty( $values[ $s['user_email_field'] ] ) && is_email( $values[ $s['user_email_field'] ] ) ) {
			$subject = self::merge_tags( $s['user_subject'], $form, $values, $entry_id, true );
			$body    = self::wrap( self::merge_tags( $s['user_message'], $form, $values, $entry_id ), $form, $entry_id, false );
			wp_mail( $values[ $s['user_email_field'] ], wp_strip_all_tags( $subject ), $body, $headers );
		}
	}

	/**
	 * Wrap message in a clean HTML email template.
	 *
	 * @param string $content  Content (may contain HTML).
	 * @param array  $form     Form.
	 * @param int    $entry_id Entry ID.
	 * @param bool   $admin    Admin email.
	 * @return string
	 */
	protected static function wrap( $content, $form, $entry_id, $admin ) {
		$color = esc_attr( $form['settings']['primary_color'] );
		$link  = '';
		if ( $admin && $entry_id ) {
			$url  = admin_url( 'admin.php?page=fillnova-entries&entry=' . $entry_id );
			$link = '<p style="margin:24px 0 0"><a href="' . esc_url( $url ) . '" style="background:' . $color . ';color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;display:inline-block">' . esc_html__( 'View entry', 'fillnova' ) . '</a></p>';
		}
		$html = '<div style="background:#F5F3EE;padding:32px 12px;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
			. '<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #E4E0D6">'
			. '<div style="height:6px;background:' . $color . '"></div>'
			. '<div style="padding:28px 32px;color:#0B1020;font-size:15px;line-height:1.6">'
			. '<h2 style="margin:0 0 16px;font-size:18px">' . esc_html( $form['title'] ) . '</h2>'
			. ( false !== strpos( $content, '<table' ) ? self::autop_outside_tables( $content ) : wpautop( $content ) ) . $link
			. '</div></div>'
			. '<p style="text-align:center;color:#4A5170;font-size:12px;margin-top:16px">' . esc_html( get_bloginfo( 'name' ) ) . '</p>'
			. '</div>';
		return apply_filters( 'fillnova_email_html', $html, $content, $form, $entry_id );
	}

	/**
	 * Apply wpautop to text but leave tables untouched.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function autop_outside_tables( $content ) {
		$parts = preg_split( '/(<table.*?<\/table>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( $parts as $p ) {
			$out .= 0 === strpos( $p, '<table' ) ? $p : wpautop( $p );
		}
		return $out;
	}

	/**
	 * Replace merge tags.
	 *
	 * @param string $text     Text.
	 * @param array  $form     Form.
	 * @param array  $values   Values.
	 * @param int    $entry_id Entry ID.
	 * @param bool   $plain    Plain output (no HTML).
	 * @return string
	 */
	public static function merge_tags( $text, $form, $values, $entry_id = 0, $plain = false ) {
		$fields = Fillnova_Fields::index( $form['fields'] );
		$map    = array(
			'{form_title}' => $form['title'],
			'{form_id}'    => (string) $form['id'],
			'{entry_id}'   => (string) $entry_id,
			'{site_name}'  => get_bloginfo( 'name' ),
			'{site_url}'   => home_url(),
			'{date}'       => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
			'{ip}'         => fillnova_client_ip(),
		);
		if ( false !== strpos( $text, '{all_fields}' ) ) {
			$map['{all_fields}'] = $plain ? self::all_fields_plain( $form, $values ) : self::all_fields_html( $form, $values );
		}
		$text = strtr( (string) $text, $map );

		$text = preg_replace_callback(
			'/\{field:([a-z0-9_]+)\}/',
			function ( $m ) use ( $fields, $values, $plain ) {
				if ( ! isset( $values[ $m[1] ] ) ) {
					return '';
				}
				$f = isset( $fields[ $m[1] ] ) ? $fields[ $m[1] ] : array( 'type' => 'text' );
				$v = self::format_value( $f, $values[ $m[1] ] );
				return $plain ? $v : esc_html( $v );
			},
			$text
		);

		return (string) apply_filters( 'fillnova_merge_tags', $text, $form, $values, $entry_id, $plain );
	}

	/**
	 * Human readable value.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function format_value( $field, $value ) {
		$custom = apply_filters( 'fillnova_format_value', null, $field, $value );
		if ( null !== $custom ) {
			return (string) $custom;
		}
		if ( in_array( $field['type'], array( 'name', 'address' ), true ) && is_array( $value ) ) {
			$sep = 'name' === $field['type'] ? ' ' : ', ';
			return implode( $sep, array_filter( array_map( 'strval', $value ) ) );
		}
		if ( 'rating' === $field['type'] && '' !== (string) $value ) {
			$stars = ! empty( $field['stars'] ) ? (int) $field['stars'] : 5;
			return $value . ' / ' . $stars;
		}
		return fillnova_value_to_string( $value );
	}

	/**
	 * Fields list as HTML table.
	 *
	 * @param array $form   Form.
	 * @param array $values Values.
	 * @return string
	 */
	public static function all_fields_html( $form, $values ) {
		$rows = '';
		foreach ( $form['fields'] as $f ) {
			if ( ! array_key_exists( $f['id'], $values ) || 'hidden' === $f['type'] && '' === (string) $values[ $f['id'] ] ) {
				continue;
			}
			$v = self::format_value( $f, $values[ $f['id'] ] );
			if ( 'file' === $f['type'] && is_array( $values[ $f['id'] ] ) ) {
				$links = array();
				foreach ( $values[ $f['id'] ] as $url ) {
					$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( basename( $url ) ) . '</a>';
				}
				$v_html = implode( '<br>', $links );
			} else {
				$v_html = nl2br( esc_html( '' !== $v ? $v : '—' ) );
			}
			$rows .= '<tr><td style="padding:10px 0;border-bottom:1px solid #EFECE4;vertical-align:top"><strong style="display:block;color:#4A5170;font-size:12px;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">' . esc_html( isset( $f['label'] ) ? $f['label'] : $f['id'] ) . '</strong>' . $v_html . '</td></tr>';
		}
		return '<table role="presentation" style="width:100%;border-collapse:collapse">' . $rows . '</table>';
	}

	/**
	 * Fields list as plain text.
	 *
	 * @param array $form   Form.
	 * @param array $values Values.
	 * @return string
	 */
	public static function all_fields_plain( $form, $values ) {
		$lines = array();
		foreach ( $form['fields'] as $f ) {
			if ( array_key_exists( $f['id'], $values ) ) {
				$lines[] = ( isset( $f['label'] ) ? $f['label'] : $f['id'] ) . ': ' . self::format_value( $f, $values[ $f['id'] ] );
			}
		}
		return implode( "\n", $lines );
	}
}
