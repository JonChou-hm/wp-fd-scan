<?php

defined('ABSPATH') || exit;

/**
 * Reads and validates the static Romanian locality catalog bundled with Shipo.
 */
class Shipo_Localities {

    const CATALOG_FILE = 'assets/data/shipo-localities.json';

    /** @var array|null */
    private static $catalog = null;

    /** @var array|null */
    private static $localities_by_id = null;

    /** @var array|null */
    private static $locality_ids_by_label = null;

    /** @var array|null */
    private static $unique_locality_ids_by_name = null;

    /** @var array|null */
    private static $locality_ids_by_county_and_name = null;

    /**
     * URL used by the checkout scripts. The browser can cache this static file,
     * so locality selection never needs the Shipo city API at checkout time.
     *
     * @return string
     */
    public static function get_catalog_url() {
        return SHIPO_PLUGIN_URL . self::CATALOG_FILE;
    }

    /**
     * A version string for cache busting when the catalog is regenerated.
     *
     * @return string
     */
    public static function get_catalog_version() {
        $file = self::get_catalog_path();

        return file_exists($file) ? (string) filemtime($file) : SHIPO_PLUGIN_VERSION;
    }

    /**
     * Resolve a locality by its Shipo city id. A supplied value must match the
     * catalog label or its locality name. Checkout Blocks stores the standard
     * WooCommerce city as the short name (for example "Ploiesti"), while the
     * catalog's canonical label is "Ploiesti, Prahova".
     *
     * @param string|int $id    Shipo city id.
     * @param string     $label Canonical city label, when available.
     * @return array|false
     */
    public static function resolve($id, $label = '') {
        $id = (string) absint($id);

        if ($id === '') {
            return false;
        }

        self::ensure_index();

        if (empty(self::$localities_by_id[$id])) {
            return false;
        }

        $locality = self::$localities_by_id[$id];

        if (trim((string) $label) !== '') {
            $normalized_label = self::normalize_label($label);
            $matches_canonical_label = $normalized_label === self::normalize_label($locality['label']);
            $matches_locality_name = !empty($locality['name'])
                && $normalized_label === self::normalize_label($locality['name']);

            if (!$matches_canonical_label && !$matches_locality_name) {
                return false;
            }
        }

        return $locality;
    }

    /**
     * Find an entry by its canonical label, or by a short locality name. A
     * supplied county makes the short-name lookup deterministic when the same
     * locality name exists in multiple counties.
     *
     * @param string $label Canonical city label or short locality name.
     * @param string $county County name, when available.
     * @return array|false
     */
    public static function find_by_label($label, $county = '') {
        $normalized_label = self::normalize_label($label);
        $normalized_county = self::normalize_label($county);

        if ($normalized_label === '') {
            return false;
        }

        self::ensure_index();

        $id = self::$locality_ids_by_label[$normalized_label] ?? null;

        if ($id && $normalized_county !== '') {
            $locality_county = self::normalize_label(self::$localities_by_id[$id]['county'] ?? '');

            if ($locality_county !== $normalized_county) {
                $id = null;
            }
        }

        if (null === $id) {
            $id = $normalized_county !== ''
                ? self::$locality_ids_by_county_and_name[$normalized_county][$normalized_label] ?? null
                : self::$unique_locality_ids_by_name[$normalized_label] ?? null;
        }

        return $id && !empty(self::$localities_by_id[$id])
            ? self::$localities_by_id[$id]
            : false;
    }

    /**
     * @return array
     */
    public static function get_catalog() {
        if (null !== self::$catalog) {
            return self::$catalog;
        }

        $file = self::get_catalog_path();

        if (!is_readable($file)) {
            self::$catalog = array('counties' => array());
            return self::$catalog;
        }

        $decoded = json_decode((string) file_get_contents($file), true);

        if (!is_array($decoded) || empty($decoded['counties']) || !is_array($decoded['counties'])) {
            self::$catalog = array('counties' => array());
            return self::$catalog;
        }

        self::$catalog = $decoded;

        return self::$catalog;
    }

    /**
     * @return string
     */
    private static function get_catalog_path() {
        return SHIPO_PLUGIN_DIR . self::CATALOG_FILE;
    }

    /**
     * @return void
     */
    private static function ensure_index() {
        if (null !== self::$localities_by_id) {
            return;
        }

        self::$localities_by_id = array();
        self::$locality_ids_by_label = array();
        self::$unique_locality_ids_by_name = array();
        self::$locality_ids_by_county_and_name = array();
        $catalog = self::get_catalog();

        foreach ($catalog['counties'] as $county => $localities) {
            if (!is_array($localities)) {
                continue;
            }

            $normalized_county = self::normalize_label($county);
            self::$locality_ids_by_county_and_name[$normalized_county] = array();

            foreach ($localities as $locality) {
                if (!is_array($locality) || empty($locality['id']) || empty($locality['label'])) {
                    continue;
                }

                $locality['county'] = (string) $county;
                $id = (string) $locality['id'];
                $label = self::normalize_label($locality['label']);
                $name = !empty($locality['name']) ? self::normalize_label($locality['name']) : '';

                self::$localities_by_id[$id] = $locality;
                self::$locality_ids_by_label[$label] = $id;

                if ($name === '') {
                    continue;
                }

                if (!array_key_exists($name, self::$unique_locality_ids_by_name)) {
                    self::$unique_locality_ids_by_name[$name] = $id;
                } elseif (self::$unique_locality_ids_by_name[$name] !== $id) {
                    self::$unique_locality_ids_by_name[$name] = null;
                }

                if (!array_key_exists($name, self::$locality_ids_by_county_and_name[$normalized_county])) {
                    self::$locality_ids_by_county_and_name[$normalized_county][$name] = $id;
                } elseif (self::$locality_ids_by_county_and_name[$normalized_county][$name] !== $id) {
                    self::$locality_ids_by_county_and_name[$normalized_county][$name] = null;
                }
            }
        }
    }

    /**
     * @param string $value Label to normalize.
     * @return string
     */
    private static function normalize_label($value) {
        $value = remove_accents(trim((string) $value));
        $value = preg_replace('/\s+/u', ' ', $value);

        return strtolower((string) $value);
    }
}
