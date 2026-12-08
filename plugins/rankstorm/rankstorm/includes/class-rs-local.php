<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm 2.7.0 — SEO local completo (orden expresa del dueño, 30 nov
 * 2026, que revoca la exclusión del 25 nov).
 *
 * El negocio principal NO crea una entidad nueva: sus datos locales
 * (subtipo LocalBusiness, dirección NAP, geo, horario) se fusionan en el
 * nodo Organization que RankStorm ya emite, con su mismo @id, para no
 * duplicar entidades. En la Pro, las sedes adicionales (opción
 * rankstorm_locations) sí son nodos propios, hijos de la organización, y se
 * emiten en la portada; el shortcode [rankstorm_sedes] pinta la tarjeta
 * y el mapa de cada sede.
 */
class RankStorm_Local {

    public static function types(){
        return [
            'LocalBusiness' => 'LocalBusiness', 'Store' => 'Store', 'ProfessionalService' => 'ProfessionalService',
            'Restaurant' => 'Restaurant', 'CafeOrCoffeeShop' => 'CafeOrCoffeeShop', 'Bakery' => 'Bakery',
            'MedicalBusiness' => 'MedicalBusiness', 'Dentist' => 'Dentist', 'LegalService' => 'LegalService',
            'RealEstateAgent' => 'RealEstateAgent', 'AutoRepair' => 'AutoRepair', 'Plumber' => 'Plumber',
            'Electrician' => 'Electrician', 'TravelAgency' => 'TravelAgency', 'LodgingBusiness' => 'LodgingBusiness',
            'HealthAndBeautyBusiness' => 'HealthAndBeautyBusiness', 'EntertainmentBusiness' => 'EntertainmentBusiness',
            'SportsActivityLocation' => 'SportsActivityLocation', 'AccountingService' => 'AccountingService',
            'InsuranceAgency' => 'InsuranceAgency', 'NewsMediaOrganization' => 'NewsMediaOrganization',
        ];
    }

    public static function days(){
        return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    }

    /** Sede principal normalizada: local_* manda; org_* es el respaldo. */
    public static function main_location($o = null){
        if ($o === null) $o = rankstorm_options();
        $name = trim((string) ($o['local_name'] ?? '')) ?: trim((string) ($o['org_name_es'] ?? '')) ?: get_bloginfo('name');
        $phone = trim((string) ($o['local_phone'] ?? '')) ?: trim((string) ($o['org_phone'] ?? ''));
        $url = trim((string) ($o['local_url'] ?? '')) ?: trim((string) ($o['org_url'] ?? '')) ?: home_url('/');
        $sameas = [];
        if (!empty($o['org_sameas'])){
            foreach (preg_split('/\r?\n/', (string) $o['org_sameas']) as $ln){ $ln = trim($ln); if ($ln) $sameas[] = esc_url($ln); }
        }
        return [
            'name' => $name, 'type' => isset(self::types()[$o['local_type'] ?? '']) ? $o['local_type'] : 'LocalBusiness',
            'phone' => $phone, 'url' => $url, 'sameas' => $sameas,
            'street' => trim((string) ($o['local_street'] ?? '')), 'city' => trim((string) ($o['local_city'] ?? '')),
            'region' => trim((string) ($o['local_region'] ?? '')), 'postal' => trim((string) ($o['local_postal'] ?? '')),
            'country' => trim((string) ($o['local_country'] ?? '')), 'lat' => trim((string) ($o['local_lat'] ?? '')),
            'lng' => trim((string) ($o['local_lng'] ?? '')), 'hours' => is_array($o['local_hours'] ?? null) ? $o['local_hours'] : [],
        ];
    }

    /** Nodo Schema.org de una sede (sin @id/@context: los pone el grafo). */
    public static function node_for($loc, $id = '', $parent_id = ''){
        $type = isset(self::types()[$loc['type']]) ? $loc['type'] : 'LocalBusiness';
        $node = ['@type' => $type, 'name' => $loc['name'], 'url' => $loc['url']];
        if ($id) $node['@id'] = $id;
        if ($parent_id) $node['parentOrganization'] = ['@id' => $parent_id];
        if (!empty($loc['phone'])) $node['telephone'] = $loc['phone'];
        if (!empty($loc['street']) || !empty($loc['city'])){
            $addr = ['@type' => 'PostalAddress'];
            if ($loc['street']) $addr['streetAddress'] = $loc['street'];
            if ($loc['city']) $addr['addressLocality'] = $loc['city'];
            if ($loc['region']) $addr['addressRegion'] = $loc['region'];
            if ($loc['postal']) $addr['postalCode'] = $loc['postal'];
            if ($loc['country']) $addr['addressCountry'] = $loc['country'];
            $node['address'] = $addr;
        }
        if ($loc['lat'] !== '' && $loc['lng'] !== ''){
            $node['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => floatval($loc['lat']), 'longitude' => floatval($loc['lng'])];
        }
        $specs = self::hours_specs($loc['hours']);
        if ($specs) $node['openingHoursSpecification'] = $specs;
        if (!empty($loc['sameas'])) $node['sameAs'] = array_values($loc['sameas']);
        return $node;
    }

    public static function hours_specs($hours){
        $specs = [];
        if (!is_array($hours)) return $specs;
        foreach (self::days() as $day){
            $h = $hours[mb_strtolower($day)] ?? null;
            if (!is_array($h) || !empty($h['closed'])) continue;
            $open = $h['open'] ?? ''; $close = $h['close'] ?? '';
            if (!preg_match('/^\d{2}:\d{2}$/', (string) $open) || !preg_match('/^\d{2}:\d{2}$/', (string) $close)) continue;
            $specs[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $day, 'opens' => $open, 'closes' => $close];
        }
        return $specs;
    }

    /**
     * Fusiona los datos locales en el nodo Organization existente
     * (mismo @id: una sola entidad con el subtipo local añadido).
     */
    public static function merge_into_org($org, $o = null){
        if ($o === null) $o = rankstorm_options();
        if (empty($o['local_enabled'])) return $org;
        $loc = self::main_location($o);
        $node = self::node_for($loc);
        $types = [$org['@type'] ?? 'Organization'];
        if (!in_array($node['@type'], $types, true)) $types[] = $node['@type'];
        $org['@type'] = count($types) > 1 ? $types : $types[0];
        foreach (['telephone', 'address', 'geo', 'openingHoursSpecification'] as $k){
            if (isset($node[$k]) && !isset($org[$k])) $org[$k] = $node[$k];
        }
        return $org;
    }


    public static function normalize_location($raw){
        return [
            'name' => sanitize_text_field($raw['name'] ?? ''), 'type' => isset(self::types()[$raw['type'] ?? '']) ? $raw['type'] : 'LocalBusiness',
            'phone' => sanitize_text_field($raw['phone'] ?? ''), 'url' => esc_url_raw($raw['url'] ?? '') ?: home_url('/'),
            'sameas' => [], 'street' => sanitize_text_field($raw['street'] ?? ''), 'city' => sanitize_text_field($raw['city'] ?? ''),
            'region' => sanitize_text_field($raw['region'] ?? ''), 'postal' => sanitize_text_field($raw['postal'] ?? ''),
            'country' => sanitize_text_field($raw['country'] ?? ''), 'lat' => sanitize_text_field($raw['lat'] ?? ''),
            'lng' => sanitize_text_field($raw['lng'] ?? ''), 'hours' => is_array($raw['hours'] ?? null) ? $raw['hours'] : [],
        ];
    }

    /** Saneado de la opción rankstorm_locations (sedes adicionales, Pro). */
    public static function sanitize_locations($in){
        if (!is_array($in)) return [];
        $out = [];
        foreach ($in as $row){
            if (!is_array($row)) continue;
            $loc = self::normalize_location($row);
            if ($loc['name'] === '') continue;
            $hours = [];
            if (is_array($row['hours'] ?? null)){
                foreach (self::days() as $day){
                    $k = mb_strtolower($day);
                    $h = $row['hours'][$k] ?? null;
                    if (!is_array($h)) continue;
                    $hours[$k] = [
                        'open' => preg_match('/^\d{2}:\d{2}$/', (string) ($h['open'] ?? '')) ? $h['open'] : '',
                        'close' => preg_match('/^\d{2}:\d{2}$/', (string) ($h['close'] ?? '')) ? $h['close'] : '',
                        'closed' => !empty($h['closed']) ? 1 : 0,
                    ];
                }
            }
            $loc['hours'] = $hours;
            $loc['url'] = $row['url'] ?? '';
            $out[] = $loc;
        }
        return $out;
    }

    // ---------------------------------------------------------------
    // Shortcode de sedes: tarjeta + mapa (OpenStreetMap, sin clave)
    // ---------------------------------------------------------------

    public static function shortcode($atts){
        $o = rankstorm_options();
        if (empty($o['local_enabled'])) return '';
        $locs = [self::main_location($o)];
        $html = '<div class="rankstorm-sedes" style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">';
        foreach ($locs as $loc) $html .= self::card($loc);
        return $html . '</div>';
    }

    private static function card($loc){
        $addr = implode(', ', array_filter([$loc['street'], $loc['city'], $loc['region'], $loc['postal'], $loc['country']]));
        $h = '<div class="rankstorm-sede" style="border:1px solid #e5e7eb;border-radius:10px;padding:16px">';
        $h .= '<h3 style="margin:0 0 6px">' . esc_html($loc['name']) . '</h3>';
        if ($addr) $h .= '<p style="margin:4px 0">📍 ' . esc_html($addr) . '</p>';
        if ($loc['phone']) $h .= '<p style="margin:4px 0">📞 <a href="tel:' . esc_attr(preg_replace('/[^+\d]/', '', $loc['phone'])) . '">' . esc_html($loc['phone']) . '</a></p>';
        $specs = self::hours_specs($loc['hours']);
        if ($specs){
            $h .= '<ul style="margin:8px 0;padding-left:18px">';
            foreach ($specs as $s){
                $day = basename($s['dayOfWeek']);
                $h .= '<li>' . esc_html($day) . ': ' . esc_html($s['opens']) . ' – ' . esc_html($s['closes']) . '</li>';
            }
            $h .= '</ul>';
        }
        if ($loc['lat'] !== '' && $loc['lng'] !== ''){
            $lat = floatval($loc['lat']); $lng = floatval($loc['lng']);
            $bbox = ($lng - 0.01) . ',' . ($lat - 0.005) . ',' . ($lng + 0.01) . ',' . ($lat + 0.005);
            $h .= '<iframe title="' . esc_attr__('Mapa', 'rankstorm') . '" loading="lazy" style="width:100%;height:220px;border:0;border-radius:8px" src="https://www.openstreetmap.org/export/embed.html?bbox=' . esc_attr($bbox) . '&amp;layer=mapnik&amp;marker=' . esc_attr($lat . ',' . $lng) . '"></iframe>';
            $h .= '<p style="margin:8px 0 0"><a href="https://www.google.com/maps/search/?api=1&amp;query=' . esc_attr($lat . ',' . $lng) . '" target="_blank" rel="noopener">' . esc_html__('Cómo llegar', 'rankstorm') . '</a></p>';
        } elseif ($addr){
            $h .= '<p style="margin:8px 0 0"><a href="https://www.google.com/maps/search/?api=1&amp;query=' . urlencode($addr) . '" target="_blank" rel="noopener">' . esc_html__('Cómo llegar', 'rankstorm') . '</a></p>';
        }
        return $h . '</div>';
    }
}
add_shortcode('rankstorm_sedes', ['RankStorm_Local', 'shortcode']);
