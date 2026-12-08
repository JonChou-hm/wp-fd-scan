<?php
/**
 * GreenOrbStatistics_Geo_Detector
 *
 * Resolves visitor IP addresses to country codes and names using the
 * MaxMind GeoLite2 Country database (.mmdb format).
 *
 * The GeoLite2 database is NOT bundled with this plugin (MaxMind's licence
 * prohibits redistribution). Users must download it separately by creating
 * a free MaxMind account, then entering their licence key in the GreenOrb Statistics
 * Geography settings page. The plugin will then download and maintain the
 * database automatically via WP-Cron.
 *
 * FALLBACK BEHAVIOUR:
 *   If the database file is not present or the lookup fails for any reason,
 *   the method returns null silently. The visit is still recorded — just
 *   without a country. This means geography is opt-in and never blocks tracking.
 *
 * READING THE .MMDB FORMAT:
 *   The .mmdb binary format is documented by MaxMind. Rather than requiring
 *   Composer (which many shared hosts don't have), this class includes a
 *   lightweight pure-PHP reader that handles the GeoLite2 Country database
 *   format, covering the subset of the format needed for country lookups.
 *   For sites that already have the MaxMind GeoIP2 PHP library installed via
 *   Composer, the class will use that automatically if available.
 *
 * GDPR NOTE:
 *   The IP address is used transiently to look up the country, then discarded.
 *   Only the country code and name (not the IP) are stored in the database.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, Generic.PHP.ForbiddenFunctions.Found -- GeoIP database handling requires low-level file I/O that the WP_Filesystem API cannot express: random-access binary reads of the .mmdb format (fopen/fseek/fread/fclose), streaming gzip/tar extraction, and atomic temp-file rename()/unlink() swaps. Admin database-file uploads go through wp_handle_upload(); the rename() calls afterwards only move a file WordPress has already accepted into its own uploads directory. All paths are capability- and nonce-gated and operate only within the plugin's own uploads subdirectory.

class GreenOrbStatistics_Geo_Detector {

    /**
     * Path to the GeoLite2-City database (preferred — contains country + city + region).
     * New downloads use this edition. Falls back to the legacy Country database if the
     * City file hasn't been downloaded yet.
     */
    public static function city_db_path(): string {
        $upload_dir = wp_upload_dir();
        return trailingslashit( $upload_dir['basedir'] ) . 'greenorb-statistics/GeoLite2-City.mmdb';
    }

    /** Path to the legacy GeoLite2-Country database (country-only, no city/region). */
    public static function country_db_path(): string {
        $upload_dir = wp_upload_dir();
        return trailingslashit( $upload_dir['basedir'] ) . 'greenorb-statistics/GeoLite2-Country.mmdb';
    }

    /**
     * Returns the best available database path: City if present, Country as fallback.
     * External callers should use this rather than city_db_path() directly.
     */
    public static function db_path(): string {
        $city = self::city_db_path();
        return file_exists( $city ) ? $city : self::country_db_path();
    }

    /** Directory that stores the .mmdb files. */
    public static function db_dir(): string {
        return dirname( self::city_db_path() );
    }

    /** Path to the DB-IP Lite city-level database (free, no account required). */
    public static function dbip_db_path(): string {
        $upload_dir = wp_upload_dir();
        return trailingslashit( $upload_dir['basedir'] ) . 'greenorb-statistics/dbip-city-lite.mmdb';
    }

    /** True when a City-level database is available (city/region data will be populated). */
    public static function has_city_db(): bool {
        if ( file_exists( self::city_db_path() ) && filesize( self::city_db_path() ) > 1024 * 100 ) {
            return true;
        }
        // DB-IP city-lite also provides city/region data
        $dbip = self::dbip_db_path();
        return file_exists( $dbip ) && filesize( $dbip ) > 1024 * 100;
    }

    /**
     * Look up geographic data from an IP address.
     *
     * Dispatches to the configured source (greenorb_statistics_geo_source option):
     *   'auto'       — one source per visit: Cloudflare when it supplies city headers
     *                  (Pro+), else a local database (MaxMind City → DB-IP Lite →
     *                  MaxMind Country), else Cloudflare country-only
     *   'cloudflare' — Cloudflare CF-IPCountry header only (zero I/O, works on CF proxy)
     *   'maxmind'    — MaxMind GeoLite2 database only (requires licence key + download)
     *   'dbip'       — DB-IP Lite database only (free, no account needed)
     *
     * @param  string $ip  Raw IP address (IPv4 or IPv6)
     * @return array|null  ['code' => 'GB', 'name' => 'United Kingdom', 'city' => ..., 'region' => ...]
     */
    public static function lookup( string $ip ): ?array {
        try {
            $source = get_option( 'greenorb_statistics_geo_source', 'auto' );

            // ── Cloudflare (explicit) ─────────────────────────────────────────
            if ( $source === 'cloudflare' ) {
                return self::lookup_via_cloudflare();
            }

            // ── Auto — one source per visit, never a blend ────────────────────
            // Every field of a visit's geography comes from a single lookup, so
            // country and city can never contradict each other. (Blending a
            // Cloudflare country with a locally-looked-up city used to produce
            // rows like "Netherlands — Frankfurt am Main" on VPN/datacenter IPs,
            // where the two databases legitimately disagree.)
            if ( $source === 'auto' ) {
                // 1. Cloudflare when it provides the full picture (CF-IPCity &
                //    friends — Pro+ / managed headers): real-time, zero disk I/O.
                $cf = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? self::lookup_via_cloudflare() : null;
                if ( $cf !== null && $cf['city'] !== null ) {
                    return $cf;
                }

                // 2. A local database for the complete record. City-capable
                //    databases first (MaxMind City, then DB-IP Lite), the
                //    country-only MaxMind edition last.
                foreach ( array( self::city_db_path(), self::dbip_db_path(), self::country_db_path() ) as $db ) {
                    if ( file_exists( $db ) && filesize( $db ) > 1024 * 100 ) {
                        $hit = self::lookup_via_mmdb( $ip, $db );
                        if ( $hit !== null ) {
                            return $hit;
                        }
                    }
                }

                // 3. Cloudflare country-only as the last resort (no local
                //    database, or this IP isn't in it). Still a single source:
                //    a country is claimed, no city is invented.
                if ( $cf !== null ) {
                    return $cf;
                }

                // No database available — log once per hour to avoid log spam.
                if ( ! get_transient( 'greenorb_statistics_geo_no_db_logged' ) ) {
                    set_transient( 'greenorb_statistics_geo_no_db_logged', 1, HOUR_IN_SECONDS );
                    error_log( 'GreenOrb Statistics geo: no database available. Go to GreenOrb Statistics → Geography → Settings and click "Download DB-IP Database".' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
                }
                return null;
            }

            // ── MaxMind GeoLite2 (explicit) ───────────────────────────────────
            if ( $source === 'maxmind' ) {
                $mmdb = self::db_path();
                if ( file_exists( $mmdb ) && filesize( $mmdb ) > 1024 * 100 ) {
                    return self::lookup_via_mmdb( $ip, $mmdb );
                }
                error_log( 'GreenOrb Statistics geo: MaxMind database not found at ' . $mmdb ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
                return null;
            }

            // ── DB-IP Lite (explicit) ─────────────────────────────────────────
            if ( $source === 'dbip' ) {
                $dbip = self::dbip_db_path();
                if ( file_exists( $dbip ) && filesize( $dbip ) > 1024 * 100 ) {
                    return self::lookup_via_mmdb( $ip, $dbip );
                }
                error_log( 'GreenOrb Statistics geo: DB-IP database not found at ' . $dbip ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
                return null;
            }

            return null;

        } catch ( \Throwable $e ) {
            error_log( 'GreenOrb Statistics geo: lookup() exception — ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            return null;
        }
    }

    /**
     * Map an ISO 3166-1 alpha-2 country code to its continent name.
     *
     * @param  string $code  e.g. 'GB', 'US', 'JP'
     * @return string  e.g. 'Europe', 'North America', 'Asia' — 'Unknown' if unmapped
     */
    public static function get_continent( string $code ): string {
        static $map = null;
        if ( $map === null ) {
            $map = array(
                // Africa
                'DZ'=>'Africa','AO'=>'Africa','BJ'=>'Africa','BW'=>'Africa','BF'=>'Africa',
                'BI'=>'Africa','CM'=>'Africa','CV'=>'Africa','CF'=>'Africa','TD'=>'Africa',
                'KM'=>'Africa','CG'=>'Africa','CD'=>'Africa','CI'=>'Africa','DJ'=>'Africa',
                'EG'=>'Africa','GQ'=>'Africa','ER'=>'Africa','ET'=>'Africa','GA'=>'Africa',
                'GM'=>'Africa','GH'=>'Africa','GN'=>'Africa','GW'=>'Africa','KE'=>'Africa',
                'LS'=>'Africa','LR'=>'Africa','LY'=>'Africa','MG'=>'Africa','MW'=>'Africa',
                'ML'=>'Africa','MR'=>'Africa','MU'=>'Africa','MA'=>'Africa','MZ'=>'Africa',
                'NA'=>'Africa','NE'=>'Africa','NG'=>'Africa','RE'=>'Africa','RW'=>'Africa',
                'ST'=>'Africa','SN'=>'Africa','SL'=>'Africa','SO'=>'Africa','ZA'=>'Africa',
                'SS'=>'Africa','SD'=>'Africa','SZ'=>'Africa','TZ'=>'Africa','TG'=>'Africa',
                'TN'=>'Africa','UG'=>'Africa','EH'=>'Africa','ZM'=>'Africa','ZW'=>'Africa',
                'YT'=>'Africa','IO'=>'Africa',
                // Asia
                'AF'=>'Asia','AM'=>'Asia','AZ'=>'Asia','BH'=>'Asia','BD'=>'Asia',
                'BT'=>'Asia','BN'=>'Asia','KH'=>'Asia','CN'=>'Asia','CY'=>'Asia',
                'GE'=>'Asia','HK'=>'Asia','IN'=>'Asia','ID'=>'Asia','IR'=>'Asia',
                'IQ'=>'Asia','IL'=>'Asia','JP'=>'Asia','JO'=>'Asia','KZ'=>'Asia',
                'KW'=>'Asia','KG'=>'Asia','LA'=>'Asia','LB'=>'Asia','MO'=>'Asia',
                'MY'=>'Asia','MV'=>'Asia','MN'=>'Asia','MM'=>'Asia','NP'=>'Asia',
                'KP'=>'Asia','OM'=>'Asia','PK'=>'Asia','PS'=>'Asia','PH'=>'Asia',
                'QA'=>'Asia','SA'=>'Asia','SG'=>'Asia','KR'=>'Asia','LK'=>'Asia',
                'SY'=>'Asia','TW'=>'Asia','TJ'=>'Asia','TH'=>'Asia','TL'=>'Asia',
                'TR'=>'Asia','TM'=>'Asia','AE'=>'Asia','UZ'=>'Asia','VN'=>'Asia',
                'YE'=>'Asia',
                // Europe
                'AL'=>'Europe','AD'=>'Europe','AT'=>'Europe','BY'=>'Europe','BE'=>'Europe',
                'BA'=>'Europe','BG'=>'Europe','HR'=>'Europe','CZ'=>'Europe','DK'=>'Europe',
                'EE'=>'Europe','FI'=>'Europe','FR'=>'Europe','DE'=>'Europe','GR'=>'Europe',
                'HU'=>'Europe','IS'=>'Europe','IE'=>'Europe','IT'=>'Europe','XK'=>'Europe',
                'LV'=>'Europe','LI'=>'Europe','LT'=>'Europe','LU'=>'Europe','MK'=>'Europe',
                'MT'=>'Europe','MD'=>'Europe','MC'=>'Europe','ME'=>'Europe','NL'=>'Europe',
                'NO'=>'Europe','PL'=>'Europe','PT'=>'Europe','RO'=>'Europe','RU'=>'Europe',
                'SM'=>'Europe','RS'=>'Europe','SK'=>'Europe','SI'=>'Europe','ES'=>'Europe',
                'SE'=>'Europe','CH'=>'Europe','UA'=>'Europe','GB'=>'Europe','VA'=>'Europe',
                'GI'=>'Europe','GG'=>'Europe','JE'=>'Europe','IM'=>'Europe','AX'=>'Europe',
                'FO'=>'Europe','SJ'=>'Europe',
                // North America
                'AG'=>'North America','BS'=>'North America','BB'=>'North America',
                'BZ'=>'North America','CA'=>'North America','CR'=>'North America',
                'CU'=>'North America','DM'=>'North America','DO'=>'North America',
                'SV'=>'North America','GD'=>'North America','GT'=>'North America',
                'HT'=>'North America','HN'=>'North America','JM'=>'North America',
                'MX'=>'North America','NI'=>'North America','PA'=>'North America',
                'KN'=>'North America','LC'=>'North America','VC'=>'North America',
                'TT'=>'North America','US'=>'North America','PR'=>'North America',
                'VI'=>'North America','TC'=>'North America','KY'=>'North America',
                'BM'=>'North America','AW'=>'North America','CW'=>'North America',
                'MQ'=>'North America','GP'=>'North America','MS'=>'North America',
                'AI'=>'North America','VG'=>'North America','PM'=>'North America',
                // South America
                'AR'=>'South America','BO'=>'South America','BR'=>'South America',
                'CL'=>'South America','CO'=>'South America','EC'=>'South America',
                'GY'=>'South America','PY'=>'South America','PE'=>'South America',
                'SR'=>'South America','UY'=>'South America','VE'=>'South America',
                'GF'=>'South America','FK'=>'South America',
                // Oceania
                'AU'=>'Oceania','FJ'=>'Oceania','KI'=>'Oceania','MH'=>'Oceania',
                'FM'=>'Oceania','NR'=>'Oceania','NZ'=>'Oceania','PW'=>'Oceania',
                'PG'=>'Oceania','WS'=>'Oceania','SB'=>'Oceania','TO'=>'Oceania',
                'TV'=>'Oceania','VU'=>'Oceania','CK'=>'Oceania','NU'=>'Oceania',
                'TK'=>'Oceania','WF'=>'Oceania','PF'=>'Oceania','NC'=>'Oceania',
                'GU'=>'Oceania','MP'=>'Oceania','AS'=>'Oceania','NF'=>'Oceania',
                'CX'=>'Oceania','CC'=>'Oceania',
                // Antarctica
                'AQ'=>'Antarctica',
            );
        }
        $code = strtoupper( $code );
        return $map[ $code ] ?? 'Unknown';
    }

    /**
     * True when at least one geo source is configured and ready.
     * For 'cloudflare' always returns true (headers appear on live visitor requests).
     *
     * For 'auto', Cloudflare counts too: lookup() falls back to its country
     * header when there is no local database, so a Cloudflare site with no
     * download IS recording countries. Without this, such a site was told
     * "Visitor countries are not being recorded" and had its whole Geography
     * report hidden behind "not yet configured" while the data piled up. The
     * header is read from the current (admin) request, which comes through the
     * same Cloudflare proxy as the visitors' requests.
     */
    public static function is_available(): bool {
        $source = get_option( 'greenorb_statistics_geo_source', 'auto' );
        if ( $source === 'cloudflare' ) return true;
        if ( $source === 'auto' && self::is_cloudflare_available() ) return true;
        if ( $source === 'maxmind' || $source === 'auto' ) {
            if ( file_exists( self::db_path() ) ) return true;
        }
        if ( $source === 'dbip' || $source === 'auto' ) {
            if ( file_exists( self::dbip_db_path() ) ) return true;
        }
        return false;
    }

    /** Option: record the country only — no town, region, postcode or map position. */
    const OPTION_COUNTRY_ONLY = 'greenorb_statistics_geo_country_only';

    /**
     * True when the owner has chosen to record visitors' country only.
     *
     * City-level location plus a visit time can be enough to work out who a
     * visitor was on a low-traffic site, so this is the data-minimising choice.
     * Off by default. Read by the visit recorder, which drops everything finer
     * than the country before the row is written, and by the geo backfill,
     * which then copies the country alone.
     */
    public static function country_only(): bool {
        return (bool) get_option( self::OPTION_COUNTRY_ONLY, false );
    }

    /** True when the CF-IPCountry header is present in the current request. */
    public static function is_cloudflare_available(): bool {
        return isset( $_SERVER['HTTP_CF_IPCOUNTRY'] );
    }

    /**
     * Get the file modification time of the best available database, or null.
     */
    public static function db_last_updated(): ?string {
        $path = self::db_path();
        if ( ! file_exists( $path ) ) return null;
        return gmdate( 'Y-m-d', filemtime( $path ) );
    }

    /**
     * Age of the database in whole days, or null if not present.
     */
    public static function db_age_days(): ?int {
        $path = self::db_path();
        if ( ! file_exists( $path ) ) return null;
        return (int) floor( ( time() - filemtime( $path ) ) / DAY_IN_SECONDS );
    }

    /** Last-updated date string for the DB-IP Lite database, or null. */
    public static function dbip_db_last_updated(): ?string {
        $path = self::dbip_db_path();
        if ( ! file_exists( $path ) ) return null;
        return gmdate( 'Y-m-d', filemtime( $path ) );
    }

    /** Age of the DB-IP Lite database in days, or null if not present. */
    public static function dbip_db_age_days(): ?int {
        $path = self::dbip_db_path();
        if ( ! file_exists( $path ) ) return null;
        return (int) floor( ( time() - filemtime( $path ) ) / DAY_IN_SECONDS );
    }


    // ── Database download & update ───────────────────────────────────────────

    /**
     * Download the GeoLite2-City database directly from MaxMind.
     *
     * MaxMind stopped permitting redistribution of GeoLite2 in 2019, so a free
     * MaxMind licence key is REQUIRED — the database is fetched from MaxMind's
     * official licence-key URL (a tar.gz extracted with extract_mmdb()). Without a
     * key this returns a WP_Error; sites wanting a no-account option should use
     * DB-IP Lite (download_dbip_database()), which is CC BY 4.0 and redistributable.
     *
     * @param  string $licence_key  MaxMind licence key (required; empty = WP_Error)
     * @return true|\WP_Error        true on success, WP_Error on failure
     */
    public static function download_database( string $licence_key = '' ) {
        // MaxMind no longer permits redistributing GeoLite2 (policy change in 2019),
        // so a free MaxMind licence key is REQUIRED — the database is fetched
        // directly from MaxMind with the user's own key. Sites that want a
        // no-account option should use DB-IP Lite instead (download_dbip_database()),
        // which is published under CC BY 4.0 and may be redistributed with attribution.
        if ( empty( $licence_key ) ) {
            return new \WP_Error(
                'maxmind_key_required',
                'MaxMind GeoLite2 requires a free MaxMind licence key. Add your key in the Geography settings, or use DB-IP Lite — the free, no-account database recommended for most sites.'
            );
        }

        // Large download + extract: lift the execution-time limit where the host allows it,
        // so a 30-second shared-host cap can't kill the transfer mid-stream.
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,WordPress.PHP.NoSilencedErrors.Discouraged -- Guarded by function_exists() above; unpacking a ~40MB geo database can outlast the default limit on shared hosting.
        }

        // Ensure the storage directory exists and is protected
        $dir = self::db_dir();
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
            // Block direct HTTP access on Apache. Non-Apache servers (Nginx, IIS)
            // ignore .htaccess but also don't serve .mmdb files as PHP, so the
            // database is safe either way.
            file_put_contents( $dir . '/.htaccess', 'deny from all' );
            file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
        }

        // ── MaxMind official URL (licence key provided) ──────────────────────
        // GeoLite2-City contains all country data plus city and region/subdivision
        // fields (~60 MB vs ~6 MB for Country-only). Delivered as tar.gz.
        //
        // Filter: 'greenorb_statistics_geo_download_url' ( string $url, string $type )
        //   $type = 'maxmind'
        // Use this to redirect to a self-hosted MaxMind proxy or an internal mirror
        // that accepts the same query parameters (edition_id, license_key, suffix).
        // The filter receives the base URL; query args are appended after the filter runs.
        // Example:
        //   add_filter( 'greenorb_statistics_geo_download_url', function( $url, $type ) {
        //       return $type === 'maxmind' ? 'https://proxy.example.com/geoip_download' : $url;
        //   }, 10, 2 );
        $maxmind_base_url = (string) apply_filters(
            'greenorb_statistics_geo_download_url',
            'https://download.maxmind.com/app/geoip_download',
            'maxmind'
        );
        $url = add_query_arg( array(
            'edition_id'  => 'GeoLite2-City',
            'license_key' => $licence_key,
            'suffix'      => 'tar.gz',
        ), $maxmind_base_url );

        // Download using WordPress HTTP API (handles timeouts, SSL, redirects)
        $response = wp_remote_get( $url, array(
            'timeout'  => 120,
            'stream'   => true,
            'filename' => $dir . '/GeoLite2-City.tar.gz',
            // Explicit: WordPress would otherwise send the site's URL and version.
            'headers'  => array( 'User-Agent' => greenorb_statistics_http_user_agent() ),
        ) );

        if ( is_wp_error( $response ) ) {
            @unlink( $dir . '/GeoLite2-City.tar.gz' );
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code === 401 ) {
            @unlink( $dir . '/GeoLite2-City.tar.gz' );
            return new \WP_Error( 'invalid_key', 'Invalid MaxMind licence key. Please check your key in the Geography settings.' );
        }
        if ( $code !== 200 ) {
            @unlink( $dir . '/GeoLite2-City.tar.gz' );
            return new \WP_Error( 'download_failed', 'MaxMind returned HTTP ' . $code . '. Please try again later.' );
        }

        // Extract the .mmdb file from the tar.gz archive
        $result = self::extract_mmdb( $dir . '/GeoLite2-City.tar.gz', $dir );
        @unlink( $dir . '/GeoLite2-City.tar.gz' ); // Clean up archive

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        update_option( 'greenorb_statistics_geo_db_updated', current_time( 'mysql' ) );
        return true;
    }

    /**
     * Extract the .mmdb file from a MaxMind tar.gz archive.
     * Handles both GeoLite2-City and GeoLite2-Country archives — the output
     * filename is derived from the archive entry (City.mmdb or Country.mmdb).
     */
    private static function extract_mmdb( string $archive_path, string $dest_dir ) {
        if ( ! file_exists( $archive_path ) ) {
            return new \WP_Error( 'no_archive', 'Downloaded archive not found.' );
        }

        // PHP's PharData can handle tar.gz
        if ( ! class_exists( 'PharData' ) ) {
            return new \WP_Error( 'no_phar', 'PHP PharData extension is required to extract the database. Please ask your host to enable it.' );
        }

        // A GeoLite2-City .mmdb is ~60 MB and is read into memory briefly during
        // extraction (streaming reads from a compressed phar entry are unreliable,
        // so file_get_contents is the only dependable method), so lift the memory
        // limit where the host allows it.
        if ( function_exists( 'wp_raise_memory_limit' ) ) {
            wp_raise_memory_limit( 'admin' );
        }

        try {
            $phar = new \PharData( $archive_path );
            // The archive contains a versioned folder, e.g. GeoLite2-City_20240101/.
            // Read the .mmdb entry into a temp file, validate it, then atomically
            // move it into place — so a failed/partial extract never corrupts the
            // live database that lookups are reading.
            foreach ( new \RecursiveIteratorIterator( $phar ) as $file ) {
                if ( substr( $file->getFilename(), -5 ) !== '.mmdb' ) {
                    continue;
                }
                $out_name  = strpos( $file->getFilename(), 'City' ) !== false
                    ? 'GeoLite2-City.mmdb'
                    : 'GeoLite2-Country.mmdb';
                $dest_path = $dest_dir . '/' . $out_name;
                $tmp_path  = $dest_path . '.tmp';
                $content   = file_get_contents( $file->getPathname() );
                if ( $content === false || file_put_contents( $tmp_path, $content ) === false ) {
                    unset( $content );
                    @unlink( $tmp_path );
                    return new \WP_Error( 'extract_failed', 'Could not write the extracted database (memory or disk limit?).' );
                }
                unset( $content ); // free the ~60 MB buffer before validating/renaming
                return self::commit_mmdb( $tmp_path, $dest_path );
            }
            return new \WP_Error( 'mmdb_not_found', 'Could not find .mmdb file inside the downloaded archive.' );
        } catch ( \Exception $e ) {
            return new \WP_Error( 'extract_failed', 'Failed to extract database: ' . $e->getMessage() );
        }
    }


    /**
     * Download the DB-IP Lite city database (free, no account required).
     * Served via jsDelivr CDN from the dbip-city-lite npm package. No account or API key required.
     *
     * @return true|WP_Error
     */
    public static function download_dbip_database() {
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,WordPress.PHP.NoSilencedErrors.Discouraged -- Guarded by function_exists() above; unpacking a ~40MB geo database can outlast the default limit on shared hosting.
        }
        $dir = self::db_dir();
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
            file_put_contents( $dir . '/.htaccess', 'deny from all' );
            file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
        }

        // DB-IP city-lite is published as a free npm package (https://www.npmjs.com/package/dbip-city-lite)
        // and served via the jsDelivr open-source CDN. No account or API key required.
        // Updated on the 1st of each month by DB-IP under the CC BY 4.0 licence.
        $gz_path = $dir . '/dbip-city-lite.mmdb.gz';
        // Requested only on an explicit act by the site owner: the setup
        // wizard's geography step, the Download button, or the weekly refresh
        // they opted into. Disclosed in readme.txt under "External services".
        $url     = 'https://cdn.jsdelivr.net/npm/dbip-city-lite/dbip-city-lite.mmdb.gz'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent

        $response = wp_remote_get( $url, array(
            'timeout'  => 300,
            'stream'   => true,
            'filename' => $gz_path,
            // Explicit: WordPress would otherwise send the site's URL and version.
            'headers'  => array( 'User-Agent' => greenorb_statistics_http_user_agent() ),
        ) );

        if ( is_wp_error( $response ) ) {
            @unlink( $gz_path );
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code !== 200 ) {
            @unlink( $gz_path );
            return new \WP_Error( 'download_failed', 'DB-IP city-lite download failed (HTTP ' . $code . '). Please try again later.' );
        }

        $result = self::extract_gz( $gz_path, self::dbip_db_path() );
        @unlink( $gz_path );

        if ( is_wp_error( $result ) ) return $result;

        update_option( 'greenorb_statistics_dbip_db_updated', current_time( 'mysql' ) );
        return true;
    }

    /**
     * Install a MANUALLY-UPLOADED geo database.
     *
     * For hosts that block outbound HTTP (so the automatic download can't reach
     * jsDelivr / MaxMind): the admin downloads the database elsewhere and uploads
     * it here. Accepts a raw .mmdb, a gzip'd .mmdb.gz, or a MaxMind .tar.gz. The
     * file is always validated as a complete MaxMind-DB-format database before it
     * atomically replaces the live file, so a bad/partial upload can't break lookups.
     *
     * The file is taken in through wp_handle_upload() rather than being moved off
     * the temp path by hand: it applies the server's upload limits, sanitises the
     * filename, sets sane permissions, and checks the extension against the
     * whitelist below. Our own MaxMind-DB format validation still runs before
     * anything replaces a live database -- a MIME sniff cannot tell a valid
     * database from a corrupt one, so it is a first gate, not the only one.
     *
     * @param  array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     *                               One $_FILES entry.
     * @param  string $original_name Original upload filename (used to detect the format).
     * @param  string $target        'dbip' | 'maxmind-city' | 'maxmind-country'.
     * @return true|\WP_Error
     */
    public static function install_uploaded_database( array $file, string $original_name, string $target ) {
        $dest_map = array(
            'dbip'            => self::dbip_db_path(),
            'maxmind-city'    => self::city_db_path(),
            'maxmind-country' => self::country_db_path(),
        );
        if ( ! isset( $dest_map[ $target ] ) ) {
            return new \WP_Error( 'bad_target', 'Please choose which database the uploaded file is for.' );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        // libmagic reports gzip as application/gzip on current builds and
        // application/x-gzip on older ones. wp_check_filetype_and_ext() demands an
        // exact match for non-media types, so without this a perfectly good
        // upload is rejected on some hosts. Scoped to this one call.
        $accept_gzip_alias = static function ( $checked, $unused_file, $filename, $unused_mimes, $real_mime ) {
            $aliases = array( 'application/x-gzip', 'application/gzip', 'application/x-gtar' );
            if ( ! empty( $checked['type'] ) || ! in_array( (string) $real_mime, $aliases, true ) ) {
                return $checked;
            }
            $lower = strtolower( (string) $filename );
            if ( substr( $lower, -3 ) === '.gz' || substr( $lower, -4 ) === '.tgz' ) {
                $checked['ext']  = ( substr( $lower, -4 ) === '.tgz' ) ? 'tgz' : 'gz';
                $checked['type'] = 'application/gzip';
            }
            return $checked;
        };
        add_filter( 'wp_check_filetype_and_ext', $accept_gzip_alias, 10, 5 );

        $upload = wp_handle_upload(
            $file,
            array(
                // Not a POST from a form WordPress generated, so its own form
                // check does not apply; the caller has already verified the
                // nonce and the MANAGE capability.
                'test_form' => false,
                'mimes'     => array(
                    'mmdb'    => 'application/octet-stream',
                    'gz'      => 'application/gzip',
                    'tgz'     => 'application/gzip',
                ),
            )
        );
        remove_filter( 'wp_check_filetype_and_ext', $accept_gzip_alias, 10 );

        if ( isset( $upload['error'] ) ) {
            return new \WP_Error( 'bad_upload', (string) $upload['error'] );
        }
        if ( empty( $upload['file'] ) || ! is_readable( $upload['file'] ) ) {
            return new \WP_Error( 'bad_upload', 'No valid uploaded file was received.' );
        }
        $tmp_file = $upload['file'];

        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,WordPress.PHP.NoSilencedErrors.Discouraged -- Guarded by function_exists() above; unpacking a ~40MB geo database can outlast the default limit on shared hosting.
        }

        $dir = self::db_dir();
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
            file_put_contents( $dir . '/.htaccess', 'deny from all' );
            file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
        }

        $dest        = $dest_map[ $target ];
        $name        = strtolower( $original_name );
        $updated_opt = ( $target === 'dbip' ) ? 'greenorb_statistics_dbip_db_updated' : 'greenorb_statistics_geo_db_updated';
        $suffix      = wp_generate_password( 8, false );

        // MaxMind .tar.gz archive — extract_mmdb() derives City/Country from its contents.
        if ( substr( $name, -7 ) === '.tar.gz' || substr( $name, -4 ) === '.tgz' ) {
            $work = $dir . '/upload-' . $suffix . '.tar.gz';
            // wp_handle_upload() has already placed the file safely inside the
            // uploads directory; this just moves it to our own working path.
            if ( ! @rename( $tmp_file, $work ) ) {
                @unlink( $tmp_file );
                return new \WP_Error( 'move_failed', 'Could not save the uploaded archive. Check the uploads directory permissions.' );
            }
            $result = self::extract_mmdb( $work, $dir );
            @unlink( $work );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            update_option( $updated_opt, current_time( 'mysql' ) );
            return true;
        }

        // gzip'd .mmdb.gz
        if ( substr( $name, -3 ) === '.gz' ) {
            $work = $dir . '/upload-' . $suffix . '.gz';
            if ( ! @rename( $tmp_file, $work ) ) {
                @unlink( $tmp_file );
                return new \WP_Error( 'move_failed', 'Could not save the uploaded file. Check the uploads directory permissions.' );
            }
            $result = self::extract_gz( $work, $dest );
            @unlink( $work );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            update_option( $updated_opt, current_time( 'mysql' ) );
            return true;
        }

        // Raw .mmdb — move to a temp path, validate, then atomically swap it in.
        if ( substr( $name, -5 ) === '.mmdb' ) {
            $tmp_dest = $dest . '.tmp';
            if ( ! @rename( $tmp_file, $tmp_dest ) ) {
                @unlink( $tmp_file );
                return new \WP_Error( 'move_failed', 'Could not save the uploaded file. Check the uploads directory permissions.' );
            }
            $result = self::commit_mmdb( $tmp_dest, $dest );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            update_option( $updated_opt, current_time( 'mysql' ) );
            return true;
        }

        // Nothing matched -- don't leave the upload lying around in uploads/.
        @unlink( $tmp_file );
        return new \WP_Error( 'bad_type', 'Unsupported file type. Upload a .mmdb file, or a .mmdb.gz / .tar.gz that contains one.' );
    }

    /**
     * Decompress a .gz file to a destination path.
     *
     * Writes to a temp file first and only renames it over the live database once
     * it passes an integrity check — so a transfer killed mid-stream (e.g. by a
     * shared-host execution-time limit) can never leave a truncated DB in place.
     */
    private static function extract_gz( string $gz_path, string $dest_path ) {
        if ( ! function_exists( 'gzopen' ) ) {
            return new \WP_Error( 'no_zlib', 'PHP zlib extension is required to extract the DB-IP database. Please ask your host to enable it.' );
        }

        $gz = @gzopen( $gz_path, 'rb' );
        if ( $gz === false ) {
            return new \WP_Error( 'gz_open_failed', 'Could not open the compressed database file.' );
        }

        $tmp_path = $dest_path . '.tmp';
        $out      = @fopen( $tmp_path, 'wb' );
        if ( $out === false ) {
            gzclose( $gz );
            return new \WP_Error( 'file_write_failed', 'Could not write database file. Check the uploads directory permissions.' );
        }

        while ( ! gzeof( $gz ) ) {
            $chunk = gzread( $gz, 65536 );
            if ( $chunk === false ) {
                break;
            }
            if ( fwrite( $out, $chunk ) === false ) {
                fclose( $out );
                gzclose( $gz );
                @unlink( $tmp_path );
                return new \WP_Error( 'file_write_failed', 'Failed while writing the database (disk full?).' );
            }
        }

        gzclose( $gz );
        fclose( $out );

        return self::commit_mmdb( $tmp_path, $dest_path );
    }

    /**
     * Validate a freshly-written .mmdb temp file and atomically move it into place.
     * Returns true on success, or a WP_Error (after removing the temp file) on failure.
     */
    private static function commit_mmdb( string $tmp_path, string $dest_path ) {
        if ( ! self::looks_like_valid_mmdb( $tmp_path ) ) {
            @unlink( $tmp_path );
            return new \WP_Error( 'invalid_db', 'The downloaded database looks incomplete or corrupt. Please run the download again.' );
        }
        if ( ! @rename( $tmp_path, $dest_path ) ) {
            @unlink( $tmp_path );
            return new \WP_Error( 'file_write_failed', 'Could not replace the database file. Check the uploads directory permissions.' );
        }
        return true;
    }

    /**
     * Sanity-check that a file is a complete MaxMind-DB-format database.
     *
     * Both MaxMind GeoLite2 and DB-IP Lite use the MaxMind DB format, whose metadata
     * section is introduced by a fixed marker near the end of the file. Its presence
     * (plus a sane minimum size) means the file downloaded and extracted without truncation.
     */
    private static function looks_like_valid_mmdb( string $path ): bool {
        if ( ! is_file( $path ) ) {
            return false;
        }
        $size = filesize( $path );
        if ( $size === false || $size < 1024 * 100 ) {
            return false;
        }
        $marker = "\xab\xcd\xefMaxMind.com";
        $read   = (int) min( $size, 256 * 1024 );
        $fh     = @fopen( $path, 'rb' );
        if ( ! $fh ) {
            return false;
        }
        @fseek( $fh, $size - $read );
        $tail = fread( $fh, $read );
        fclose( $fh );
        return is_string( $tail ) && strpos( $tail, $marker ) !== false;
    }


    // ── Lookup implementations ────────────────────────────────────────────────

    /**
     * Read Cloudflare geo headers set by Cloudflare's proxy.
     *
     * CF-IPCountry is available on ALL Cloudflare plans (including free).
     * CF-IPCity, CF-Region, CF-IPContinent, CF-IPLatitude, CF-IPLongitude,
     * and CF-Postal-Code are available on Cloudflare Pro and higher plans.
     * When the extra headers are absent (free plan) city/region etc. are null
     * but country code + resolved name are still returned.
     *
     * Returns null for unknown/Tor exit nodes (XX, T1) or when header is absent.
     */
    private static function lookup_via_cloudflare(): ?array {
        $code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ) );
        if ( strlen( $code ) !== 2 || in_array( $code, array( 'XX', 'T1', '--' ), true ) ) {
            return null;
        }

        // Resolve full country name from the ISO code using the built-in lookup table.
        $name = self::get_country_name( $code );

        // Read the extra headers available on Cloudflare Pro+ plans.
        // These are null on the free plan — the visit is still recorded with country data.
        $city        = isset( $_SERVER['HTTP_CF_IPCITY'] )     ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCITY'] ) )     : null;
        $region      = isset( $_SERVER['HTTP_CF_REGION'] )     ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_REGION'] ) )     : null;
        $continent   = isset( $_SERVER['HTTP_CF_IPCONTINENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCONTINENT'] ) ) : null;
        $latitude    = isset( $_SERVER['HTTP_CF_IPLATITUDE'] )  ? (float) $_SERVER['HTTP_CF_IPLATITUDE']                              : null;
        $longitude   = isset( $_SERVER['HTTP_CF_IPLONGITUDE'] ) ? (float) $_SERVER['HTTP_CF_IPLONGITUDE']                             : null;
        $postal_code = isset( $_SERVER['HTTP_CF_POSTAL_CODE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_POSTAL_CODE'] ) ) : null;

        // Cloudflare returns a 2-letter continent code (same codes used by MaxMind).
        // Expand it to the standard English continent name used throughout the plugin.
        static $continent_map = array(
            'AF' => 'Africa',
            'AN' => 'Antarctica',
            'AS' => 'Asia',
            'EU' => 'Europe',
            'NA' => 'North America',
            'OC' => 'Oceania',
            'SA' => 'South America',
        );
        $continent = $continent ? ( $continent_map[ strtoupper( $continent ) ] ?? $continent ) : null;

        return array(
            'code'        => $code,
            'name'        => $name,
            'city'        => $city ?: null,
            'region'      => $region ?: null,
            'continent'   => $continent,
            'latitude'    => $latitude,
            'longitude'   => $longitude,
            'postal_code' => $postal_code ?: null,
        );
    }

    /**
     * Resolve a full country name from an ISO 3166-1 alpha-2 code.
     * Used to populate country_name when the geo source returns a code only
     * (e.g. Cloudflare free plan).
     *
     * @param  string $code  2-letter ISO code, e.g. 'GB'
     * @return string|null   Full name, e.g. 'United Kingdom', or null if unknown
     */
    public static function get_country_name( string $code ): ?string {
        return self::country_names()[ strtoupper( $code ) ] ?? null;
    }

    /**
     * Every known country, ISO 3166-1 alpha-2 code => English name — the table
     * behind get_country_name(), also used to list countries in pickers.
     *
     * @return array<string, string>
     */
    public static function country_names(): array {
        static $map = null;
        if ( $map === null ) {
            $map = array(
                'AF' => 'Afghanistan',         'AX' => 'Åland Islands',          'AL' => 'Albania',
                'DZ' => 'Algeria',             'AS' => 'American Samoa',          'AD' => 'Andorra',
                'AO' => 'Angola',              'AI' => 'Anguilla',                'AQ' => 'Antarctica',
                'AG' => 'Antigua and Barbuda', 'AR' => 'Argentina',               'AM' => 'Armenia',
                'AW' => 'Aruba',               'AU' => 'Australia',               'AT' => 'Austria',
                'AZ' => 'Azerbaijan',          'BS' => 'Bahamas',                 'BH' => 'Bahrain',
                'BD' => 'Bangladesh',          'BB' => 'Barbados',                'BY' => 'Belarus',
                'BE' => 'Belgium',             'BZ' => 'Belize',                  'BJ' => 'Benin',
                'BM' => 'Bermuda',             'BT' => 'Bhutan',                  'BO' => 'Bolivia',
                'BQ' => 'Bonaire, Sint Eustatius and Saba',                        'BA' => 'Bosnia and Herzegovina',
                'BW' => 'Botswana',            'BR' => 'Brazil',                  'IO' => 'British Indian Ocean Territory',
                'BN' => 'Brunei',              'BG' => 'Bulgaria',                'BF' => 'Burkina Faso',
                'BI' => 'Burundi',             'CV' => 'Cape Verde',              'KH' => 'Cambodia',
                'CM' => 'Cameroon',            'CA' => 'Canada',                  'KY' => 'Cayman Islands',
                'CF' => 'Central African Republic',                                'TD' => 'Chad',
                'CL' => 'Chile',               'CN' => 'China',                   'CX' => 'Christmas Island',
                'CC' => 'Cocos (Keeling) Islands',                                 'CO' => 'Colombia',
                'KM' => 'Comoros',             'CG' => 'Congo',                   'CD' => 'Congo (Democratic Republic)',
                'CK' => 'Cook Islands',        'CR' => 'Costa Rica',              'CI' => "Côte d'Ivoire",
                'HR' => 'Croatia',             'CU' => 'Cuba',                    'CW' => 'Curaçao',
                'CY' => 'Cyprus',              'CZ' => 'Czech Republic',          'DK' => 'Denmark',
                'DJ' => 'Djibouti',            'DM' => 'Dominica',                'DO' => 'Dominican Republic',
                'EC' => 'Ecuador',             'EG' => 'Egypt',                   'SV' => 'El Salvador',
                'GQ' => 'Equatorial Guinea',   'ER' => 'Eritrea',                 'EE' => 'Estonia',
                'SZ' => 'Eswatini',            'ET' => 'Ethiopia',                'FK' => 'Falkland Islands',
                'FO' => 'Faroe Islands',       'FJ' => 'Fiji',                    'FI' => 'Finland',
                'FR' => 'France',              'GF' => 'French Guiana',           'PF' => 'French Polynesia',
                'TF' => 'French Southern Territories',                             'GA' => 'Gabon',
                'GM' => 'Gambia',              'GE' => 'Georgia',                 'DE' => 'Germany',
                'GH' => 'Ghana',               'GI' => 'Gibraltar',               'GR' => 'Greece',
                'GL' => 'Greenland',           'GD' => 'Grenada',                 'GP' => 'Guadeloupe',
                'GU' => 'Guam',                'GT' => 'Guatemala',               'GG' => 'Guernsey',
                'GN' => 'Guinea',              'GW' => 'Guinea-Bissau',           'GY' => 'Guyana',
                'HT' => 'Haiti',               'HM' => 'Heard Island and McDonald Islands',
                'VA' => 'Holy See (Vatican)',   'HN' => 'Honduras',                'HK' => 'Hong Kong',
                'HU' => 'Hungary',             'IS' => 'Iceland',                 'IN' => 'India',
                'ID' => 'Indonesia',           'IR' => 'Iran',                    'IQ' => 'Iraq',
                'IE' => 'Ireland',             'IM' => 'Isle of Man',             'IL' => 'Israel',
                'IT' => 'Italy',               'JM' => 'Jamaica',                 'JP' => 'Japan',
                'JE' => 'Jersey',              'JO' => 'Jordan',                  'KZ' => 'Kazakhstan',
                'KE' => 'Kenya',               'KI' => 'Kiribati',                'KP' => 'North Korea',
                'KR' => 'South Korea',         'KW' => 'Kuwait',                  'KG' => 'Kyrgyzstan',
                'LA' => "Lao People's Democratic Republic",                        'LV' => 'Latvia',
                'LB' => 'Lebanon',             'LS' => 'Lesotho',                 'LR' => 'Liberia',
                'LY' => 'Libya',               'LI' => 'Liechtenstein',           'LT' => 'Lithuania',
                'LU' => 'Luxembourg',          'MO' => 'Macao',                   'MG' => 'Madagascar',
                'MW' => 'Malawi',              'MY' => 'Malaysia',                'MV' => 'Maldives',
                'ML' => 'Mali',                'MT' => 'Malta',                   'MH' => 'Marshall Islands',
                'MQ' => 'Martinique',          'MR' => 'Mauritania',              'MU' => 'Mauritius',
                'YT' => 'Mayotte',             'MX' => 'Mexico',                  'FM' => 'Micronesia',
                'MD' => 'Moldova',             'MC' => 'Monaco',                  'MN' => 'Mongolia',
                'ME' => 'Montenegro',          'MS' => 'Montserrat',              'MA' => 'Morocco',
                'MZ' => 'Mozambique',          'MM' => 'Myanmar',                 'NA' => 'Namibia',
                'NR' => 'Nauru',               'NP' => 'Nepal',                   'NL' => 'Netherlands',
                'NC' => 'New Caledonia',       'NZ' => 'New Zealand',             'NI' => 'Nicaragua',
                'NE' => 'Niger',               'NG' => 'Nigeria',                 'NU' => 'Niue',
                'NF' => 'Norfolk Island',      'MK' => 'North Macedonia',         'MP' => 'Northern Mariana Islands',
                'NO' => 'Norway',              'OM' => 'Oman',                    'PK' => 'Pakistan',
                'PW' => 'Palau',               'PS' => 'Palestine',               'PA' => 'Panama',
                'PG' => 'Papua New Guinea',    'PY' => 'Paraguay',                'PE' => 'Peru',
                'PH' => 'Philippines',         'PN' => 'Pitcairn',                'PL' => 'Poland',
                'PT' => 'Portugal',            'PR' => 'Puerto Rico',             'QA' => 'Qatar',
                'RE' => 'Réunion',             'RO' => 'Romania',                 'RU' => 'Russia',
                'RW' => 'Rwanda',              'BL' => 'Saint Barthélemy',        'SH' => 'Saint Helena',
                'KN' => 'Saint Kitts and Nevis',                                   'LC' => 'Saint Lucia',
                'MF' => 'Saint Martin',        'PM' => 'Saint Pierre and Miquelon',
                'VC' => 'Saint Vincent and the Grenadines',                        'WS' => 'Samoa',
                'SM' => 'San Marino',          'ST' => 'Sao Tome and Principe',   'SA' => 'Saudi Arabia',
                'SN' => 'Senegal',             'RS' => 'Serbia',                  'SC' => 'Seychelles',
                'SL' => 'Sierra Leone',        'SG' => 'Singapore',               'SX' => 'Sint Maarten',
                'SK' => 'Slovakia',            'SI' => 'Slovenia',                'SB' => 'Solomon Islands',
                'SO' => 'Somalia',             'ZA' => 'South Africa',            'GS' => 'South Georgia',
                'SS' => 'South Sudan',         'ES' => 'Spain',                   'LK' => 'Sri Lanka',
                'SD' => 'Sudan',               'SR' => 'Suriname',                'SJ' => 'Svalbard and Jan Mayen',
                'SE' => 'Sweden',              'CH' => 'Switzerland',             'SY' => 'Syria',
                'TW' => 'Taiwan',              'TJ' => 'Tajikistan',              'TZ' => 'Tanzania',
                'TH' => 'Thailand',            'TL' => 'Timor-Leste',             'TG' => 'Togo',
                'TK' => 'Tokelau',             'TO' => 'Tonga',                   'TT' => 'Trinidad and Tobago',
                'TN' => 'Tunisia',             'TR' => 'Turkey',                  'TM' => 'Turkmenistan',
                'TC' => 'Turks and Caicos Islands',                                'TV' => 'Tuvalu',
                'UG' => 'Uganda',              'UA' => 'Ukraine',                 'AE' => 'United Arab Emirates',
                'GB' => 'United Kingdom',      'US' => 'United States',           'UM' => 'US Minor Outlying Islands',
                'UY' => 'Uruguay',             'UZ' => 'Uzbekistan',              'VU' => 'Vanuatu',
                'VE' => 'Venezuela',           'VN' => 'Vietnam',                 'VG' => 'British Virgin Islands',
                'VI' => 'US Virgin Islands',   'WF' => 'Wallis and Futuna',       'EH' => 'Western Sahara',
                'YE' => 'Yemen',               'ZM' => 'Zambia',                  'ZW' => 'Zimbabwe',
                'XK' => 'Kosovo',              'AN' => 'Netherlands Antilles',
            );
        }
        return $map;
    }

    /**
     * Unified MMDB lookup — works with both MaxMind GeoLite2 and DB-IP Lite.
     * Prefers the official GeoIP2 PHP library if installed via Composer.
     *
     * Results are cached in the WP object cache (group 'greenorb_statistics_geo') keyed
     * by a short hash of the IP so we never re-parse the binary tree for the
     * same visitor within a caching window. When no persistent cache backend is
     * active, the benefit is scoped to a single request; with Redis/Memcached it
     * persists for 24 hours.
     */
    private static function lookup_via_mmdb( string $ip, string $db_path ): ?array {
        $cache_key = 'geo_' . substr( md5( $ip ), 0, 16 );
        $cached    = wp_cache_get( $cache_key, 'greenorb_statistics_geo' );
        if ( $cached !== false ) {
            return $cached === 'null' ? null : $cached;
        }

        if ( class_exists( '\GeoIp2\Database\Reader' ) ) {
            $result = self::lookup_via_geoip2_library( $ip, $db_path );
        } else {
            $result = self::lookup_via_builtin_reader( $ip, $db_path );
        }

        wp_cache_set( $cache_key, $result === null ? 'null' : $result, 'greenorb_statistics_geo', DAY_IN_SECONDS );
        return $result;
    }

    /**
     * Lookup using the official MaxMind GeoIP2 PHP library (Composer install).
     * Uses the City reader when the City database is active (returns city + region too).
     */
    private static function lookup_via_geoip2_library( string $ip, string $db_path ): ?array {
        try {
            $reader  = new \GeoIp2\Database\Reader( $db_path );
            $is_city = ( $db_path === self::city_db_path() || $db_path === self::dbip_db_path() );
            if ( $is_city ) {
                $record = $reader->city( $ip );
                return array(
                    'code'        => $record->country->isoCode                  ?? null,
                    'name'        => $record->country->name                      ?? null,
                    'city'        => $record->city->name                         ?? null,
                    'region'      => $record->mostSpecificSubdivision->name      ?? null,
                    'continent'   => $record->continent->name                    ?? null,
                    'latitude'    => $record->location->latitude                 ?? null,
                    'longitude'   => $record->location->longitude                ?? null,
                    'postal_code' => $record->postal->code                       ?? null,
                );
            }
            $record = $reader->country( $ip );
            return array(
                'code'        => $record->country->isoCode ?? null,
                'name'        => $record->country->name    ?? null,
                'city'        => null,
                'region'      => null,
                'continent'   => $record->continent->name  ?? null,
                'latitude'    => null,
                'longitude'   => null,
                'postal_code' => null,
            );
        } catch ( \Exception $e ) {
            return null; // Private IP, lookup failure, etc.
        }
    }

    /**
     * Lightweight built-in .mmdb reader.
     *
     * The MaxMind DB (.mmdb) binary format consists of:
     *   1. A data section (variable-length records)
     *   2. A search tree (binary tree for IP lookup)
     *   3. Metadata (at the end of the file, after a separator)
     *
     * This reader implements enough of the spec to extract country code and
     * name from GeoLite2-Country databases. It handles IPv4 and IPv6.
     *
     * Reference: https://maxmind.github.io/MaxMind-DB/
     *
     * The reader instance is cached in a static variable so the ~60 MB database
     * file is read from disk at most once per PHP process, regardless of how
     * many geo lookups occur within a single request.
     */
    private static function lookup_via_builtin_reader( string $ip, string $db_path ): ?array {
        static $readers = array();
        try {
            if ( ! isset( $readers[ $db_path ] ) ) {
                $readers[ $db_path ] = new GreenOrbStatistics_MMDB_Reader( $db_path );
            }
            return $readers[ $db_path ]->country( $ip );
        } catch ( \Throwable $e ) {
            error_log( 'GreenOrb Statistics geo: MMDB reader failed for ' . basename( $db_path ) . ' — ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            return null;
        }
    }

    /**
     * Read MMDB file metadata for diagnostics without performing a lookup.
     * Returns node_count, record_size, ip_version, file_size, and test lookup
     * results for 8.8.8.8 (Google DNS — present in every geo database).
     *
     * @param  string $db_path  Absolute path to .mmdb file.
     * @return array|null  null if the file can't be opened.
     */
    public static function read_mmdb_info( string $db_path ): ?array {
        if ( ! file_exists( $db_path ) ) return null;
        try {
            $reader = new GreenOrbStatistics_MMDB_Reader( $db_path );
            $meta   = $reader->metadata();
            $test   = $reader->country( '8.8.8.8' );
            return array_merge( $meta, array( 'test_8888' => $test ) );
        } catch ( \Throwable $e ) {
            return array( 'error' => $e->getMessage() );
        }
    }
}


/**
 * GreenOrbStatistics_MMDB_Reader
 *
 * Pure-PHP, seek-based reader for MaxMind's .mmdb binary format.
 * Handles GeoLite2-City (country + city + region) and GeoLite2-Country (country only).
 * Covers both IPv4 and IPv6 addresses.
 *
 * Uses fopen() + fseek() + fread() instead of file_get_contents(), so only the
 * bytes needed for each IP lookup are read from disk (~100–300 bytes per lookup
 * vs the full ~60 MB with the old approach). Memory usage is negligible regardless
 * of which database edition is in use.
 */
class GreenOrbStatistics_MMDB_Reader {

    /** @var resource */
    private $fh;
    private int $file_size;
    private int $node_count;
    private int $record_size;
    private int $ip_version;
    private int $data_offset;

    public function __construct( string $path ) {
        $fh = @fopen( $path, 'rb' );
        if ( $fh === false ) {
            throw new \Exception( esc_html( 'Cannot open database file: ' . basename( $path ) ) );
        }
        $this->fh        = $fh;
        $stat            = fstat( $fh );
        $this->file_size = (int) $stat['size'];
        $this->parse_metadata();
    }

    public function __destruct() {
        if ( isset( $this->fh ) && is_resource( $this->fh ) ) {
            fclose( $this->fh );
        }
    }

    public function metadata(): array {
        return array(
            'node_count'  => $this->node_count,
            'record_size' => $this->record_size,
            'ip_version'  => $this->ip_version,
            'data_offset' => $this->data_offset,
            'file_size'   => $this->file_size,
        );
    }

    /**
     * Look up geographic data from an IP address.
     * Returns ['code', 'name', 'city', 'region', 'continent', 'latitude', 'longitude', 'postal_code'] or null.
     * city, region, latitude, longitude, and postal_code are null when a Country-only database is in use.
     */
    /**
     * The raw record stored for an IP address, whatever kind of database this
     * is — e.g. a network (ASN) database returns
     * ['autonomous_system_number' => 132203, 'autonomous_system_organization' => '…'].
     * Null when the address isn't in the database or is malformed.
     *
     * @return array<string, mixed>|null
     */
    public function record( string $ip ): ?array {
        $pointer = $this->find_address_in_tree( $ip );
        if ( $pointer === 0 ) return null;
        $record = $this->read_record( $pointer );
        return empty( $record ) ? null : $record;
    }

    public function country( string $ip ): ?array {
        $pointer = $this->find_address_in_tree( $ip );
        if ( $pointer === 0 ) return null;

        $record = $this->read_record( $pointer );
        if ( empty( $record ) ) return null;

        $code = $record['country']['iso_code']    ?? null;
        $name = $record['country']['names']['en'] ?? null;

        if ( ! $code ) return null;

        $city      = $record['city']['names']['en']            ?? null;
        $region    = $record['subdivisions'][0]['names']['en'] ?? null;
        $continent = $record['continent']['names']['en']       ?? null;

        $location    = $record['location'] ?? array();
        $latitude    = isset( $location['latitude'] )  ? (float) $location['latitude']  : null;
        $longitude   = isset( $location['longitude'] ) ? (float) $location['longitude'] : null;
        $postal_code = $record['postal']['code'] ?? null;

        return array(
            'code'        => $code,
            'name'        => $name,
            'city'        => $city,
            'region'      => $region,
            'continent'   => $continent,
            'latitude'    => $latitude,
            'longitude'   => $longitude,
            'postal_code' => $postal_code ?: null,
        );
    }

    // ── File I/O helpers ────────────────────────────────────────────────────────

    /**
     * Decode a big-endian float/double without warning on a truncated database.
     *
     * unpack() returns false when the buffer is shorter than the format needs,
     * and read_bytes() deliberately clamps reads at end-of-file — so a corrupt
     * or half-downloaded .mmdb yields a short string here. Indexing false then
     * emits "Trying to access array offset on value of type bool" on every
     * lookup and evaluates to null, so a damaged file degrades into log noise
     * and null coordinates instead of failing cleanly. Everything else in this
     * plugin degrades quietly by design; this should too.
     *
     * @param string $bytes Raw big-endian bytes — exactly $width long if intact.
     * @param int    $width 4 for float, 8 for double.
     * @return float 0.0 when the buffer is unusable.
     */
    private static function unpack_float( string $bytes, int $width ): float {
        if ( strlen( $bytes ) !== $width ) {
            return 0.0;
        }
        $unpacked = unpack( 4 === $width ? 'f' : 'd', strrev( $bytes ) );
        return false === $unpacked ? 0.0 : (float) $unpacked[1];
    }

    private function read_bytes( int $offset, int $length ): string {
        if ( $length <= 0 || $offset < 0 || $offset >= $this->file_size ) {
            return '';
        }
        $length = min( $length, $this->file_size - $offset );
        fseek( $this->fh, $offset );
        return (string) fread( $this->fh, $length );
    }

    private function read_byte( int $offset ): int {
        if ( $offset < 0 || $offset >= $this->file_size ) return 0;
        fseek( $this->fh, $offset );
        $b = fread( $this->fh, 1 );
        return ( $b === false || $b === '' ) ? 0 : ord( $b );
    }

    // ── Metadata parsing ────────────────────────────────────────────────────────

    private function parse_metadata(): void {
        $separator = "\xab\xcd\xefMaxMind.com";
        $sep_len   = strlen( $separator );

        // Metadata lives at the very end of the file. Read the last 64 KB to
        // locate the separator — real GeoLite2 metadata is well under 1 KB.
        $tail_size   = min( 65536, $this->file_size );
        $tail_offset = $this->file_size - $tail_size;
        $tail        = $this->read_bytes( $tail_offset, $tail_size );

        $pos = strrpos( $tail, $separator );
        if ( $pos === false ) {
            throw new \Exception( 'Invalid .mmdb file — metadata separator not found.' );
        }

        $meta_abs_offset = $tail_offset + $pos + $sep_len;
        $meta_raw        = $this->read_bytes( $meta_abs_offset, $this->file_size - $meta_abs_offset );
        $meta            = $this->decode_string_value( $meta_raw, 0 )['value'];

        if ( ! is_array( $meta ) || ! isset( $meta['node_count'], $meta['record_size'], $meta['ip_version'] ) ) {
            throw new \Exception( 'MMDB metadata is missing required fields (node_count/record_size/ip_version). The database file may be corrupt.' );
        }

        $this->node_count  = (int) $meta['node_count'];
        $this->record_size = (int) $meta['record_size'];
        $this->ip_version  = (int) $meta['ip_version'];

        // Data section starts after the search tree + 16-byte separator.
        $tree_size         = ( $this->node_count * $this->record_size ) / 4;
        $this->data_offset = (int) $tree_size + 16;
    }

    // ── Search tree traversal ───────────────────────────────────────────────────

    private function find_address_in_tree( string $ip ): int {
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            $raw = inet_pton( $ip );
            if ( $this->ip_version === 6 ) {
                // IPv4 mapped into IPv6 — walk down to the IPv4 subtree.
                $raw = str_repeat( "\x00", 12 ) . $raw;
            }
        } elseif ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            $raw = inet_pton( $ip );
        } else {
            return 0;
        }

        $bits = strlen( $raw ) * 8;
        $node = 0;

        for ( $i = 0; $i < $bits; $i++ ) {
            $byte_idx = (int) floor( $i / 8 );
            $bit      = ( ord( $raw[ $byte_idx ] ) >> ( 7 - ( $i % 8 ) ) ) & 1;
            $node     = $this->read_node( $node, $bit );

            if ( $node >= $this->node_count ) {
                // Past the tree — node value is a data pointer.
                return $node === $this->node_count ? 0 : $node;
            }
        }
        return 0;
    }

    private function read_node( int $node, int $bit ): int {
        $rs = $this->record_size;
        if ( $rs === 28 ) {
            // Each 28-bit node is 7 bytes. The shared middle byte (byte 3) carries:
            //   high nibble → top 4 bits of the LEFT  record
            //   low  nibble → top 4 bits of the RIGHT record
            //
            // Read exactly 4 bytes from the correct half — matching the MaxMind
            // reference implementation (Reader.php readNode, case 28):
            //   left  (bit=0): bytes at base+0 … base+3
            //   right (bit=1): bytes at base+3 … base+6
            //
            // The previous code read all 7 bytes then did substr($chunk, 4, 4) for
            // the right child, which only yields 3 bytes and makes unpack('N',…)
            // return wrong data, causing every right-branch lookup to fail.
            $bytes = $this->read_bytes( $node * 7 + 3 * $bit, 4 );
            if ( strlen( $bytes ) < 4 ) return 0;
            $middle = $bit === 0
                ? ( ord( $bytes[3] ) >> 4 ) & 0x0F   // high nibble of shared byte
                : ord( $bytes[0] ) & 0x0F;            // low  nibble of shared byte
            $rc = unpack( 'N', chr( $middle ) . substr( $bytes, $bit, 3 ) );
            return $rc ? $rc[1] : 0;
        }
        $base  = (int) ( $node * ( $rs / 4 ) );
        $off   = (int) ( $bit * ( $rs / 8 ) );
        $bytes = $this->read_bytes( $base + $off, (int) ( $rs / 8 ) );
        $value = 0;
        for ( $i = 0, $len = strlen( $bytes ); $i < $len; $i++ ) {
            $value = ( $value << 8 ) | ord( $bytes[ $i ] );
        }
        return $value;
    }

    // ── Data record decoding (file-based) ───────────────────────────────────────

    private function read_record( int $pointer ): array {
        $offset = $this->data_offset + ( $pointer - $this->node_count - 16 );
        if ( $offset < 0 || $offset >= $this->file_size ) return array();
        $decoded = $this->decode_file_value( $offset );
        return is_array( $decoded['value'] ) ? $decoded['value'] : array();
    }

    /**
     * Decode an MMDB value at the given absolute file offset.
     * Reads directly from the file handle via fseek/fread — no string buffers.
     * Returns ['value' => mixed, 'size' => int] where size is bytes consumed.
     */
    private function decode_file_value( int $offset ): array {
        if ( $offset >= $this->file_size ) return array( 'value' => null, 'size' => 0 );

        $initial = $offset;
        $ctrl    = $this->read_byte( $offset++ );
        $type    = ( $ctrl >> 5 ) & 0x07;

        if ( $type === 0 ) {
            $type = $this->read_byte( $offset++ ) + 7;
        }

        $size = $ctrl & 0x1F;
        if ( $size === 29 ) {
            $size = 29 + $this->read_byte( $offset++ );
        } elseif ( $size === 30 ) {
            $b1   = $this->read_byte( $offset++ );
            $b2   = $this->read_byte( $offset++ );
            $size = 285 + ( $b1 << 8 ) + $b2;
        } elseif ( $size === 31 ) {
            $b1   = $this->read_byte( $offset++ );
            $b2   = $this->read_byte( $offset++ );
            $b3   = $this->read_byte( $offset++ );
            $size = 65821 + ( $b1 << 16 ) + ( $b2 << 8 ) + $b3;
        }

        $overhead = $offset - $initial;

        switch ( $type ) {
            case 1: // pointer
                $ptr_size   = ( ( $size >> 3 ) & 0x3 ) + 1;
                $ptr        = 0;
                for ( $i = 0; $i < $ptr_size; $i++ ) {
                    $ptr = ( $ptr << 8 ) | $this->read_byte( $offset + $i );
                }
                $additions  = array( 0, 2048, 526336, 0 );
                $ptr_offset = $ptr
                    + ( $ptr_size === 4 ? 0 : ( ( $size & 0x7 ) << ( $ptr_size * 8 ) ) )
                    + $additions[ $ptr_size - 1 ];
                $pointed    = $this->decode_file_value( $this->data_offset + $ptr_offset );
                return array( 'value' => $pointed['value'], 'size' => $overhead + $ptr_size );

            case 2: // utf8 string
                return array( 'value' => $this->read_bytes( $offset, $size ), 'size' => $overhead + $size );

            case 5: // uint16
            case 6: // uint32
                $value = 0;
                for ( $i = 0; $i < $size; $i++ ) $value = ( $value << 8 ) | $this->read_byte( $offset + $i );
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 7: // map
                $map  = array();
                $read = 0;
                for ( $i = 0; $i < $size; $i++ ) {
                    $key   = $this->decode_file_value( $offset + $read );
                    $read += $key['size'];
                    $val   = $this->decode_file_value( $offset + $read );
                    $read += $val['size'];
                    if ( $key['value'] !== null ) {
                        $map[ $key['value'] ] = $val['value'];
                    }
                }
                return array( 'value' => $map, 'size' => $overhead + $read );

            case 8: // int32
                $value = 0;
                for ( $i = 0; $i < $size; $i++ ) $value = ( $value << 8 ) | $this->read_byte( $offset + $i );
                if ( $size > 0 && ( $value & ( 1 << ( $size * 8 - 1 ) ) ) ) {
                    $value -= ( 1 << ( $size * 8 ) );
                }
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 9:  // uint64
            case 10: // uint128
                $value = 0;
                for ( $i = 0; $i < min( $size, 8 ); $i++ ) {
                    $value = ( $value << 8 ) | $this->read_byte( $offset + $i );
                }
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 11: // array
                $arr  = array();
                $read = 0;
                for ( $i = 0; $i < $size; $i++ ) {
                    $item  = $this->decode_file_value( $offset + $read );
                    $read += $item['size'];
                    $arr[] = $item['value'];
                }
                return array( 'value' => $arr, 'size' => $overhead + $read );

            case 14: // bool
                return array( 'value' => (bool) $size, 'size' => $overhead );

            case 15: // float
                $bytes = $this->read_bytes( $offset, 4 );
                return array( 'value' => self::unpack_float( $bytes, 4 ), 'size' => $overhead + 4 );

            case 3: // double
                $bytes = $this->read_bytes( $offset, 8 );
                return array( 'value' => self::unpack_float( $bytes, 8 ), 'size' => $overhead + 8 );

            default:
                return array( 'value' => null, 'size' => $overhead + $size );
        }
    }

    // ── Metadata decoding (string-based, used once at construction) ─────────────

    /**
     * Decode an MMDB value from an in-memory string buffer.
     * Used only for parsing the metadata section, which is read into RAM once
     * at construction (~1 KB). All data-section lookups use decode_file_value().
     */
    private function decode_string_value( string $data, int $offset ): array {
        $len = strlen( $data );
        if ( $offset >= $len ) return array( 'value' => null, 'size' => 0 );

        $initial = $offset;
        $ctrl    = ord( $data[ $offset++ ] );
        $type    = ( $ctrl >> 5 ) & 0x07;

        if ( $type === 0 ) {
            if ( $offset >= $len ) return array( 'value' => null, 'size' => $offset - $initial );
            $type = ord( $data[ $offset++ ] ) + 7;
        }

        $size = $ctrl & 0x1F;
        if ( $size === 29 ) {
            $size = 29 + ord( $data[ $offset++ ] );
        } elseif ( $size === 30 ) {
            $size = 285 + ( ord( $data[ $offset ] ) << 8 ) + ord( $data[ $offset + 1 ] );
            $offset += 2;
        } elseif ( $size === 31 ) {
            $size = 65821 + ( ord( $data[ $offset ] ) << 16 ) + ( ord( $data[ $offset + 1 ] ) << 8 ) + ord( $data[ $offset + 2 ] );
            $offset += 3;
        }

        $overhead = $offset - $initial;

        switch ( $type ) {
            case 1: // pointer (not used in GeoLite2 metadata — skip gracefully)
                $ptr_size = ( ( $size >> 3 ) & 0x3 ) + 1;
                return array( 'value' => null, 'size' => $overhead + $ptr_size );

            case 2: // utf8 string
                return array( 'value' => substr( $data, $offset, $size ), 'size' => $overhead + $size );

            case 5: // uint16
            case 6: // uint32
                $value = 0;
                for ( $i = 0; $i < $size; $i++ ) $value = ( $value << 8 ) | ord( $data[ $offset + $i ] );
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 7: // map
                $map  = array();
                $read = 0;
                for ( $i = 0; $i < $size; $i++ ) {
                    $key   = $this->decode_string_value( $data, $offset + $read );
                    $read += $key['size'];
                    $val   = $this->decode_string_value( $data, $offset + $read );
                    $read += $val['size'];
                    if ( $key['value'] !== null ) {
                        $map[ $key['value'] ] = $val['value'];
                    }
                }
                return array( 'value' => $map, 'size' => $overhead + $read );

            case 8: // int32
                $value = 0;
                for ( $i = 0; $i < $size; $i++ ) $value = ( $value << 8 ) | ord( $data[ $offset + $i ] );
                if ( $size > 0 && ( $value & ( 1 << ( $size * 8 - 1 ) ) ) ) {
                    $value -= ( 1 << ( $size * 8 ) );
                }
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 9:  // uint64
            case 10: // uint128
                $value = 0;
                for ( $i = 0; $i < min( $size, 8 ); $i++ ) {
                    $value = ( $value << 8 ) | ord( $data[ $offset + $i ] );
                }
                return array( 'value' => $value, 'size' => $overhead + $size );

            case 11: // array
                $arr  = array();
                $read = 0;
                for ( $i = 0; $i < $size; $i++ ) {
                    $item  = $this->decode_string_value( $data, $offset + $read );
                    $read += $item['size'];
                    $arr[] = $item['value'];
                }
                return array( 'value' => $arr, 'size' => $overhead + $read );

            case 14: // bool
                return array( 'value' => (bool) $size, 'size' => $overhead );

            case 15: // float
                return array( 'value' => self::unpack_float( substr( $data, $offset, 4 ), 4 ), 'size' => $overhead + 4 );

            case 3: // double
                return array( 'value' => self::unpack_float( substr( $data, $offset, 8 ), 8 ), 'size' => $overhead + 8 );

            default:
                return array( 'value' => null, 'size' => $overhead + $size );
        }
    }
}
