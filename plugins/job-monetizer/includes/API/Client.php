<?php

namespace JobMonetizer\API;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Client {

    /**
     * Legacy single-domain endpoints, used only when neither region-specific
     * base URL constant (JOBS_API_BASE_URL_EAST / JOBS_API_BASE_URL_WEST) is
     * defined — e.g. a site that hasn't been migrated to the East/West split
     * yet. Kept as full URLs since the legacy API's path scheme
     * (/api/job-api/...) differs from the region servers' (/jobs/...).
     */
    private const LEGACY_URLS = [
        'recommend' => 'https://my.artha.link/api/job-api/recommend',
        'slug'      => 'https://artha.link/api/job-api/jobs/slug/',
        'similar'   => 'https://artha.link/api/job-api/jobs/similar',
        'filters'   => 'https://artha.link/api/job-api/jobs/filters',
    ];

    /**
     * ISO 3166-1 alpha-2 country codes routed to the West (Americas/Caribbean)
     * job index. Everything else — including India, Europe, Africa, Asia,
     * Oceania — routes to the East index.
     */
    private const WEST_COUNTRIES = [
        'AI', 'AG', 'AR', 'AW', 'BS', 'BB', 'BZ', 'BM', 'BO', 'BQ', 'BR', 'CA',
        'KY', 'CL', 'CO', 'CR', 'CU', 'CW', 'DM', 'DO', 'EC', 'SV', 'FK', 'GF',
        'GL', 'GD', 'GP', 'GT', 'GY', 'HT', 'HN', 'JM', 'MQ', 'MX', 'MS', 'NI',
        'PA', 'PY', 'PE', 'PR', 'BL', 'KN', 'LC', 'MF', 'PM', 'VC', 'GS', 'SR',
        'TT', 'TC', 'US', 'UY', 'VE', 'VG', 'VI',
    ];

    /**
     * Resolve the visitor's two-letter country code from the request.
     * Cloudflare (CF-IPCountry) is the primary source since that's how this
     * network's sites are fronted; a couple of other common proxy/CDN
     * headers are checked as a fallback for sites not behind Cloudflare.
     */
    private static function get_visitor_country(): string {
        $headers = [
            'HTTP_CF_IPCOUNTRY',             // Cloudflare
            'HTTP_X_COUNTRY_CODE',           // generic proxy/CDN convention
            'HTTP_X_APPENGINE_COUNTRY',      // Google App Engine / GCLB
        ];

        foreach ( $headers as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                $code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
                if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
                    return $code;
                }
            }
        }

        return '';
    }

    /**
     * Build the full URL for a given endpoint ('recommend', 'slug', 'similar',
     * or 'filters'), picking the East or West job-index region server for
     * the current visitor. Falls back to the single legacy domain/path
     * scheme when the region-specific constants aren't defined, so sites
     * without the split configured keep working exactly as before.
     */
    private static function get_endpoint_url( string $endpoint ): string {
        $country = self::get_visitor_country();
        $is_west = in_array( $country, self::WEST_COUNTRIES, true );

        $region_base = null;
        if ( $is_west && defined( 'JOBS_API_BASE_URL_WEST' ) ) {
            $region_base = rtrim( JOBS_API_BASE_URL_WEST, '/' );
        } elseif ( ! $is_west && defined( 'JOBS_API_BASE_URL_EAST' ) ) {
            $region_base = rtrim( JOBS_API_BASE_URL_EAST, '/' );
        }

        if ( null === $region_base ) {
            return self::LEGACY_URLS[ $endpoint ];
        }

        $paths = [
            'recommend' => '/jobs/recommend',
            'slug'      => '/jobs/slug/',
            'similar'   => '/jobs/similar',
            'filters'   => '/jobs/filters',
        ];

        return $region_base . $paths[ $endpoint ];
    }

    /**
     * Fetch jobs from the recommend API.
     *
     * Supported filter params:
     *   niche_keywords, keyword, location, state, city, job_type,
     *   work_mode, salary_min, salary_max, company, limit, offset
     */
    public function fetch_jobs( array $params = [] ): array|false {
        $limit  = isset( $params['limit'] ) ? absint( $params['limit'] ) : 12;
        $offset = isset( $params['offset'] ) ? absint( $params['offset'] ) : 0;
        $page   = (int) floor( $offset / max( $limit, 1 ) ) + 1;

        // Build niche_keywords array from the comma-separated setting.
        $niche_raw = '';

        // For India (IN), broaden the result pool by using keyword or niche_keywords
        // setting as niche_keywords, falling back to the full default list.
        $location_code = strtoupper( $params['location'] ?? '' );
        if ( 'IN' === $location_code ) {
            if ( ! empty( $params['keyword'] ) ) {
                $niche_raw = $params['keyword'];
            } elseif ( ! empty( $params['niche_keywords'] ) ) {
                $niche_raw = $params['niche_keywords'];
            } else {
                $niche_raw = self::get_default_niche_keywords();
            }
        } else {
            $niche_raw = ! empty( $params['niche_keywords'] ) ? $params['niche_keywords'] : self::get_default_niche_keywords();
        }

        $niche_keywords = array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $niche_raw ) ) ) ) );

        // The 'job_type' param is overloaded: the plugin Settings page uses it as a
        // CPA-only toggle ('all' / 'cpa'), while blocks/widgets/shortcodes use the
        // same param name to mean an employment type ('full_time', 'contract', etc).
        // Disambiguate here rather than at every caller.
        $raw_job_type = ! empty( $params['job_type'] ) ? (string) $params['job_type'] : '';
        $only_cpa     = ( 'cpa' === $raw_job_type );

        // Employment-type filter: an explicit 'filter_job_type' param (the on-page
        // filter dropdown) takes precedence; otherwise fall back to 'job_type' when
        // it's an employment type rather than the CPA toggle. The API expects
        // hyphenated values (e.g. 'full-time'); blocks/widgets use underscores.
        $employment_type_filter = '';
        if ( ! empty( $params['filter_job_type'] ) ) {
            $employment_type_filter = sanitize_text_field( $params['filter_job_type'] );
        } elseif ( '' !== $raw_job_type && ! in_array( $raw_job_type, [ 'all', 'cpa' ], true ) ) {
            $employment_type_filter = str_replace( '_', '-', sanitize_text_field( $raw_job_type ) );
        }

        // Build JSON body.
        $body = [
            'query'          => ! empty( $params['keyword'] ) ? sanitize_text_field( $params['keyword'] ) : '',
            'page'           => $page,
            'limit'          => $limit,
            'niche_keywords' => $niche_keywords,
            'location'       => ! empty( $params['location'] ) ? sanitize_text_field( $params['location'] ) : '',
            'sort_by'        => ! empty( $params['sort_by'] ) ? sanitize_text_field( $params['sort_by'] ) : 'most_relevant',
            'dedup_by'       => 'content_hash',
            'only_cpa'       => $only_cpa,
        ];

        // Optional filters — only include when set.
        if ( ! empty( $params['state'] ) ) {
            $body['state'] = sanitize_text_field( $params['state'] );
        }
        if ( ! empty( $params['city'] ) ) {
            $body['city'] = sanitize_text_field( $params['city'] );
        }
        if ( ! empty( $employment_type_filter ) ) {
            $body['job_type'] = $employment_type_filter;
        }
        if ( ! empty( $params['work_mode'] ) ) {
            $body['work_mode'] = sanitize_text_field( $params['work_mode'] );
        }
        if ( ! empty( $params['salary_min'] ) && is_numeric( $params['salary_min'] ) ) {
            $body['salary_min'] = (int) $params['salary_min'];
        }
        if ( ! empty( $params['salary_max'] ) && is_numeric( $params['salary_max'] ) ) {
            $body['salary_max'] = (int) $params['salary_max'];
        }
        if ( ! empty( $params['company'] ) ) {
            $body['company'] = sanitize_text_field( $params['company'] );
        }

        $recommend_url = self::get_endpoint_url( 'recommend' );

        $response = wp_remote_post( $recommend_url, [
            'timeout' => 10,
            'headers' => [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body'    => wp_json_encode( $body ),
        ] );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        $status_code = wp_remote_retrieve_response_code( $response );

        if ( 200 !== $status_code ) {
            return false;
        }

        $response_body = wp_remote_retrieve_body( $response );
        $data          = json_decode( $response_body, true );

        if ( JSON_ERROR_NONE !== json_last_error() ) {
            return false;
        }

        return $data;
    }

    /**
     * Fetch job detail + similar jobs in parallel (non-blocking).
     *
     * @return array{job: array|false, similar: array|false}
     */
    public function fetch_job_detail_parallel( string $slug ): array {
        $requests = [
            'job' => [
                'url'     => self::get_endpoint_url( 'slug' ) . rawurlencode( $slug ),
                'headers' => [ 'Accept' => 'application/json' ],
            ],
            'similar' => [
                'url'     => add_query_arg( 'slug', rawurlencode( $slug ), self::get_endpoint_url( 'similar' ) ),
                'headers' => [ 'Accept' => 'application/json' ],
            ],
        ];

        // Fire requests using WP_Http.
        $responses = [];

        foreach ( $requests as $key => $req ) {
            $responses[ $key ] = wp_remote_get( $req['url'], [
                'timeout'  => 10,
                'blocking' => true,
                'headers'  => $req['headers'],
            ] );
        }

        // Process job response.
        $job = false;
        if ( isset( $responses['job'] ) ) {
            $resp = $responses['job'];
            if ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) {
                $data = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( JSON_ERROR_NONE === json_last_error() ) {
                    $job = $data;
                }
            }
        }

        // Process similar response.
        $similar = [];
        if ( isset( $responses['similar'] ) ) {
            $resp = $responses['similar'];
            if ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) {
                $data = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( JSON_ERROR_NONE === json_last_error() ) {
                    $similar = isset( $data['jobs'] ) ? $data['jobs'] : [];
                }
            }
        }

        return [
            'job'     => $job,
            'similar' => $similar,
        ];
    }

    /**
     * Fetch filter options (categories, job_types, work_modes, states, cities, companies).
     *
     * @return array|false
     */
    public function fetch_filters(): array|false {
        $filters_url = self::get_endpoint_url( 'filters' );

        $response = wp_remote_get( $filters_url, [
            'timeout' => 15,
            'headers' => [ 'Accept' => 'application/json' ],
        ] );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return false;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( JSON_ERROR_NONE !== json_last_error() ) {
            return false;
        }

        return [
            'categories' => $this->extract_filter_values( $data['categories'] ?? [] ),
            'job_types'  => $this->extract_filter_values( $data['job_types'] ?? [] ),
            'work_modes' => $this->extract_filter_values( $data['work_modes'] ?? [] ),
            'states'     => $this->extract_filter_values( $data['states'] ?? [] ),
            'cities'     => $this->extract_filter_values( $data['cities'] ?? [] ),
            'companies'  => $this->extract_filter_values( $data['companies'] ?? [] ),
        ];
    }

    /**
     * Extract value strings from filter arrays.
     *
     * @param array $items Array of ['value' => '...', 'count' => N]
     * @return array Simple array of value strings.
     */
    private function extract_filter_values( array $items ): array {
        $values = [];
        foreach ( $items as $item ) {
            if ( ! empty( $item['value'] ) ) {
                $values[] = $item['value'];
            }
        }
        return $values;
    }

    /**
     * Default niche keywords when none specified.
     * Public static so SettingsPage can use it as the pre-filled default.
     */
    public static function get_default_niche_keywords(): string {
        return 'technology, software, healthcare, education, retail, transportation';
    }
}
