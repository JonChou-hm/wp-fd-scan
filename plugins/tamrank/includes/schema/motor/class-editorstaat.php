<?php
/**
 * Schema engine: the editor cards in the Schema tab (C9, mockup C)
 *
 * Builds one card per type with a profile from the stored outcome, the
 * removals, the restore markers and the answers, and renders it inside
 * "Adjust fields". Reads only: the metabox render and the read AJAX
 * tamrank_schema_editorstaat both call render(), which writes nothing.
 *
 * @package TamRank
 * @subpackage Schema\Motor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasse TAMRANK_Schema_Editorstaat
 */
class TAMRANK_Schema_Editorstaat {

    /**
     * Currencies offered in the price question; a stored valid code outside
     * this list is added so it stays selectable.
     *
     * @var array
     */
    const VALUTA_KEUZE = array( 'EUR', 'USD', 'GBP', 'CHF', 'SEK', 'DKK', 'NOK', 'PLN' );

    /**
     * Lifetime of the errors of one save, in seconds. They stay until the next
     * save replaces or clears them: Gutenberg's metabox POST follows the
     * redirect to the edit screen, which renders the metabox once before the
     * read AJAX asks, so a read may not consume them.
     *
     * @var int
     */
    const FOUT_TTL = 600;

    /**
     * Transient key for the errors of one save, per post and user.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private static function fout_sleutel( $post_id ) {
        return 'tamrank_schema_fouten_' . (int) $post_id . '_' . get_current_user_id();
    }

    /**
     * Keep the invalid answers of this save for the next render (C8 open point
     * 1): the value the editor typed and the error code per question.
     *
     * @param int   $post_id    Post ID.
     * @param array $fouten     type => [ question => fout ] from sla_editorinvoer_op().
     * @param array $antwoorden type => [ question => submitted value ].
     */
    public static function bewaar_fouten( $post_id, array $fouten, array $antwoorden ) {
        $sleutel = self::fout_sleutel( $post_id );
        if ( ! $fouten ) {
            delete_transient( $sleutel );
            return;
        }
        $bewaar = array();
        foreach ( $fouten as $type => $vragen ) {
            foreach ( (array) $vragen as $vraag => $fout ) {
                $waarde = isset( $antwoorden[ $type ][ $vraag ] ) && is_scalar( $antwoorden[ $type ][ $vraag ] ) ? (string) $antwoorden[ $type ][ $vraag ] : '';
                $bewaar[ $type ][ $vraag ] = array(
                    'fout'   => (string) $fout,
                    'waarde' => sanitize_text_field( $waarde ),
                );
            }
        }
        set_transient( $sleutel, $bewaar, self::FOUT_TTL );
    }

    /**
     * The errors of the last save (kept until the next save).
     *
     * @param int $post_id Post ID.
     * @return array type => [ question => { fout, waarde } ]
     */
    private static function neem_fouten( $post_id ) {
        $fouten = get_transient( self::fout_sleutel( $post_id ) );
        return is_array( $fouten ) ? $fouten : array();
    }

    /**
     * Types that get a card: a profile, and an outcome, a removal, a restore
     * marker, an answer or a 'ja' hint for this post.
     *
     * @param int $post_id Post ID.
     * @return array
     */
    private static function types( $post_id ) {
        $uitkomst = TAMRANK_Schema_Motor::uitkomst( $post_id );
        $types    = array();
        if ( ! empty( $uitkomst['motor']['versie'] ) ) {
            $types[] = $uitkomst['type'];
        }
        $types = array_merge(
            $types,
            array_keys( TAMRANK_Schema_Motor::weggehaald( $post_id ) ),
            array_keys( TAMRANK_Schema_Motor::teruggezet( $post_id ) ),
            array_keys( TAMRANK_Schema_Motor::antwoorden( $post_id ) ),
            array_keys( array_filter( TAMRANK_Schema_Motor::hints( $post_id ), function ( $hint ) {
                return 'ja' === $hint;
            } ) )
        );
        return array_values( array_unique( array_filter( $types, array( 'TAMRANK_Schema_Motor', 'profiel' ) ) ) );
    }

    /**
     * Card model of one type (design (a), mockup C).
     *
     * @param WP_Post               $post     Post object.
     * @param string                $type     Type with a profile.
     * @param string                $bron     automatisch, template or geen.
     * @param TAMRANK_Schema_Render $renderer Renderer.
     * @return array|null { type, staat, band, score, lees, weg_band, hoofd, antwoord, hint, door_hint } or null when there is nothing to show.
     */
    public static function model( WP_Post $post, $type, $bron, $renderer ) {
        $uitkomst = TAMRANK_Schema_Motor::uitkomst( $post->ID );
        $motor    = $uitkomst['motor'];
        if ( $uitkomst['type'] !== $type ) {
            // The engine block speaks about the stored winner only.
            $motor['toegepast'] = false;
            $motor['geweigerd'] = '';
        }
        $weggehaald = TAMRANK_Schema_Motor::weggehaald( $post->ID );
        $teruggezet = TAMRANK_Schema_Motor::teruggezet( $post->ID );
        $antwoorden = TAMRANK_Schema_Motor::antwoorden( $post->ID );
        $hints      = TAMRANK_Schema_Motor::hints( $post->ID );
        $hint       = isset( $hints[ $type ] ) ? $hints[ $type ] : '';
        $score      = isset( $uitkomst['motor']['scores'][ $type ] ) ? (int) $uitkomst['motor']['scores'][ $type ] : null;
        $leesbron   = $renderer ? $renderer->get_leesbron( $post ) : array( 'html' => '', 'label' => '' );
        $lees       = TAMRANK_Schema_Motor::lees_met_antwoord( $post, $type, $leesbron );

        $werk = ! empty( $motor['toegepast'] ) || isset( $weggehaald[ $type ] ) || ! empty( $antwoorden[ $type ] );
        if ( 'automatisch' !== $bron ) {
            $staat = $werk ? 'bron' : '';
        } else {
            $staat = TAMRANK_Schema_Motor::staat( $motor, $type, $lees, array(
                'onderdrukt'         => $renderer && ! empty( $motor['toegepast'] ) && $renderer->poort_zwijgt( $post, $type ),
                'weggehaald'         => isset( $weggehaald[ $type ] ),
                'niet_gecontroleerd' => '1' === (string) get_post_meta( $post->ID, '_tamrank_schema_added_unverified', true ),
                'teruggezet'         => isset( $teruggezet[ $type ] ),
                'hint'               => $hint,
            ) );
        }
        if ( '' === $staat ) {
            return null;
        }

        $hoofd = '';
        if ( 'geweigerd' === $staat ) {
            $route = $renderer ? $renderer->bepaal_route( $post ) : array( 'type' => '' );
            $hoofd = 'product' === $post->post_type ? 'Product' : (string) $route['type'];
        }

        return array(
            'type'     => $type,
            'staat'    => $staat,
            'score'    => $score,
            'band'     => null === $score ? '' : TAMRANK_Schema_Motor::band( $type, $score ),
            'lees'     => $lees,
            'weg_band' => isset( $weggehaald[ $type ]['band'] ) ? (string) $weggehaald[ $type ]['band'] : '',
            'hoofd'    => $hoofd,
            'antwoord' => isset( $antwoorden[ $type ] ) && is_array( $antwoorden[ $type ] ) ? $antwoorden[ $type ] : array(),
            'hint'     => $hint,
            'door_hint' => ! empty( $motor['hint'] ),
        );
    }

    /**
     * Label word of a band: sterk, voldoende, zwak (decision 22 Sep).
     *
     * @param string $band sterk, voldoende or minder.
     * @return string
     */
    public static function label( $band ) {
        switch ( $band ) {
            case 'sterk':
                return tamrank__( 'schema_kaart_label_sterk', 'strong' );
            case 'voldoende':
                return tamrank__( 'schema_kaart_label_voldoende', 'sufficient' );
            case 'minder':
                return tamrank__( 'schema_kaart_label_zwak', 'weak' );
        }
        return '';
    }

    /**
     * Render the card block for a post, or '' when no type has a card.
     *
     * @param WP_Post $post   Post object.
     * @param string  $bron   automatisch, template or geen.
     * @param array   $ook    Other types on the page: [ type => role ], in render order.
     * @return string HTML.
     */
    public static function render( WP_Post $post, $bron, array $ook = array() ) {
        $renderer = function_exists( 'tamrank_get_schema_manager' ) && tamrank_get_schema_manager() ? tamrank_get_schema_manager()->get_renderer() : null;
        $fouten   = self::neem_fouten( $post->ID );
        $kaarten  = '';
        $niet     = false;
        $sa_op    = false;
        foreach ( self::types( $post->ID ) as $type ) {
            $model = self::model( $post, $type, $bron, $renderer );
            if ( $model ) {
                $kaarten .= self::kaart( $post, $model, isset( $fouten[ $type ] ) ? $fouten[ $type ] : array() );
                $niet     = $niet || 'niet_gecontroleerd' === $model['staat'];
                $sa_op    = $sa_op || ( 'SoftwareApplication' === $type && in_array( $model['staat'], array( 'toegepast', 'minder_bewijs', 'niet_gecontroleerd' ), true ) );
            }
        }
        $hintblok = 'automatisch' === $bron && self::hintvraag_zinvol( $post, $sa_op, $renderer ) ? self::hintblok( $post, $sa_op ) : '';
        if ( '' === $kaarten ) {
            return '' === $hintblok ? '' : '<div class="vb tam-schema-kaarten" id="tam-schema-kaarten">' . $hintblok . '</div>';
        }

        // Plain names only (Sam, 19 October): the page type keeps its short
        // note, the other types need no role or evidence wording here.
        $delen = array();
        foreach ( $ook as $ander => $rol ) {
            $delen[] = '<b>' . esc_html( $ander ) . '</b>' . ( 'paginatype' === $rol ? ' (' . esc_html( tamrank__( 'schema_kaart_rol_paginatype', 'page type' ) ) . ')' : '' );
        }
        $ook_html = '';
        if ( $delen ) {
            $laatste  = array_pop( $delen );
            $lijst    = $delen ? implode( ', ', $delen ) . ' ' . esc_html( tamrank__( 'schema_kaart_en', 'and' ) ) . ' ' . $laatste : $laatste;
            $ook_html = '<p class="vb-also">' . esc_html( tamrank__( 'schema_kaart_ook_op', 'Also on this page:' ) ) . ' ' . $lijst . '.</p>';
        }

        // Fetch never succeeded on this site (design (a)): only asked when this
        // page's fetch failed, one indexed lookup for any stored source.
        $melding = '';
        if ( $niet && function_exists( 'tamrank_rendered_source_ever_stored' ) ) {
            if ( ! tamrank_rendered_source_ever_stored() ) {
                $melding = '<div class="vb-melding">' . esc_html( tamrank__( 'schema_kaart_fetch_nooit', 'TamRank has never been able to fetch the pages of this site itself. Usually a security plugin, password protection or the hosting blocks that request. Until that works, TamRank only reads what is in the editor.' ) ) . '</div>';
            }
        }

        return '<div class="vb tam-schema-kaarten" id="tam-schema-kaarten">' . $hintblok . $kaarten . $ook_html . $melding . '</div>';
    }

    /**
     * Whether the software question belongs on this page (Sam, 19 October).
     * Display only: the stored hint and the JSON-LD stay as they are. Shown
     * when the editor already answered it, when SoftwareApplication is on the
     * page, or when the detector's software score reaches low, the bar a 'ja'
     * hint lowers to. Below low, or on a page that already has a main subject
     * (a product, a manual, migrated or default type), a 'ja' cannot add the
     * type (TAMRANK_Schema_Motor::bij_detectie()), so the question is left out.
     *
     * @param WP_Post                    $post     Post object.
     * @param bool                       $sa_op    Whether SoftwareApplication is on the page now.
     * @param TAMRANK_Schema_Render|null $renderer Renderer.
     * @return bool
     */
    private static function hintvraag_zinvol( WP_Post $post, $sa_op, $renderer ) {
        $type  = 'SoftwareApplication';
        $hints = TAMRANK_Schema_Motor::hints( $post->ID );
        if ( $sa_op || isset( $hints[ $type ] ) ) {
            return true;
        }
        $profiel  = TAMRANK_Schema_Motor::profiel( $type );
        $uitkomst = TAMRANK_Schema_Motor::uitkomst( $post->ID );
        $score    = isset( $uitkomst['motor']['scores'][ $type ] ) ? (int) $uitkomst['motor']['scores'][ $type ] : 0;
        if ( ! $profiel || $score < $profiel['drempels']['laag'] ) {
            return false;
        }
        $route = $renderer ? $renderer->bepaal_route( $post ) : array();
        return ! TAMRANK_Schema_Motor::bestaand_hoofdonderwerp( $post, $route, $type );
    }

    /**
     * The hint per type with a profile (1.3.12, Sam 9 October): under
     * Automatic the editor can say the page is, or is not, that type. The
     * hint only answers the identity question; the detector still reads the
     * fields and still needs a core field, and the page stays automatic.
     *
     * The question opens the card block (Sam, 19 October) with one plain
     * sentence about what TamRank sees now; the technical rule sits behind
     * "Why?".
     *
     * @param WP_Post $post  Post object.
     * @param bool    $sa_op Whether SoftwareApplication is on the page now.
     * @return string HTML.
     */
    private static function hintblok( WP_Post $post, $sa_op ) {
        $hints = TAMRANK_Schema_Motor::hints( $post->ID );
        $html  = '';
        foreach ( array_keys( TAMRANK_Schema_Motor::PROFIELEN ) as $type ) {
            if ( 'SoftwareApplication' !== $type ) {
                continue;
            }
            $id     = 'tam-hint-' . sanitize_html_class( strtolower( $type ) );
            $huidig = isset( $hints[ $type ] ) ? $hints[ $type ] : '';
            $opties = array(
                ''    => tamrank__( 'schema_hint_automatisch', 'Let TamRank decide' ),
                'ja'  => tamrank__( 'schema_hint_ja_sa', 'Yes, this page describes software' ),
                'nee' => tamrank__( 'schema_hint_nee_sa', 'No, this page is not software' ),
            );
            $keuze = '';
            foreach ( $opties as $waarde => $label ) {
                $keuze .= '<option value="' . esc_attr( $waarde ) . '"' . selected( $huidig, $waarde, false ) . '>' . esc_html( $label ) . '</option>';
            }
            if ( 'ja' === $huidig ) {
                $zin = tamrank__( 'schema_hint_zin_ja_sa', 'You told TamRank this page is software.' );
            } elseif ( 'nee' === $huidig ) {
                $zin = tamrank__( 'schema_hint_zin_nee_sa', 'You told TamRank this page is not software.' );
            } elseif ( $sa_op ) {
                $zin = tamrank__( 'schema_hint_zin_wel_sa', 'TamRank sees this page as software. Not right? Choose No.' );
            } else {
                $zin = tamrank__( 'schema_hint_zin_niet_sa', 'TamRank does not see this page as software. Is it? Choose Yes.' );
            }
            $html .= '<div class="vc-hintblok" data-type="' . esc_attr( $type ) . '"><div class="vc-field">'
                . '<label for="' . esc_attr( $id ) . '">' . esc_html( tamrank__( 'schema_hint_vraag_sa', 'Does this page describe software?' ) ) . '</label>'
                . '<p class="vc-hint vc-hint-zin">' . esc_html( $zin ) . '</p>'
                . '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( 'tamrank_schema_hints[' . $type . ']' ) . '">' . $keuze . '</select></div>'
                . '<details class="vc-waarom"><summary>' . esc_html( tamrank__( 'schema_hint_waarom', 'Why?' ) ) . '</summary>'
                . '<p class="vc-hint">' . esc_html( tamrank__( 'schema_hint_uitleg_sa', 'Only a hint: TamRank still reads the price, links and operating system from the page, and adds SoftwareApplication once it finds an operating system or an own sign-up link with a pricing block. Takes effect when you update.' ) ) . '</p></details></div>';
        }
        return $html;
    }

    /**
     * Texts of a state: [ icon, kop, uitleg, waarom ].
     *
     * @param array $m Card model.
     * @return array
     */
    private static function teksten( array $m ) {
        $t = $m['type'];
        switch ( $m['staat'] ) {
            case 'toegepast':
            case 'minder_bewijs':
                /* translators: %s: schema type */
                $kop = sprintf( tamrank__( 'schema_kaart_kop_staat', '%s is on this page' ), $t );
                $waarom = 'minder_bewijs' === $m['staat'] ? tamrank__( 'schema_kaart_waarom_minder', 'The core field is still there, but the other evidence has become weaker.' ) : '';
                $uitleg = ! empty( $m['door_hint'] )
                    ? tamrank__( 'schema_kaart_uitleg_hint_sa', 'You marked this page as software; TamRank read the fields from the page.' )
                    : tamrank__( 'schema_kaart_uitleg_toegepast_sa', 'TamRank saw that this page describes software.' );
                return array( 'ok', $kop, $uitleg, $waarom );
            case 'hint_open':
                $uitleg = ! empty( $m['lees']['kern_leesbaar'] )
                    ? tamrank__( 'schema_kaart_uitleg_hint_zwak_sa', 'You marked this page as software, but TamRank finds too few signs of it on the page.' )
                    : tamrank__( 'schema_kaart_uitleg_hint_dicht_sa', 'You marked this page as software, but TamRank finds no operating system or sign-up link with prices on it. Add an operating system or a sign-up link with prices to this page, then update.' );
                /* translators: %s: schema type */
                return array( 'warn', sprintf( tamrank__( 'schema_kaart_kop_niet_op', '%s is not on this page yet' ), $t ), $uitleg, '' );
            case 'onvolledig':
                /* translators: %s: schema type */
                return array( 'warn', sprintf( tamrank__( 'schema_kaart_kop_niet_op', '%s is not on this page yet' ), $t ), tamrank__( 'schema_kaart_uitleg_onvolledig_sa', 'TamRank is missing the operating system.' ), tamrank__( 'schema_kaart_waarom_onvolledig_sa', 'The schema is not on the page: missing: operating system or an own sign-up link with a pricing block.' ) );
            case 'niet_gecontroleerd':
                /* translators: %s: schema type */
                return array( 'info', sprintf( tamrank__( 'schema_kaart_kop_staat', '%s is on this page' ), $t ), tamrank__( 'schema_kaart_uitleg_niet', 'TamRank could not fetch the page when saving, so this is the previous check.' ), tamrank__( 'schema_kaart_waarom_niet', 'The content could not be fetched when saving; the schema is on the last checked version.' ) );
            case 'weggehaald':
                $uitleg = 'sterk' === $m['weg_band']
                    ? tamrank__( 'schema_kaart_uitleg_weg_sterk', 'It only comes back when the core of the page changes substantially.' )
                    : tamrank__( 'schema_kaart_uitleg_weg_band_sa', 'It comes back when the core of the page changes or the page points more strongly to an app.' );
                /* translators: %s: schema type */
                return array( 'off', sprintf( tamrank__( 'schema_kaart_kop_weg', 'You removed %s' ), $t ), $uitleg, '' );
            case 'teruggezet':
                $uitleg = ! empty( $m['lees']['kern_leesbaar'] )
                    ? tamrank__( 'schema_kaart_uitleg_terug_zwak_sa', 'Restored, but TamRank found too few signs that this page describes software.' )
                    : tamrank__( 'schema_kaart_uitleg_terug_dicht_sa', 'Restored, but TamRank saw no operating system or own sign-up link with a pricing block.' );
                /* translators: %s: schema type */
                return array( 'warn', sprintf( tamrank__( 'schema_kaart_kop_niet_op', '%s is not on this page yet' ), $t ), $uitleg, '' );
            case 'geweigerd':
                /* translators: 1: schema type, 2: existing main subject */
                $kop = sprintf( tamrank__( 'schema_kaart_kop_geweigerd', 'No %1$s: this page already has %2$s as its main subject' ), $t, $m['hoofd'] );
                /* translators: %s: existing main subject */
                return array( 'off', $kop, '', sprintf( tamrank__( 'schema_kaart_waarom_geweigerd', 'This page already has a main subject (%s). A second one is not added.' ), $m['hoofd'] ) );
            case 'onderdrukt':
                /* translators: %s: schema type */
                $kop = sprintf( tamrank__( 'schema_kaart_kop_onderdrukt', '%s comes from your theme or another plugin' ), $t );
                /* translators: %s: schema type, e.g. BreadcrumbList */
                return array( 'off', $kop, '', sprintf( tamrank__( 'schema_type_owned_by_other', 'This page already has %s schema from your theme or another plugin, so TamRank leaves that to them.' ), $t ) );
            case 'bron':
                /* translators: %s: schema type */
                return array( 'off', sprintf( tamrank__( 'schema_kaart_kop_bron', '%s is off under this source' ), $t ), tamrank__( 'schema_kaart_uitleg_bron', 'Your answers are kept and work again under Automatic.' ), tamrank__( 'schema_kaart_waarom_bron', 'Renders only under Automatic; your choice is kept.' ) );
        }
        return array( 'off', $t, '', '' );
    }

    /**
     * One card: the row, the needed question, the hidden pending rows and Details.
     *
     * @param WP_Post $post   Post object.
     * @param array   $m      Card model.
     * @param array   $fouten Errors of the last save for this type.
     * @return string HTML.
     */
    private static function kaart( WP_Post $post, array $m, array $fouten ) {
        list( $icoon, $kop, $uitleg, $waarom ) = self::teksten( $m );
        $type = $m['type'];
        $uid  = 'tam-kaart-' . sanitize_html_class( strtolower( $type ) );

        $kan_weg   = in_array( $m['staat'], array( 'toegepast', 'minder_bewijs', 'niet_gecontroleerd' ), true );
        $kan_terug = 'weggehaald' === $m['staat'];
        $opnieuw   = in_array( $m['staat'], array( 'minder_bewijs', 'onvolledig', 'niet_gecontroleerd', 'teruggezet', 'hint_open' ), true );

        // The question the engine needs now: the OS for onvolledig; after a
        // save, every answer the server refused.
        $nodig = array();
        if ( 'onvolledig' === $m['staat'] ) {
            $nodig[] = 'operatingSystem';
        }
        foreach ( array_keys( $fouten ) as $vraag ) {
            if ( ! in_array( $vraag, $nodig, true ) ) {
                $nodig[] = $vraag;
            }
        }
        if ( in_array( 'priceCurrency', $nodig, true ) && ! in_array( 'price', $nodig, true ) ) {
            $nodig[] = 'price';
        }
        $nodig = array_values( array_diff( $nodig, array( 'priceCurrency' ) ) );

        $links = array( '<button type="button" class="vc-link" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '-d" data-vc-toggle>' . esc_html( tamrank__( 'schema_kaart_details', 'Details' ) ) . '</button>' );
        if ( $kan_weg ) {
            $tip = self::is_elementor( $post ) ? ' data-tr-tooltip="' . esc_attr( tamrank__( 'schema_kaart_elementor_tip', 'Removing works on this edit screen, not in the Elementor editor.' ) ) . '"' : '';
            $links[] = '<button type="button" class="vc-link" data-vc-actie="weghalen"' . $tip . '>' . esc_html( tamrank__( 'schema_kaart_weghalen', 'Remove' ) ) . '</button>';
        }
        if ( $kan_terug ) {
            $links[] = '<button type="button" class="vc-link" data-vc-actie="terugzetten">' . esc_html( tamrank__( 'schema_kaart_terugzetten', 'Restore' ) ) . '</button>';
        }

        $html  = '<div class="vc-card" data-type="' . esc_attr( $type ) . '" data-staat="' . esc_attr( $m['staat'] ) . '">';
        $html .= '<div class="vc-normaal">';
        $html .= self::rij( $icoon, $kop, $uitleg, $links );

        if ( $nodig ) {
            $html .= '<div class="vc-vraag">';
            foreach ( $nodig as $vraag ) {
                $html .= self::vraagveld( $type, $vraag, $m['antwoord'], $fouten );
            }
            if ( 'onvolledig' === $m['staat'] ) {
                $html .= '<p class="vc-hint">' . esc_html( tamrank__( 'schema_kaart_hint_os_nodig', 'Only fill this in if it is visible on the page.' ) ) . '</p>';
            }
            $html .= '</div>';
        }
        $html .= self::details( $uid . '-d', $m, $waarom, $opnieuw, $nodig );
        $html .= '</div>';

        // Pending actions, shown by the JS until the next save (design (a)).
        $ongedaan = array( '<button type="button" class="vc-link" data-vc-actie="ongedaan">' . esc_html( tamrank__( 'schema_kaart_ongedaan', 'Undo' ) ) . '</button>' );
        if ( $kan_weg ) {
            /* translators: %s: schema type */
            $html .= '<div class="vc-wacht" data-vc-wacht="weghalen" hidden>' . self::rij( 'info', sprintf( tamrank__( 'schema_kaart_kop_weghalen_wacht', '%s will be removed when you update' ), $type ), '', $ongedaan ) . '</div>';
            $html .= '<input type="hidden" name="tamrank_schema_weghalen[]" value="' . esc_attr( $type ) . '" disabled>';
        }
        if ( $kan_terug ) {
            $html .= '<div class="vc-wacht" data-vc-wacht="terugzetten" hidden>' . self::rij( 'info', tamrank__( 'schema_kaart_kop_terug_wacht', 'Restored: TamRank checks again when you update' ), tamrank__( 'schema_kaart_uitleg_terug_wacht_sa', 'The schema only comes back when the page describes software.' ), $ongedaan ) . '</div>';
            $html .= '<input type="hidden" name="tamrank_schema_terugzetten[]" value="' . esc_attr( $type ) . '" disabled>';
        }
        return $html . '</div>';
    }

    /**
     * The card row: icon, heading, explanation and links.
     *
     * @param string $icoon  ok, warn, info or off.
     * @param string $kop    Heading.
     * @param string $uitleg Explanation, may be ''.
     * @param array  $links  HTML of the link buttons.
     * @return string HTML.
     */
    private static function rij( $icoon, $kop, $uitleg, array $links ) {
        $tekens = array(
            'ok'   => '&#10003;',
            'warn' => '!',
            'info' => 'i',
            'off'  => '&minus;',
        );
        $html  = '<div class="vc-row"><span class="vc-ico vc-ico--' . esc_attr( $icoon ) . '" aria-hidden="true">' . $tekens[ $icoon ] . '</span>';
        $html .= '<div class="vc-txt"><p class="vc-kop' . ( 'off' === $icoon ? ' vc-kop--stil' : '' ) . '">' . esc_html( $kop ) . '</p>';
        if ( '' !== $uitleg ) {
            $html .= '<p class="vc-uitleg">' . esc_html( $uitleg ) . '</p>';
        }
        $html .= '</div><span class="vc-links">' . implode( '<span class="vc-sep" aria-hidden="true">&middot;</span>', $links ) . '</span></div>';
        return $html;
    }

    /**
     * Details: why, evidence, fields, omitted fields, optional questions,
     * rich result and "Check again".
     *
     * @param string $id      Element id.
     * @param array  $m       Card model.
     * @param string $waarom  Full state sentence, may be ''.
     * @param bool   $opnieuw Show "Check again".
     * @param array  $nodig   Questions already open under the row.
     * @return string HTML.
     */
    private static function details( $id, array $m, $waarom, $opnieuw, array $nodig ) {
        $delen = array();
        $kop   = function ( $key, $tekst ) {
            return '<p class="vc-d-label">' . esc_html( tamrank__( $key, $tekst ) ) . '</p>';
        };
        if ( '' !== $waarom ) {
            $delen[] = '<div>' . $kop( 'schema_kaart_d_waarom', 'Why' ) . '<p class="vc-d-p">' . esc_html( $waarom ) . '</p></div>';
        }
        if ( '' !== $m['band'] ) {
            $pct     = max( 0, min( 100, (int) round( 10 * $m['score'] ) ) );
            $delen[] = '<div>' . $kop( 'schema_kaart_d_bewijs', 'Evidence' ) . '<div class="vc-bewijs"><span class="vc-chip">' . esc_html( self::label( $m['band'] ) ) . '</span>'
                . '<div class="tam-bronkeuze-betrouwbaarheid"><div class="tam-bronkeuze-betrouwbaarheid__track"><div class="tam-bronkeuze-betrouwbaarheid__fill" style="width: ' . esc_attr( $pct ) . '%;"></div></div><span class="tam-bronkeuze-betrouwbaarheid__pct">' . esc_html( $pct ) . '%</span></div></div></div>';
        }

        $toon_velden = ! in_array( $m['staat'], array( 'weggehaald', 'geweigerd', 'onderdrukt', 'bron' ), true );
        if ( $toon_velden && is_array( $m['lees'] ) ) {
            $delen[] = self::velden( $m );
            if ( ! empty( $m['lees']['weggelaten'] ) ) {
                $rijen = '';
                foreach ( array_keys( $m['lees']['weggelaten'] ) as $veld ) {
                    $rijen .= '<li><span class="vc-dot vc-dot--weg"></span><span><strong>' . esc_html( self::veldnaam( $veld ) ) . '</strong> <code>' . esc_html( $veld ) . '</code><small>' . esc_html( tamrank__( 'schema_kaart_weggelaten_bron_eis', 'Cannot be determined in this view (only on pages that read the stored copy).' ) ) . '</small></span></li>';
                }
                $delen[] = '<div>' . $kop( 'schema_kaart_d_weggelaten', 'Omitted' ) . '<ul class="vc-facts">' . $rijen . '</ul></div>';
            }
        }

        $vragen_in_details = in_array( $m['staat'], array( 'toegepast', 'minder_bewijs', 'niet_gecontroleerd' ), true )
            || ( 'bron' === $m['staat'] && $m['antwoord'] );
        if ( $vragen_in_details ) {
            $velden = '';
            foreach ( array( 'name', 'applicationCategory', 'price', 'operatingSystem' ) as $vraag ) {
                if ( ! in_array( $vraag, $nodig, true ) ) {
                    $velden .= self::vraagveld( $m['type'], $vraag, $m['antwoord'], array() );
                }
            }
            if ( '' !== $velden ) {
                $delen[] = '<div>' . $kop( 'schema_kaart_d_vragen', 'Optional questions' ) . '<p class="vc-hint">' . esc_html( tamrank__( 'schema_kaart_hint_vragen', 'Leaving these empty is fine. Only fill in what is visible on this page.' ) ) . '</p><div class="vc-form">' . $velden . '</div></div>';
            }
        }
        if ( in_array( $m['staat'], array( 'toegepast', 'minder_bewijs' ), true ) ) {
            $delen[] = '<div>' . $kop( 'schema_kaart_d_rich', 'Rich result' ) . '<p class="vc-d-p">' . esc_html( tamrank__( 'schema_kaart_rich_sa', 'Google only shows stars with reviews. TamRank does not add those.' ) ) . '</p></div>';
        }
        if ( $opnieuw ) {
            $delen[] = '<div class="vc-d-acties"><button type="button" class="vc-link" data-vc-actie="opnieuw">' . esc_html( tamrank__( 'schema_kaart_opnieuw', 'Check again' ) ) . '</button></div>';
        }
        return '<div class="vc-details" id="' . esc_attr( $id ) . '" hidden>' . implode( '', $delen ) . '</div>';
    }

    /**
     * Display name of a field.
     *
     * @param string $veld Schema property.
     * @return string
     */
    private static function veldnaam( $veld ) {
        switch ( $veld ) {
            case 'operatingSystem':
                return tamrank__( 'schema_kaart_veld_os', 'Operating system' );
            case 'installUrl':
                return tamrank__( 'schema_kaart_veld_install', 'Install link' );
            case 'downloadUrl':
                return tamrank__( 'schema_kaart_veld_download', 'Download link' );
            case 'offers':
                return tamrank__( 'schema_kaart_veld_prijs', 'Price' );
        }
        return $veld;
    }

    /**
     * The fields list with origin dot and property, plus the legend.
     *
     * @param array $m Card model.
     * @return string HTML.
     */
    private static function velden( array $m ) {
        $profiel = TAMRANK_Schema_Motor::profiel( $m['type'] );
        $lees    = $m['lees'];
        $soorten = array();
        $rijen   = '';
        foreach ( $profiel['velden'] as $veld => $def ) {
            if ( 'inhoud' !== $def['bron'] ) {
                continue;
            }
            if ( isset( $lees['velden'][ $veld ] ) ) {
                $soort  = isset( $lees['bron'][ $veld ] ) && 'antwoord' === $lees['bron'][ $veld ] ? 'jij' : 'gelezen';
                $waarde = $lees['velden'][ $veld ];
                if ( is_array( $waarde ) ) {
                    $waarde = self::prijzen_tekst( $waarde );
                }
            } elseif ( 'kernveld' === $def['rol'] ) {
                $soort  = 'mis';
                $waarde = '';
            } else {
                continue;
            }
            $soorten[ $soort ] = true;
            $rijen .= '<li><span class="vc-dot vc-dot--' . $soort . '"></span><span><strong>' . esc_html( self::veldnaam( $veld ) ) . '</strong> <code>' . esc_html( $veld ) . '</code>'
                . ( '' !== $waarde ? ' <span class="vc-val">' . esc_html( $waarde ) . '</span>' : '' )
                . '<small>' . esc_html( self::herkomst( $soort ) ) . '</small>' . self::noot( $m, $veld, $soort ) . '</span></li>';
        }
        // The name: the editor's answer, the product name from the site name
        // (productnaam()) or the post title (1.3.12).
        if ( ! empty( $lees['naam'] ) ) {
            $soort             = isset( $lees['bron']['name'] ) && 'antwoord' === $lees['bron']['name'] ? 'jij' : 'gelezen';
            $soorten[ $soort ] = true;
            $rijen .= '<li><span class="vc-dot vc-dot--' . $soort . '"></span><span><strong>' . esc_html( tamrank__( 'schema_kaart_veld_naam', 'Product name' ) ) . '</strong> <code>name</code> <span class="vc-val">' . esc_html( $lees['naam'] ) . '</span>'
                . '<small>' . esc_html( 'jij' === $soort ? self::herkomst( 'jij' ) : tamrank__( 'schema_kaart_herkomst_naam', 'from your site name and page title' ) ) . '</small></span></li>';
        }
        $soorten['wp'] = true;
        $wp_label = empty( $lees['naam'] )
            ? tamrank__( 'schema_kaart_veld_wp_naam', 'Name, link, description, image' )
            : tamrank__( 'schema_kaart_veld_wp', 'Link, description, image' );
        $rijen .= '<li><span class="vc-dot vc-dot--wp"></span><span><strong>' . esc_html( $wp_label ) . '</strong> <code>' . ( empty( $lees['naam'] ) ? 'name / ' : '' ) . 'url / description / image</code><small>' . esc_html( self::herkomst( 'wp' ) ) . '</small></span></li>';

        $legenda = '';
        foreach ( array( 'gelezen', 'jij', 'wp', 'mis' ) as $soort ) {
            if ( isset( $soorten[ $soort ] ) ) {
                $legenda .= '<span><i class="vc-dot vc-dot--' . $soort . '"></i>' . esc_html( self::herkomst( $soort ) ) . '</span>';
            }
        }
        return '<div><p class="vc-d-label">' . esc_html( tamrank__( 'schema_kaart_d_velden', 'Fields' ) ) . '</p><ul class="vc-facts">' . $rijen . '</ul><div class="vc-legend">' . $legenda . '</div></div>';
    }

    /**
     * Origin text of a dot.
     *
     * @param string $soort gelezen, jij, wp or mis.
     * @return string
     */
    private static function herkomst( $soort ) {
        switch ( $soort ) {
            case 'gelezen':
                return tamrank__( 'schema_kaart_herkomst_gelezen', 'read from the page' );
            case 'jij':
                return tamrank__( 'schema_kaart_herkomst_jij', 'filled in by you' );
            case 'wp':
                return tamrank__( 'schema_kaart_herkomst_wp', 'from WordPress' );
        }
        return tamrank__( 'schema_kaart_herkomst_mis', 'not found' );
    }

    /**
     * Role of an answer next to what the page says (mockup q1).
     *
     * @param array  $m     Card model.
     * @param string $veld  Field.
     * @param string $soort Origin of the shown value.
     * @return string HTML.
     */
    private static function noot( array $m, $veld, $soort ) {
        if ( 'operatingSystem' === $veld && 'jij' === $soort ) {
            return '<small>' . esc_html( tamrank__( 'schema_kaart_noot_os_aanvulling', 'Supplement: the page names no operating system, so your answer goes into the schema.' ) ) . '</small>';
        }
        if ( 'offers' === $veld && 'jij' === $soort ) {
            return '<small>' . esc_html( tamrank__( 'schema_kaart_noot_prijs_jij', 'Your price goes into the schema instead of the prices on the page.' ) ) . '</small>';
        }
        if ( 'offers' === $veld && 'gelezen' === $soort && ! empty( $m['lees']['velden']['offers']['terugval'] ) ) {
            return '<small>' . esc_html( tamrank__( 'schema_kaart_noot_prijs_laagste', 'The page shows prices TamRank cannot tell apart reliably, so the schema gets the lowest one. Fill in a price to choose another.' ) ) . '</small>';
        }
        return '';
    }

    /**
     * The read or answered price(s) as one line: "8 EUR / month, 99 EUR / year".
     *
     * @param array $waarde offers value from the reading.
     * @return string
     */
    private static function prijzen_tekst( array $waarde ) {
        $lijst  = ! empty( $waarde['lijst'] ) && is_array( $waarde['lijst'] ) ? $waarde['lijst'] : array( $waarde );
        $delen  = array();
        $per    = array(
            'MON' => tamrank__( 'schema_kaart_per_maand', 'month' ),
            'ANN' => tamrank__( 'schema_kaart_per_jaar', 'year' ),
        );
        foreach ( $lijst as $p ) {
            $tekst = trim( ( isset( $p['price'] ) ? $p['price'] : '' ) . ' ' . ( isset( $p['priceCurrency'] ) ? $p['priceCurrency'] : '' ) );
            if ( ! empty( $p['periode'] ) && isset( $per[ $p['periode'] ] ) ) {
                $tekst .= ' / ' . $per[ $p['periode'] ];
            }
            $delen[] = $tekst;
        }
        if ( ! empty( $waarde['terugval'] ) ) {
            /* translators: %s: lowest price */
            return sprintf( tamrank__( 'schema_kaart_vanaf', 'from %s' ), $delen[0] );
        }
        return implode( ', ', $delen );
    }

    /**
     * One question field. An error of the last save shows the typed value
     * and the error line; data-last carries the stored answer for the JS.
     *
     * @param string     $type       Schema type.
     * @param string     $vraag      name, applicationCategory, price or operatingSystem.
     * @param array      $antwoord   Stored answers of this type.
     * @param array      $fouten     Errors of the last save for this type.
     * @return string HTML.
     */
    private static function vraagveld( $type, $vraag, array $antwoord, array $fouten ) {
        $naam  = 'tamrank_schema_antwoorden[' . $type . ']';
        $vorig = function ( $v ) use ( $antwoord ) {
            return isset( $antwoord[ $v ] ) ? (string) $antwoord[ $v ] : '';
        };
        $fout_van = function ( $v ) use ( $fouten ) {
            return isset( $fouten[ $v ] ) ? $fouten[ $v ] : null;
        };
        $fout_html = function ( $tekst ) {
            return '<p class="vc-err"' . ( '' === $tekst ? ' hidden' : '' ) . ' role="alert">' . esc_html( $tekst ) . '</p>';
        };

        if ( 'applicationCategory' === $vraag ) {
            $types   = function_exists( 'tamrank_get_schema_types' ) ? tamrank_get_schema_types() : array();
            $opties  = isset( $types[ $type ]['properties']['applicationCategory']['options'] ) ? $types[ $type ]['properties']['applicationCategory']['options'] : array();
            $keuze   = '<option value="">' . esc_html( tamrank__( 'schema_kaart_kies_categorie', 'Choose a category' ) ) . '</option>';
            foreach ( $opties as $waarde => $label ) {
                $keuze .= '<option value="' . esc_attr( $waarde ) . '"' . selected( $vorig( 'applicationCategory' ), $waarde, false ) . '>' . esc_html( $label ) . '</option>';
            }
            $fout = $fout_van( 'applicationCategory' );
            return '<div class="vc-field"><label>' . esc_html( tamrank__( 'schema_kaart_vraag_categorie', 'Category' ) )
                . '<select name="' . esc_attr( $naam . '[applicationCategory]' ) . '">' . $keuze . '</select></label>'
                . $fout_html( $fout ? tamrank__( 'schema_kaart_fout_keuze', 'This answer was not saved. Choose a value from the list.' ) : '' ) . '</div>';
        }

        if ( 'price' === $vraag ) {
            $fout   = $fout_van( 'price' );
            $waarde = $fout ? $fout['waarde'] : str_replace( '.', ',', $vorig( 'price' ) );
            $valuta = $vorig( 'priceCurrency' ) !== '' ? $vorig( 'priceCurrency' ) : 'EUR';
            $codes  = self::VALUTA_KEUZE;
            if ( ! in_array( $valuta, $codes, true ) ) {
                $codes[] = $valuta;
            }
            $opties = '';
            foreach ( $codes as $code ) {
                $opties .= '<option value="' . esc_attr( $code ) . '"' . selected( $valuta, $code, false ) . '>' . esc_html( $code ) . '</option>';
            }
            $tekst = '';
            if ( $fout ) {
                $tekst = self::fouttekst( 'prijs', $waarde, str_replace( '.', ',', $vorig( 'price' ) ) );
            } elseif ( $fout_van( 'priceCurrency' ) ) {
                $tekst = tamrank__( 'schema_kaart_fout_keuze', 'This answer was not saved. Choose a value from the list.' );
            }
            return '<div class="vc-field vc-field--prijs"><label for="tam-vraag-prijs-' . esc_attr( $type ) . '">' . esc_html( tamrank__( 'schema_kaart_vraag_prijs', 'Price and currency' ) ) . '</label>'
                . '<div class="vc-pair"><input type="text" id="tam-vraag-prijs-' . esc_attr( $type ) . '" inputmode="decimal" data-v="prijs" data-last="' . esc_attr( str_replace( '.', ',', $vorig( 'price' ) ) ) . '" name="' . esc_attr( $naam . '[price]' ) . '" value="' . esc_attr( $waarde ) . '" placeholder="0,00"' . ( $fout ? ' class="is-invalid" aria-invalid="true"' : '' ) . '>'
                . '<select name="' . esc_attr( $naam . '[priceCurrency]' ) . '" aria-label="' . esc_attr( tamrank__( 'schema_kaart_valuta', 'Currency' ) ) . '">' . $opties . '</select></div>'
                . $fout_html( $tekst ) . '</div>';
        }

        if ( 'name' === $vraag ) {
            $fout   = $fout_van( 'name' );
            $waarde = $fout ? $fout['waarde'] : $vorig( 'name' );
            return '<div class="vc-field vc-field--naam"><label>' . esc_html( tamrank__( 'schema_kaart_veld_naam', 'Product name' ) )
                . '<input type="text" data-v="naam" data-last="' . esc_attr( $vorig( 'name' ) ) . '" name="' . esc_attr( $naam . '[name]' ) . '" value="' . esc_attr( $waarde ) . '" placeholder="' . esc_attr( tamrank__( 'schema_kaart_naam_placeholder', 'e.g. TamRank PRO' ) ) . '"' . ( $fout ? ' class="is-invalid" aria-invalid="true"' : '' ) . '></label>'
                . $fout_html( $fout ? self::fouttekst( 'naam', $waarde, $vorig( 'name' ) ) : '' ) . '</div>';
        }

        $fout   = $fout_van( 'operatingSystem' );
        $waarde = $fout ? $fout['waarde'] : $vorig( 'operatingSystem' );
        return '<div class="vc-field vc-field--os"><label>' . esc_html( tamrank__( 'schema_kaart_veld_os', 'Operating system' ) )
            . '<input type="text" data-v="os" data-last="' . esc_attr( $vorig( 'operatingSystem' ) ) . '" name="' . esc_attr( $naam . '[operatingSystem]' ) . '" value="' . esc_attr( $waarde ) . '" placeholder="' . esc_attr( tamrank__( 'schema_kaart_os_placeholder', 'e.g. iOS, Android' ) ) . '"' . ( $fout ? ' class="is-invalid" aria-invalid="true"' : '' ) . '></label>'
            . $fout_html( $fout ? self::fouttekst( 'os', $waarde, $vorig( 'operatingSystem' ) ) : '' ) . '</div>';
    }

    /**
     * Error sentence for an invalid price, OS or name, the same as the JS builds.
     *
     * @param string $soort  prijs, os or naam.
     * @param string $waarde The typed value.
     * @param string $vorig  The last valid answer, may be ''.
     * @return string
     */
    public static function fouttekst( $soort, $waarde, $vorig ) {
        if ( 'prijs' === $soort ) {
            $tekst = tamrank__( 'schema_kaart_fout_prijs', 'This is not a valid price. Use digits only, such as 9.95, or 0 for free.' );
            /* translators: %s: last valid price */
            return $tekst . ' ' . ( '' !== $vorig ? sprintf( tamrank__( 'schema_kaart_fout_prijs_vorig', 'Your previous price (%s) is kept until you correct this.' ), $vorig ) : tamrank__( 'schema_kaart_fout_prijs_niets', 'Nothing is saved until you correct this.' ) );
        }
        $lengte = function_exists( 'mb_strlen' ) ? mb_strlen( $waarde ) : strlen( $waarde );
        if ( 'naam' === $soort ) {
            /* translators: %d: number of characters */
            $tekst = sprintf( tamrank__( 'schema_kaart_fout_naam', 'A product name has at most 100 characters, this is %d.' ), $lengte );
            /* translators: %s: last valid name */
            return $tekst . ' ' . ( '' !== $vorig ? sprintf( tamrank__( 'schema_kaart_fout_naam_vorig', 'Your previous name (%s) is kept until you shorten it.' ), $vorig ) : tamrank__( 'schema_kaart_fout_os_niets', 'Nothing is saved until you shorten it.' ) );
        }
        /* translators: %d: number of characters */
        $tekst = sprintf( tamrank__( 'schema_kaart_fout_os', 'At most 100 characters, this is %d.' ), $lengte );
        /* translators: %s: last valid answer */
        return $tekst . ' ' . ( '' !== $vorig ? sprintf( tamrank__( 'schema_kaart_fout_os_vorig', 'Your previous answer (%s) is kept until you shorten it.' ), $vorig ) : tamrank__( 'schema_kaart_fout_os_niets', 'Nothing is saved until you shorten it.' ) );
    }

    /**
     * Is this an Elementor page (decision 22: removing works only here)?
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    public static function is_elementor( WP_Post $post ) {
        return 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
    }

    /**
     * Strings for the card JS (validation messages and fixed words).
     *
     * @return array
     */
    public static function js_teksten() {
        return array(
            'foutPrijs'      => tamrank__( 'schema_kaart_fout_prijs', 'This is not a valid price. Use digits only, such as 9.95, or 0 for free.' ),
            'foutPrijsVorig' => tamrank__( 'schema_kaart_fout_prijs_vorig', 'Your previous price (%s) is kept until you correct this.' ),
            'foutPrijsNiets' => tamrank__( 'schema_kaart_fout_prijs_niets', 'Nothing is saved until you correct this.' ),
            'foutOs'         => tamrank__( 'schema_kaart_fout_os', 'At most 100 characters, this is %d.' ),
            'foutOsVorig'    => tamrank__( 'schema_kaart_fout_os_vorig', 'Your previous answer (%s) is kept until you shorten it.' ),
            'foutOsNiets'    => tamrank__( 'schema_kaart_fout_os_niets', 'Nothing is saved until you shorten it.' ),
            'foutNaam'       => tamrank__( 'schema_kaart_fout_naam', 'A product name has at most 100 characters, this is %d.' ),
            'foutNaamVorig'  => tamrank__( 'schema_kaart_fout_naam_vorig', 'Your previous name (%s) is kept until you shorten it.' ),
        );
    }
}
