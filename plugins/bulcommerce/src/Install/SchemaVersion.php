<?php
/**
 * Which version of its own tables the plugin expects, and whether they are already there.
 *
 * Two lines that every single request runs, kept apart from the upgrade itself. The check used to be
 * the first thing Schema did, which meant reading all 26 KB of the upgrade code - every table, every
 * migration, the prefix move - on each request only to learn that there was nothing to do. This file
 * is what gets read instead; Schema is read on the one request after an update, when there is.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Install;

final class SchemaVersion {

	/** The tables version this build of the plugin expects. Raised whenever the schema changes. */
	public const DB_VERSION = '7';

	/** Where the tables version the site actually has is written. */
	public const OPTION = 'bulcom_db_version';

	/** The move from the first version's table prefix, which a site can still be waiting for. */
	public const MIGRATION_OPTION = 'bulcom_prefix_migration';

	/** Whether the site's tables are the ones this build expects, with nothing left to migrate. */
	public static function current(): bool {
		return self::DB_VERSION === get_option( self::OPTION ) && 'done' === get_option( self::MIGRATION_OPTION );
	}
}
