<?php
/**
 * Schema engine
 *
 * Carries the engine version, the per-type profiles and the step at detection
 * (design portie 1, (i), (m)). The render gate and the editor are built on top
 * of this in later commits.
 *
 * @package TamRank
 * @subpackage Schema\Motor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasse TAMRANK_Schema_Motor
 */
class TAMRANK_Schema_Motor {

    /**
     * Version of the detection logic, stored as details['motor']['versie'] in
     * _tamrank_schema_auto_details. An outcome without it predates the engine.
     *
     * @var int
     */
    const VERSIE = 1;

    /**
     * Post meta with the editor's hints per type (hints()).
     *
     * @var string
     */
    const HINT_META = '_tamrank_schema_hints';

    /**
     * Types that have a profile in this release, mapped to their data file.
     *
     * @var array
     */
    const PROFIELEN = array(
        'SoftwareApplication' => 'profiel-software-application.php',
    );

    /**
     * Loaded profiles.
     *
     * @var array
     */
    private static $profielen = array();

    /**
     * Profile of a type, or null for a type without one.
     *
     * @param string $type Schema type.
     * @return array|null
     */
    public static function profiel( $type ) {
        if ( ! is_string( $type ) || ! isset( self::PROFIELEN[ $type ] ) ) {
            return null;
        }
        if ( ! isset( self::$profielen[ $type ] ) ) {
            self::$profielen[ $type ] = require __DIR__ . '/' . self::PROFIELEN[ $type ];
        }
        return self::$profielen[ $type ];
    }

    /**
     * Page types (design (i), the role model of section 4.3).
     *
     * @var array
     */
    const PAGINATYPES = array(
        'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage', 'ProfilePage', 'SearchResultsPage',
        'Article', 'NewsArticle', 'BlogPosting',
    );

    /**
     * Page types a main subject at high with a core field may replace as the
     * stored winner (bij_detectie()). Not Article, NewsArticle or BlogPosting:
     * a post keeps its post type.
     *
     * @var array
     */
    const WEBPAGINATYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage' );

    /**
     * Main subjects (design (i)): at most one per page.
     *
     * @var array
     */
    const HOOFDONDERWERPEN = array(
        'Product', 'LocalBusiness', 'Event', 'Recipe', 'Course', 'Service', 'SoftwareApplication', 'JobPosting',
    );

    /**
     * Role of a type: from its profile, else from the fixed lists.
     *
     * @param string $type Schema type.
     * @return string 'paginatype', 'hoofdonderwerp' or 'aanvullend'.
     */
    public static function rol( $type ) {
        $profiel = self::profiel( $type );
        if ( $profiel ) {
            return $profiel['rol'];
        }
        if ( in_array( $type, self::PAGINATYPES, true ) ) {
            return 'paginatype';
        }
        return in_array( $type, self::HOOFDONDERWERPEN, true ) ? 'hoofdonderwerp' : 'aanvullend';
    }

    /**
     * Band of a score against the profile: sterk at or above high, voldoende
     * from low, minder below low (design (c)); '' for a type without a profile.
     *
     * @param string $type  Schema type.
     * @param int    $score Own score of the type.
     * @return string
     */
    public static function band( $type, $score ) {
        $profiel = self::profiel( $type );
        if ( ! $profiel ) {
            return '';
        }
        if ( $score >= $profiel['drempels']['hoog'] ) {
            return 'sterk';
        }
        return $score >= $profiel['drempels']['laag'] ? 'voldoende' : 'minder';
    }

    /**
     * Types the editor removed for this post (design section 3).
     *
     * @param int $post_id Post ID.
     * @return array type => record
     */
    public static function weggehaald( $post_id ) {
        $lijst = get_post_meta( $post_id, '_tamrank_schema_added_dismissed', true );
        return is_array( $lijst ) ? $lijst : array();
    }

    /**
     * Types the editor restored and the engine has not applied since (C9): the
     * editor says "restored, not on the page yet" instead of the plain
     * incomplete text. Set by a restore, cleared by a removal or once the type
     * is applied again.
     *
     * @param int $post_id Post ID.
     * @return array type => 1
     */
    public static function teruggezet( $post_id ) {
        $lijst = get_post_meta( $post_id, '_tamrank_schema_added_restored', true );
        return is_array( $lijst ) ? $lijst : array();
    }

    /**
     * Store the restore markers, or drop the key when none are left.
     *
     * @param int   $post_id Post ID.
     * @param array $lijst   type => 1
     */
    private static function sla_teruggezet_op( $post_id, array $lijst ) {
        if ( $lijst ) {
            update_post_meta( $post_id, '_tamrank_schema_added_restored', $lijst );
        } else {
            delete_post_meta( $post_id, '_tamrank_schema_added_restored' );
        }
    }

    /**
     * Conflict rule 1 (design (i)): does the page already have a main subject
     * other than $type? A route type that is a main subject (manual choice,
     * migrated type, default type per post type), or the base type Product on
     * post type product (TAMRANK_Schema_Render::base_schema_type_for()).
     *
     * @param WP_Post $post  Post object.
     * @param array   $route From TAMRANK_Schema_Render::bepaal_route().
     * @param string  $type  The type the engine would apply.
     * @return bool
     */
    public static function bestaand_hoofdonderwerp( WP_Post $post, array $route, $type ) {
        $route_type = isset( $route['type'] ) ? (string) $route['type'] : '';
        $rung       = isset( $route['route'] ) ? (string) $route['route'] : '';
        if ( in_array( $rung, array( 'handmatig', 'gemigreerd', 'standaard' ), true ) && $route_type !== $type && self::rol( $route_type ) === 'hoofdonderwerp' ) {
            return true;
        }
        return 'product' === $post->post_type && 'Product' !== $type;
    }

    /**
     * The engine step at detection (design (m) 1), between detecteer() and
     * storing the outcome in voer_detectie_uit().
     *
     * Writes toegepast and geweigerd into the engine block of the details:
     * - apply: the winner has a profile, its own score is at least high, it is
     *   not removed, a core field is readable and conflict rule 1 holds;
     * - keep (decision 9 as read since decision 13): applied before, not
     *   removed, and still a readable core field or a score at least low; the
     *   type stays the winner even when another type now scores higher;
     * - refuse: an existing main subject, geweigerd = 'bestaand_hoofdonderwerp'.
     *
     * @param WP_Post                         $post      Post object.
     * @param TAMRANK_Schema_Detection_Result $resultaat Fresh outcome, not stored yet.
     * @param array|null                      $route     Route, default the renderer's bepaal_route().
     * @param array|null                      $leesbron  Read source, default the renderer's, read fresh.
     * @return TAMRANK_Schema_Detection_Result
     */
    public static function bij_detectie( WP_Post $post, $resultaat, $route = null, $leesbron = null ) {
        $details = $resultaat->krijg_details();
        $motor   = isset( $details['motor'] ) && is_array( $details['motor'] ) ? $details['motor'] : array();
        $scores  = isset( $motor['scores'] ) && is_array( $motor['scores'] ) ? $motor['scores'] : array();
        $motor   = array(
            'versie'    => self::VERSIE,
            'scores'    => $scores,
            'toegepast' => false,
            'geweigerd' => '',
        );

        // The outcome this detection replaces, read before it is overwritten.
        $vorige       = get_post_meta( $post->ID, '_tamrank_schema_auto_details', true );
        $vorige_type  = (string) get_post_meta( $post->ID, '_tamrank_schema_auto_type', true );
        $vorig_toegep = is_array( $vorige ) && ! empty( $vorige['motor']['toegepast'] ) ? $vorige_type : '';
        $weggehaald   = self::weggehaald( $post->ID );

        $renderer = null;
        if ( ( $route === null || $leesbron === null ) && function_exists( 'tamrank_get_schema_manager' ) && tamrank_get_schema_manager() ) {
            $renderer = tamrank_get_schema_manager()->get_renderer();
        }
        if ( $route === null ) {
            $route = $renderer ? $renderer->bepaal_route( $post ) : array( 'type' => '', 'route' => '' );
        }
        $lees = function ( $type ) use ( $post, &$leesbron, $renderer ) {
            if ( $leesbron === null ) {
                // A detection may just have stored a fresh page source (R4).
                TAMRANK_Schema_Render::vergeet_leesbron( $post->ID );
                $leesbron = $renderer ? $renderer->get_leesbron( $post ) : array( 'html' => '', 'label' => '' );
            }
            return TAMRANK_Schema_Uitleeslaag::lees( $post, $type, $leesbron );
        };
        $score = function ( $type ) use ( $scores ) {
            return isset( $scores[ $type ] ) ? (int) $scores[ $type ] : 0;
        };

        $weggehaald = self::verwerk_weghalingen( $post, $weggehaald, $lees, $score );
        $hints      = self::hints( $post->ID );
        $hint       = function ( $type ) use ( $hints ) {
            return isset( $hints[ $type ] ) ? $hints[ $type ] : '';
        };
        // The bar a type's own score must clear for a new application: high,
        // or low when the editor said the page is this type (hint, 1.3.12).
        // The hint takes the place of the identity gate and of nothing else:
        // the core field and the low threshold stay the detector's.
        $lat = function ( $type, array $profiel ) use ( $hint ) {
            return 'ja' === $hint( $type ) ? $profiel['drempels']['laag'] : $profiel['drempels']['hoog'];
        };

        $type   = '';
        $plakt  = false;
        $profiel = self::profiel( $vorig_toegep );
        if ( $profiel && ! isset( $weggehaald[ $vorig_toegep ] ) && 'nee' !== $hint( $vorig_toegep ) ) {
            $uit = $lees( $vorig_toegep );
            if ( ( $uit && $uit['kern_leesbaar'] ) || $score( $vorig_toegep ) >= $profiel['drempels']['laag'] ) {
                $type  = $vorig_toegep;
                $plakt = true;
            }
        }

        $winnaar = (string) $resultaat->krijg_hoofd_schema();
        $profiel = self::profiel( $winnaar );
        $zonder_identiteit = $type === '' && $profiel && 'nee' === $hint( $winnaar );
        if ( $type === '' && $profiel && ! $zonder_identiteit && ! isset( $weggehaald[ $winnaar ] ) && $score( $winnaar ) >= $lat( $winnaar, $profiel ) ) {
            $uit = $lees( $winnaar );
            if ( self::poort_open( $uit, $hint( $winnaar ) ) ) {
                $type = $winnaar;
            } elseif ( $uit && $uit['kern_leesbaar'] ) {
                $zonder_identiteit = true;
            }
        }

        // A subject that only failed on identity does not stay the stored
        // winner either: a swimming school with its own app outscores WebPage
        // on the software signals, and the overview would call it
        // SoftwareApplication. The best page type takes its place (fixronde 5).
        // The same for a type the editor said the page is not (hint 'nee').
        if ( $type === '' && $zonder_identiteit ) {
            $paginatype = '';
            foreach ( self::PAGINATYPES as $kandidaat ) {
                if ( $score( $kandidaat ) > 0 && ( $paginatype === '' || $score( $kandidaat ) > $score( $paginatype ) ) ) {
                    $paginatype = $kandidaat;
                }
            }
            if ( $paginatype !== '' ) {
                $resultaat->stel_hoofd_schema_in( $paginatype );
                $winnaar = $paginatype;
            }
        }

        // A main subject that clears its own gate also applies when a web page
        // type outscores it: WebPage gets 6 for any page, so on a page a
        // subject at high with a core field would otherwise never win (portie 1
        // accepted that limit; 1.3.11 lifts it for pages, 8 October 2026).
        // Posts keep BlogPosting (Sam 26).
        $overruled = false;
        if ( $type === '' && in_array( $winnaar, self::WEBPAGINATYPES, true ) ) {
            foreach ( $scores as $kandidaat => $kandidaat_score ) {
                $kandidaat_profiel = self::profiel( $kandidaat );
                if ( ! $kandidaat_profiel || self::rol( $kandidaat ) !== 'hoofdonderwerp' || isset( $weggehaald[ $kandidaat ] ) || 'nee' === $hint( $kandidaat ) || (int) $kandidaat_score < $lat( $kandidaat, $kandidaat_profiel ) ) {
                    continue;
                }
                $uit = $lees( $kandidaat );
                if ( self::poort_open( $uit, $hint( $kandidaat ) ) ) {
                    $type      = $kandidaat;
                    $overruled = true;
                    break;
                }
            }
        }

        if ( $type !== '' ) {
            if ( self::bestaand_hoofdonderwerp( $post, $route, $type ) ) {
                $motor['geweigerd'] = 'bestaand_hoofdonderwerp';
            } else {
                $motor['toegepast'] = true;
                // Applied under the editor's hint: the card says "You marked
                // this page as software", also on every later save that keeps it.
                if ( 'ja' === $hint( $type ) ) {
                    $motor['hint'] = 'ja';
                }
                if ( $plakt || $overruled ) {
                    $resultaat->stel_hoofd_schema_in( $type );
                }
                $teruggezet = self::teruggezet( $post->ID );
                if ( isset( $teruggezet[ $type ] ) ) {
                    unset( $teruggezet[ $type ] );
                    self::sla_teruggezet_op( $post->ID, $teruggezet );
                }
            }
        }

        $resultaat->voeg_detail_toe( 'motor', $motor );
        return $resultaat;
    }

    /**
     * Order of the bands, for "the band rose" (design (j)).
     *
     * @var array
     */
    const BAND_RANG = array(
        ''          => 0,
        'minder'    => 1,
        'voldoende' => 2,
        'sterk'     => 3,
    );

    /**
     * Fingerprint of the core fields (design (j)): sha1 over the normalised core
     * field values from TAMRANK_Schema_Uitleeslaag::lees(). Per value trimmed
     * and lowercased, lists sorted, URLs without query and fragment, fields
     * sorted by name; an empty set gives ''. Answers never take part: lees()
     * reads the content only.
     *
     * @param array|null $lees Result of TAMRANK_Schema_Uitleeslaag::lees().
     * @return string
     */
    public static function vingerafdruk( $lees ) {
        if ( ! is_array( $lees ) || empty( $lees['kernvelden'] ) ) {
            return '';
        }
        $kern = array();
        foreach ( $lees['kernvelden'] as $veld ) {
            if ( isset( $lees['velden'][ $veld ] ) ) {
                $kern[ $veld ] = self::normaliseer( $lees['velden'][ $veld ] );
            }
        }
        if ( ! $kern ) {
            return '';
        }
        ksort( $kern );
        return sha1( (string) wp_json_encode( $kern ) );
    }

    /**
     * One core field value for the fingerprint.
     *
     * @param mixed $waarde Field value.
     * @return string|array
     */
    private static function normaliseer( $waarde ) {
        if ( is_array( $waarde ) ) {
            $lijst = array_map( array( __CLASS__, 'normaliseer' ), array_values( $waarde ) );
            sort( $lijst );
            return $lijst;
        }
        $waarde = strtolower( trim( (string) $waarde ) );
        if ( preg_match( '#^https?://#', $waarde ) ) {
            return preg_replace( '/[?#].*$/', '', $waarde );
        }
        // A comma list such as "Android, iOS" is a list.
        if ( strpos( $waarde, ',' ) !== false ) {
            $lijst = array_map( 'trim', explode( ',', $waarde ) );
            sort( $lijst );
            return implode( ',', $lijst );
        }
        return $waarde;
    }

    /**
     * Removals at detection (design (j)). A record without a band is the
     * removal of this very save (priority 10); it gets the fingerprint and band
     * of this detection's source (priority 20). A record filled under another
     * VERSIE is filled again instead of compared: a plugin update may read the
     * core fields differently, and an update may not bring a type back
     * (criterion 23 (c)). Otherwise a record lapses when the fingerprint differs
     * or the band is higher than at removal; the type then leaves
     * _tamrank_schema_added_dismissed and the engine may apply it again in the
     * same step. Fires tamrank_schema_motor_weghalen per record with the old
     * and new fingerprint and band (the test log).
     *
     * @param WP_Post  $post       Post object.
     * @param array    $weggehaald type => record, from weggehaald().
     * @param callable $lees       type => TAMRANK_Schema_Uitleeslaag::lees() on this source.
     * @param callable $score      type => own score in this detection.
     * @return array The removals that stay.
     */
    private static function verwerk_weghalingen( WP_Post $post, array $weggehaald, $lees, $score ) {
        $gewijzigd = false;
        foreach ( $weggehaald as $type => $record ) {
            if ( ! self::profiel( $type ) ) {
                continue;
            }
            $record = is_array( $record ) ? $record : array();
            $oud    = array(
                'kern'   => isset( $record['kern'] ) ? (string) $record['kern'] : '',
                'band'   => isset( $record['band'] ) && isset( self::BAND_RANG[ $record['band'] ] ) ? (string) $record['band'] : '',
                'versie' => isset( $record['versie'] ) ? (int) $record['versie'] : 0,
            );
            $nieuw  = array(
                'kern'   => self::vingerafdruk( $lees( $type ) ),
                'band'   => self::band( $type, $score( $type ) ),
                'versie' => self::VERSIE,
            );
            $uitkomst = 'blijft';
            if ( $oud['band'] === '' ) {
                $uitkomst = 'gevuld';
            } elseif ( $oud['versie'] !== self::VERSIE ) {
                $uitkomst = 'ververst';
            } elseif ( $nieuw['kern'] !== $oud['kern'] || self::BAND_RANG[ $nieuw['band'] ] > self::BAND_RANG[ $oud['band'] ] ) {
                $uitkomst = 'vervallen';
            }
            if ( 'vervallen' === $uitkomst ) {
                unset( $weggehaald[ $type ] );
                $gewijzigd = true;
            } elseif ( 'blijft' !== $uitkomst ) {
                $weggehaald[ $type ] = $nieuw;
                $gewijzigd           = true;
            }
            do_action( 'tamrank_schema_motor_weghalen', $post->ID, array(
                'fase'     => 'detectie',
                'type'     => $type,
                'oud'      => $oud,
                'nieuw'    => $nieuw,
                'uitkomst' => $uitkomst,
            ) );
        }
        if ( $gewijzigd ) {
            if ( $weggehaald ) {
                update_post_meta( $post->ID, '_tamrank_schema_added_dismissed', $weggehaald );
            } else {
                delete_post_meta( $post->ID, '_tamrank_schema_added_dismissed' );
            }
        }
        return $weggehaald;
    }

    /**
     * ISO 4217 codes accepted as an answer for a currency (design section 3):
     * the active codes, as a fixed list.
     *
     * @var string
     */
    const VALUTA = 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BHD BIF BMD BND BOB BRL BSD BTN BWP BYN BZD '
        . 'CAD CDF CHF CLP CNY COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD '
        . 'HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD '
        . 'MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG '
        . 'QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD '
        . 'TZS UAH UGX USD UYU UZS VES VND VUV WST XAF XCD XCG XOF XPF YER ZAR ZMW ZWG ZWL';

    /**
     * Answers to the optional questions for this post (design section 3).
     *
     * @param int $post_id Post ID.
     * @return array type => [ question => value ]
     */
    public static function antwoorden( $post_id ) {
        $lijst = get_post_meta( $post_id, '_tamrank_schema_added_answers', true );
        return is_array( $lijst ) ? $lijst : array();
    }

    /**
     * Check one answer against its question in the profile. An empty value is
     * valid and clears the answer.
     *
     * @param string $type   Schema type.
     * @param string $vraag  Question key from the profile's 'vragen'.
     * @param mixed  $waarde Submitted value, unslashed.
     * @return array { ok, waarde, fout } with fout '' when ok, else one of
     *               onbekend, categorie, prijs, valuta, lengte.
     */
    public static function valideer_antwoord( $type, $vraag, $waarde ) {
        $profiel = self::profiel( $type );
        if ( ! $profiel || empty( $profiel['vragen'][ $vraag ] ) || ! is_scalar( $waarde ) ) {
            return array( 'ok' => false, 'waarde' => '', 'fout' => 'onbekend' );
        }
        $def    = $profiel['vragen'][ $vraag ];
        $waarde = trim( sanitize_text_field( (string) $waarde ) );
        if ( '' === $waarde ) {
            return array( 'ok' => true, 'waarde' => '', 'fout' => '' );
        }
        switch ( $def['soort'] ) {
            case 'keuze':
                $ok = in_array( $waarde, $def['opties'], true );
                return array( 'ok' => $ok, 'waarde' => $ok ? $waarde : '', 'fout' => $ok ? '' : 'categorie' );
            case 'prijs':
                $getal = str_replace( ',', '.', $waarde );
                $ok    = (bool) preg_match( '/^\d{1,9}(\.\d{1,4})?$/', $getal );
                return array( 'ok' => $ok, 'waarde' => $ok ? $getal : '', 'fout' => $ok ? '' : 'prijs' );
            case 'valuta':
                $code = strtoupper( $waarde );
                $ok   = (bool) preg_match( '/^[A-Z]{3}$/', $code ) && in_array( $code, explode( ' ', self::VALUTA ), true );
                return array( 'ok' => $ok, 'waarde' => $ok ? $code : '', 'fout' => $ok ? '' : 'valuta' );
            default:
                $max = isset( $def['max'] ) ? (int) $def['max'] : 100;
                $ok  = ( function_exists( 'mb_strlen' ) ? mb_strlen( $waarde ) : strlen( $waarde ) ) <= $max;
                return array( 'ok' => $ok, 'waarde' => $ok ? $waarde : '', 'fout' => $ok ? '' : 'lengte' );
        }
    }

    /**
     * Store the editor's removals, restores and answers (design section 3,
     * write path 1). Called from save_meta_boxes() behind its nonces and
     * edit_post; reads no request data itself. Types are checked against the
     * profiles; a removal gets a record without a band, which the detection of
     * this same save fills (verwerk_weghalingen()). A restore drops the record.
     * A type in both lists stays removed. Each answer is checked on its own:
     * a valid one is stored, an empty one clears the answer and an invalid one
     * leaves the last valid value in place and is returned as an error.
     *
     * @param int   $post_id Post ID.
     * @param array $invoer  { weghalen: type[], terugzetten: type[], antwoorden: type => [ question => value ] }, unslashed.
     * @return array Errors: type => [ question => fout ].
     */
    public static function sla_editorinvoer_op( $post_id, array $invoer ) {
        $lijst = function ( $sleutel ) use ( $invoer ) {
            $types = isset( $invoer[ $sleutel ] ) && is_array( $invoer[ $sleutel ] ) ? $invoer[ $sleutel ] : array();
            return array_values( array_filter( array_map( 'strval', array_filter( $types, 'is_scalar' ) ), array( __CLASS__, 'profiel' ) ) );
        };

        $weggehaald = self::weggehaald( $post_id );
        $voor       = $weggehaald;
        $teruggezet = self::teruggezet( $post_id );
        $terug_voor = $teruggezet;
        foreach ( $lijst( 'terugzetten' ) as $type ) {
            if ( isset( $weggehaald[ $type ] ) ) {
                $teruggezet[ $type ] = 1;
            }
            unset( $weggehaald[ $type ] );
        }
        foreach ( $lijst( 'weghalen' ) as $type ) {
            unset( $teruggezet[ $type ] );
            if ( ! isset( $weggehaald[ $type ] ) ) {
                $weggehaald[ $type ] = array( 'kern' => '', 'band' => '', 'versie' => 0 );
            }
        }
        if ( $teruggezet !== $terug_voor ) {
            self::sla_teruggezet_op( $post_id, $teruggezet );
        }
        if ( $weggehaald !== $voor ) {
            if ( $weggehaald ) {
                update_post_meta( $post_id, '_tamrank_schema_added_dismissed', $weggehaald );
            } else {
                delete_post_meta( $post_id, '_tamrank_schema_added_dismissed' );
            }
            foreach ( array_keys( $weggehaald + $voor ) as $type ) {
                if ( isset( $weggehaald[ $type ] ) !== isset( $voor[ $type ] ) ) {
                    do_action( 'tamrank_schema_motor_weghalen', $post_id, array(
                        'fase'     => 'invoer',
                        'type'     => $type,
                        'uitkomst' => isset( $weggehaald[ $type ] ) ? 'weggehaald' : 'teruggezet',
                    ) );
                }
            }
        }

        $fouten     = array();
        $antwoorden = self::antwoorden( $post_id );
        $voor       = $antwoorden;
        $invoer_a   = isset( $invoer['antwoorden'] ) && is_array( $invoer['antwoorden'] ) ? $invoer['antwoorden'] : array();
        foreach ( $invoer_a as $type => $velden ) {
            if ( ! is_string( $type ) || ! self::profiel( $type ) || ! is_array( $velden ) ) {
                continue;
            }
            foreach ( $velden as $vraag => $waarde ) {
                $check = self::valideer_antwoord( $type, (string) $vraag, $waarde );
                if ( 'onbekend' === $check['fout'] ) {
                    continue;
                }
                if ( ! $check['ok'] ) {
                    $fouten[ $type ][ $vraag ] = $check['fout'];
                } elseif ( '' === $check['waarde'] ) {
                    unset( $antwoorden[ $type ][ $vraag ] );
                } else {
                    $antwoorden[ $type ][ $vraag ] = $check['waarde'];
                }
            }
            if ( isset( $antwoorden[ $type ] ) && ! $antwoorden[ $type ] ) {
                unset( $antwoorden[ $type ] );
            }
        }
        if ( $antwoorden !== $voor ) {
            if ( $antwoorden ) {
                update_post_meta( $post_id, '_tamrank_schema_added_answers', $antwoorden );
            } else {
                delete_post_meta( $post_id, '_tamrank_schema_added_answers' );
            }
        }

        // Hints (1.3.12): 'ja', 'nee' or '' (let TamRank decide) per type with
        // a profile; anything else leaves the stored hint as it is. The
        // detection of this same save (priority 20) reads them.
        if ( isset( $invoer['hints'] ) && is_array( $invoer['hints'] ) ) {
            $hints = self::hints( $post_id );
            $voor  = $hints;
            foreach ( $invoer['hints'] as $type => $waarde ) {
                if ( ! is_string( $type ) || ! self::profiel( $type ) || ! is_scalar( $waarde ) ) {
                    continue;
                }
                $waarde = (string) $waarde;
                if ( '' === $waarde ) {
                    unset( $hints[ $type ] );
                } elseif ( in_array( $waarde, array( 'ja', 'nee' ), true ) ) {
                    $hints[ $type ] = $waarde;
                }
            }
            if ( $hints !== $voor ) {
                if ( $hints ) {
                    update_post_meta( $post_id, self::HINT_META, $hints );
                } else {
                    delete_post_meta( $post_id, self::HINT_META );
                }
            }
        }
        return $fouten;
    }

    /**
     * The stored outcome as the renderer sees it: the winner and the engine
     * block of the details (empty for an outcome from before the engine).
     *
     * @param int $post_id Post ID.
     * @return array { type, motor }
     */
    public static function uitkomst( $post_id ) {
        $details = get_post_meta( $post_id, '_tamrank_schema_auto_details', true );
        return array(
            'type'  => (string) get_post_meta( $post_id, '_tamrank_schema_auto_type', true ),
            'motor' => is_array( $details ) && isset( $details['motor'] ) && is_array( $details['motor'] ) ? $details['motor'] : array(),
        );
    }

    /**
     * Does the route let the engine in (design (p))? The guess, or a migrated
     * or default type that is a page type. A manual choice, a route type that
     * is a main subject and the template and base routes stay as they are.
     *
     * @param array $route From TAMRANK_Schema_Render::bepaal_route().
     * @return bool
     */
    private static function route_laat_toe( array $route ) {
        $rung = isset( $route['route'] ) ? (string) $route['route'] : '';
        if ( 'gok' === $rung ) {
            return true;
        }
        return in_array( $rung, array( 'gemigreerd', 'standaard' ), true ) && self::rol( (string) $route['type'] ) === 'paginatype';
    }

    /**
     * Does the engine own the page node of this render (design (m) 3)? The
     * outcome carries an engine version, its winner has a profile and the
     * route lets the engine in. Then the page node is a page type, with or
     * without an application; otherwise the old way renders one node.
     *
     * @param WP_Post $post  Post object.
     * @param array   $route From TAMRANK_Schema_Render::bepaal_route().
     * @return bool
     */
    public static function splitst( WP_Post $post, array $route ) {
        $uitkomst = self::uitkomst( $post->ID );
        return ! empty( $uitkomst['motor']['versie'] ) && self::profiel( $uitkomst['type'] ) && self::route_laat_toe( $route );
    }

    /**
     * The render gate (design (m) 3, section 4.6): the application of this
     * render, or null. Not null when the outcome carries an engine version,
     * toegepast is true, the winner T has a profile, T is not removed, the
     * route lets the engine in, the type gate lets T through and a core field
     * is readable now, from the content or from a valid answer
     * (lees_met_antwoord()). Fires tamrank_schema_motor_render once per call with
     * whether the gate was asked and the read layer ran (design (q)).
     *
     * @param WP_Post                $post     Post object.
     * @param array                  $route    From TAMRANK_Schema_Render::bepaal_route().
     * @param TAMRANK_Schema_Render  $renderer Renderer: type gate and read source.
     * @return array|null { type, lees } with lees from TAMRANK_Schema_Uitleeslaag::lees().
     */
    public static function toepassing( WP_Post $post, array $route, $renderer ) {
        $uitkomst = self::uitkomst( $post->ID );
        $type     = $uitkomst['type'];
        $log      = array(
            'type'        => $type,
            'route'       => isset( $route['route'] ) ? (string) $route['route'] : '',
            'poort'       => false,
            'uitleeslaag' => false,
            'reden'       => '',
        );
        $uit = null;

        if ( empty( $uitkomst['motor']['versie'] ) ) {
            $log['reden'] = 'geen_motorversie';
        } elseif ( ! self::profiel( $type ) ) {
            $log['reden'] = 'geen_profiel';
        } elseif ( ! self::route_laat_toe( $route ) ) {
            $log['reden'] = 'route';
        } elseif ( empty( $uitkomst['motor']['toegepast'] ) ) {
            $log['reden'] = 'niet_toegepast';
        } elseif ( isset( self::weggehaald( $post->ID )[ $type ] ) ) {
            $log['reden'] = 'weggehaald';
        } else {
            $log['poort'] = true;
            if ( $renderer->poort_zwijgt( $post, $type ) ) {
                $log['reden'] = 'typepoort';
            } else {
                $log['uitleeslaag'] = true;
                // A visitor's response reads the stored reading (1.3.11).
                $lees = method_exists( $renderer, 'motor_lees' ) ? $renderer->motor_lees( $post, $type ) : self::lees_met_antwoord( $post, $type, $renderer->get_leesbron( $post ) );
                if ( $lees && $lees['kern_leesbaar'] ) {
                    $uit = array( 'type' => $type, 'lees' => $lees );
                } else {
                    $log['reden'] = 'kernveld';
                }
            }
        }

        do_action( 'tamrank_schema_motor_render', $post->ID, $log );
        return $uit;
    }

    /**
     * The read layer plus the editor's answers that count as a core field
     * (a question with 'kernveld' in the profile; change 24 Sep, mockup C).
     * For the render gate and the editor state only: the type is already
     * applied and not removed there, so an answer never opens the gate. The
     * detection step, the fingerprint and the removals read the content alone.
     *
     * A core-field answer fills its field only where the content gave none:
     * evidence from the content wins. A price or name answer always wins
     * (1.3.12). Its bron is 'antwoord', the profile's word for a value from
     * the optional question. The answer is checked again, so a stored value
     * the question would refuse does not count.
     *
     * @param WP_Post $post     Post object.
     * @param string  $type     Schema type.
     * @param array   $leesbron From TAMRANK_Schema_Render::get_leesbron(): html, label.
     * @return array|null As TAMRANK_Schema_Uitleeslaag::lees().
     */
    public static function lees_met_antwoord( WP_Post $post, $type, array $leesbron ) {
        return self::met_antwoord( $post, $type, TAMRANK_Schema_Uitleeslaag::lees( $post, $type, $leesbron ) );
    }

    /**
     * The answers of lees_met_antwoord() on a reading already made.
     *
     * @since 1.3.11
     * @param WP_Post    $post Post object.
     * @param string     $type Schema type.
     * @param array|null $lees From TAMRANK_Schema_Uitleeslaag::lees().
     * @return array|null As TAMRANK_Schema_Uitleeslaag::lees().
     */
    public static function met_antwoord( WP_Post $post, $type, $lees ) {
        $profiel = self::profiel( $type );
        if ( ! $lees || ! $profiel || empty( $profiel['vragen'] ) ) {
            return $lees;
        }
        $antwoorden = self::antwoorden( $post->ID );
        $antwoord   = isset( $antwoorden[ $type ] ) && is_array( $antwoorden[ $type ] ) ? $antwoorden[ $type ] : array();

        // A price the editor filled in always wins over the prices read from
        // the page (Sam 14 October, "dat is leidend"); so does a product name
        // over the post title or productnaam(). Neither is a core field, so
        // the gate does not change.
        $prijs = isset( $antwoord['price'] ) ? self::valideer_antwoord( $type, 'price', $antwoord['price'] ) : null;
        if ( $prijs && $prijs['ok'] && '' !== $prijs['waarde'] && isset( $profiel['velden']['offers'] ) ) {
            $valuta = isset( $antwoord['priceCurrency'] ) ? self::valideer_antwoord( $type, 'priceCurrency', $antwoord['priceCurrency'] ) : null;
            $lees['velden']['offers'] = array(
                'price'         => $prijs['waarde'],
                'priceCurrency' => $valuta && $valuta['ok'] ? $valuta['waarde'] : '',
                'lijst'         => array(),
                'terugval'      => '',
            );
            $lees['bron']['offers'] = 'antwoord';
            unset( $lees['weggelaten']['offers'] );
        }
        $naam = isset( $antwoord['name'] ) ? self::valideer_antwoord( $type, 'name', $antwoord['name'] ) : null;
        if ( $naam && $naam['ok'] && '' !== $naam['waarde'] ) {
            $lees['naam']         = $naam['waarde'];
            $lees['bron']['name'] = 'antwoord';
        }

        $gewijzigd  = false;
        foreach ( $profiel['vragen'] as $vraag => $def ) {
            if ( empty( $def['kernveld'] ) || ! in_array( $vraag, $profiel['kernvelden'], true ) || isset( $lees['velden'][ $vraag ] ) || ! isset( $antwoord[ $vraag ] ) ) {
                continue;
            }
            $check = self::valideer_antwoord( $type, $vraag, $antwoord[ $vraag ] );
            if ( ! $check['ok'] || '' === $check['waarde'] ) {
                continue;
            }
            $lees['velden'][ $vraag ] = $check['waarde'];
            $lees['bron'][ $vraag ]   = 'antwoord';
            $gewijzigd                = true;
        }
        return $gewijzigd ? TAMRANK_Schema_Uitleeslaag::kernuitkomst( $lees, $profiel ) : $lees;
    }

    /**
     * Whether a reading opens the gate for a new application: a readable core
     * field, and the page is the thing the type names (identiteit, fixronde 5:
     * a service that mentions its own app is no SoftwareApplication). The keep
     * branch of bij_detectie() does not ask for identity (decision 9).
     *
     * @param array|null $uit From TAMRANK_Schema_Uitleeslaag::lees().
     * @return bool
     */
    private static function poort_open( $uit, $hint = '' ) {
        return $uit && $uit['kern_leesbaar'] && ( 'ja' === $hint || ! isset( $uit['identiteit'] ) || $uit['identiteit'] );
    }

    /**
     * The editor's hints per type (1.3.12): 'ja' (this page is this type) or
     * 'nee' (it is not). Under Automatic only; the page stays automatic and
     * the detector keeps reading it.
     *
     * @param int $post_id Post ID.
     * @return array type => 'ja'|'nee'
     */
    public static function hints( $post_id ) {
        $lijst = get_post_meta( $post_id, self::HINT_META, true );
        $uit   = array();
        if ( is_array( $lijst ) ) {
            foreach ( $lijst as $type => $waarde ) {
                if ( self::profiel( $type ) && in_array( $waarde, array( 'ja', 'nee' ), true ) ) {
                    $uit[ $type ] = $waarde;
                }
            }
        }
        return $uit;
    }

    /**
     * Editor state of an engine outcome at detection level (design (e)), in
     * its order of precedence. The render-level states (onderdrukt through the
     * type gate, the bron) come in with the render gate.
     *
     * @param array      $motor Engine block of the details.
     * @param string     $type  Stored winner.
     * @param array|null $lees  lees_met_antwoord() for $type, so a valid answer
     *                          turns onvolledig into applied.
     * @param array      $extra Optional flags: onderdrukt, weggehaald, niet_gecontroleerd,
     *                          teruggezet (restored, engine did not apply it since),
     *                          hint (the editor's hint for this type, 1.3.12).
     * @return string '' when there is nothing to show; 'teruggezet' for a
     *                restored type that is not applied; 'hint_open' for a
     *                type hinted 'ja' that the engine did not apply.
     */
    public static function staat( array $motor, $type, $lees, array $extra = array() ) {
        $profiel = self::profiel( $type );
        if ( ! $profiel ) {
            return '';
        }
        foreach ( array( 'onderdrukt', 'weggehaald' ) as $vlag ) {
            if ( ! empty( $extra[ $vlag ] ) ) {
                return $vlag;
            }
        }
        if ( isset( $motor['geweigerd'] ) && $motor['geweigerd'] !== '' ) {
            return 'geweigerd';
        }
        if ( empty( $motor['toegepast'] ) ) {
            if ( ! empty( $extra['teruggezet'] ) ) {
                return 'teruggezet';
            }
            return isset( $extra['hint'] ) && 'ja' === $extra['hint'] ? 'hint_open' : '';
        }
        if ( ! empty( $extra['niet_gecontroleerd'] ) ) {
            return 'niet_gecontroleerd';
        }
        if ( ! $lees || empty( $lees['kern_leesbaar'] ) ) {
            return 'onvolledig';
        }
        $score = isset( $motor['scores'][ $type ] ) ? (int) $motor['scores'][ $type ] : 0;
        return $score < $profiel['drempels']['laag'] ? 'minder_bewijs' : 'toegepast';
    }
}
