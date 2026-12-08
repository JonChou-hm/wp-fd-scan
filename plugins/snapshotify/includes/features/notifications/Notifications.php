<?php

namespace DaftPlug\Snapshotify\Features;

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/classes/EmailNotifications.php';

class Notifications
{
  public function __construct()
  {
    new Notifications\EmailNotifications();
  }
}
