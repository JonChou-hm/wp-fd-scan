<?php

namespace DaftPlug\Snapshotify\Features;

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/classes/Extractor.php';
require_once __DIR__ . '/classes/SQLImporter.php';
require_once __DIR__ . '/classes/Migrator.php';
require_once __DIR__ . '/classes/Restorer.php';
require_once __DIR__ . '/classes/Handler.php';

class Restore
{
  public function __construct()
  {
    new Restore\Handler();
  }
}
