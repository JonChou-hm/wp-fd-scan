<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Domain\ValueObjects;

use ThunayAuditTrailMonitor\Domain\Exceptions\InvalidEventTypeException;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are developer-facing and are never rendered.

/**
 * Identifies the semantic kind of an audit event (e.g. "post.updated").
 *
 * Event types follow the pattern `resource.action` and are constrained to a
 * lowercase, dotted format. The well-known values are exposed as constants so
 * callers get autocompletion and avoid typos, while the value object still
 * allows the set to grow without changing the domain.
 */
final class EventType {

	public const POST_CREATED      = 'post.created';
	public const POST_UPDATED      = 'post.updated';
	public const POST_PUBLISHED    = 'post.published';
	public const POST_DRAFTED      = 'post.drafted';
	public const POST_TRASHED      = 'post.trashed';
	public const POST_RESTORED     = 'post.restored';
	public const POST_DELETED      = 'post.deleted';
	public const POST_META_ADDED   = 'post.meta_added';
	public const POST_META_UPDATED = 'post.meta_updated';
	public const POST_META_DELETED = 'post.meta_deleted';

	public const TERM_CREATED = 'term.created';
	public const TERM_UPDATED = 'term.updated';
	public const TERM_DELETED = 'term.deleted';

	public const USER_CREATED      = 'user.created';
	public const USER_UPDATED      = 'user.updated';
	public const USER_DELETED      = 'user.deleted';
	public const USER_LOGIN        = 'user.login';
	public const USER_LOGOUT       = 'user.logout';
	public const USER_LOGIN_FAILED = 'user.login_failed';
	public const USER_ROLE_CHANGED = 'user.role_changed';

	public const ROLE_CREATED = 'role.created';
	public const ROLE_UPDATED = 'role.updated';
	public const ROLE_DELETED = 'role.deleted';

	public const PLUGIN_ACTIVATED   = 'plugin.activated';
	public const PLUGIN_DEACTIVATED = 'plugin.deactivated';
	public const PLUGIN_INSTALLED   = 'plugin.installed';
	public const PLUGIN_UPDATED     = 'plugin.updated';
	public const PLUGIN_DELETED     = 'plugin.deleted';

	public const THEME_ACTIVATED = 'theme.activated';
	public const THEME_INSTALLED = 'theme.installed';
	public const THEME_UPDATED   = 'theme.updated';

	public const SYSTEM_CORE_UPDATED = 'system.core_updated';

	public const SYSTEM_POST_TYPE_REGISTERED   = 'system.post_type_registered';
	public const SYSTEM_POST_TYPE_UNREGISTERED = 'system.post_type_unregistered';
	public const SYSTEM_TAXONOMY_REGISTERED    = 'system.taxonomy_registered';
	public const SYSTEM_TAXONOMY_UNREGISTERED  = 'system.taxonomy_unregistered';

	private function __construct( private readonly string $value ) {
	}

	public static function fromString( string $value ): self {
		if ( preg_match( '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $value ) !== 1 ) {
			throw new InvalidEventTypeException(
				sprintf( 'Invalid event type "%s". Expected format "resource.action".', $value )
			);
		}

		return new self( $value );
	}

	public function value(): string {
		return $this->value;
	}

	public function equals( self $other ): bool {
		return $this->value === $other->value;
	}

	public function __toString(): string {
		return $this->value;
	}
}
