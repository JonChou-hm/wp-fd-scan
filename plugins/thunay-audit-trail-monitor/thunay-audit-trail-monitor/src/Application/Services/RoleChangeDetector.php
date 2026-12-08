<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Application\Services;

/**
 * Compares two snapshots of the WordPress roles option and reports the roles
 * that were created, updated or deleted.
 *
 * WordPress persists role definitions in the `{prefix}user_roles` option, so a
 * single option update can contain several changes (e.g. a role being renamed
 * and two capabilities being granted). This service keeps that comparison free
 * of WordPress calls so it can be unit tested in isolation.
 */
final class RoleChangeDetector {

	public const ACTION_CREATED = 'created';

	public const ACTION_UPDATED = 'updated';

	public const ACTION_DELETED = 'deleted';

	/**
	 * @param array<string, mixed> $oldRoles
	 * @param array<string, mixed> $newRoles
	 *
	 * @return list<array{action: string, slug: string, name: string, capabilities: array<string, bool>, before: array<string, mixed>, after: array<string, mixed>}>
	 */
	public function detect( array $oldRoles, array $newRoles ): array {
		$changes = array();

		foreach ( $newRoles as $slug => $role ) {
			$slug    = (string) $slug;
			$newRole = $this->normalizeRole( $role );

			if ( ! array_key_exists( $slug, $oldRoles ) ) {
				$changes[] = array(
					'action'       => self::ACTION_CREATED,
					'slug'         => $slug,
					'name'         => $newRole['name'],
					'capabilities' => $newRole['capabilities'],
					'before'       => array(),
					'after'        => array(),
				);
				continue;
			}

			$oldRole = $this->normalizeRole( $oldRoles[ $slug ] );
			$diff    = $this->diff( $oldRole, $newRole );

			if ( $diff['before'] === array() && $diff['after'] === array() ) {
				continue;
			}

			$changes[] = array(
				'action'       => self::ACTION_UPDATED,
				'slug'         => $slug,
				'name'         => $newRole['name'],
				'capabilities' => $newRole['capabilities'],
				'before'       => $diff['before'],
				'after'        => $diff['after'],
			);
		}

		foreach ( $oldRoles as $slug => $role ) {
			$slug = (string) $slug;

			if ( array_key_exists( $slug, $newRoles ) ) {
				continue;
			}

			$oldRole   = $this->normalizeRole( $role );
			$changes[] = array(
				'action'       => self::ACTION_DELETED,
				'slug'         => $slug,
				'name'         => $oldRole['name'],
				'capabilities' => $oldRole['capabilities'],
				'before'       => array(),
				'after'        => array(),
			);
		}

		return $changes;
	}

	/**
	 * @param mixed $role
	 *
	 * @return array{name: string, capabilities: array<string, bool>}
	 */
	private function normalizeRole( $role ): array {
		if ( ! is_array( $role ) ) {
			return array(
				'name'         => '',
				'capabilities' => array(),
			);
		}

		$name         = isset( $role['name'] ) && is_string( $role['name'] ) ? $role['name'] : '';
		$capabilities = array();

		if ( isset( $role['capabilities'] ) && is_array( $role['capabilities'] ) ) {
			foreach ( $role['capabilities'] as $capability => $grant ) {
				$capabilities[ (string) $capability ] = (bool) $grant;
			}
		}

		return array(
			'name'         => $name,
			'capabilities' => $capabilities,
		);
	}

	/**
	 * @param array{name: string, capabilities: array<string, bool>} $oldRole
	 * @param array{name: string, capabilities: array<string, bool>} $newRole
	 *
	 * @return array{before: array<string, mixed>, after: array<string, mixed>}
	 */
	private function diff( array $oldRole, array $newRole ): array {
		$before = array();
		$after  = array();

		if ( $oldRole['name'] !== $newRole['name'] ) {
			$before['name'] = $oldRole['name'];
			$after['name']  = $newRole['name'];
		}

		$capabilities = array_unique(
			array_merge(
				array_keys( $oldRole['capabilities'] ),
				array_keys( $newRole['capabilities'] )
			)
		);

		foreach ( $capabilities as $capability ) {
			$oldValue = $oldRole['capabilities'][ $capability ] ?? null;
			$newValue = $newRole['capabilities'][ $capability ] ?? null;

			if ( $oldValue === $newValue ) {
				continue;
			}

			$field            = 'capability:' . $capability;
			$before[ $field ] = $oldValue;
			$after[ $field ]  = $newValue;
		}

		return array(
			'before' => $before,
			'after'  => $after,
		);
	}
}
