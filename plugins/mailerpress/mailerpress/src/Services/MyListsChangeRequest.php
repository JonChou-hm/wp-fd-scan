<?php

declare(strict_types=1);

namespace MailerPress\Services;

\defined('ABSPATH') || exit;

use MailerPress\Core\Enums\Tables;
use MailerPress\Models\Contacts;

/**
 * Holds the changes a public "My Lists" signup asks for an existing contact
 * until the owner of the address confirms them from the email it receives.
 */
final class MyListsChangeRequest
{
    public const QUERY_ARG = 'mp_request';

    private const TTL = 2 * DAY_IN_SECONDS;
    private const REQUEST_PREFIX = 'mailerpress_my_lists_request_';
    private const THROTTLE_PREFIX = 'mailerpress_my_lists_request_sent_';
	private const CONFIRMED_PREFIX = 'mailerpress_my_lists_request_done_';

	// Bound the size of a review page while always accepting the latest proposal.
	private const MAX_CHOICES = 20;

	public static function request( object $contact, string $firstName, string $lastName, array $listIds, array $tags = [], array $fields = [], string $lang = '' ): void
    {
        $contactId = (int) $contact->contact_id;
		if ( $contactId <= 0 || empty( $contact->access_token ) ) {
            return;
        }

		sort( $listIds, SORT_NUMERIC );
		sort( $tags, SORT_NUMERIC );
		ksort( $fields );
		$request = [
			'contact_id' => $contactId,
			'first_name' => $firstName,
			'last_name' => $lastName,
			'lists' => $listIds,
			'tags' => $tags,
			'custom_fields' => $fields,
			'lang' => $lang,
		];
		global $wpdb;
		$lock = self::lockName( $contactId );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return;
		}
		try {
			$throttle = self::THROTTLE_PREFIX . $contactId;
			$token = get_transient( $throttle );
			$choices = is_string( $token ) ? self::choices( $contact, $token ) : [];
			$sendEmail = ! $choices;
			if ( $sendEmail ) {
				$token = bin2hex( random_bytes( 32 ) );
			}
			$id = hash( 'sha256', serialize( $request ) );
			if ( isset( $choices[$id] ) ) {
				return;
			}
			if ( count( $choices ) >= self::MAX_CHOICES ) {
				// Keep the proposal described in the original email.
				unset( $choices[array_keys( $choices )[1]] );
			}
			$choices[$id] = $request;
            set_transient(self::REQUEST_PREFIX . hash('sha256', $token), [
                'contact_id' => $contactId,
				'choices' => $choices,
            ], self::TTL);
			if ( ! $sendEmail ) {
				return;
			}
			// One email per open request: later requests join it until it expires or is confirmed.
			set_transient( $throttle, $token, self::TTL );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}

        $link = home_url(
            \sprintf(
                '?mailpress-pages=mailerpress&action=confirm&cid=%s&%s=%s',
                rawurlencode((string) $contact->access_token),
                self::QUERY_ARG,
                $token
            )
        );

		do_action( 'mailerpress_my_lists_change_requested', $contactId, $link, self::describe( $request, 'subscribed' === $contact->subscription_status ) );
    }

	private static function lockName( int $contactId ): string
    {
		global $wpdb;
		return 'mailerpress_consent_' . md5( $wpdb->options . $contactId );
	}

	public static function choices( object $contact, string $token ): array
	{
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return [];
		}
		$request = get_transient( self::REQUEST_PREFIX . hash( 'sha256', $token ) );
		if ( ! is_array( $request ) || (int) $request['contact_id'] !== (int) $contact->contact_id ) {
			return [];
		}

		return $request['choices'] ?? [];
	}

	/** Whether this link was already used, so reopening it shows a success page. */
	public static function isConfirmed( object $contact, string $token ): bool
	{
		return preg_match( '/^[a-f0-9]{64}$/D', $token )
			&& (int) $contact->contact_id === (int) get_transient( self::CONFIRMED_PREFIX . hash( 'sha256', $token ) );
	}

	public static function describe( array $request, bool $subscribed = false ): string
	{
		global $wpdb;
		$details = $subscribed ? [] : [ __( 'Subscribe to newsletters', 'mailerpress' ) ];
		foreach ( [ 'first_name' => __( 'First name', 'mailerpress' ), 'last_name' => __( 'Last name', 'mailerpress' ) ] as $key => $label ) {
			if ( '' !== $request[$key] ) {
				$details[] = $label . ': ' . $request[$key];
			}
		}
		foreach ( [ 'lists' => [ Tables::MAILERPRESS_LIST, 'list_id' ], 'tags' => [ Tables::MAILERPRESS_TAGS, 'tag_id' ] ] as $key => [$table, $column] ) {
			$ids = $request[$key] ?? [];
			if ( $ids ) {
				$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				$names = $wpdb->get_col( $wpdb->prepare( 'SELECT name FROM ' . Tables::get( $table ) . " WHERE {$column} IN ({$placeholders})", ...$ids ) );
				$details[] = ('lists' === $key ? __( 'Lists', 'mailerpress' ) : __( 'Tags', 'mailerpress' )) . ': ' . implode( ', ', $names );
			}
		}
		foreach ( $request['custom_fields'] ?? [] as $key => $value ) {
			$details[] = $key . ': ' . (is_scalar( $value ) ? (string) $value : wp_json_encode( $value ));
		}
		if ( ! empty( $request['lang'] ) ) {
			$details[] = __( 'Language', 'mailerpress' ) . ': ' . $request['lang'];
		}
		return implode( "\n", $details );
	}

	public static function confirm( object $contact, string $token, string $choice ): bool
	{
		global $wpdb;
		$lock = self::lockName( (int) $contact->contact_id );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
            return false;
        }
		try {
			$request = self::choices( $contact, $token )[$choice] ?? null;
			if ( ! $request || ! self::apply( (int) $contact->contact_id, (string) $contact->subscription_status, $request ) ) {
				return false;
			}
			if ( ! empty( $request['tags'] ) || ! empty( $request['custom_fields'] ) || ! empty( $request['lang'] ) ) {
				(new ContactUpsertService())->applyConfirmedFormFields( (int) $contact->contact_id, $request );
			}
			set_transient( self::CONFIRMED_PREFIX . hash( 'sha256', $token ), (int) $contact->contact_id, self::TTL );
			return delete_transient( self::REQUEST_PREFIX . hash( 'sha256', $token ) );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }

	private static function apply( int $contactId, string $previousStatus, array $request ): bool
    {
        global $wpdb;

        $contactTable = Tables::get(Tables::MAILERPRESS_CONTACT);
        $updateData = [];
        foreach (['first_name', 'last_name'] as $field) {
            $value = sanitize_text_field((string) ($request[$field] ?? ''));
            if ('' !== $value) {
                $updateData[$field] = $value;
            }
        }
        if (!empty($updateData)) {
            $updateData['updated_at'] = current_time('mysql');
			if ( false === $wpdb->update( $contactTable, $updateData, [ 'contact_id' => $contactId ], null, [ '%d' ] ) ) {
				return false;
			}
        }

		if ( 'subscribed' !== $previousStatus && ! (new Contacts())->subscribe( (string) $contactId ) ) {
			return false;
        }

		// Same helper as the other signup paths, so `mailerpress_contact_list_added`
		// fires and "List Added" automations and webhooks run.
		$added = (new ContactUpsertService())->addConfirmedLists( $contactId, (array) ($request['lists'] ?? []) );
		// Kept for third parties hooked to the former My Lists flow.
		foreach ( $added as $listId ) {
			do_action( 'mailerpress_user_subscribed_to_list', $contactId, $listId );
		}
		if ( $added ) {
			do_action( 'mailerpress_visitor_subscribed', $contactId, $added );
		}
		return true;
    }
}
