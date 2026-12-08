<?php
/**
 * Profile of SoftwareApplication for the schema engine, as data.
 *
 * Read through TAMRANK_Schema_Motor::profiel( 'SoftwareApplication' ). The
 * thresholds, the weights and the core-field list are Sam's starting values
 * (decisions 17, 24 and 25); the evidence behind each signal lives in
 * TAMRANK_Schema_Uitleeslaag::bewijs_software_application().
 *
 * @package TamRank
 * @subpackage Schema\Motor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return array(
    'type'            => 'SoftwareApplication',

    // One page type plus at most one main subject per page; this is a subject.
    'rol'             => 'hoofdonderwerp',

    // Low equals TAMRANK_Schema_Detector::HOOFD_SCHEMA_DREMPEL, so the detector
    // can pick the type as soon as the push band starts. Above high with a
    // readable core field is applied automatically.
    'drempels'        => array(
        'laag' => 5,
        'hoog' => 7,
    ),

    // Signals are present or absent, never counted, so the doubled raw plus
    // rendered content of a builder page cannot score twice.
    'gewichten'       => array(
        'storelink'        => 3,  // S1 store or download link
        'omgeving'         => 2,  // S2 availability phrase with an OS or web token
        'toegangslink'     => 2,  // S3 sign-up or log-in link to the own application
        'prijsblok'        => 2,  // S4 price with a period, or two plan names in headings
        'softwarewoorden'  => 1,  // S5 at least three different software words
        'softwarewoorden6' => 2,  // S5 at least six (replaces the +1)
        'benoemd'          => 1,  // S6 the post title three times in the main content
        'vacature'         => -4, // N1
        'lijst'            => -4, // N2 list or comparison of apps
        'bureau'           => -3, // N3 agency that builds software for others
    ),

    // Gate list: one of the core fields is enough (decision 24).
    'kernvelden'      => array( 'operatingSystem', 'installUrl' ),
    'combinatieregel' => 'een',

    // Fields per role (design (b)). bron: where the value comes from, 'post' is
    // the post object the node builder reads, 'inhoud' the main content read by
    // TAMRANK_Schema_Uitleeslaag::lees(), 'antwoord' only an answer to the
    // optional question. bron_eis: 'elke' may come from the stored page source,
    // 'render' only from a render source (label the_content), else it is left out.
    'velden'          => array(
        'name'                => array( 'rol' => 'thing', 'bron' => 'post', 'bron_eis' => 'render' ),
        'url'                 => array( 'rol' => 'thing', 'bron' => 'post', 'bron_eis' => 'render' ),
        'description'         => array( 'rol' => 'thing', 'bron' => 'post', 'bron_eis' => 'render' ),
        'image'               => array( 'rol' => 'thing', 'bron' => 'post', 'bron_eis' => 'render' ),
        'operatingSystem'     => array( 'rol' => 'kernveld', 'bron' => 'inhoud', 'bron_eis' => 'elke' ),
        'installUrl'          => array( 'rol' => 'kernveld', 'bron' => 'inhoud', 'bron_eis' => 'elke' ),
        'downloadUrl'         => array( 'rol' => 'veld', 'bron' => 'inhoud', 'bron_eis' => 'elke' ),
        'offers'              => array( 'rol' => 'waarde', 'bron' => 'inhoud', 'bron_eis' => 'render' ),
        'applicationCategory' => array( 'rol' => 'vraag', 'bron' => 'antwoord', 'bron_eis' => 'antwoord' ),
    ),

    // Optional questions (design (c), section 3): answer key => how it is
    // checked in TAMRANK_Schema_Motor::valideer_antwoord(). The category takes
    // the eight options of schema-config.php; price and currency are the
    // fallback for offers, the operating system fills a missing
    // operatingSystem. kernveld: a valid answer counts as that core field, but
    // only once the type is applied (TAMRANK_Schema_Motor::lees_met_antwoord(),
    // change 24 Sep, mockup C); it never applies or keeps a type at detection.
    // There is no question for ratings or reviews (decision 6). An answered
    // price or name always wins over what the page gives (1.3.12,
    // TAMRANK_Schema_Motor::met_antwoord()).
    'vragen'          => array(
        'applicationCategory' => array(
            'soort'  => 'keuze',
            'opties' => array(
                'BusinessApplication', 'GameApplication', 'SocialNetworkingApplication', 'EducationalApplication',
                'LifestyleApplication', 'UtilitiesApplication', 'MultimediaApplication', 'HealthApplication',
            ),
        ),
        'price'               => array( 'soort' => 'prijs' ),
        'priceCurrency'       => array( 'soort' => 'valuta' ),
        'operatingSystem'     => array( 'soort' => 'tekst', 'max' => 100, 'kernveld' => true ),
        'name'                => array( 'soort' => 'tekst', 'max' => 100 ),
    ),
);
