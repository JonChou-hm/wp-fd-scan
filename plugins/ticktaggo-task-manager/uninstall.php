<?php
/** User task data is intentionally retained on plugin removal. See readme.txt. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// Delete tasks through the user interface or WordPress privacy erasure before removal.
// Do not remove unrelated user data or silently destroy backups on uninstall.
