<?php
/**
 * Token persistence.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage hashed token records with serialized mutations.
 */
final class NWAB_Token_Store {

	/**
	 * Return stored token records indexed by identifier.
	 *
	 * @return array Requested records or metadata.
	 */
	public function all(): array {
		$tokens = get_option( 'nwab_tokens', array() );
		return is_array( $tokens ) ? $tokens : array();
	}

	/**
	 * Find a stored token by identifier.
	 *
	 * @param string $id Token identifier or HTML control identifier.
	 *
	 * @return array|null Matching record, or null when absent.
	 */
	public function find( string $id ): ?array {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * Derive the active, expired or revoked state.
	 *
	 * @param array $token Authenticated or stored token metadata.
	 *
	 * @return string One of active, expired, or revoked.
	 */
	public function status( array $token ): string {
		if ( null !== $token['revoked_at'] ) {
			return 'revoked';
		}
		if ( null !== $token['expires_at'] && strtotime( $token['expires_at'] ) <= time() ) {
			return 'expired';
		}
		return 'active';
	}

	/**
	 * Serialize token changes, including throttled usage updates.
	 *
	 * @param callable $callback Mutation callback receiving records by reference.
	 *
	 * @return mixed Result preserving the caller contract.
	 */
	private function mutate( callable $callback ) {
		global $wpdb;
		$lock = 'nwab_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 48 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped mutex for the plugin's token option.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 2 ) );
		if ( '1' !== (string) $acquired ) {
			return new WP_Error( 'nwab_busy', __( 'Token storage is busy. Please try again.', 'neutrope-agent-bridge' ) );
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'nwab_tokens', 'options' );
			$tokens = $this->all();
			$result = $callback( $tokens );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $tokens !== $this->all() && ! update_option( 'nwab_tokens', $tokens, false ) ) {
				return new WP_Error( 'nwab_storage_failed', __( 'Unable to save tokens.', 'neutrope-agent-bridge' ) );
			}
			return $result;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this connection's plugin mutex.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Issue or regenerate a token and return its encrypted display envelope.
	 *
	 * @param string $label Administrator-supplied label.
	 * @param int    $days Expiry in days, or zero for no expiry.
	 * @param string $id Token identifier or HTML control identifier.
	 *
	 * @return array|WP_Error Encrypted display envelope, or a safe error.
	 */
	public function issue( string $label, int $days, string $id = '', array $scopes = array() ) {
		$label = NWAB_Sanitizer::truncate( NWAB_Sanitizer::redact( $label ), 100 );
		if ( '' === trim( $label ) || ! in_array( $days, array( 0, 30, 90, 365 ), true ) ) {
			return new WP_Error( 'nwab_invalid_token_input', __( 'Enter a label and select a valid expiry.', 'neutrope-agent-bridge' ) );
		}
		return $this->mutate(
			function ( array &$tokens ) use ( $label, $days, $id, $scopes ) {
				if ( '' !== $id && ! isset( $tokens[ $id ] ) ) {
					return new WP_Error( 'nwab_token_missing', __( 'Token not found.', 'neutrope-agent-bridge' ) );
				}
				$active = 0;
				foreach ( $tokens as $key => $token ) {
					if ( $key !== $id && 'active' === $this->status( $token ) ) {
						++$active;
					}
				}
				if ( 10 <= $active ) {
					return new WP_Error( 'nwab_token_limit', __( 'A maximum of 10 active tokens is allowed.', 'neutrope-agent-bridge' ) );
				}
				if ( '' === $id ) {
					do {
						$id = substr( bin2hex( random_bytes( 6 ) ), 0, 12 );
					} while ( isset( $tokens[ $id ] ) );
				}
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Represent 32 random secret bytes as URL-safe text; no code obfuscation.
				$secret  = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
				$display = NWAB_Sanitizer::encrypt_token( 'nwab_' . $id . '_' . $secret );
				if ( is_wp_error( $display ) ) {
					return $display;
				}
				$previous      = $tokens[ $id ] ?? null;
				$tokens[ $id ] = array(
					'id'           => $id,
					'label'        => $previous['label'] ?? $label,
					'secret_hash'  => hash( 'sha256', $secret ),
					'created_at'   => $previous['created_at'] ?? gmdate( 'Y-m-d\TH:i:s\Z' ),
					'created_by'   => $previous['created_by'] ?? get_current_user_id(),
					'scopes' => $previous['scopes'] ?? ( $previous ? array() : array_values( array_intersect( $scopes, array( 'pages:create', 'pages:publish' ) ) ) ),
					'expires_at'   => 0 === $days ? null : gmdate( 'Y-m-d\TH:i:s\Z', time() + $days * DAY_IN_SECONDS ),
					'last_used_at' => null,
					'revoked_at'   => null,
				);
				return $display;
			}
		);
	}

	/**
	 * Mark a token revoked under the storage mutex.
	 *
	 * @param string $id Token identifier or HTML control identifier.
	 *
	 * @return true|WP_Error True on success, otherwise a safe error.
	 */
	public function revoke( string $id ) {
		return $this->mutate(
			function ( array &$tokens ) use ( $id ) {
				if ( ! isset( $tokens[ $id ] ) ) {
					return new WP_Error( 'nwab_token_missing', __( 'Token not found.', 'neutrope-agent-bridge' ) );
				}
				$tokens[ $id ]['revoked_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
				return true;
			}
		);
	}

	/**
	 * Delete a revoked token under the storage mutex.
	 *
	 * @param string $id Token identifier or HTML control identifier.
	 *
	 * @return true|WP_Error True on success, otherwise a safe error.
	 */
	public function delete( string $id ) {
		return $this->mutate(
			function ( array &$tokens ) use ( $id ) {
				if ( ! isset( $tokens[ $id ] ) || null === $tokens[ $id ]['revoked_at'] ) {
					return new WP_Error( 'nwab_revoke_first', __( 'Only revoked tokens can be deleted.', 'neutrope-agent-bridge' ) );
				}
				unset( $tokens[ $id ] );
				return true;
			}
		);
	}

	/**
	 * Throttle last-used updates to matching active tokens.
	 *
	 * @param array $authenticated Token record verified by authentication.
	 *
	 * @return void No return value.
	 */
	public function touch( array $authenticated ): void {
		if ( null !== $authenticated['last_used_at'] && time() - strtotime( $authenticated['last_used_at'] ) < 5 * MINUTE_IN_SECONDS ) {
			return;
		}
		$this->mutate(
			function ( array &$tokens ) use ( $authenticated ) {
				$id = $authenticated['id'];
				if ( isset( $tokens[ $id ] ) && hash_equals( $tokens[ $id ]['secret_hash'], $authenticated['secret_hash'] ) && 'active' === $this->status( $tokens[ $id ] ) && ( null === $tokens[ $id ]['last_used_at'] || time() - strtotime( $tokens[ $id ]['last_used_at'] ) >= 5 * MINUTE_IN_SECONDS ) ) {
					$tokens[ $id ]['last_used_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
				}
				return true;
			}
		);
	}
}
