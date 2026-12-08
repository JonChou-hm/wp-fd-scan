<?php
/**
 * Shared Helper Utilities
 *
 * This class is the single public API surface used throughout the plugin.
 * All method implementations live in trait files under includes/helpers/
 * so each concern is isolated and independently readable.
 *
 * Trait layout:
 *  trait-helper-core.php       — URL helpers, logging, badge settings, tone config, API key resolution, text cleanup
 *  trait-helper-api.php        — Chat completion calls (OpenAI, Google, Anthropic)
 *  trait-helper-image.php      — Image generation (OpenAI gpt-image, Google Gemini) + uploads save
 *  trait-helper-content.php    — ai generate: description, short_description, brands, tags
 *  trait-helper-product.php    — Product CRUD: create, publish, update, delete, search, draft
 *  trait-helper-order.php      — Order status updates and coupon creation
 *  trait-helper-connector.php  — AI connector + model detection/resolution
 *  trait-helper-diagnostics.php — "Test connection" probes and provider error explanations
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @since 1.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/helpers/trait-helper-core.php';
require_once __DIR__ . '/helpers/trait-helper-api.php';
require_once __DIR__ . '/helpers/trait-helper-image.php';
require_once __DIR__ . '/helpers/trait-helper-content.php';
require_once __DIR__ . '/helpers/trait-helper-product.php';
require_once __DIR__ . '/helpers/trait-helper-order.php';
require_once __DIR__ . '/helpers/trait-helper-connector.php';
require_once __DIR__ . '/helpers/trait-helper-diagnostics.php';

class AI_Content_Generator_For_WooCommerce_Helper {
    use AI_Content_Generator_Helper_Core;
    use AI_Content_Generator_Helper_Api;
    use AI_Content_Generator_Helper_Image;
    use AI_Content_Generator_Helper_Content;
    use AI_Content_Generator_Helper_Product;
    use AI_Content_Generator_Helper_Order;
    use AI_Content_Generator_Helper_Connector;
    use AI_Content_Generator_Helper_Diagnostics;
}
