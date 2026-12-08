<?php
namespace GrowthAIWPGallery\Frontend;

defined('ABSPATH') || exit;

final class Frontend {
    public function __construct() {
        new Asset_Loader();
        new Shortcodes();
        // Public render endpoint documented in readme == Security ==. REST
        // requests run with is_admin() === false, so this is the right home.
        new Rest_Endpoint();
    }
}
