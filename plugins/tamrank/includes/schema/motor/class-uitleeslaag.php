<?php
/**
 * Schema read layer
 *
 * Reads what a page says about itself: the main content without header, footer
 * and sidebar, and the evidence per type that both the detector score and the
 * fields are built from. It never fetches.
 *
 * @package TamRank
 * @subpackage Schema\Motor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasse TAMRANK_Schema_Uitleeslaag
 */
class TAMRANK_Schema_Uitleeslaag {

    /**
     * Chrome that never counts as main content, as XPath. Covers the nine
     * patterns of TAMRANK_Schema_Detector::strip_chrome(), Elementor locations,
     * Divi chrome and sidebars or landmarks.
     *
     * @var string[]
     */
    const CHROME = array(
        '//header', '//nav', '//aside', '//footer', '//form', '//script', '//style', '//noscript', '//svg',
        '//*[@data-elementor-type="header" or @data-elementor-type="footer" or @data-elementor-type="popup"]',
        '//*[@id="main-header" or @id="main-footer" or @id="et-footer" or @id="sidebar"]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " et-l--header ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " et-l--footer ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " widget ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " sidebar ")]',
        '//*[@role="banner" or @role="navigation" or @role="complementary" or @role="contentinfo"]',
    );

    /**
     * Store hosts and the operating system they stand for.
     *
     * @var array
     */
    const STORE_OS = array(
        'apps.apple.com'     => 'iOS',
        'play.google.com'    => 'Android',
        'apps.microsoft.com' => 'Windows',
        'microsoft.com'      => 'Windows',
        'snapcraft.io'       => 'Linux',
        'flathub.org'        => 'Linux',
        'wordpress.org'      => 'WordPress',
    );

    /**
     * Installer extensions and the operating system they stand for.
     *
     * @var array
     */
    const DOWNLOAD_OS = array(
        'dmg'      => 'macOS',
        'pkg'      => 'macOS',
        'exe'      => 'Windows',
        'msi'      => 'Windows',
        'apk'      => 'Android',
        'deb'      => 'Linux',
        'rpm'      => 'Linux',
        'appimage' => 'Linux',
    );

    /**
     * Readers of the main content per type with a profile.
     *
     * @var array
     */
    const LEZERS = array(
        'SoftwareApplication' => 'velden_software_application',
    );

    /**
     * At most this many prices go into offers as separate Offers: three plans
     * billed monthly or yearly. More is a page that lists add-ons or usage
     * prices too, which TamRank cannot tell from the plans (aanbod()).
     *
     * @var int
     */
    const AANBOD_MAX = 6;

    /**
     * Plan and tier names that are no product name on their own (productnaam()).
     *
     * @var string
     */
    const TIERS = 'pro|premium|plus|business|team|teams|enterprise|starter|basic|free|gratis|lite|personal|professional|ultimate|solo|studio|agency';

    /**
     * Read the fields of a type from a page's read source (design (b), (o)).
     *
     * Always returns a result for a type with a profile, also with zero fields,
     * because the editor needs the reason. Only fields with bron 'inhoud' are
     * read here; a field whose bron_eis is 'render' is left out unless the read
     * source is the_content.
     *
     * @param WP_Post $post     Post object.
     * @param string  $type     Schema type.
     * @param array   $leesbron From TAMRANK_Schema_Render::get_leesbron(): html, label.
     * @return array|null {
     *     @type string $type          The type.
     *     @type string $naam          Product name when the title is only a
     *                                 plan name (productnaam()), else ''.
     *     @type string $leesbron      Label of the read source.
     *     @type array  $velden        field => value
     *     @type array  $bron          field => label of the source it was read from
     *     @type array  $weggelaten    field => reason ('bron_eis'), for values found but not allowed
     *     @type array  $kernvelden    core fields that were read
     *     @type bool   $kern_leesbaar the combination rule of the gate list holds
     *     @type bool   $identiteit    the page itself is the thing its type
     *                                 names, not something that only mentions
     *                                 one (see identiteit_software_application())
     * } Null for a type without a profile.
     */
    public static function lees( WP_Post $post, $type, array $leesbron ) {
        $profiel = TAMRANK_Schema_Motor::profiel( $type );
        if ( ! $profiel || ! isset( self::LEZERS[ $type ] ) ) {
            return null;
        }

        $label    = isset( $leesbron['label'] ) ? (string) $leesbron['label'] : '';
        $html     = isset( $leesbron['publiek_html'] ) ? (string) $leesbron['publiek_html'] : ( isset( $leesbron['html'] ) ? (string) $leesbron['html'] : '' );
        $lezer      = self::LEZERS[ $type ];
        $identiteit = true;
        $hoofd      = self::hoofdinhoud( $html );
        $gevonden   = self::$lezer( $hoofd, $post->post_title, $identiteit );

        $uit = array(
            'type'          => $type,
            'naam'          => self::productnaam( $hoofd, $post->post_title ),
            'leesbron'      => $label,
            'velden'        => array(),
            'bron'          => array(),
            'weggelaten'    => array(),
            'kernvelden'    => array(),
            'kern_leesbaar' => false,
            'identiteit'    => (bool) $identiteit,
        );
        foreach ( $profiel['velden'] as $veld => $definitie ) {
            if ( $definitie['bron'] !== 'inhoud' || ! isset( $gevonden[ $veld ] ) ) {
                continue;
            }
            // Only a render of this response is a render source: its the_content
            // capture, or the main content of its own page (response-body, 1.3.11).
            // stored-meta and the fallback are not.
            if ( $definitie['bron_eis'] === 'render' && ! in_array( $label, array( 'the_content', 'response-body' ), true ) ) {
                $uit['weggelaten'][ $veld ] = 'bron_eis';
                continue;
            }
            $uit['velden'][ $veld ] = $gevonden[ $veld ];
            $uit['bron'][ $veld ]   = $label;
        }

        return self::kernuitkomst( $uit, $profiel );
    }

    /**
     * Fill kernvelden and kern_leesbaar of a lees() result from its velden,
     * by the gate list and combination rule of the profile.
     *
     * @param array $uit     Result of lees(), velden filled.
     * @param array $profiel Profile of its type.
     * @return array The result with kernvelden and kern_leesbaar set.
     */
    public static function kernuitkomst( array $uit, array $profiel ) {
        $uit['kernvelden'] = array_values( array_intersect( $profiel['kernvelden'], array_keys( $uit['velden'] ) ) );
        $uit['kern_leesbaar'] = $profiel['combinatieregel'] === 'een'
            ? count( $uit['kernvelden'] ) >= 1
            : count( $uit['kernvelden'] ) === count( $profiel['kernvelden'] );
        return $uit;
    }

    /**
     * SoftwareApplication fields from the main content (design (e)).
     *
     * @param string $html       Main content HTML.
     * @param string $titel      Post title.
     * @param bool   $identiteit Set to whether the page carries software identity.
     * @return array field => value
     */
    private static function velden_software_application( $html, $titel, &$identiteit = null ) {
        $bewijs     = self::bewijs_software_application( $html, $titel );
        $identiteit = self::identiteit_software_application( $bewijs, $html, $titel );
        $velden = array();

        // operatingSystem: store host, installer extension or an availability
        // phrase with an OS token. A web token alone gives none.
        $os = $bewijs['omgeving_os'];
        foreach ( array_merge( $bewijs['storelinks'], $bewijs['downloadlinks'] ) as $link ) {
            $os[] = $link['os'];
        }
        if ( $os ) {
            $velden['operatingSystem'] = implode( ', ', self::uniek_gesorteerd( $os ) );
        }

        // installUrl: a store link, or an access link on the own site while the
        // same main content carries a price or plan block.
        if ( $bewijs['storelinks'] ) {
            $velden['installUrl'] = $bewijs['storelinks'][0]['url'];
        } elseif ( $bewijs['toegangslinks'] && $bewijs['prijsblok'] ) {
            $velden['installUrl'] = $bewijs['toegangslinks'][0];
        }

        if ( $bewijs['downloadlinks'] ) {
            $velden['downloadUrl'] = $bewijs['downloadlinks'][0]['url'];
        }

        $aanbod = self::aanbod( $bewijs['prijzen'] );
        if ( $aanbod !== null ) {
            $velden['offers'] = $aanbod;
        }

        return $velden;
    }

    /**
     * The product name when the post title is only a plan or tier name (Sam
     * 16 October: on tamrank.com/pro/ the title "Pro" gave name "Pro"). The
     * site name plus the title, spelled the way the main content spells it
     * when it does ("TamRank PRO"), else as "<site name> <title>". Any other
     * title is the name already and gives ''.
     *
     * @param string $html  Main content HTML.
     * @param string $titel Post title.
     * @return string The name, or '' to keep the post title.
     */
    public static function productnaam( $html, $titel ) {
        $titel = self::tekst( $titel );
        // preg with /iu instead of mb_stripos(): no mbstring needed, and neither
        // WordPress nor helpers.php supplies a fallback for mb_stripos.
        $site  = function_exists( 'get_bloginfo' ) ? self::tekst( get_bloginfo( 'name' ) ) : '';
        if ( $site === '' || ! preg_match( '/^(?:' . self::TIERS . ')$/iu', $titel ) || preg_match( '/' . preg_quote( $site, '/' ) . '/iu', $titel ) ) {
            return '';
        }
        $zin = '/(?<![\p{L}\p{N}])(' . preg_quote( $site, '/' ) . '\s+' . preg_quote( $titel, '/' ) . ')(?![\p{L}\p{N}])/iu';
        if ( preg_match( $zin, self::tekst( $html ), $m ) ) {
            return preg_replace( '/\s+/u', ' ', $m[1] );
        }
        return $site . ' ' . $titel;
    }

    /**
     * Whether the page is software itself rather than a service that mentions
     * its own app (fixronde 5, 8 October 2026). A swimming school, a nursery
     * or an energy supplier links its app in the App Store, has a sign-up link
     * and a monthly fee, and so clears the score and the core field without
     * being software. One of these is needed before the engine applies the
     * type (TAMRANK_Schema_Motor::bij_detectie()):
     * - a source only software has: an installer download, or a store that is
     *   not a phone store (the own wordpress.org plugin, Microsoft Store,
     *   snapcraft, flathub). App Store and Google Play badges do not count:
     *   every service with an app shows them;
     * - software vocabulary at the top level of S5: six different words;
     * - the post title named as software: "Kookklok is de app die ...".
     *
     * @param array  $bewijs From bewijs_software_application().
     * @param string $html   Main content HTML.
     * @param string $titel  Post title.
     * @return bool
     */
    private static function identiteit_software_application( array $bewijs, $html, $titel ) {
        if ( $bewijs['downloadlinks'] ) {
            return true;
        }
        foreach ( $bewijs['storelinks'] as $link ) {
            if ( ! in_array( $link['os'], array( 'iOS', 'Android' ), true ) ) {
                return true;
            }
        }
        if ( count( $bewijs['softwarewoorden'] ) >= 6 ) {
            return true;
        }
        $titel = self::tekst( $titel );
        if ( strlen( $titel ) < 3 ) {
            return false;
        }
        $zin = '/(?<![\p{L}\p{N}])' . preg_quote( $titel, '/' ) . '\s+(?:is|was)\s+(?:de|het|een|the|an?)\s+(?:[\p{L}-]+\s+){0,2}?(?:app|applicatie|software|saas|plugin|extensie|tool|application|extension)(?![\p{L}\p{N}])/iu';
        return (bool) preg_match( $zin, self::tekst( $html ) );
    }

    /**
     * The main content of an HTML fragment or page: everything in the body
     * minus the chrome in self::CHROME. Runs on every source, whichever writer
     * stored it, so a badge in a footer never counts.
     *
     * @param string $html HTML.
     * @return string HTML of the main content, '' when there is none.
     */
    public static function hoofdinhoud( $html ) {
        $html = (string) $html;
        if ( trim( $html ) === '' ) {
            return '';
        }

        $doc = new DOMDocument();
        tamrank_dom_load_html( $doc, $html );
        $xpath = new DOMXPath( $doc );

        $weg = array();
        foreach ( self::CHROME as $query ) {
            $nodes = $xpath->query( $query );
            if ( $nodes ) {
                foreach ( $nodes as $node ) {
                    $weg[] = $node;
                }
            }
        }
        foreach ( $weg as $node ) {
            if ( $node->parentNode ) {
                $node->parentNode->removeChild( $node );
            }
        }

        $body = $xpath->query( '//body' );
        if ( ! $body || $body->length === 0 ) {
            return '';
        }
        $uit = '';
        foreach ( $body->item( 0 )->childNodes as $kind ) {
            $uit .= $doc->saveHTML( $kind );
        }
        return trim( $uit );
    }

    /**
     * Plain text of an HTML fragment, entities decoded, whitespace collapsed.
     *
     * @param string $html HTML.
     * @return string
     */
    public static function tekst( $html ) {
        $tekst = preg_replace( '/<[^>]*>/', ' ', (string) $html );
        $tekst = html_entity_decode( $tekst, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $tekst = str_replace( "\xC2\xA0", ' ', $tekst );
        return trim( preg_replace( '/\s+/u', ' ', $tekst ) );
    }

    /**
     * Evidence for SoftwareApplication in the main content (design (c), (e)).
     *
     * @param string $html  Main content HTML, from hoofdinhoud().
     * @param string $titel Post title.
     * @return array {
     *     @type array  $storelinks      list of array( url, os, id ) per store link
     *     @type array  $downloadlinks   list of array( url, os ) per installer link
     *     @type array  $omgeving_os     OS names from an availability phrase
     *     @type bool   $omgeving_web    availability phrase with a web token
     *     @type array  $toegangslinks   sign-up or log-in URLs on the own site
     *     @type array|null $prijs       array( price, priceCurrency ) of the first price with a period
     *     @type array  $prijzen         every price with a period, in page order:
     *                                   array( price, priceCurrency, periode, in_kop ),
     *                                   periode MON, ANN or '' (per user), in_kop
     *                                   when the amount stands in a heading
     *     @type array  $plannen         plan names found in headings
     *     @type bool   $prijsblok       price with a period, or two plan names
     *     @type array  $softwarewoorden distinct software words
     *     @type int    $titel_telling   times the title occurs in the text
     *     @type bool   $vacature        N1
     *     @type bool   $lijst           N2
     *     @type bool   $bureau          N3
     * }
     */
    public static function bewijs_software_application( $html, $titel ) {
        $bewijs = array(
            'storelinks'      => array(),
            'downloadlinks'   => array(),
            'omgeving_os'     => array(),
            'omgeving_web'    => false,
            'toegangslinks'   => array(),
            'prijs'           => null,
            'prijzen'         => array(),
            'plannen'         => array(),
            'prijsblok'       => false,
            'softwarewoorden' => array(),
            'titel_telling'   => 0,
            'vacature'        => false,
            'lijst'           => false,
            'bureau'          => false,
        );

        $koppen = array();
        $h1     = array();
        if ( trim( (string) $html ) !== '' ) {
            $doc = new DOMDocument();
            tamrank_dom_load_html( $doc, (string) $html );
            $xpath = new DOMXPath( $doc );

            foreach ( $xpath->query( '//a[@href]' ) as $a ) {
                self::lees_link( $bewijs, trim( $a->getAttribute( 'href' ) ), self::tekst( $a->textContent ) );
            }
            foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6|//th' ) as $kop ) {
                $koppen[] = self::tekst( $kop->textContent );
                if ( strtolower( $kop->nodeName ) === 'h1' ) {
                    $h1[] = self::tekst( $kop->textContent );
                }
            }
        }

        $tekst = self::tekst( $html );

        // S2: an availability verb with an OS or web token within 60 characters.
        $werkwoord = '/\b(?:beschikbaar\s+(?:voor|op)|werkt\s+(?:op|in)|te\s+downloaden\s+voor|available\s+(?:for|on)|works\s+(?:on|in)|runs\s+on)\b/iu';
        if ( preg_match_all( $werkwoord, $tekst, $treffers, PREG_OFFSET_CAPTURE ) ) {
            foreach ( $treffers[0] as $treffer ) {
                $venster = substr( $tekst, $treffer[1] + strlen( $treffer[0] ), 60 );
                if ( preg_match_all( '/\b(iOS|iPhone|iPad|Android|Windows|macOS|Mac|Linux)\b/iu', $venster, $os ) ) {
                    foreach ( $os[1] as $naam ) {
                        $bewijs['omgeving_os'][] = self::os_naam( $naam );
                    }
                }
                if ( preg_match( '/\b(?:je browser|your browser|web ?app)\b/iu', $venster ) ) {
                    $bewijs['omgeving_web'] = true;
                }
            }
        }
        $bewijs['omgeving_os'] = self::uniek_gesorteerd( $bewijs['omgeving_os'] );

        // S4: an amount with a currency followed by a period, or two plan names in headings.
        // The whole amount: thousands grouped by a dot, comma or (narrow,
        // no-break) space, then an optional one- or two-digit decimal part.
        $getal_patroon = '(\d{1,3}(?:[.,\x{00A0}\x{202F} ]\d{3})+(?:[.,]\d{1,2})?(?!\d)|\d+(?:[.,]\d{1,2})?(?!\d))';
        $bedrag = '/(?:(€|\bEUR\b|\$|\bUSD\b|£|\bGBP\b)\s?' . $getal_patroon . '|' . $getal_patroon . '\s?(€|\bEUR\b|\bUSD\b|\bGBP\b))/u';
        // A struck-through amount is the old price ("<del>€135</del> €125 /month"):
        // the price is read from the text without it.
        $zonder_oud = preg_replace( '#<(del|s|strike)\b[^>]*>.*?</\1\s*>#is', ' ', (string) $html );
        $prijstekst = self::tekst( $zonder_oud );
        // Every amount with a period, in page order (1.3.12). prijs stays the
        // first one: S4 and the score read it exactly as before.
        if ( preg_match_all( $bedrag, $prijstekst, $bedragen, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            foreach ( $bedragen as $b ) {
                $eind = $b[0][1] + strlen( $b[0][0] );
                if ( ! preg_match( '/^.{0,40}?(?:\/\s?mnd\b|per maand|per jaar|\/\s?month\b|per month|\/\s?mo\b|\/\s?year\b|per gebruiker|per user)/iu', substr( $prijstekst, $eind, 80 ) ) ) {
                    continue;
                }
                $valuta = isset( $b[1] ) && $b[1][0] !== '' ? $b[1][0] : $b[4][0];
                $getal  = isset( $b[2] ) && $b[2][0] !== '' ? $b[2][0] : $b[3][0];
                $prijs  = array(
                    'price'         => self::prijs_getal( $getal ),
                    'priceCurrency' => self::valuta( $valuta ),
                );
                if ( $bewijs['prijs'] === null ) {
                    $bewijs['prijs'] = $prijs;
                }
                $prijs['periode']    = self::periode( substr( $prijstekst, $eind, 80 ) );
                $prijs['in_kop']     = false;
                $bewijs['prijzen'][] = $prijs;
            }
        }
        // Amounts inside a heading are the plan prices of a pricing table; an
        // add-on or usage price is body text ("Bonnie Ping €29/mo").
        if ( $bewijs['prijzen'] && trim( $zonder_oud ) !== '' ) {
            $doc = new DOMDocument();
            tamrank_dom_load_html( $doc, $zonder_oud );
            $in_kop = array();
            foreach ( ( new DOMXPath( $doc ) )->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $kop ) {
                if ( preg_match_all( $bedrag, self::tekst( $kop->textContent ), $kb, PREG_SET_ORDER ) ) {
                    foreach ( $kb as $b ) {
                        $valuta = isset( $b[1] ) && $b[1] !== '' ? $b[1] : $b[4];
                        $getal  = isset( $b[2] ) && $b[2] !== '' ? $b[2] : $b[3];
                        $in_kop[ self::prijs_getal( $getal ) . ' ' . self::valuta( $valuta ) ] = true;
                    }
                }
            }
            foreach ( $bewijs['prijzen'] as $i => $prijs ) {
                $bewijs['prijzen'][ $i ]['in_kop'] = isset( $in_kop[ $prijs['price'] . ' ' . $prijs['priceCurrency'] ] );
            }
        }
        foreach ( $koppen as $kop ) {
            if ( preg_match( '/^(gratis|free|starter|basic|pro|premium|business|team|enterprise)\b/iu', $kop, $plan ) ) {
                $bewijs['plannen'][] = strtolower( $plan[1] );
            }
        }
        $bewijs['plannen']   = self::uniek_gesorteerd( $bewijs['plannen'] );
        $bewijs['prijsblok'] = $bewijs['prijs'] !== null || count( $bewijs['plannen'] ) >= 2;

        // S5: distinct software words, plurals folded into their singular.
        if ( preg_match_all( '/\b(software|app|applicatie|saas|platform|dashboard|integraties?|integrations?|api|automatisering|automation|installeren|install|updates?|versie|version|plugin|extensie|extension|cloud)\b/iu', $tekst, $woorden ) ) {
            foreach ( $woorden[1] as $woord ) {
                $woord = strtolower( $woord );
                $woord = preg_replace( '/^(integratie|integration|update)s$/', '$1', $woord );
                $bewijs['softwarewoorden'][] = $woord;
            }
            $bewijs['softwarewoorden'] = self::uniek_gesorteerd( $bewijs['softwarewoorden'] );
        }

        // S6: the post title in the main content.
        $titel = self::tekst( $titel );
        if ( $titel !== '' ) {
            $bewijs['titel_telling'] = substr_count( mb_strtolower( $tekst, 'UTF-8' ), mb_strtolower( $titel, 'UTF-8' ) );
        }

        // N1, N3: vacancy and agency wording.
        $bewijs['vacature'] = (bool) preg_match( '/\b(?:vacature|solliciteer|sollicitatie|salaris|we[\'’]re hiring|we are hiring|apply now|job opening|salary)\b/iu', $tekst );
        $bewijs['bureau']   = (bool) preg_match( '/\b(?:wij bouwen|we bouwen|software op maat|maatwerk software|app laten maken|laten ontwikkelen|custom software|we build|development agency)\b/iu', $tekst );

        // N2: three different store apps, or a list or comparison in the title or an H1.
        $ids = array();
        foreach ( $bewijs['storelinks'] as $link ) {
            $ids[ $link['id'] ] = true;
        }
        $lijst_patroon = '/\btop\s?\d+\b|\bbeste\b.{0,40}?\b(?:tools?|apps?|software)\b|\bbest\b.{0,40}?\b(?:tools?|apps?)\b|\balternatieven\b|\balternatives\b|\svs\.?\s/iu';
        $bewijs['lijst'] = count( $ids ) >= 3;
        foreach ( array_merge( array( $titel ), $h1 ) as $kop ) {
            if ( preg_match( $lijst_patroon, ' ' . $kop . ' ' ) ) {
                $bewijs['lijst'] = true;
            }
        }

        return $bewijs;
    }

    /**
     * Sort one link into store, download or access evidence.
     *
     * @param array  $bewijs Evidence, by reference.
     * @param string $href   Link target.
     * @param string $tekst  Anchor text.
     */
    private static function lees_link( array &$bewijs, $href, $tekst ) {
        $delen = wp_parse_url( $href );
        if ( ! is_array( $delen ) || ( isset( $delen['scheme'] ) && ! in_array( strtolower( $delen['scheme'] ), array( 'http', 'https' ), true ) ) ) {
            return;
        }
        $host = isset( $delen['host'] ) ? strtolower( $delen['host'] ) : '';
        $pad  = isset( $delen['path'] ) ? $delen['path'] : '';
        $kaal = self::zonder_tracking( $href );

        // S1, store link.
        $winkel = $host;
        if ( strpos( $winkel, 'www.' ) === 0 ) {
            $winkel = substr( $winkel, 4 );
        }
        $is_winkel = isset( self::STORE_OS[ $winkel ] );
        if ( $winkel === 'play.google.com' ) {
            $is_winkel = strpos( $pad, '/store/apps' ) === 0;
        } elseif ( $winkel === 'microsoft.com' ) {
            $is_winkel = (bool) preg_match( '#/store(?:/|$)#i', $pad );
        } elseif ( $winkel === 'wordpress.org' ) {
            // The plugin directory is the store of a WordPress plugin, but pages
            // link to other people's plugins all the time (how-tos, an agency's
            // stack). Only the own plugin counts: its slug carries the site's
            // own domain name, as wordpress.org/plugins/tamrank/ on tamrank.com.
            $is_winkel = (bool) preg_match( '#^/plugins/([a-z0-9-]+)/?$#i', $pad, $slug ) && self::eigen_slug( $slug[1] );
        }
        if ( $is_winkel ) {
            $id = $winkel . rtrim( strtolower( $pad ), '/' );
            if ( $winkel === 'apps.apple.com' && preg_match( '/\/id(\d+)/', $pad, $m ) ) {
                $id = 'apple:' . $m[1];
            } elseif ( $winkel === 'play.google.com' && isset( $delen['query'] ) ) {
                parse_str( $delen['query'], $query );
                $id = isset( $query['id'] ) ? 'google:' . strtolower( $query['id'] ) : $id;
                if ( isset( $query['id'] ) && is_string( $query['id'] ) ) {
                    // The app is the id; hl, gl and referrer only change the view.
                    $kaal = 'https://play.google.com' . $pad . '?id=' . rawurlencode( $query['id'] );
                }
            }
            $bewijs['storelinks'][] = array( 'url' => $kaal, 'os' => self::STORE_OS[ $winkel ], 'id' => $id );
            return;
        }

        // S1, download link.
        if ( preg_match( '/\.([a-z]+)$/i', $pad, $ext ) && isset( self::DOWNLOAD_OS[ strtolower( $ext[1] ) ] ) ) {
            $bewijs['downloadlinks'][] = array( 'url' => $kaal, 'os' => self::DOWNLOAD_OS[ strtolower( $ext[1] ) ] );
            return;
        }

        // S3, access link to the own application: the anchor text says so and the
        // target is the own site or a subdomain of its domain.
        if ( ! preg_match( '/\b(?:inloggen|log\s?in|aanmelden|registreren|account aanmaken|gratis proberen|probeer gratis|start gratis|sign in|sign up|get started|start free trial|try free|create account|try \w+ for free|try (?:it )?for free|start (?:your |a )?free trial|free trial|probeer \w+ gratis|gratis proefperiode)\b/iu', $tekst ) ) {
            return;
        }
        $eigen = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        if ( strpos( $eigen, 'www.' ) === 0 ) {
            $eigen = substr( $eigen, 4 );
        }
        $is_eigen = $host === '' ? strpos( $href, '/' ) === 0 : ( $eigen !== '' && ( $host === $eigen || substr( $host, -strlen( '.' . $eigen ) ) === '.' . $eigen ) );
        if ( $is_eigen ) {
            // A path from / starts at the origin, not at home_url(): on a site
            // in /subsite, href="/signup/" goes to /signup/.
            $bewijs['toegangslinks'][] = $host === '' ? self::origin( home_url() ) . $kaal : $kaal;
        }
    }

    /**
     * Whether a wordpress.org plugin slug is the site's own plugin: the slug,
     * without hyphens, equals or starts with the site's domain name without
     * hyphens, the label before the last dot (tamrank.com and shop.tamrank.com:
     * tamrank; wpforms.com: wpforms-lite). Contained elsewhere is someone
     * else's plugin (forms.nl: wpforms-lite). A name under four characters
     * never matches (example.co.uk gives co), and neither does an IP address.
     *
     * @param string $slug Plugin slug.
     * @return bool
     */
    private static function eigen_slug( $slug ) {
        $host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        if ( $host === '' || filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
            return false;
        }
        $labels = explode( '.', $host );
        $naam   = str_replace( '-', '', count( $labels ) >= 2 ? $labels[ count( $labels ) - 2 ] : $labels[0] );
        return strlen( $naam ) >= 4 && strpos( str_replace( '-', '', strtolower( $slug ) ), $naam ) === 0;
    }

    /**
     * A URL without fragment and without tracking parameters. Every other
     * parameter stays: /?page=signup or ?id=com.example.app is the route
     * (scan 2 October 2026, F7; before, every parameter was dropped).
     *
     * @param string $url URL.
     * @return string
     */
    private static function zonder_tracking( $url ) {
        $url = preg_replace( '/#.*$/', '', (string) $url );
        $vraag = strpos( $url, '?' );
        if ( false === $vraag ) {
            return $url;
        }
        $basis  = substr( $url, 0, $vraag );
        $delen  = explode( '&', substr( $url, $vraag + 1 ) );
        $houden = array();
        foreach ( $delen as $deel ) {
            $naam = strtolower( (string) strtok( $deel, '=' ) );
            // Click ids, campaign tags and "where did you come from" markers
            // (?bron=prijzen, Apple's pt/ct/mt): the same app either way.
            if ( $deel === '' || preg_match( '/^(?:utm_[a-z_]+|gclid|fbclid|msclkid|mc_cid|mc_eid|_ga|_gl|ref|referrer|source|bron|pt|ct|mt)$/', $naam ) ) {
                continue;
            }
            $houden[] = $deel;
        }
        return $houden ? $basis . '?' . implode( '&', $houden ) : $basis;
    }

    /**
     * Scheme, host and port of a URL, without a path.
     *
     * @param string $url URL.
     * @return string
     */
    private static function origin( $url ) {
        $delen = wp_parse_url( (string) $url );
        if ( ! is_array( $delen ) || empty( $delen['host'] ) ) {
            return untrailingslashit( (string) $url );
        }
        $scheme = isset( $delen['scheme'] ) ? $delen['scheme'] : 'https';
        return $scheme . '://' . $delen['host'] . ( isset( $delen['port'] ) ? ':' . $delen['port'] : '' );
    }

    /**
     * Canonical OS name for a token.
     *
     * @param string $naam Token as found.
     * @return string
     */
    private static function os_naam( $naam ) {
        $naam = strtolower( $naam );
        $kaart = array(
            'ios' => 'iOS', 'iphone' => 'iOS', 'ipad' => 'iOS', 'android' => 'Android',
            'windows' => 'Windows', 'macos' => 'macOS', 'mac' => 'macOS', 'linux' => 'Linux',
        );
        return isset( $kaart[ $naam ] ) ? $kaart[ $naam ] : $naam;
    }

    /**
     * Unique values, sorted case-insensitively.
     *
     * @param array $lijst Values.
     * @return array
     */
    private static function uniek_gesorteerd( array $lijst ) {
        $lijst = array_values( array_unique( $lijst ) );
        sort( $lijst, SORT_STRING | SORT_FLAG_CASE );
        return $lijst;
    }

    /**
     * A price as schema.org wants it: a dot for decimals, no thousands mark.
     *
     * @param string $getal Number as written.
     * @return string
     */
    private static function prijs_getal( $getal ) {
        $getal = preg_replace( '/[\x{00A0}\x{202F} ]/u', '', (string) $getal );
        // A decimal part is one or two digits after the last separator
        // (1.299,95 and 1,299.95); every other separator groups thousands.
        if ( preg_match( '/^(.*)[.,](\d{1,2})$/', $getal, $m ) ) {
            return str_replace( array( '.', ',' ), '', $m[1] ) . '.' . $m[2];
        }
        return str_replace( array( '.', ',' ), '', $getal );
    }

    /**
     * Billing period of an amount from the text right after it, up to the next
     * amount: the first month or year word within 40 characters. "per user"
     * alone has none.
     *
     * @param string $na Text after the amount.
     * @return string MON, ANN or ''.
     */
    private static function periode( $na ) {
        $na = preg_split( '/[€$£]|\b(?:EUR|USD|GBP)\b/u', (string) $na )[0];
        if ( ! preg_match( '/^.{0,40}?(\/\s?mnd\b|per maand|maandelijks|\/\s?month\b|per month|monthly|\/\s?mo\b|per jaar|jaarlijks|\/\s?jaar\b|\/\s?year\b|per year|yearly|annually|\/\s?yr\b)/iu', $na, $m ) ) {
            return '';
        }
        return preg_match( '/jaar|year|yr|annual/iu', $m[1] ) ? 'ANN' : 'MON';
    }

    /**
     * What goes into offers from the prices of the main content (1.3.12, Sam
     * 16 October: every price when that is reliable, else the lowest).
     *
     * Plan prices are the amounts in a heading when there are any, else every
     * amount. A monthly amount that is a yearly amount divided by twelve is
     * the same plan said twice ("€99/year, €8.25/month") and goes. The list
     * is reliable when all prices share one currency, each has a period and
     * there are at most AANBOD_MAX of them; then each is an Offer. Otherwise
     * offers is the lowest price, the "from" price, and terugval says why.
     *
     * @param array $prijzen From bewijs_software_application()['prijzen'].
     * @return array|null { price, priceCurrency, lijst, terugval }: price and
     *                    priceCurrency of the lowest, lijst the Offers in
     *                    ascending price (price, priceCurrency, periode),
     *                    empty on a fallback; terugval '', 'valuta',
     *                    'periode' or 'aantal'. Null without a price.
     */
    public static function aanbod( array $prijzen ) {
        if ( ! $prijzen ) {
            return null;
        }
        $kop = array_values( array_filter( $prijzen, function ( $p ) {
            return ! empty( $p['in_kop'] );
        } ) );
        if ( $kop ) {
            $prijzen = $kop;
        }

        $uniek = array();
        foreach ( $prijzen as $p ) {
            $uniek[ $p['price'] . ' ' . $p['priceCurrency'] . ' ' . $p['periode'] ] = array(
                'price'         => $p['price'],
                'priceCurrency' => $p['priceCurrency'],
                'periode'       => $p['periode'],
            );
        }
        foreach ( $uniek as $sleutel => $p ) {
            if ( 'MON' !== $p['periode'] ) {
                continue;
            }
            foreach ( $uniek as $jaar ) {
                if ( 'ANN' === $jaar['periode'] && $jaar['priceCurrency'] === $p['priceCurrency'] && abs( (float) $p['price'] * 12 - (float) $jaar['price'] ) < 0.06 ) {
                    unset( $uniek[ $sleutel ] );
                    break;
                }
            }
        }
        $lijst = array_values( $uniek );
        usort( $lijst, function ( $a, $b ) {
            return (float) $a['price'] <=> (float) $b['price'];
        } );

        $valuta   = array_unique( array_column( $lijst, 'priceCurrency' ) );
        $terugval = '';
        if ( count( $valuta ) > 1 ) {
            $terugval = 'valuta';
        } elseif ( in_array( '', array_column( $lijst, 'periode' ), true ) ) {
            $terugval = 'periode';
        } elseif ( count( $lijst ) > self::AANBOD_MAX ) {
            $terugval = 'aantal';
        }

        // The lowest, in the currency of the first price on the page when
        // they differ: a "from" price is only comparable within one currency.
        $laagste = null;
        foreach ( $lijst as $p ) {
            if ( $p['priceCurrency'] === $prijzen[0]['priceCurrency'] && ( null === $laagste || (float) $p['price'] < (float) $laagste['price'] ) ) {
                $laagste = $p;
            }
        }
        return array(
            'price'         => $laagste['price'],
            'priceCurrency' => $laagste['priceCurrency'],
            'lijst'         => '' === $terugval ? $lijst : array(),
            'terugval'      => $terugval,
        );
    }

    /**
     * ISO 4217 code for a currency mark.
     *
     * @param string $mark Currency as written.
     * @return string
     */
    private static function valuta( $mark ) {
        $kaart = array( '€' => 'EUR', 'EUR' => 'EUR', '$' => 'USD', 'USD' => 'USD', '£' => 'GBP', 'GBP' => 'GBP' );
        $mark  = strtoupper( $mark );
        return isset( $kaart[ $mark ] ) ? $kaart[ $mark ] : $mark;
    }
}
