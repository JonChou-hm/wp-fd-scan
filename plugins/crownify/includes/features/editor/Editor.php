<?php

namespace DaftPlug\Rankify\Features;

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/classes/PostMeta.php';
require_once __DIR__ . '/classes/MetaBox.php';
require_once __DIR__ . '/classes/TermMeta.php';
require_once __DIR__ . '/classes/AdminColumns.php';

/**
 * The editing surface for per-object overrides.
 *
 * Resolver has always read `_rankify_*` meta; this is the half that writes it.
 * Everything here runs in wp-admin only — the front end never needs it.
 */
class Editor
{
  public function __construct()
  {
    // register_post_meta has to run on init, and this constructor is already
    // on init:10, so calling it directly is correct — adding an init callback
    // here would never fire.
    Editor\PostMeta::register();

    if (is_admin()) {
      new Editor\MetaBox();
      new Editor\TermMeta();
      new Editor\AdminColumns();
    }
  }
}
