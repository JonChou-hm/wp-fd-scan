<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;
use Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema;
use Automattic\WooCommerce\StoreApi\StoreApi;

/**
 * Extend Store API.
 */
class Pasts_Express_Terminals_Extend_Store_Endpoint
{
    /**
     * Stores Rest Extending instance.
     *
     * @var ExtendSchema
     */
    private static $extend;

    /**
     * Plugin Identifier, unique to each plugin.
     *
     * @var string
     */
    const IDENTIFIER = 'pasts-express';

    /**
     * Bootstraps the class and hooks required data.
     */
    public static function init()
    {
        self::$extend = StoreApi::container()->get(ExtendSchema::class);
        self::extend_store();
    }

    /**
     * Registers the actual data into each endpoint.
     */
    public static function extend_store()
    {
        if (is_callable(array(self::$extend, 'register_endpoint_data'))) {
            self::$extend->register_endpoint_data(
                array(
                    'endpoint'        => CheckoutSchema::IDENTIFIER,
                    'namespace'       => self::IDENTIFIER,
                    'schema_callback' => array('Pasts_Express_Terminals_Extend_Store_Endpoint', 'extend_checkout_schema'),
                    'schema_type'     => ARRAY_A,
                )
            );
        }
    }

    /**
     * Register schema into the Checkout endpoint.
     *
     * @return array Registered schema.
     *
     */
    public static function extend_checkout_schema()
    {
        return array(
            'pastsExpressMethod' => array(
                'description' => __('Latvia Post shipping method', 'pasts-expresspasts'),
                'type'        => 'string',
                'context'     => array('view', 'edit'),
                'readonly'    => true,
                'optional'    => true,
                'arg_options' => array(
                    'validate_callback' => function ($value) {
                        return is_string($value);
                    },
                )
            ),

            'pastsExpressTerminalId' => array(
                'description' => __('Latvia Post shipping terminal ID', 'pasts-expresspasts'),
                'type'        => 'string',
                'context'     => array('view', 'edit'),
                'readonly'    => true,
                'optional'    => true,
                'arg_options' => array(
                    'validate_callback' => function ($value) {
                        return is_string($value);
                    },
                )
            ),
        );
    }
}
