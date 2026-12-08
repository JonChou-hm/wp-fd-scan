<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the admin notification and (optional) user confirmation emails
 * after a valid submission.
 */
class PetalForms_Mailer {

	public static function send_notification( $form, $entry_data ) {
		$settings = $form['settings'] ?? array();
		$to       = ! empty( $settings['notify_email'] ) ? $settings['notify_email'] : get_option( 'admin_email' );
		$subject  = self::replace_tags( $settings['notify_subject'] ?? sprintf( __( 'New submission: %s', 'petal-forms' ), $form['title'] ), $form, $entry_data );
		$body     = self::build_entry_table( $form, $entry_data );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		wp_mail( $to, $subject, $body, $headers );

		if ( ! empty( $settings['confirmation_enabled'] ) && ! empty( $settings['confirmation_email_field'] ) ) {
			$field_key = $settings['confirmation_email_field'];
			$user_email = $entry_data[ $field_key ] ?? '';
			if ( is_email( $user_email ) ) {
				$conf_subject = self::replace_tags( $settings['confirmation_subject'] ?? __( 'Thanks for your submission', 'petal-forms' ), $form, $entry_data );
				$conf_message = self::replace_tags( $settings['confirmation_message'] ?? __( 'Thanks — we received your submission and will be in touch soon.', 'petal-forms' ), $form, $entry_data );
				wp_mail( $user_email, $conf_subject, wpautop( $conf_message ), $headers );
			}
		}
	}

	protected static function replace_tags( $text, $form, $entry_data ) {
		$text = str_replace( '{form_title}', $form['title'], $text );
		foreach ( $entry_data as $key => $value ) {
			$flat = is_array( $value ) ? implode( ', ', $value ) : $value;
			$text = str_replace( '{field:' . $key . '}', $flat, $text );
		}
		return $text;
	}

	protected static function build_entry_table( $form, $entry_data ) {
		$field_labels = array();
		foreach ( $form['fields'] as $field ) {
			$field_labels[ $field['id'] ] = $field['label'];
		}

		$rows = '';
		foreach ( $entry_data as $key => $value ) {
			$label = $field_labels[ $key ] ?? $key;
			$flat  = is_array( $value ) ? implode( ', ', $value ) : $value;
			$rows .= sprintf(
				'<tr><td style="padding:6px 10px;border:1px solid #e2e2e2;font-weight:600;">%s</td><td style="padding:6px 10px;border:1px solid #e2e2e2;">%s</td></tr>',
				esc_html( $label ),
				nl2br( esc_html( $flat ) )
			);
		}

		return sprintf(
			'<p>%s</p><table style="border-collapse:collapse;width:100%%;max-width:600px;">%s</table>',
			sprintf( esc_html__( 'New submission for "%s":', 'petal-forms' ), esc_html( $form['title'] ) ),
			$rows
		);
	}
}
