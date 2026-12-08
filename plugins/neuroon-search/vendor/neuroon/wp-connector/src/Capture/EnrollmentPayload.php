<?php

namespace Neuroon\Connector\Capture;

use Neuroon\Connector\Consent\Notice;

defined( 'ABSPATH' ) || exit;

final class EnrollmentPayload {
	public const CONTRACT = 'plugin-enrollment/1';

	public static function build( EnrollmentRequest $request, string $connector_version ): array {
		$notice   = Notice::at_version( $request->locale, $request->notice_kind(), $request->notice_number );
		$rendered = $notice->rendered( $request->shop_name );
		$payload  = array(
			'contract'     => self::CONTRACT,
			'enrollmentId' => $request->enrollment_id,
			'kind'         => $request->kind,
			'email'        => $request->email,
			'lang'         => $notice->lang(),
			'notice'       => array(
				'kind'           => $notice->kind(),
				'version'        => $notice->number(),
				'templateSha256' => $notice->sha256(),
				'textSha256'     => hash( 'sha256', $rendered ),
				'text'           => $rendered,
			),
			'evidence'     => self::evidence( $request, $connector_version ),
		);
		foreach ( array( 'firstName' => $request->first_name, 'lastName' => $request->last_name ) as $key => $name ) {
			$clean = EvidenceSanitizer::text( $name, 100 );
			if ( null !== $clean ) {
				$payload[ $key ] = $clean;
			}
		}
		return $payload;
	}

	private static function evidence( EnrollmentRequest $request, string $connector_version ): array {
		list( $ip, $ip_invalid ) = EvidenceSanitizer::ip( $request->ip );
		$evidence                = array(
			'occurredAt'       => $request->occurred_at->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
			'ip'               => $ip,
			'ipInvalid'        => $ip_invalid ? true : null,
			'ipSource'         => $request->ip_source,
			'userAgent'        => EvidenceSanitizer::user_agent( $request->user_agent ),
			'pageUrl'          => EvidenceSanitizer::page_url( $request->page_url ),
			'formId'           => EvidenceSanitizer::matching( $request->form_id, EnrollmentRequest::FORM_ID, 64 ),
			'orderId'          => EvidenceSanitizer::matching( $request->order_id, EnrollmentId::PATTERN, 100 ),
			'checkoutKind'     => EvidenceSanitizer::text( $request->checkout_kind, 10 ),
			'privacyUrl'       => EvidenceSanitizer::url( $request->privacy_url, 300 ),
			'pluginVersion'    => EvidenceSanitizer::matching( $request->plugin_version, EnrollmentRequest::SEMVER, 40 ),
			'connectorVersion' => EvidenceSanitizer::matching( $connector_version, EnrollmentRequest::SEMVER, 40 ),
		);
		return array_filter(
			$evidence,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}
}
