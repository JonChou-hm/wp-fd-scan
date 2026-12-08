<?php

namespace DaftPlug\Snapshotify;

require_once __DIR__ . '/backup/Backup.php';
require_once __DIR__ . '/restore/Restore.php';
require_once __DIR__ . '/notifications/Notifications.php';

if (!defined('ABSPATH')) {
  exit();
}

class Features
{
  public function __construct()
  {
    new Features\Backup();
    new Features\Restore();
    // Listens to the backup/restore lifecycle actions, so it loads after both.
    new Features\Notifications();
  }
}
