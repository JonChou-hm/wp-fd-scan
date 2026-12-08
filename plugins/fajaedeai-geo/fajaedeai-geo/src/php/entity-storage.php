<?php
defined('ABSPATH') || exit;

/**
 * Entities (organisations, local businesses, places) stored in one option. post_id 0 = a site-wide entity,
 * otherwise the entity belongs to that post.
 */
class FajaedeAI_Geo_Entity_Storage {
    const OPTION_KEY = 'fajaedeai_geo_entities';
    const LEGACY_OPTION_KEY = 'fj_seo_entities_v1';   // 0.1.0
    const TYPES = ['Organization', 'OnlineBusiness', 'OnlineStore', 'LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant', 'Place', 'Person'];
    // 'address' is the single-line address of 0.1.0; new entities use the separate PostalAddress fields.
    const PROPERTY_KEYS = ['url', 'phone', 'email', 'street', 'postal_code', 'city', 'country', 'address', 'geo', 'logo', 'same_as'];

    /** Create the option once; carries entities over from 0.1.0 (option renamed to the plugin prefix). */
    public static function maybe_install(): void {
        if (false !== get_option(self::OPTION_KEY)) {
            return;
        }
        $legacy = get_option(self::LEGACY_OPTION_KEY);
        $entities = [];
        foreach (is_array($legacy) ? $legacy : [] as $key => $entity) {
            if (!is_array($entity)) {
                continue;
            }
            $id = absint($entity['id'] ?? $key);   // 0.1.0 stored values unsanitised: clean them on the way in
            if ($id > 0) {
                $entities[$id] = ['id' => $id, 'post_id' => absint($entity['post_id'] ?? 0)] + self::sanitize($entity);
            }
        }
        add_option(self::OPTION_KEY, $entities, '', false);
        if (false !== $legacy) {
            delete_option(self::LEGACY_OPTION_KEY);
        }
    }

    /**
     * Clean entity input from the editor: a known type, a plain-text name and only known properties.
     * Values are stored as plain text and escaped again when printed.
     */
    public static function sanitize(array $params, bool $partial = false): array {
        $data = [];
        if (!$partial || array_key_exists('name', $params)) {
            $data['name'] = sanitize_text_field((string) ($params['name'] ?? ''));
        }
        if (!$partial || array_key_exists('type', $params)) {
            $type = sanitize_text_field((string) ($params['type'] ?? 'Organization'));
            $data['type'] = in_array($type, self::TYPES, true) ? $type : 'Organization';
        }
        if (!$partial || array_key_exists('properties', $params)) {
            $properties = [];
            foreach ((array) ($params['properties'] ?? []) as $key => $value) {
                if (!in_array($key, self::PROPERTY_KEYS, true) || !is_scalar($value) || (string) $value === '') {
                    continue;
                }
                if (in_array($key, ['url', 'logo'], true)) {
                    $properties[$key] = esc_url_raw((string) $value, ['http', 'https']);
                } elseif ($key === 'email') {
                    $properties[$key] = sanitize_email((string) $value);
                } elseif ($key === 'same_as') {
                    // Profile links (LinkedIn, Facebook, Google Business ...): one per line, only http(s) URLs.
                    $links = array_filter(array_map(static function ($link) {
                        return esc_url_raw($link, ['http', 'https']);
                    }, preg_split('/[\s,]+/', (string) $value)));
                    $properties[$key] = implode("\n", array_slice(array_unique($links), 0, 10));
                } else {
                    $properties[$key] = sanitize_text_field((string) $value);
                }
            }
            $data['properties'] = array_filter($properties, 'strlen');
        }
        return $data;
    }

    private static function all(): array {
        $entities = get_option(self::OPTION_KEY, []);
        return is_array($entities) ? $entities : [];
    }

    private static function save(array $entities): void {
        update_option(self::OPTION_KEY, $entities, false);
    }

    /** Same name and type in the same place (page or whole site) = the same entity: update it instead of adding a copy. */
    public static function create_entity(array $data, int $post_id = 0): int {
        $entities = self::all();
        foreach ($entities as $existing_id => $existing) {
            if ((int) ($existing['post_id'] ?? 0) === $post_id
                && ($existing['type'] ?? '') === ($data['type'] ?? '')
                && strcasecmp(trim((string) ($existing['name'] ?? '')), trim((string) ($data['name'] ?? ''))) === 0) {
                $entities[$existing_id] = array_merge($existing, $data);
                self::save($entities);
                return (int) $existing_id;
            }
        }
        $id = $entities ? max(array_map('intval', array_keys($entities))) + 1 : 1;
        $entities[$id] = ['id' => $id, 'post_id' => $post_id] + $data;
        self::save($entities);
        return $id;
    }

    public static function update_entity(int $id, array $data): bool {
        $entities = self::all();
        if (!isset($entities[$id])) {
            return false;
        }
        $entities[$id] = array_merge($entities[$id], $data);
        self::save($entities);
        return true;
    }

    public static function get_entity(int $id): ?array {
        return self::all()[$id] ?? null;
    }

    public static function delete_entity(int $id): bool {
        $entities = self::all();
        if (!isset($entities[$id])) {
            return false;
        }
        unset($entities[$id]);
        self::save($entities);
        return true;
    }

    /** Entities of exactly this post (0 = the site-wide ones). */
    public static function get_entities(int $post_id): array {
        return array_values(array_filter(self::all(), static function ($entity) use ($post_id) {
            return (int) ($entity['post_id'] ?? 0) === $post_id;
        }));
    }

    /** What applies to a post: its own entities first, then the site-wide ones. */
    public static function get_entities_for_post(int $post_id): array {
        return $post_id > 0 ? array_merge(self::get_entities($post_id), self::get_entities(0)) : self::get_entities(0);
    }
}
