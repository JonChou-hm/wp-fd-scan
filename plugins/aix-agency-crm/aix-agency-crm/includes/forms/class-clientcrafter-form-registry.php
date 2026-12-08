<?php
/**
 * Form adapter registry.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Discovers adapters and boots hooks. Adapters no-op when their plugin is inactive.
 */
class ClientCrafter_Form_Registry {

    /**
     * @var array<string, ClientCrafter_Form_Adapter>
     */
    private static $adapters = array();

    /**
     * @var bool
     */
    private static $booted = false;

    /**
     * Load built-in adapters and register their hooks once.
     */
    public static function boot() {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;

        $dir = CLIENTCRAFTER_PLUGIN_DIR . 'includes/forms/adapters/';
        foreach ( array( 'cf7', 'wpforms', 'gravity', 'fluent', 'woocommerce' ) as $slug ) {
            $file = $dir . 'class-clientcrafter-adapter-' . $slug . '.php';
            if ( file_exists( $file ) ) {
                require_once $file;
            }
        }

        foreach ( self::$adapters as $adapter ) {
            $adapter->register_hooks();
        }
    }

    /**
     * @param ClientCrafter_Form_Adapter $adapter Adapter instance.
     */
    public static function register( ClientCrafter_Form_Adapter $adapter ) {
        self::$adapters[ $adapter->slug() ] = $adapter;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function describe_adapters() {
        self::boot();
        $out = array();
        foreach ( self::$adapters as $adapter ) {
            $out[] = array(
                'slug'    => $adapter->slug(),
                'label'   => $adapter->label(),
                'active'  => $adapter->is_plugin_active(),
                'forms'   => $adapter->is_plugin_active() ? $adapter->list_forms() : array(),
            );
        }
        return $out;
    }

    /**
     * @param string $slug Adapter slug.
     * @return ClientCrafter_Form_Adapter|null
     */
    public static function get( $slug ) {
        self::boot();
        $slug = sanitize_key( (string) $slug );
        return self::$adapters[ $slug ] ?? null;
    }
}

/**
 * Base form adapter.
 */
abstract class ClientCrafter_Form_Adapter {

    /**
     * @return string
     */
    abstract public function slug();

    /**
     * @return string
     */
    abstract public function label();

    /**
     * Whether the third-party plugin is loaded.
     *
     * @return bool
     */
    abstract public function is_plugin_active();

    /**
     * @return array<int, array{id: string, label: string, fields: array<int, array{id: string, label: string}>}>
     */
    abstract public function list_forms();

    /**
     * Attach submission hooks. Must no-op when plugin inactive.
     */
    abstract public function register_hooks();
}
