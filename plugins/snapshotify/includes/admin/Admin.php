<?php

namespace DaftPlug\Snapshotify;

require_once __DIR__ . '/classes/Settings.php';
require_once __DIR__ . '/classes/SiteHealth.php';
require_once __DIR__ . '/classes/UI.php';
require_once __DIR__ . '/classes/Notices.php';
require_once __DIR__ . '/classes/DashboardWidget.php';
require_once __DIR__ . '/classes/AdminBar.php';

if (!defined('ABSPATH')) {
  exit();
}

class Admin
{
  public function __construct()
  {
    new Admin\Settings();
    new Admin\SiteHealth();
    new Admin\UI();
    new Admin\Notices();
    new Admin\DashboardWidget();
    new Admin\AdminBar();
  }
}