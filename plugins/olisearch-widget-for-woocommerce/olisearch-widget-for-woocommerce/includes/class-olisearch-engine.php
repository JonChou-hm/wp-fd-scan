<?php
/**
 * Model class for a Search Engine record.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Engine {

    /** @var int */
    public $id = 0;

    /** @var string */
    public $name = '';

    /** @var string */
    public $url = 'https://panel.olisearch.com';

    /** @var string */
    public $clientid = '';

    /** @var string Secret token that authenticates public feed requests */
    public $feed_token = '';

    /** @var string CSS selector for the search input */
    public $pointers = '.woocommerce-product-search input[type="search"]';

    /** @var string Logo filename */
    public $image = '';

    /** @var string ISO language code e.g. "es" */
    public $iso_lang = 'es';

    /** @var string Currency ISO code e.g. "EUR" */
    public $currency = 'EUR';

    /** @var string WordPress user role slug, empty = all */
    public $user_role = '';

    /** @var string WooCommerce image size */
    public $image_size = 'woocommerce_thumbnail';

    /** @var bool Include taxes in prices */
    public $prices_use_tax = true;

    /** @var bool Show prices in feed */
    public $show_prices = true;

    /** @var bool Show stock quantity in feed */
    public $showStock = false;

    /** @var bool Show discount badge */
    public $showDiscountBadge = false;

    /** @var bool Include product attributes in feed */
    public $attributes_on = false;

    /** @var string Comma-separated attribute IDs to include */
    public $attributes_select = '';

    /** @var bool Include product custom fields / features */
    public $features_on = false;

    /** @var string Comma-separated meta_key names to include */
    public $features_select = '';

    /** @var string Primary colour for the widget */
    public $primaryColor = '#1d1d1d';

    /** @var string */
    public $date_add = '';

    /** @var string */
    public $date_upd = '';

    // -------------------------------------------------------------------------
    // Factory / static finders
    // -------------------------------------------------------------------------

    public static function find( int $id ): ?self {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;
        $row   = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id_olisearch_search = %d", $id ),
            ARRAY_A
        );
        if ( ! $row ) {
            return null;
        }
        return self::from_row( $row );
    }

    public static function all(): array {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;
        $rows  = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id_olisearch_search DESC", ARRAY_A );
        return array_map( [ __CLASS__, 'from_row' ], $rows ?: [] );
    }

    /**
     * Find the best engine for a given language, currency and user role.
     * Falls back to engines without a role restriction.
     */
    public static function find_for_context( string $iso_lang, string $currency, string $user_role = '' ): ?self {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;

        // Try specific role first
        if ( $user_role !== '' ) {
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE iso_lang = %s AND currency = %s AND user_role = %s LIMIT 1",
                    $iso_lang, $currency, $user_role
                ),
                ARRAY_A
            );
            if ( $row ) {
                return self::from_row( $row );
            }
        }

        // Fall back to no-role engine
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE iso_lang = %s AND currency = %s AND (user_role = '' OR user_role IS NULL) LIMIT 1",
                $iso_lang, $currency
            ),
            ARRAY_A
        );
        return $row ? self::from_row( $row ) : null;
    }

    // -------------------------------------------------------------------------
    // CRUD
    // -------------------------------------------------------------------------

    public function save(): bool {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;

        // Ensure the engine always has a feed token so the public feed is
        // never world-readable. Generated once and kept afterwards.
        if ( $this->feed_token === '' ) {
            $this->feed_token = wp_generate_password( 32, false );
        }

        $data = [
            'name'              => $this->name,
            'url'               => $this->url,
            'clientid'          => $this->clientid,
            'feed_token'        => $this->feed_token,
            'pointers'          => $this->pointers,
            'image'             => $this->image,
            'iso_lang'          => $this->iso_lang,
            'currency'          => $this->currency,
            'user_role'         => $this->user_role,
            'image_size'        => $this->image_size,
            'prices_use_tax'    => (int) $this->prices_use_tax,
            'show_prices'       => (int) $this->show_prices,
            'showStock'         => (int) $this->showStock,
            'showDiscountBadge' => (int) $this->showDiscountBadge,
            'features_on'       => (int) $this->features_on,
            'features_select'   => $this->features_select,
            'attributes_on'     => (int) $this->attributes_on,
            'attributes_select' => $this->attributes_select,
            'primaryColor'      => $this->primaryColor,
        ];

        $formats = [ '%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%d','%d','%d','%d','%s','%d','%s','%s' ];

        if ( $this->id > 0 ) {
            $data['date_upd'] = current_time( 'mysql' );
            $formats[]        = '%s';
            $wpdb->update( $table, $data, [ 'id_olisearch_search' => $this->id ], $formats, [ '%d' ] );
            return true;
        }

        $data['date_add'] = current_time( 'mysql' );
        $data['date_upd'] = current_time( 'mysql' );
        $formats[]        = '%s';
        $formats[]        = '%s';
        $wpdb->insert( $table, $data, $formats );
        $this->id = (int) $wpdb->insert_id;
        return $this->id > 0;
    }

    /**
     * Resolves the widget logo URL.
     * New uploads store an absolute URL (in the uploads directory); legacy
     * values are a bare filename kept in the plugin's views/img/ folder.
     */
    public function get_logo_url(): string {
        if ( ! $this->image ) {
            return '';
        }
        if ( preg_match( '#^https?://#i', $this->image ) ) {
            return $this->image;
        }
        return OLISEARCH_WIDGET_PLUGIN_URL . 'views/img/' . $this->image;
    }

    /**
     * Public URL of the product feed for this engine, including its token and
     * the pagination parameters (page size / starting offset).
     * Returns '' for an unsaved engine (no id / no token yet).
     */
    public function get_feed_url( int $limit = 1000, int $offset = 0 ): string {
        if ( ! $this->id || $this->feed_token === '' ) {
            return '';
        }
        return add_query_arg(
            [
                'search_engine' => $this->id,
                'token'         => $this->feed_token,
                'limit'         => max( 0, $limit ),
                'offset'        => max( 0, $offset ),
            ],
            home_url( '/olisearch-feed/' )
        );
    }

    public static function delete( int $id ): bool {
        global $wpdb;
        // Remove excluded products first
        $wpdb->delete( $wpdb->prefix . OLISEARCH_TABLE_PRODUCTS, [ 'id_olisearch_search' => $id ], [ '%d' ] );
        $result = $wpdb->delete( $wpdb->prefix . OLISEARCH_TABLE_ENGINES, [ 'id_olisearch_search' => $id ], [ '%d' ] );
        return (bool) $result;
    }

    // -------------------------------------------------------------------------
    // Excluded products
    // -------------------------------------------------------------------------

    public function get_excluded_product_ids(): array {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_PRODUCTS;
        $rows  = $wpdb->get_results(
            $wpdb->prepare( "SELECT id_product FROM `{$table}` WHERE id_olisearch_search = %d", $this->id ),
            ARRAY_A
        );
        return array_column( $rows ?: [], 'id_product' );
    }

    public function add_excluded_product( int $product_id ): void {
        global $wpdb;
        $wpdb->replace(
            $wpdb->prefix . OLISEARCH_TABLE_PRODUCTS,
            [ 'id_olisearch_search' => $this->id, 'id_product' => $product_id, 'date_add' => current_time( 'mysql' ) ],
            [ '%d', '%d', '%s' ]
        );
    }

    public function remove_excluded_product( int $product_id ): void {
        global $wpdb;
        $wpdb->delete(
            $wpdb->prefix . OLISEARCH_TABLE_PRODUCTS,
            [ 'id_olisearch_search' => $this->id, 'id_product' => $product_id ],
            [ '%d', '%d' ]
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** The engine for exactly this language, currency and role ('' = all users). */
    public static function find_exact( string $iso_lang, string $currency, string $user_role = '' ): ?self {
        global $wpdb;
        $table = $wpdb->prefix . OLISEARCH_TABLE_ENGINES;
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE iso_lang = %s AND currency = %s AND COALESCE(user_role, '') = %s ORDER BY id_olisearch_search LIMIT 1",
                $iso_lang, $currency, $user_role
            ),
            ARRAY_A
        );
        return $row ? self::from_row( $row ) : null;
    }

    private static function from_row( array $row ): self {
        $obj                   = new self();
        $obj->id               = (int) $row['id_olisearch_search'];
        $obj->name             = $row['name'] ?? '';
        $obj->url              = $row['url'] ?? 'https://panel.olisearch.com';
        $obj->clientid         = $row['clientid'] ?? '';
        $obj->feed_token       = $row['feed_token'] ?? '';
        $obj->pointers         = $row['pointers'] ?? '';
        $obj->image            = $row['image'] ?? '';
        $obj->iso_lang         = $row['iso_lang'] ?? 'es';
        $obj->currency         = $row['currency'] ?? 'EUR';
        $obj->user_role        = $row['user_role'] ?? '';
        $obj->image_size       = $row['image_size'] ?? 'woocommerce_thumbnail';
        $obj->prices_use_tax   = (bool) $row['prices_use_tax'];
        $obj->show_prices      = (bool) $row['show_prices'];
        $obj->showStock        = (bool) $row['showStock'];
        $obj->showDiscountBadge = (bool) $row['showDiscountBadge'];
        $obj->features_on      = (bool) $row['features_on'];
        $obj->features_select  = $row['features_select'] ?? '';
        $obj->attributes_on    = (bool) $row['attributes_on'];
        $obj->attributes_select = $row['attributes_select'] ?? '';
        $obj->primaryColor     = $row['primaryColor'] ?? '#1d1d1d';
        $obj->date_add         = $row['date_add'] ?? '';
        $obj->date_upd         = $row['date_upd'] ?? '';
        return $obj;
    }
}
