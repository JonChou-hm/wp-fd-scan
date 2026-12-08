<?php
/**
 * Tam Rank™ Content Analyzer
 *
 * Analyseert pagina-inhoud op basis van vaste regels en wegingen.
 * Berekent een totaalscore en geeft verbeterpunten terug.
 *
 * @package TamRank
 * @subpackage Content
 * @since 6.2.2
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TamRank_Meta_Calculator')) {
    require_once dirname(dirname(__DIR__)) . '/includes/class-tamrank-meta-calculator.php';
}

if (!class_exists('TamRank_Content_Page_Type')) {
    require_once __DIR__ . '/class-tamrank-content-page-type.php';
}

class TamRank_Content_Analyzer {

    /**
     * Analyse regels met wegingen
     *
     * @var array
     */
    private $rules;

    /**
     * Focus zoekwoord
     *
     * @var string
     */
    private $focus_keyword = '';

    /**
     * Mag deze analyse de vijf-minutenrem op de paginafetch overslaan?
     *
     * Standaard nee. De Content-tab heranalyseert 1,5 s na elke typepauze, en
     * die reeks mag nooit een reeks paginarenders worden. Alleen een expliciete
     * heranalyse zet dit aan; zie set_force_page_fetch().
     *
     * @since 1.3.8.2
     * @var bool
     */
    private $force_page_fetch = false;

    /**
     * Harde ondergrens tussen twee paginafetches van dezelfde post, in seconden.
     *
     * De vijf-minutenrem hierboven kent een ontsnapping (force_page_fetch), en
     * die ontsnapping had zelf geen bodem: wie de knop "opnieuw analyseren"
     * ingedrukt houdt, of het verzoek herhaalt, startte per keer een volledige
     * loopback-paginarender met een time-out van 15 s. Deze rem geldt altijd.
     *
     * @since 1.3.10
     * @var int
     */
    const FORCED_FETCH_COOLDOWN = 30;

    /**
     * De vijf-minutenrem op de paginafetch, in seconden.
     *
     * @since 1.3.14
     * @var int
     */
    const FETCH_BRAKE = 300;

    /**
     * Eén optie met per post het moment van de laatste paginafetch.
     *
     * Tot 1.3.13 liet elke opgehaalde post twee transients achter (de
     * vijf-minutenrem en de harde rem van 30 s), samen vier rijen in
     * wp_options: een volle scan van 30k posts gaf ongeveer 120.000 rijen tot
     * WordPress ze opruimde. Beide remmen begonnen op hetzelfde moment, dus
     * één tijdstip volstaat; de kaart houdt alleen posts van de laatste vijf
     * minuten bij.
     *
     * @since 1.3.14
     * @var string
     */
    const FETCH_REM_OPTION = 'tamrank_page_fetch_rem';

    /**
     * Bovengrens van de kaart, als vangnet: zonder kunnen meer dan zes fetches
     * per seconde de optie laten groeien. De oudste vallen er eerst af.
     *
     * @since 1.3.14
     * @var int
     */
    const FETCH_REM_MAX = 2000;

    /**
     * Melding als de harde rem een geforceerde fetch tegenhield.
     *
     * Leeg zolang er niets geremd is. Gaat mee in de analyse-response, zodat de
     * knop niet stil niets doet.
     *
     * @since 1.3.10
     * @var string
     */
    private $fetch_throttle_notice = '';

    /**
     * Seconden tot de harde rem weer loslaat, als hij een geforceerde fetch
     * tegenhield; anders 0. De knop telt hiermee af in plaats van te zwijgen.
     *
     * @since 1.3.12
     * @var int
     */
    private $fetch_throttle_wait = 0;

    /**
     * Why the live page could not be read, when that decided what this
     * analysis saw: array('kind' => 'gated'|'error', 'code' => 'HTTP 503')
     * or null. Set only when the page fetch failed and no rendered page source
     * won, so the Content tab can say the tips may be off (1.3.15). It feeds
     * no check, no score and no task.
     *
     * @since 1.3.15
     * @var array|null
     */
    private $fetch_failure = null;

    /**
     * Reason the last fetch_full_page_html() call failed, or null.
     *
     * @since 1.3.15
     * @var array|null
     */
    private $last_fetch_error = null;

    /**
     * Transient prefix that remembers a failed page fetch per post for as long
     * as the five-minute brake keeps the next fetch away. Without it the
     * notice would vanish on the first automatic re-analysis after a typing
     * pause, which does not fetch again.
     *
     * @since 1.3.15
     * @var string
     */
    const FETCH_FAIL_TRANSIENT = 'tamrank_page_fetch_fail_';

    /**
     * Geëxtraheerde content data
     *
     * @var array
     */
    private $content_data = array();

    /**
     * Where the analyzed text came from: what the caller passed in (editor or
     * saved_post, see set_input_source()) or rendered_page when a page source won.
     *
     * @since 1.3.12
     * @var string
     */
    private $content_source = 'editor';

    /**
     * What the caller passed in. Set by the caller; the analyzer cannot tell.
     *
     * @since 1.3.12
     * @var string
     */
    private $input_source = 'editor';

    /**
     * Look up three own pages for the link task?
     *
     * Off by default: the bulk audit, the score service and MCP analyze many
     * posts and do not show the task. The Content tab turns it on.
     *
     * @since 1.3.12
     * @var bool
     */
    private $page_suggestions = false;

    /**
     * The post being analyzed (0 for loose HTML). Read by the secondary
     * keywords check, which takes its keywords from post meta.
     *
     * @since 1.3.13
     * @var int
     */
    private $post_id = 0;

    /**
     * Constructor - definieer alle regels
     */
    public function __construct() {
        $this->define_rules();
    }

    /**
     * Definieer alle analyse regels met wegingen
     */
    private function define_rules() {
        $this->rules = array(
            // A. Koppen en structuur (25%)
            'headings' => array(
                'title' => __( 'Headings & Structure', 'tam-rank' ),
                'icon' => 'heading',
                'weight' => 25,
                'checks' => array(
                    'h1_exists' => array(
                        'label' => __( 'Exactly one H1 present', 'tam-rank' ),
                        'weight' => 6,
                        'critical' => true,
                    ),
                    'h1_has_keyword' => array(
                        'label' => __( 'H1 contains the keyword', 'tam-rank' ),
                        'weight' => 5,
                        'critical' => false,
                    ),
                    'h1_length' => array(
                        'label' => __( 'H1 is not longer than 70 characters', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'h2_exists' => array(
                        'label' => __( 'At least one H2 present', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'heading_hierarchy' => array(
                        'label' => __( 'Heading structure is logical', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'no_duplicate_headings' => array(
                        'label' => __( 'No headings with the same text', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'headings_have_content' => array(
                        'label' => __( 'All headings have content below them', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'no_single_word_headings' => array(
                        'label' => __( 'No single-word headings', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                ),
            ),

            // B. Zoekwoordgebruik (25%)
            'keywords' => array(
                'title' => __( 'Keyword usage', 'tam-rank' ),
                'icon' => 'keyword',
                'weight' => 25,
                'checks' => array(
                    'keyword_in_intro' => array(
                        'label' => __( 'Keyword in first 150 words', 'tam-rank' ),
                        'weight' => 6,
                        'critical' => true,
                    ),
                    'keyword_frequency' => array(
                        'label' => __( 'Keyword appears at least 2 times', 'tam-rank' ),
                        'weight' => 4,
                        'critical' => false,
                    ),
                    'keyword_density' => array(
                        'label' => __( 'Keyword density is optimal (1-2%)', 'tam-rank' ),
                        'weight' => 5,
                        'critical' => false,
                    ),
                    'keyword_in_h2' => array(
                        'label' => __( 'Keyword in at least one H2', 'tam-rank' ),
                        'weight' => 4,
                        'critical' => false,
                    ),
                    'keyword_variants' => array(
                        'label' => __( 'Keyword variants are used', 'tam-rank' ),
                        'weight' => 6,
                        'critical' => false,
                    ),
                    // Since 1.3.13 a weighted check instead of the separate
                    // 0-10 bonus. Only counts when secondary keywords are set:
                    // a page without them can still reach 100.
                    'secondary_keywords' => array(
                        'label' => __( 'Secondary keywords appear in the text', 'tam-rank' ),
                        'weight' => 4,
                        'critical' => false,
                    ),
                ),
            ),

            // C. Intro en leesbaarheid (15%)
            'readability' => array(
                'title' => __( 'Readability', 'tam-rank' ),
                'icon' => 'readability',
                'weight' => 15,
                'checks' => array(
                    'intro_is_summary' => array(
                        'label' => __( 'Intro contains a clear summary', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'intro_length' => array(
                        'label' => __( 'Intro is at least 50 words', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'no_generic_intro' => array(
                        'label' => __( 'No generic introduction', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                    'paragraph_length' => array(
                        'label' => __( 'Paragraphs are not too long (max 150 words)', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'sentence_length' => array(
                        'label' => __( 'Average sentence length is acceptable', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'no_duplicate_content' => array(
                        'label' => __( 'No duplicate paragraphs or sentences', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                    'no_text_walls' => array(
                        'label' => __( 'No extremely long text blocks', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                    'no_caps_headings' => array(
                        'label' => __( 'No headings in all caps', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                ),
            ),

            // D. Afbeeldingen (10%)
            'images' => array(
                'title' => __( 'Images', 'tam-rank' ),
                'icon' => 'image',
                'weight' => 10,
                'checks' => array(
                    'has_images' => array(
                        'label' => __( 'At least one image present', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'all_have_alt' => array(
                        'label' => __( 'All images have alt text', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'alt_has_keyword' => array(
                        'label' => __( 'At least one alt contains the keyword', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'no_filename_alts' => array(
                        'label' => __( 'No filename as alt text', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                    'images_optimized_size' => array(
                        'label' => __( 'Images are optimized (<300KB)', 'tam-rank' ),
                        'weight' => 4,
                        'critical' => false,
                    ),
                    'images_have_webp' => array(
                        'label' => __( 'WebP versions available', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                    'images_not_oversized' => array(
                        'label' => __( 'Images not larger than needed', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                    'images_have_lazy_loading' => array(
                        'label' => __( 'Lazy loading enabled', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => false,
                    ),
                ),
            ),

            // E. Links (20%)
            'links' => array(
                'title' => __( 'Links', 'tam-rank' ),
                'icon' => 'link',
                'weight' => 20,
                'checks' => array(
                    'has_internal_links' => array(
                        'label' => __( 'At least one internal link', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => true,
                    ),
                    'no_broken_links' => array(
                        'label' => __( 'No broken links (404)', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => true,
                    ),
                    'no_spam_links' => array(
                        'label' => __( 'No spam-like external links', 'tam-rank' ),
                        'weight' => 1,
                        'critical' => false,
                    ),
                ),
            ),

            // F. Contentlengte (5%)
            'length' => array(
                'title' => __( 'Content length', 'tam-rank' ),
                'icon' => 'length',
                'weight' => 5,
                'checks' => array(
                    'min_word_count' => array(
                        'label' => __( 'At least 300 words', 'tam-rank' ),
                        'weight' => 2,
                        'critical' => true,
                    ),
                    'ideal_length' => array(
                        'label' => __( 'Meets ideal length for page type', 'tam-rank' ),
                        'weight' => 3,
                        'critical' => false,
                    ),
                ),
            ),

        );
    }

    /**
     * Voer volledige analyse uit
     *
     * @param string $content HTML content
     * @param string $focus_keyword Focus zoekwoord
     * @param int $post_id Post ID
     * @return array Analyse resultaten
     */
    public function analyze($content, $focus_keyword = '', $post_id = 0) {
        // PHP 8.1+ null-safe checks
        $focus_keyword = $focus_keyword ?? '';
        $content = $content ?? '';

        $this->focus_keyword = strtolower(trim((string) $focus_keyword));
        $this->post_id = (int) $post_id;

        // Verse start: een melding uit een eerdere analyse op hetzelfde object
        // mag niet blijven hangen.
        $this->fetch_throttle_notice = '';
        $this->fetch_throttle_wait   = 0;
        $this->fetch_failure         = null;

        // Extraheer data uit content
        $this->extract_content_data((string) $content, $post_id);

        // The live page could not be read and nothing rendered took its place:
        // say so, so "no H1" on a page behind a coming-soon gate is not taken
        // at face value. Only a notice; the checks and the score stay as they are.
        if ('rendered_page' !== $this->content_source && $this->post_id > 0) {
            $this->fetch_failure = self::stored_fetch_failure($this->post_id);
        }

        // Voer alle checks uit
        $results = $this->run_all_checks();

        // Bereken totaalscore
        $score = $this->calculate_score($results);

        // Verzamel top issues
        $top_issues = $this->get_top_issues($results);

        // Bouw categorieën op voor UI
        $categories = $this->build_categories($results);

        // Tel statistieken
        $stats = $this->calculate_stats($results);

        // v8 task list: presentation on top of the score above. Page type,
        // layers and triage pick which failing checks become a task; they never
        // change $score.
        $page_type = TamRank_Content_Page_Type::resolve($post_id);
        $page_type = apply_filters('tamrank_content_page_type', $page_type, $post_id);
        $tasks = $this->build_tasks($results, $page_type, $post_id, $score);
        $measurement_list = $this->build_measurement_list($results, $page_type);
        $na_count = 0;
        foreach ($measurement_list as $m) {
            $na_count += $m['applies'] ? 0 : 1;
        }

        return array(
            'score' => $score,
            'top_issues' => $top_issues,
            'categories' => $categories,
            'details' => array(
                'headings' => $this->content_data['headings'],
                'intro_snippet' => $this->content_data['intro_snippet'],
                'images' => $this->content_data['images'],
                'internal_links' => $this->content_data['internal_links'],
                'external_links' => $this->content_data['external_links'],
                'word_count' => $this->content_data['word_count'],
                // Read-only figures for the Content tab (v8): what each check
                // looked at, so the tab can say where and how much. Built from
                // content_data after the checks ran; it feeds no check and no score.
                'measurements' => $this->build_measurements(),
            ),
            'passed_count' => $stats['passed'],
            'warnings_count' => $stats['warnings'],
            'errors_count' => $stats['errors'],
            'total_checks' => $stats['total'],
            'fetch_notice' => $this->fetch_throttle_notice,
            'fetch_wait' => $this->fetch_throttle_wait,
            'fetch_failure' => $this->fetch_failure,
            'page_type' => $page_type,
            'layers' => $this->build_layers($tasks),
            'tasks' => $tasks,
            'works' => $this->build_works($results),
            'na_count' => $na_count,
            'measurements' => $measurement_list,
            'score_if_done' => $this->score_if_done($results, $tasks),
            'source' => $this->content_source,
            'content_hash' => md5($this->content_data['text_content']),
            'analyzed_at' => gmdate('c'),
        );
    }

    /**
     * Tell the analyzer what the caller passed in: editor or saved_post.
     *
     * @since 1.3.12
     * @param string $source editor or saved_post.
     */
    public function set_input_source($source) {
        $this->input_source = ('saved_post' === $source) ? 'saved_post' : 'editor';
    }

    /**
     * Turn the three own-page suggestions in the link task on or off.
     *
     * @since 1.3.12
     * @param bool $on
     */
    public function set_page_suggestions($on) {
        $this->page_suggestions = (bool) $on;
    }

    /**
     * Extraheer alle data uit de content
     *
     * @param string $content HTML content
     * @param int $post_id Post ID
     */
    private function extract_content_data($content, $post_id) {
        // Stap 0: Probeer content uit custom theme containers te extraheren
        // Dit helpt bij themes die content in specifieke HTML structuren plaatsen
        $content = $this->extract_from_custom_theme_containers($content, $post_id);

        // Stap 1: Extraheer afbeeldingen uit page builder shortcodes VOORDAT we ze renderen
        // Dit is een fallback voor het geval do_shortcode() niet werkt (bijv. AJAX context)
        $page_builder_images = $this->extract_page_builder_images($content);

        // Stap 2: Render shortcodes naar HTML en verwijder builder markup
        // do_shortcode() converteert [et_pb_image] naar echte <img> tags
        $content = $this->strip_page_builder_content($content);

        // Haal headings op
        $this->content_data['headings'] = $this->extract_headings($content);

        // Stap 3: Extraheer afbeeldingen uit de gerenderde HTML (<img> tags)
        // Dit pakt nu ook de afbeeldingen die door do_shortcode() zijn gerenderd
        $html_images = $this->extract_images($content);

        // Stap 4: Combineer beide bronnen (page builder shortcodes + HTML img tags)
        // en verwijder duplicaten
        $this->content_data['images'] = $this->merge_images($page_builder_images, $html_images);

        // Stap 5: Voeg WordPress featured image toe als die nog niet gevonden is
        // Custom themes tonen featured images via the_post_thumbnail() in templates
        if ($post_id && has_post_thumbnail($post_id)) {
            $thumb_id = get_post_thumbnail_id($post_id);
            $thumb_url = wp_get_attachment_url($thumb_id);
            if ($thumb_url) {
                $already_found = false;
                $thumb_key = $this->image_src_key($thumb_url);
                foreach ($this->content_data['images'] as $img) {
                    if (isset($img['src']) && ($img['src'] === $thumb_url || $this->image_src_key($img['src']) === $thumb_key)) {
                        $already_found = true;
                        break;
                    }
                    if (isset($img['attachment_id']) && $img['attachment_id'] == $thumb_id) {
                        $already_found = true;
                        break;
                    }
                }
                if (!$already_found) {
                    $thumb_alt = get_post_meta($thumb_id, '_wp_attachment_image_alt', true);
                    $this->content_data['images'][] = array(
                        'src' => $thumb_url,
                        'alt' => $thumb_alt ?: '',
                        // Elke andere producent van een image-entry zet deze
                        // sleutel (zie extract_images() en de page-builder-takken);
                        // deze tak deed dat niet, waardoor check_no_filename_alts()
                        // op een Undefined array key liep en de uitgelichte
                        // afbeelding bovendien nooit op een bestandsnaam-alt werd
                        // gecontroleerd. Deze tak wordt alleen bereikt als de
                        // gerenderde pagina de uitgelichte afbeelding niet al
                        // bevat, en dat is in de praktijk elk niet-gepubliceerd
                        // bericht: fetch_full_page_html() stopt daar meteen op
                        // post_status !== 'publish'.
                        'is_filename_alt' => $this->is_filename_alt($thumb_alt ?: ''),
                        'attachment_id' => $thumb_id,
                        'has_lazy_loading' => false,
                        'render_width' => 0,
                        'render_height' => 0,
                    );
                }
            }
        }

        // Haal links op
        $links = $this->extract_links($content);
        $this->content_data['internal_links'] = $links['internal'];
        $this->content_data['external_links'] = $links['external'];

        // Strip HTML voor tekstanalyse
        $text_content = wp_strip_all_tags($content);
        $text_content = preg_replace('/\s+/', ' ', $text_content);
        $text_content = trim($text_content);

        // Woorden
        $words = preg_split('/\s+/', $text_content);
        $words = array_filter($words);
        $this->content_data['word_count'] = count($words);
        $this->content_data['words'] = $words;
        $this->content_data['text_content'] = $text_content;

        // Intro (eerste 150 woorden)
        $intro_words = array_slice($words, 0, 150);
        $this->content_data['intro_snippet'] = implode(' ', $intro_words);
        $this->content_data['intro_text'] = strtolower(implode(' ', $intro_words));

        // Alinea's
        $this->content_data['paragraphs'] = $this->extract_paragraphs($content);

        // Zinnen
        $this->content_data['sentences'] = $this->extract_sentences($text_content);
    }

    /**
     * Extraheer content uit custom theme HTML containers
     *
     * Custom themes plaatsen vaak de main content in specifieke containers.
     * Deze methode probeert de content te extraheren uit veelvoorkomende patronen.
     *
     * Ondersteunt:
     * - article.docs-main .docs-content (TamRank theme)
     * - article .entry-content (standaard WordPress themes)
     * - .post-content, .article-content, .blog-content
     * - main .content, #content .post
     * - En vele andere veelgebruikte patronen
     *
     * @param string $content HTML content
     * @param int $post_id Post ID
     * @return string Geëxtraheerde of originele content
     */
    private function extract_from_custom_theme_containers($content, $post_id) {
        // PHP 8.1+ null-safe check
        if ($content === null) {
            $content = '';
        }
        $content = (string) $content;
        $this->content_source = $this->input_source;

        // Als content al voldoende tekst bevat (bijv. page builder content), gebruik die
        $stripped_check = wp_strip_all_tags($content);
        $word_count = str_word_count($stripped_check);

        // De lat waar een andere bron overheen moet om de invoer te vervangen.
        // Die lat stond er altijd al, maar PAS NA de HTTP-fetch; hem ervoor
        // leggen is de hele winst: een bron die we gratis hebben en die er al
        // overheen komt, maakt het verzoek overbodig.
        $drempel = ($word_count > 50) ? (int) ceil($word_count * 0.8) : $word_count + 1;

        $beste       = '';
        $beste_woorden = 0;

        // 1. Gratis bronnen eerst. Met een page builder actief staat de afgemaakte
        //    markup al in the_content, en de schema-kant heeft de paginabron die
        //    ze bij het opslaan ophaalde bewaard. Op de gemeten Avada-site dekt
        //    dat alle 30 artikelen, en dan hoeft er niets opgehaald te worden.
        foreach ($this->get_local_page_sources($post_id) as $bron) {
            if ($bron === '') {
                continue;
            }

            $extracted = $this->extract_main_content_from_html($bron);
            if (empty($extracted)) {
                continue;
            }

            $woorden = str_word_count(wp_strip_all_tags($extracted));
            if ($woorden > $beste_woorden) {
                $beste         = $extracted;
                $beste_woorden = $woorden;
            }
        }

        if ($beste_woorden >= $drempel) {
            $this->content_source = 'rendered_page';
            return $beste;
        }

        // 2. De gratis bronnen halen de lat niet, dus het theme rendert echt tekst
        //    daarbuiten. Eén HTTP-verzoek, en hooguit één per post per vijf
        //    minuten: de Content-tab heranalyseert 1,5 s na elke typepauze, en dat
        //    was tot nu toe een volledige paginarender per pauze.
        $opgehaald = $this->maybe_fetch_page_source($post_id);
        if ($opgehaald !== '') {
            $extracted = $this->extract_main_content_from_html($opgehaald);
            if (!empty($extracted)) {
                $woorden = str_word_count(wp_strip_all_tags($extracted));
                if ($woorden > $beste_woorden) {
                    $beste         = $extracted;
                    $beste_woorden = $woorden;
                }
            }
        }

        if ($beste_woorden >= $drempel) {
            $this->content_source = 'rendered_page';
            return $beste;
        }

        // 3. Fallback: probeer ook direct uit de meegegeven HTML te extraheren
        // Dit werkt als de JS al gerenderde HTML meestuurt
        $direct_extracted = $this->extract_main_content_from_html($content);
        if (!empty($direct_extracted)) {
            $direct_words = str_word_count(wp_strip_all_tags($direct_extracted));
            if ($direct_words > $word_count) {
                return $direct_extracted;
            }
        }

        return $content;
    }

    /**
     * De paginabronnen die niets kosten.
     *
     * `the_content` (met de builder actief staat de afgemaakte markup daar al) en
     * de bron die de schema-kant bij het opslaan bewaarde. Dezelfde opslag als de
     * renderer leest, zodat de twee helften van de plugin het niet oneens kunnen
     * zijn over wat er op de pagina staat.
     *
     * @since 1.3.8.2
     * @param int $post_id Post ID.
     * @return string[]
     */
    private function get_local_page_sources($post_id) {
        $bronnen = array();

        $post = get_post($post_id);
        if (!$post) {
            return $bronnen;
        }

        // Bij een expliciete heranalyse slaan we de bewaarde bron over: wie op de
        // knop drukt vraagt om een verse meting, en de bewaarde kopie is per
        // definitie van eerder.
        if (!$this->force_page_fetch && function_exists('tamrank_get_rendered_source')) {
            $opgeslagen = tamrank_get_rendered_source($post_id);
            if ('' !== $opgeslagen) {
                $bronnen[] = $opgeslagen;
            }
        }

        $bronnen[] = $this->get_local_post_content($post);

        return $bronnen;
    }

    /**
     * Haal één keer per vijf minuten de pagina op, of helemaal niet.
     *
     * Faalt stil: elke fout levert een lege string en de analyse loopt door op de
     * lokale bronnen. Wat wél gelukt is gaat naar dezelfde opslag die de
     * schema-renderer leest, zodat de volgende analyse hem gratis vindt in stap 1
     * en de pagina niet twee keer opgehaald wordt.
     *
     * @since 1.3.8.2
     * @param int $post_id Post ID.
     * @return string
     */
    private function maybe_fetch_page_source($post_id) {
        $post_id = (int) $post_id;
        $set_at  = self::fetch_set_at($post_id);
        $age     = time() - $set_at;

        // Harde rem, ook voor een geforceerde heranalyse. Zonder deze rem legt
        // een herhaald force_fetch=1 net zoveel PHP-workers vast als de auteur
        // verzoeken stuurt, elk met een time-out van 15 s. Buiten force_fetch
        // verandert er niets: de vijf-minutenrem hieronder is altijd strenger.
        $hard_set = ($set_at && $age < self::FORCED_FETCH_COOLDOWN) ? $set_at : 0;
        if ($hard_set) {
            if ($this->force_page_fetch) {
                $this->fetch_throttle_notice = $this->fetch_throttle_message();
                $this->fetch_throttle_wait   = self::fetch_throttle_left($hard_set);
                // De geforceerde analyse sloeg de bewaarde bron in stap 1 over
                // om een verse te halen. Mag dat niet, dan geldt wat er al lag,
                // zoals de melding zegt: zonder die bron zakte post 214 van 50
                // naar 44 bij een klik binnen de rem.
                if (function_exists('tamrank_get_rendered_source')) {
                    return (string) tamrank_get_rendered_source($post_id);
                }
            }
            return '';
        }

        if (!$this->force_page_fetch && $set_at) {
            return '';
        }

        // Rem vóór het verzoek: een fetch die de time-out uitzit mag niet elke
        // volgende typepauze opnieuw geprobeerd worden. De waarde is het moment
        // van zetten, zodat een geremde klik kan zeggen hoe lang het nog duurt.
        self::set_fetch_brake($post_id);

        $html = $this->fetch_full_page_html($post_id);
        if (empty($html)) {
            // Onthoud waarom, zolang de rem de volgende fetch tegenhoudt: de
            // automatische heranalyses daarna halen niets op en moeten de
            // melding toch blijven tonen. Geen reden (bv. een concept) = geen melding.
            if (is_array($this->last_fetch_error)) {
                // 'at' lets a page source stored after this moment (the schema
                // side reads the page on save) take the notice away early.
                set_transient(
                    self::FETCH_FAIL_TRANSIENT . $post_id,
                    $this->last_fetch_error + array('at' => time()),
                    self::FETCH_BRAKE
                );
            } else {
                delete_transient(self::FETCH_FAIL_TRANSIENT . $post_id);
            }
            // Zelfde terugval als bij de rem hierboven: mislukt de verse fetch
            // van een geforceerde analyse (time-out, lege HTML), dan geldt wat
            // er al lag. Zonder die bron scoort de pagina lager dan ervoor.
            if ($this->force_page_fetch && function_exists('tamrank_get_rendered_source')) {
                return (string) tamrank_get_rendered_source($post_id);
            }
            return '';
        }

        delete_transient(self::FETCH_FAIL_TRANSIENT . $post_id);

        if (function_exists('tamrank_store_rendered_source')) {
            tamrank_store_rendered_source($post_id, $html);
        }

        return (string) $html;
    }

    /**
     * The failed page fetch remembered for this post, if any.
     *
     * @since 1.3.15
     * @param int $post_id Post ID.
     * @return array|null array('kind' => 'gated'|'error', 'code' => string) or null.
     */
    private static function stored_fetch_failure($post_id) {
        $post_id = (int) $post_id;
        $stored  = get_transient(self::FETCH_FAIL_TRANSIENT . $post_id);
        if (!is_array($stored) || !isset($stored['kind'], $stored['code'])
            || !in_array($stored['kind'], array('gated', 'error'), true)) {
            return null;
        }

        // A page source stored after the failure means a later fetch read the
        // page with a 200 (the schema side fetches on save; since 1.3.15 it
        // keeps nothing else). Then the page is readable again and the notice
        // would be stale for the rest of the brake. Not for a login wall: that
        // answers with a 200 too, and the schema side stores only the inside
        // of <body> (the login-action-* class is gone), so a newer source
        // there can be the same wall. That notice keeps its full brake.
        $failed_at = isset($stored['at']) ? (int) $stored['at'] : 0;
        if ($failed_at > 0 && 'login page' !== $stored['code'] && defined('TAMRANK_RENDERED_SOURCE_AT_META')) {
            $source_at = (int) get_post_meta($post_id, TAMRANK_RENDERED_SOURCE_AT_META, true);
            if ($source_at > $failed_at && function_exists('tamrank_read_stored_rendered_source')
                && '' !== tamrank_read_stored_rendered_source($post_id)) {
                delete_transient(self::FETCH_FAIL_TRANSIENT . $post_id);
                return null;
            }
        }

        return array(
            'kind' => (string) $stored['kind'],
            'code' => (string) $stored['code'],
        );
    }

    /**
     * Sort a failed page fetch into what the Content tab tells the user.
     *
     * 'gated': the site answered but only lets the owner in (401, 403, 503, or
     * the WordPress login page): a coming-soon, maintenance or private-site
     * mode. 'error': anything else (a time-out, no answer, another status).
     * The code is shown as small technical info, never as the message itself.
     *
     * @since 1.3.15
     * @param array|WP_Error $response Response of tam_rank_self_fetch().
     * @param string         $body     Response body ('' for a WP_Error).
     * @return array|null array('kind', 'code'), or null when the fetch worked.
     */
    private static function classify_fetch_failure($response, $body) {
        if (is_wp_error($response)) {
            $code = (string) $response->get_error_code();
            // A time-out reads as http_request_failed; the cURL number makes it
            // tell-apart for support without showing the full message (paths, hosts).
            if (preg_match('/cURL error (\d+)/i', (string) $response->get_error_message(), $m)) {
                $code .= ' (cURL ' . $m[1] . ')';
            }
            return array('kind' => 'error', 'code' => '' !== $code ? $code : 'wp_error');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if (in_array($status, array(401, 403, 503), true)) {
            return array('kind' => 'gated', 'code' => 'HTTP ' . $status);
        }
        if (200 !== $status) {
            return array('kind' => 'error', 'code' => 'HTTP ' . $status);
        }
        if ('' === (string) $body) {
            return array('kind' => 'error', 'code' => 'HTTP 200 (empty)');
        }
        // A private-site plugin that sends visitors to wp-login.php: the fetch
        // follows the redirect and gets the login screen with a 200. Its body
        // class (login-action-*) only exists on wp-login.php itself, so a login
        // widget on a normal page does not count.
        if (self::is_login_screen((string) $body)) {
            return array('kind' => 'gated', 'code' => 'login page');
        }
        return null;
    }

    /**
     * Is this HTML the WordPress login screen (wp-login.php)?
     *
     * @since 1.3.15
     * @param string $html Page HTML.
     * @return bool
     */
    private static function is_login_screen($html) {
        return tam_rank_is_login_screen($html);
    }

    /**
     * Hoeveel seconden de harde rem nog vasthoudt.
     *
     * Een rem van vóór 1.3.12 bewaarde 1 in plaats van een tijdstip; dan is de
     * hele wachttijd het eerlijkste antwoord.
     *
     * @since 1.3.12
     * @param int $set_at Waarde van de rem (time() bij het zetten).
     * @return int Tussen 1 en FORCED_FETCH_COOLDOWN.
     */
    private static function fetch_throttle_left($set_at) {
        $cooldown = self::FORCED_FETCH_COOLDOWN;
        if ($set_at <= 1) {
            return $cooldown;
        }
        return max(1, min($cooldown, $cooldown - (time() - $set_at)));
    }

    /**
     * Hoeveel seconden de harde rem op deze post nog loopt; 0 = geen rem.
     *
     * Voor de Content-tab bij het laden: na herladen (of in een tweede tab)
     * telt de knop dan meteen af in plaats van klikbaar te staan.
     *
     * @since 1.3.12
     * @param int $post_id Post ID.
     * @return int
     */
    public static function fetch_wait_left($post_id) {
        $set_at = self::fetch_set_at($post_id);
        if (!$set_at || time() - $set_at >= self::FORCED_FETCH_COOLDOWN) {
            return 0;
        }
        return self::fetch_throttle_left($set_at);
    }

    /**
     * Moment van de laatste paginafetch van deze post binnen de
     * vijf-minutenrem; 0 als er geen rem loopt.
     *
     * @since 1.3.14
     * @param int $post_id Post ID.
     * @return int
     */
    private static function fetch_set_at($post_id) {
        $map = get_option(self::FETCH_REM_OPTION, array());
        $id  = (int) $post_id;
        if (!is_array($map) || empty($map[$id])) {
            return 0;
        }
        $set_at = (int) $map[$id];
        return (time() - $set_at < self::FETCH_BRAKE) ? $set_at : 0;
    }

    /**
     * Zet de rem van deze post op nu en ruimt verlopen remmen op.
     *
     * Eén optie zonder autoload voor alle posts. Twee gelijktijdige
     * analyses van verschillende posts kunnen elkaars schrijfactie
     * overschrijven; dan mist er één rem en mag die post één keer eerder
     * opgehaald worden. Dat is de prijs van één rij in plaats van vier per
     * post.
     *
     * @since 1.3.14
     * @param int $post_id Post ID.
     */
    private static function set_fetch_brake($post_id) {
        $now = time();
        $map = get_option(self::FETCH_REM_OPTION, array());
        if (!is_array($map)) {
            $map = array();
        }
        foreach ($map as $id => $set_at) {
            if ($now - (int) $set_at >= self::FETCH_BRAKE) {
                unset($map[$id]);
            }
        }
        unset($map[(int) $post_id]);
        $map[(int) $post_id] = $now;
        if (count($map) > self::FETCH_REM_MAX) {
            $map = array_slice($map, -self::FETCH_REM_MAX, null, true);
        }
        update_option(self::FETCH_REM_OPTION, $map, false);
    }

    /**
     * De tekst die de gebruiker te zien krijgt als de harde rem pakt.
     *
     * @since 1.3.10
     * @return string
     */
    private function fetch_throttle_message() {
        $fallback = sprintf(
            /* translators: %d: number of seconds */
            'TamRank just fetched this page. It waits %d seconds before fetching it again, so this analysis uses what it already had.',
            self::FORCED_FETCH_COOLDOWN
        );

        if (function_exists('tamrank__')) {
            return tamrank__('content_fetch_throttled', $fallback);
        }

        return $fallback;
    }

    /**
     * Laat de volgende analyse de vijf-minutenrem overslaan.
     *
     * Voor een expliciete heranalyse: een gebruiker die zelf op de knop drukt
     * vraagt om een verse meting, en die mag de pagina wél ophalen.
     *
     * @since 1.3.8.2
     * @param bool $force Rem overslaan?
     */
    public function set_force_page_fetch($force) {
        $this->force_page_fetch = (bool) $force;
    }

    /**
     * De post-content zoals WordPress hem zelf rendert, plus de custom velden.
     *
     * Haalt niets op over HTTP. Tot 1.3.8.2 begon deze methode met een volledige
     * paginafetch en was dit alleen de terugval; nu is dit de eerste bron en is de
     * fetch een uitzondering die zichzelf moet verdienen.
     *
     * @param WP_Post $post Post object
     * @return string HTML content
     */
    private function get_local_post_content($post) {
        if (!$post) {
            return '';
        }

        $post_id = $post->ID;

        // Gebruik the_content filter op post_content
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core 'the_content' filter, not a custom plugin hook
        $content = apply_filters('the_content', $post->post_content);

        // Methode 2: Check voor custom fields die content kunnen bevatten
        // Veel themes slaan content op in custom meta velden
        $custom_content_fields = array(
            '_tam_rank_rendered_content',
            '_elementor_data',
            '_fl_builder_data',
            'content',
            'page_content',
            'main_content',
        );

        foreach ($custom_content_fields as $field) {
            $meta_content = get_post_meta($post_id, $field, true);
            if (!empty($meta_content) && is_string($meta_content)) {
                // Als het JSON is (Elementor), probeer te parsen
                if ($field === '_elementor_data') {
                    $decoded = json_decode($meta_content, true);
                    if ($decoded) {
                        $elementor_text = $this->extract_text_from_elementor_data($decoded);
                        if (!empty($elementor_text)) {
                            $content .= ' ' . $elementor_text;
                        }
                    }
                } else {
                    $content .= ' ' . $meta_content;
                }
            }
        }

        return $content;
    }

    /**
     * Haal de volledige pagina HTML op via HTTP request
     * Dit is nodig om de H1 uit hero secties te krijgen die buiten post_content staan
     *
     * @param int $post_id Post ID
     * @return string Volledige pagina HTML of lege string bij fout
     */
    private function fetch_full_page_html($post_id) {
        // Geen reden zolang er niets mislukt is; een concept is geen mislukking.
        $this->last_fetch_error = null;

        // Alleen uitvoeren voor gepubliceerde posts
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return '';
        }

        $url = get_permalink($post_id);
        if (!$url) {
            return '';
        }

        // Eén centrale self-fetch met ruime timeout voor trage custom themes.
        // tam_rank_self_fetch() begrenst de redirectketen op dezelfde host en de
        // responsomvang; zie de docblock in includes/helpers.php.
        $response = tam_rank_self_fetch($url, array(
            'timeout'    => 15,
            'cookies'    => array(), // Geen raw cookies — triggert WAF bij upload
        ));

        if (is_wp_error($response)) {
            $this->last_fetch_error = self::classify_fetch_failure($response, '');
            return '';
        }

        $body = wp_remote_retrieve_body($response);
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 200 || empty($body)) {
            $this->last_fetch_error = self::classify_fetch_failure($response, (string) $body);
            return '';
        }

        // A login screen is not the page: treat it as a failed fetch, so it is
        // neither analyzed nor stored as this page's source.
        $login = self::classify_fetch_failure($response, $body);
        if (null !== $login) {
            $this->last_fetch_error = $login;
            return '';
        }

        return $body;
    }

    /**
     * Extraheer tekst uit Elementor data array
     *
     * @param array $data Elementor data
     * @return string Geëxtraheerde tekst
     */
    private function extract_text_from_elementor_data($data) {
        $text = '';

        if (!is_array($data)) {
            return $text;
        }

        foreach ($data as $element) {
            // Check voor tekst content in settings
            if (isset($element['settings'])) {
                $settings = $element['settings'];

                // Veelvoorkomende tekst velden in Elementor
                $text_fields = array('editor', 'title', 'description', 'content', 'text', 'heading_title');
                foreach ($text_fields as $field) {
                    if (isset($settings[$field]) && is_string($settings[$field])) {
                        $text .= ' ' . $settings[$field];
                    }
                }
            }

            // Recursief voor geneste elementen
            if (isset($element['elements']) && is_array($element['elements'])) {
                $text .= ' ' . $this->extract_text_from_elementor_data($element['elements']);
            }
        }

        return $text;
    }

    /**
     * Extraheer main content uit HTML met bekende container patronen
     *
     * @param string $html Volledige HTML
     * @return string Geëxtraheerde content of lege string
     */
    private function extract_main_content_from_html($html) {
        if (empty($html)) {
            return '';
        }

        // Stap 1: Probeer de H1 te extraheren uit hero/header secties
        // Veel themes plaatsen de H1 buiten de main content container
        $h1_html = $this->extract_page_h1($html);

        // Stap 2: Parse HTML met DOMDocument (robuuster dan regex voor geneste HTML)
        $doc = new DOMDocument();
        tamrank_dom_load_html($doc, $html);
        $xpath = new DOMXPath($doc);

        // XPath selectors in volgorde van specificiteit
        $selectors = array(
            // WordPress standaard content containers
            '//*[contains(@class,"entry-content")]',
            '//*[contains(@class,"post-content")]',
            '//*[contains(@class,"page-content")]',
            '//*[contains(@class,"the-content")]',
            '//*[contains(@class,"post-body")]',

            // Veelgebruikte generieke containers
            '//*[contains(@class,"article-content")]',
            '//*[contains(@class,"blog-content")]',
            '//*[contains(@class,"docs-content")]',
            '//*[contains(@class,"site-content")]',
            '//*[contains(@class,"content-area")]',
            '//*[contains(@class,"main-content")]',

            // ID-based
            '//*[@id="content"]',

            // ARIA role
            '//*[@role="main"]',

            // Semantic HTML tags (breed, vangen custom themes op)
            '//article',
            '//main',
        );

        // Filterbaar via hook zodat theme developers eigen selectors kunnen toevoegen
        $selectors = apply_filters('tamrank_content_selectors', $selectors);

        // Pass 1: bekende content-containers (precies op standaard-themes).
        $known          = '';
        $known_headings = 0;
        foreach ($selectors as $selector) {
            $nodes = $xpath->query($selector);
            if ($nodes && $nodes->length > 0) {
                $node       = $nodes->item(0);
                $inner_html = $doc->saveHTML($node);

                // Verwijder sidebar, navigation en footer elementen
                $cleaned = $this->remove_non_content_elements($inner_html);

                // Check of we daadwerkelijk content hebben gevonden
                if (str_word_count(wp_strip_all_tags($cleaned)) > 20) {
                    $known          = $cleaned;
                    $known_headings = (int) preg_match_all('/<h[1-6][^>]*>/i', $cleaned);
                    break;
                }
            }
        }

        // Pass 2: content-dichtheid-fallback voor custom/block-themes die hun
        // content-container een eigen klassenaam geven die niet op de
        // standaardlijst hierboven staat (theme-agnostisch, geen vaste namen).
        // Kiest het strakste blok met de meeste headings, na het wegfilteren van
        // menu/footer/banner. Overschrijft Pass 1 alleen bij wezenlijk meer
        // headings, zodat standaard-themes (waar Pass 1 al klopt) ongemoeid blijven.
        $dense          = $this->extract_densest_content_block($xpath, $doc);
        $dense_headings = ($dense !== '') ? (int) preg_match_all('/<h[1-6][^>]*>/i', $dense) : 0;

        $chosen = $known;
        if ($dense !== '' && $dense_headings >= 3 && $dense_headings > $known_headings + 1) {
            $chosen = $dense;
        }
        if ($chosen === '') {
            $chosen = ($dense !== '') ? $dense : $known;
        }

        // Pass 3: aggregeer top-level content-secties (theme-agnostisch). Pass 1/2
        // pakken één blok; op custom/FSE/page-builder-templates waar de content over
        // losse sibling-secties loopt (zonder herkende single container) onderschat
        // dat de pagina. We bepalen een content-scope (herkende root, anders <body>)
        // en plakken de chrome-vrije top-level blokken aan elkaar. Override alleen bij
        // wezenlijk meer headings OF meer tekst, zodat standaard-themes (waar Pass 1
        // al klopt) ongemoeid blijven.
        $aggregated = $this->extract_aggregated_sections($xpath, $doc);
        if ($aggregated !== '') {
            $chosen_words  = str_word_count(wp_strip_all_tags($chosen));
            $chosen_h      = ($chosen !== '') ? (int) preg_match_all('/<h[1-6][^>]*>/i', $chosen) : 0;
            $agg_words     = str_word_count(wp_strip_all_tags($aggregated));
            $agg_headings  = (int) preg_match_all('/<h[1-6][^>]*>/i', $aggregated);
            $more_headings = ($agg_headings > $chosen_h);
            $more_text     = ($agg_words > $chosen_words * 1.3 && $agg_headings >= max(1, (int) floor($chosen_h * 0.8)));
            if ($more_headings || $more_text) {
                $chosen = $aggregated;
            }
        }

        if ($chosen !== '') {
            // Voeg de H1 toe als die niet al in de content zit
            if (!empty($h1_html) && stripos($chosen, '<h1') === false) {
                $chosen = $h1_html . $chosen;
            }
            return $chosen;
        }

        return '';
    }

    /**
     * Aggregeer de top-level content-blokken van een pagina (theme-agnostisch).
     *
     * Fallback voor pagina's waar de content over meerdere losse top-level secties
     * loopt zonder herkende single container (custom themes, FSE/block-themes,
     * page builders zoals Divi). Bepaalt eerst een content-scope op basis van breed
     * gedragen landmarks (main/role=main/article/#content/wp-site-blocks/site-main),
     * en valt anders terug op <body>. Plakt vervolgens de chrome-vrije directe
     * section/article/div-kinderen aan elkaar zodat alle inhoud meetelt.
     *
     * @param DOMXPath    $xpath
     * @param DOMDocument $doc
     * @return string Geaggregeerde content of lege string
     */
    private function extract_aggregated_sections($xpath, $doc) {
        // 1. Content-scope: eerste herkende root, anders <body>.
        $scope = null;
        $roots = array(
            '//main',
            '//*[@role="main"]',
            '//article',
            '//*[@id="content"]',
            '//*[contains(@class,"wp-site-blocks")]',
            '//*[contains(@class,"site-main")]',
        );
        foreach ($roots as $q) {
            $n = $xpath->query($q);
            if ($n && $n->length > 0) { $scope = $n->item(0); break; }
        }
        if ($scope === null) {
            $b = $xpath->query('//body');
            $scope = ($b && $b->length > 0) ? $b->item(0) : null;
        }
        if ($scope === null) {
            return '';
        }

        // 2. Top-level content-blokken binnen de scope: directe section/article/div-
        //    kinderen die zichzelf niet als chrome labelen (nav/footer/sidebar/banner/
        //    related/cookie/overlay/breadcrumb).
        $junk   = '/(?:^|[\s_-])(?:nav|menu|sidebar|widget|footer|header|cookie|consent|banner|popup|modal|overlay|related|comment|share|social|breadcrumb|pagination|skip-link|screen-reader)(?:[\s_-]|$)/i';
        $blocks = array();
        foreach ($scope->childNodes as $child) {
            if (!($child instanceof DOMElement)) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (!in_array($tag, array('section', 'article', 'div'), true)) {
                continue;
            }
            $label = $child->getAttribute('class') . ' ' . $child->getAttribute('id');
            if ($label !== '' && preg_match($junk, $label)) {
                continue;
            }
            $blocks[] = $child;
        }

        // < 2 blokken = één wrapper (klassiek thema); Pass 1/2 pakt dat al af.
        if (count($blocks) < 2) {
            return '';
        }

        $aggregated = '';
        foreach ($blocks as $node) {
            $aggregated .= $this->remove_non_content_elements($doc->saveHTML($node));
        }

        return $aggregated;
    }

    /**
     * Vind het content-rijkste blok op basis van dichtheid (headings + tekst).
     *
     * Fallback voor themes zonder herkenbare content-klasse. Pakt het strakste
     * element dat de meeste headings bevat en slaat menu/footer/sidebar/banner-
     * achtige containers over, zodat bijv. een cookie-banner niet meetelt.
     *
     * @param DOMXPath    $xpath
     * @param DOMDocument $doc
     * @return string Geëxtraheerde content of lege string
     */
    private function extract_densest_content_block($xpath, $doc) {
        $junk = '/(?:^|[\s_-])(?:nav|menu|sidebar|widget|footer|header|cookie|consent|banner|popup|modal|overlay|related|comment|share|social|breadcrumb|pagination)(?:[\s_-]|$)/i';

        $nodes = $xpath->query('//div | //section | //article | //main');
        if (!$nodes || $nodes->length === 0) {
            return '';
        }

        $candidates   = array();
        $max_headings = 0;

        foreach ($nodes as $node) {
            if (!($node instanceof DOMElement)) {
                continue;
            }

            // Sla containers over die zichzelf als menu/footer/banner labelen
            $label = $node->getAttribute('class') . ' ' . $node->getAttribute('id');
            if ($label !== '' && preg_match($junk, $label)) {
                continue;
            }

            // Snelle pre-filter op ruw aantal headings (vermijd duur opschonen)
            $raw_headings = $xpath->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $node);
            if (!$raw_headings || $raw_headings->length < 2) {
                continue;
            }

            $cleaned  = $this->remove_non_content_elements($doc->saveHTML($node));
            $headings = (int) preg_match_all('/<h[1-6][^>]*>/i', $cleaned);
            $words    = str_word_count(wp_strip_all_tags($cleaned));

            if ($headings >= 2 && $words >= 80) {
                $candidates[] = array('html' => $cleaned, 'headings' => $headings, 'words' => $words);
                if ($headings > $max_headings) {
                    $max_headings = $headings;
                }
            }
        }

        if (empty($candidates)) {
            return '';
        }

        // Strakste wrapper die >= 80% van de meeste headings bevat (minste woorden wint).
        $best       = '';
        $best_words = PHP_INT_MAX;
        foreach ($candidates as $candidate) {
            if ($candidate['headings'] >= $max_headings * 0.8 && $candidate['words'] < $best_words) {
                $best       = $candidate['html'];
                $best_words = $candidate['words'];
            }
        }

        return $best;
    }

    /**
     * Extraheer de H1 tag uit de pagina HTML
     * Werkt met diverse custom themes door te zoeken naar de eerste H1 in de content area
     *
     * @param string $html Volledige pagina HTML
     * @return string H1 tag HTML of lege string
     */
    private function extract_page_h1($html) {
        // Stap 1: Verwijder elementen waar de H1 NIET in zou moeten staan
        // Dit voorkomt dat we een H1 uit de navigatie, sidebar of footer pakken
        $excluded_patterns = array(
            // Navigatie elementen
            '/<nav[^>]*>.*?<\/nav>/si',
            // Footer
            '/<footer[^>]*class="[^"]*(?:site-footer|main-footer|page-footer)[^"]*"[^>]*>.*?<\/footer>/si',
            // Sidebar
            '/<aside[^>]*>.*?<\/aside>/si',
            '/<div[^>]*class="[^"]*(?:sidebar|widget-area)[^"]*"[^>]*>.*?<\/div>/si',
            // Comments sectie
            '/<div[^>]*(?:id="comments"|class="[^"]*comments[^"]*")[^>]*>.*?<\/div>/si',
            '/<section[^>]*(?:id="comments"|class="[^"]*comments[^"]*")[^>]*>.*?<\/section>/si',
        );

        $clean_html = $html;
        foreach ($excluded_patterns as $pattern) {
            $clean_html = preg_replace($pattern, '', $clean_html);
        }

        // Stap 2: Zoek naar de eerste H1 in de opgeschoonde HTML
        // Dit werkt universeel ongeacht welke container het theme gebruikt
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/si', $clean_html, $matches)) {
            // Controleer of de H1 daadwerkelijk tekst bevat (niet leeg of alleen whitespace/HTML entities)
            $h1_text = trim(wp_strip_all_tags(html_entity_decode($matches[1])));
            if (!empty($h1_text) && strlen($h1_text) > 1) {
                return $matches[0]; // Return de volledige H1 tag inclusief HTML
            }
        }

        return '';
    }

    /**
     * Verwijder non-content elementen (sidebar, nav, footer, etc.)
     *
     * @param string $html HTML content
     * @return string Opgeschoonde content
     */
    private function remove_non_content_elements($html) {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // DOM-gebaseerde node-removal i.p.v. regex. De oude non-greedy regexes
        // (.*? tot de eerste </div>) konden geneste containers niet aan: ze
        // stripten een wrapper maar lieten de geneste divs eronder staan, en
        // misten het WP comment_form()-blok (<div id="respond"
        // class="comment-respond">) en sidebar-widgets zonder 'sidebar'-label.
        // Een node verwijderen neemt al zijn descendants in één keer mee, dus
        // nesting is hier niet langer een probleem.
        $doc    = new DOMDocument();
        $loaded = tamrank_dom_load_html($doc, '<div id="tr-frag-root">' . $html . '</div>');
        if (!$loaded) {
            return $html; // Fallback: laat ruwe HTML staan bij een parse-fout.
        }

        $xpath  = new DOMXPath($doc);
        $remove = array();

        // Tag-based non-content elementen (incl. descendants verwijderd).
        $tag_nodes = $xpath->query('//aside | //nav | //footer | //script | //style | //comment()');
        if ($tag_nodes) {
            foreach ($tag_nodes as $node) {
                $remove[] = $node;
            }
        }

        // Class/id-gelabelde non-content containers. Token-match (woordgrens via
        // [\s_-] of begin/eind) op dezelfde begrippen als
        // extract_densest_content_block(), uitgebreid met het comment-formulier:
        // 'respond' / 'comment-respond' / 'comment-form' dekken het WP
        // comment_form()-blok met zijn H3 + 'Cancel reply'-link.
        // 'widget' staat bewust NIET in deze brede lijst: page builders (Elementor)
        // wrappen álle content in 'elementor-widget(-container)', wat hier anders de
        // hele inhoud zou strippen. Echte WP-sidebar-widgets vangen we hieronder met
        // een strakkere grens (woordbegin/-spatie), zodat 'elementor-widget' gespaard
        // blijft maar 'widget'/'widget-area'/'widget_*' wel als chrome tellen.
        $label_junk  = '/(?:^|[\s_-])(?:sidebar|menu|toc|table-of-contents|navigation|share|social|comments?|comment-respond|comment-form|respond|related|author-box|author-bio|post-tags|post-meta|breadcrumb|pagination)(?:[\s_-]|$)/i';
        $widget_junk = '/(?:^|\s)widget(?:-area)?(?:[\s_]|$)/i';
        $labeled     = $xpath->query('//*[@class or @id]');
        if ($labeled) {
            foreach ($labeled as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $label = trim($node->getAttribute('class') . ' ' . $node->getAttribute('id'));
                if ($label !== '' && (preg_match($label_junk, $label) || preg_match($widget_junk, $label))) {
                    $remove[] = $node;
                }
            }
        }

        // Pas na het verzamelen verwijderen (de live NodeList muteren tijdens
        // iteratie is onveilig). parentNode-guard vangt nodes af die al met een
        // verwijderde voorouder zijn meegegaan.
        foreach ($remove as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }

        // Geef de inner HTML van de wrapper terug (zonder de tr-frag-root div).
        $root = $xpath->query('//*[@id="tr-frag-root"]')->item(0);
        if (!$root) {
            return '';
        }
        $inner = '';
        foreach ($root->childNodes as $child) {
            $inner .= $doc->saveHTML($child);
        }

        return $inner;
    }

    /**
     * Verwijder page builder shortcodes en behoud alleen leesbare content
     *
     * Ondersteunt: Divi Builder, Elementor, WPBakery, Beaver Builder, en generieke shortcodes
     *
     * @param string $content Ruwe content
     * @return string Schone content
     */
    private function strip_page_builder_content($content) {
        // PHP 8.1+ null-safe check
        if ($content === null || $content === '') {
            return '';
        }
        $content = (string) $content;

        // BELANGRIJK: Render shortcodes naar HTML zodat Divi afbeeldingen worden geconverteerd naar <img> tags
        // We gebruiken apply_filters('the_content', ...) voor volledige compatibiliteit met page builders
        // maar alleen als we niet al gerenderde HTML hebben (check voor <img tags)
        if (strpos($content, '<img') === false && strpos($content, '[et_pb_') !== false) {
            // Content bevat shortcodes maar geen img tags - probeer te renderen
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core 'the_content' filter, not a custom plugin hook
            $content = apply_filters('the_content', $content);
        } elseif (strpos($content, '<img') === false) {
            // Fallback naar do_shortcode voor andere shortcodes
            $content = do_shortcode($content);
        }

        // Nu verwijderen we alleen de OVERBLIJVENDE shortcode tags (die niet gerenderd zijn)
        // en de builder-specifieke wrapper markup

        // Divi Builder shortcodes die niet gerenderd zijn - verwijder alle [et_pb_*] tags
        $content = preg_replace('/\[et_pb_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/et_pb_[^\]]*\]/', '', $content);

        // Divi specifieke shortcodes
        $content = preg_replace('/\[et_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/et_[^\]]*\]/', '', $content);

        // WPBakery/Visual Composer shortcodes [vc_*]
        $content = preg_replace('/\[vc_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/vc_[^\]]*\]/', '', $content);

        // Beaver Builder shortcodes [fl_*]
        $content = preg_replace('/\[fl_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/fl_[^\]]*\]/', '', $content);

        // Elementor - verwijder data attributen en wrapper divs
        // Elementor slaat content op in HTML met data-elementor attributen
        $content = preg_replace('/data-elementor[^=]*="[^"]*"/', '', $content);
        $content = preg_replace('/data-widget_type="[^"]*"/', '', $content);
        $content = preg_replace('/data-element_type="[^"]*"/', '', $content);
        $content = preg_replace('/data-settings="[^"]*"/', '', $content);
        $content = preg_replace('/data-id="[^"]*"/', '', $content);

        // Verwijder lege Elementor wrapper classes (optioneel, helpt bij cleaner output)
        $content = preg_replace('/class="elementor[^"]*"/', '', $content);

        // Fusion Builder (Avada) shortcodes [fusion_*]
        $content = preg_replace('/\[fusion_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/fusion_[^\]]*\]/', '', $content);

        // Themify Builder [tb_*]
        $content = preg_replace('/\[tb_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/tb_[^\]]*\]/', '', $content);

        // SiteOrigin Page Builder [siteorigin_*]
        $content = preg_replace('/\[siteorigin_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/siteorigin_[^\]]*\]/', '', $content);

        // Brizy Builder [brizy_*]
        $content = preg_replace('/\[brizy_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/brizy_[^\]]*\]/', '', $content);

        // Oxygen Builder shortcodes [ct_*] en [oxy_*]
        $content = preg_replace('/\[ct_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/ct_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[oxy_[^\]]*\]/', '', $content);
        $content = preg_replace('/\[\/oxy_[^\]]*\]/', '', $content);

        // Verwijder escaped JSON en data attributes die mogelijk zijn achtergebleven
        $content = preg_replace('/\{["\'][^}]*builder[^}]*\}/', '', $content);

        // Verwijder overgebleven lege shortcode-achtige patronen
        $content = preg_replace('/\[\/?[a-z_]+[^\]]*\]/i', '', $content);

        // Ruim whitespace op
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);

        return $content;
    }

    /**
     * Extraheer headings uit content
     *
     * @param string $content HTML content
     * @return array Headings met level en tekst
     */
    private function extract_headings($content) {
        $headings = array();

        // PHP 8.1+ null-safe check
        if ($content === null || $content === '') {
            return $headings;
        }
        $content = (string) $content;

        // Match alle h1-h6 tags
        preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/si', $content, $matches, PREG_SET_ORDER);

        $previous_level = 0;
        foreach ($matches as $match) {
            $level = intval($match[1]);
            $text = wp_strip_all_tags($match[2]);
            $text = trim($text);

            $heading = array(
                'level' => $level,
                'text' => $text,
            );

            // Check voor problemen
            if ($level > $previous_level + 1 && $previous_level > 0) {
                $heading['issue'] = __( 'Skips a level', 'tam-rank' );
            }

            $headings[] = $heading;
            $previous_level = $level;
        }

        return $headings;
    }

    /**
     * Extraheer afbeeldingen uit content
     *
     * @param string $content HTML content
     * @return array Afbeeldingen met src en alt
     */
    private function extract_images($content) {
        $images = array();

        // PHP 8.1+ null-safe check
        if ($content === null || $content === '') {
            return $images;
        }
        $content = (string) $content;

        preg_match_all('/<img[^>]+>/si', $content, $matches);

        foreach ($matches[0] as $img) {
            // Haal src op
            preg_match('/src=["\']([^"\']+)["\']/', $img, $src_match);
            $src = isset($src_match[1]) ? $src_match[1] : '';

            // Skip als geen src
            if (empty($src)) {
                continue;
            }

            // Haal alt op uit de img tag
            preg_match('/alt=["\']([^"\']*)["\']/', $img, $alt_match);
            $alt = isset($alt_match[1]) ? $alt_match[1] : '';

            // Haal width en height attributen op (voor render size detectie)
            preg_match('/width=["\']?(\d+)["\']?/', $img, $width_match);
            preg_match('/height=["\']?(\d+)["\']?/', $img, $height_match);
            $render_width = isset($width_match[1]) ? intval($width_match[1]) : 0;
            $render_height = isset($height_match[1]) ? intval($height_match[1]) : 0;

            // Check voor lazy loading attribute
            $has_lazy_loading = (strpos($img, 'loading="lazy"') !== false || strpos($img, "loading='lazy'") !== false);

            // Haal attachment ID op
            $attachment_id = $this->get_attachment_id_from_url($src);

            // The block's attachment, also when the src does not resolve to it
            // (-scaled, other host). Only used by merge_images() to spot the
            // block copy of this image; not stored.
            $class_id = preg_match('/class=["\'][^"\']*\bwp-image-(\d+)/i', $img, $class_match) ? (int) $class_match[1] : 0;

            // Als geen alt in de img tag, probeer uit WordPress media library
            if (empty($alt) && $attachment_id) {
                $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            }

            // Check of alt een bestandsnaam is
            $is_filename_alt = $this->is_filename_alt($alt);

            // Verzamel uitgebreide image data
            $image_data = $this->get_extended_image_data($src, $attachment_id, $render_width, $render_height);

            $images[] = array_merge(array(
                'src' => $src,
                'alt' => $alt ?: '',
                'is_filename_alt' => $is_filename_alt,
                'source' => 'html',
                'has_lazy_loading' => $has_lazy_loading,
                'render_width' => $render_width,
                'render_height' => $render_height,
                'attachment_id' => $attachment_id ?: 0,
                '_class_id' => $class_id,
            ), $image_data);
        }

        return $images;
    }

    /**
     * Haal uitgebreide image data op (file size, dimensions, webp)
     *
     * @param string $src Image URL
     * @param int|false $attachment_id WordPress attachment ID
     * @param int $render_width Weergave breedte
     * @param int $render_height Weergave hoogte
     * @return array Extended image data
     */
    private function get_extended_image_data($src, $attachment_id, $render_width = 0, $render_height = 0) {
        $data = array(
            'file_size' => 0,
            'file_size_formatted' => '',
            'file_size_status' => 'unknown',
            'original_width' => 0,
            'original_height' => 0,
            'is_oversized' => false,
            'oversized_factor' => 0,
            'has_webp' => false,
            'webp_url' => '',
            'format' => '',
        );

        // Haal bestandsextensie/format op
        $path_info = pathinfo(strtok($src, '?'));
        $data['format'] = strtolower($path_info['extension'] ?? '');

        // Als we een attachment ID hebben, gebruik WordPress metadata
        if ($attachment_id) {
            $file_path = get_attached_file($attachment_id);
            $metadata = wp_get_attachment_metadata($attachment_id);

            // File size
            if ($file_path && file_exists($file_path)) {
                $file_size = filesize($file_path);
                $data['file_size'] = $file_size;
                $data['file_size_formatted'] = $this->format_file_size($file_size);
                $data['file_size_status'] = $this->get_file_size_status($file_size);
            }

            // Original dimensions
            if ($metadata && isset($metadata['width']) && isset($metadata['height'])) {
                $data['original_width'] = intval($metadata['width']);
                $data['original_height'] = intval($metadata['height']);

                // Check of afbeelding oversized is (origineel > 2× render size)
                if ($render_width > 0 && $data['original_width'] > 0) {
                    $width_ratio = $data['original_width'] / $render_width;
                    if ($width_ratio > 2) {
                        $data['is_oversized'] = true;
                        $data['oversized_factor'] = round($width_ratio, 1);
                    }
                }
            }

            // Check voor WebP versie
            $data['has_webp'] = $this->check_webp_exists($file_path, $src);
            if ($data['has_webp']) {
                $data['webp_url'] = $this->get_webp_url($src);
            }
        } else {
            // Probeer file size via HTTP HEAD request (alleen voor lokale images)
            $upload_dir = wp_upload_dir();
            if (strpos($src, $upload_dir['baseurl']) !== false) {
                $file_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], strtok($src, '?'));
                if (file_exists($file_path)) {
                    $file_size = filesize($file_path);
                    $data['file_size'] = $file_size;
                    $data['file_size_formatted'] = $this->format_file_size($file_size);
                    $data['file_size_status'] = $this->get_file_size_status($file_size);

                    // Get dimensions via getimagesize
                    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize warns on unreadable/invalid images; we handle the false return below.
                    $image_info = @getimagesize($file_path);
                    if ($image_info) {
                        $data['original_width'] = $image_info[0];
                        $data['original_height'] = $image_info[1];

                        if ($render_width > 0 && $data['original_width'] > 0) {
                            $width_ratio = $data['original_width'] / $render_width;
                            if ($width_ratio > 2) {
                                $data['is_oversized'] = true;
                                $data['oversized_factor'] = round($width_ratio, 1);
                            }
                        }
                    }

                    // Check WebP
                    $data['has_webp'] = $this->check_webp_exists($file_path, $src);
                    if ($data['has_webp']) {
                        $data['webp_url'] = $this->get_webp_url($src);
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Formatteer bestandsgrootte naar leesbaar formaat
     *
     * @param int $bytes Bestandsgrootte in bytes
     * @return string Geformatteerde grootte
     */
    private function format_file_size($bytes) {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        } elseif ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * Bepaal status van bestandsgrootte
     *
     * @param int $bytes Bestandsgrootte in bytes
     * @return string Status (good/info/warning/error)
     */
    private function get_file_size_status($bytes) {
        $kb = $bytes / 1024;

        if ($kb <= 150) {
            return 'good';      // Groen: ≤150KB
        } elseif ($kb <= 300) {
            return 'info';      // Blauw: 150-300KB
        } elseif ($kb <= 1024) {
            return 'warning';   // Oranje: 300KB-1MB
        }
        return 'error';         // Roze: >1MB
    }

    /**
     * Check of WebP versie bestaat
     *
     * @param string $file_path Pad naar origineel bestand
     * @param string $src Image URL
     * @return bool True als WebP bestaat
     */
    private function check_webp_exists($file_path, $src) {
        if (empty($file_path)) {
            return false;
        }

        // Als het bestand zelf al WebP is
        if (pathinfo($file_path, PATHINFO_EXTENSION) === 'webp') {
            return true;
        }

        // Check voor .webp versie naast het origineel
        $webp_path = preg_replace('/\.(jpe?g|png|gif)$/i', '.webp', $file_path);
        if (file_exists($webp_path)) {
            return true;
        }

        // Check voor .jpg.webp / .png.webp variant (sommige plugins)
        $webp_path_suffix = $file_path . '.webp';
        if (file_exists($webp_path_suffix)) {
            return true;
        }

        // Check in wp-content/cache/webp/ (voor caching plugins zoals WP Rocket, EWWW)
        $upload_dir = wp_upload_dir();
        $relative_path = str_replace($upload_dir['basedir'], '', $file_path);
        $cache_webp_path = WP_CONTENT_DIR . '/cache/webp' . $relative_path . '.webp';
        if (file_exists($cache_webp_path)) {
            return true;
        }

        return false;
    }

    /**
     * Haal WebP URL op
     *
     * @param string $src Originele image URL
     * @return string WebP URL of lege string
     */
    private function get_webp_url($src) {
        // Vervang extensie door .webp
        return preg_replace('/\.(jpe?g|png|gif)$/i', '.webp', $src);
    }

    /**
     * Extraheer afbeeldingen uit page builder shortcodes (Divi, WPBakery, etc.)
     * Dit moet worden aangeroepen VOORDAT shortcodes worden gestript
     *
     * @param string $content Ruwe content met shortcodes
     * @return array Afbeeldingen met src en alt
     */
    private function extract_page_builder_images($content) {
        $images = array();

        // PHP 8.1+ null-safe check
        if ($content === null || $content === '') {
            return $images;
        }
        $content = (string) $content;

        // Divi Builder: [et_pb_image src="..." alt="..."]
        // Let op: Divi shortcodes kunnen multiline zijn, dus gebruik [\s\S] in plaats van [^\]]
        // Matcht zowel self-closing [et_pb_image ...] als [et_pb_image ...][/et_pb_image]
        preg_match_all('/\[et_pb_image\s[^\]]*\]/si', $content, $divi_images);

        // Als geen matches met spatie, probeer ook zonder (voor compacte shortcodes)
        if (empty($divi_images[0])) {
            preg_match_all('/\[et_pb_image[^\]]+\]/si', $content, $divi_images);
        }

        foreach ($divi_images[0] as $shortcode) {
            $src = '';
            $alt = '';

            // Haal src op - ook met URL encoding en speciale karakters
            if (preg_match('/src=["\']([^"\']+)["\']/', $shortcode, $src_match)) {
                $src = $src_match[1];
            }

            // Haal alt op uit shortcode attribuut
            if (preg_match('/alt=["\']([^"\']*)["\']/', $shortcode, $alt_match)) {
                $alt = $alt_match[1];
            }

            // Als geen alt in shortcode, probeer de echte alt-tekst uit WordPress media library
            if (empty($alt) && !empty($src)) {
                $attachment_id = $this->get_attachment_id_from_url($src);
                if ($attachment_id) {
                    $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                }
            }

            if (!empty($src)) {
                $attachment_id = $this->get_attachment_id_from_url($src);
                $is_filename_alt = $this->is_filename_alt($alt);
                $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                $images[] = array_merge(array(
                    'src' => $src,
                    'alt' => $alt ?: '',
                    'is_filename_alt' => $is_filename_alt,
                    'source' => 'divi',
                    'has_lazy_loading' => false, // Page builders meestal geen native lazy loading
                    'render_width' => 0,
                    'render_height' => 0,
                    'attachment_id' => $attachment_id ?: 0,
                ), $image_data);
            }
        }

        // Divi Gallery: [et_pb_gallery gallery_ids="1,2,3"]
        preg_match_all('/\[et_pb_gallery[^\]]*gallery_ids=["\']([^"\']+)["\'][^\]]*\]/si', $content, $divi_galleries);
        foreach ($divi_galleries[1] as $gallery_ids) {
            $ids = explode(',', $gallery_ids);
            foreach ($ids as $id) {
                $id = intval(trim($id));
                if ($id > 0) {
                    $attachment = get_post($id);
                    if ($attachment && $attachment->post_type === 'attachment') {
                        $src = wp_get_attachment_url($id);
                        $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
                        if (!empty($src)) {
                            $image_data = $this->get_extended_image_data($src, $id, 0, 0);
                            $images[] = array_merge(array(
                                'src' => $src,
                                'alt' => $alt ?: '',
                                'is_filename_alt' => $this->is_filename_alt($alt),
                                'source' => 'divi_gallery',
                                'has_lazy_loading' => false,
                                'render_width' => 0,
                                'render_height' => 0,
                                'attachment_id' => $id,
                            ), $image_data);
                        }
                    }
                }
            }
        }

        // WPBakery/Visual Composer: [vc_single_image image="123" img_size="..."]
        preg_match_all('/\[vc_single_image[^\]]*image=["\'](\d+)["\'][^\]]*\]/si', $content, $vc_images);
        foreach ($vc_images[1] as $attachment_id) {
            $attachment_id = intval($attachment_id);
            if ($attachment_id > 0) {
                $src = wp_get_attachment_url($attachment_id);
                $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                if (!empty($src)) {
                    $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                    $images[] = array_merge(array(
                        'src' => $src,
                        'alt' => $alt ?: '',
                        'is_filename_alt' => $this->is_filename_alt($alt),
                        'source' => 'wpbakery',
                        'has_lazy_loading' => false,
                        'render_width' => 0,
                        'render_height' => 0,
                        'attachment_id' => $attachment_id,
                    ), $image_data);
                }
            }
        }

        // Beaver Builder: [fl_builder_insert_layout id="123"]
        // en background images in modules
        preg_match_all('/\[fl_[^\]]*(?:photo|image)[^\]]*\]/si', $content, $fl_images);
        foreach ($fl_images[0] as $shortcode) {
            if (preg_match('/id=["\'](\d+)["\']/', $shortcode, $id_match)) {
                $attachment_id = intval($id_match[1]);
                if ($attachment_id > 0) {
                    $src = wp_get_attachment_url($attachment_id);
                    $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                    if (!empty($src)) {
                        $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                        $images[] = array_merge(array(
                            'src' => $src,
                            'alt' => $alt ?: '',
                            'is_filename_alt' => $this->is_filename_alt($alt),
                            'source' => 'beaver_builder',
                            'has_lazy_loading' => false,
                            'render_width' => 0,
                            'render_height' => 0,
                            'attachment_id' => $attachment_id,
                        ), $image_data);
                    }
                }
            }
        }

        // Fusion Builder (Avada): [fusion_imageframe image_id="123"]
        preg_match_all('/\[fusion_imageframe[^\]]*image_id=["\'](\d+)["\'][^\]]*\]/si', $content, $fusion_images);
        foreach ($fusion_images[1] as $attachment_id) {
            $attachment_id = intval($attachment_id);
            if ($attachment_id > 0) {
                $src = wp_get_attachment_url($attachment_id);
                $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                if (!empty($src)) {
                    $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                    $images[] = array_merge(array(
                        'src' => $src,
                        'alt' => $alt ?: '',
                        'is_filename_alt' => $this->is_filename_alt($alt),
                        'source' => 'fusion',
                        'has_lazy_loading' => false,
                        'render_width' => 0,
                        'render_height' => 0,
                        'attachment_id' => $attachment_id,
                    ), $image_data);
                }
            }
        }

        // Gutenberg blocks: <!-- wp:image {"id":123} --> of wp:core/image
        // Extract image IDs from Gutenberg block comments
        preg_match_all('/<!-- wp:(?:core\/)?image\s*(\{[^}]*\})?[^>]*-->/si', $content, $gutenberg_images);
        foreach ($gutenberg_images[1] as $json_attrs) {
            if (!empty($json_attrs)) {
                $attrs = json_decode($json_attrs, true);
                if ($attrs && isset($attrs['id'])) {
                    $attachment_id = intval($attrs['id']);
                    if ($attachment_id > 0) {
                        $src = wp_get_attachment_url($attachment_id);
                        $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                        if (!empty($src)) {
                            $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                            $images[] = array_merge(array(
                                'src' => $src,
                                'alt' => $alt ?: '',
                                'is_filename_alt' => $this->is_filename_alt($alt),
                                'source' => 'gutenberg',
                                'has_lazy_loading' => true, // WordPress adds lazy loading by default
                                'render_width' => 0,
                                'render_height' => 0,
                                'attachment_id' => $attachment_id,
                            ), $image_data);
                        }
                    }
                }
            }
        }

        // Gutenberg gallery: <!-- wp:gallery {"ids":[1,2,3]} -->
        preg_match_all('/<!-- wp:(?:core\/)?gallery\s*(\{[^}]*\})?[^>]*-->/si', $content, $gutenberg_galleries);
        foreach ($gutenberg_galleries[1] as $json_attrs) {
            if (!empty($json_attrs)) {
                $attrs = json_decode($json_attrs, true);
                if ($attrs && isset($attrs['ids']) && is_array($attrs['ids'])) {
                    foreach ($attrs['ids'] as $attachment_id) {
                        $attachment_id = intval($attachment_id);
                        if ($attachment_id > 0) {
                            $src = wp_get_attachment_url($attachment_id);
                            $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                            if (!empty($src)) {
                                $image_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                                $images[] = array_merge(array(
                                    'src' => $src,
                                    'alt' => $alt ?: '',
                                    'is_filename_alt' => $this->is_filename_alt($alt),
                                    'source' => 'gutenberg_gallery',
                                    'has_lazy_loading' => true,
                                    'render_width' => 0,
                                    'render_height' => 0,
                                    'attachment_id' => $attachment_id,
                                ), $image_data);
                            }
                        }
                    }
                }
            }
        }

        // Elementor: data-id in widgets of image URLs in JSON data
        // Elementor stores image data in data-settings attributes
        preg_match_all('/data-settings=["\']([^"\']+)["\']/si', $content, $elementor_settings);
        foreach ($elementor_settings[1] as $settings_json) {
            // Decode HTML entities first
            $settings_json = html_entity_decode($settings_json, ENT_QUOTES, 'UTF-8');
            $settings = json_decode($settings_json, true);
            if ($settings) {
                // Check for image in various Elementor formats
                $image_data = null;
                if (isset($settings['image']['id'])) {
                    $image_data = $settings['image'];
                } elseif (isset($settings['background_image']['id'])) {
                    $image_data = $settings['background_image'];
                }

                if ($image_data && isset($image_data['id'])) {
                    $attachment_id = intval($image_data['id']);
                    if ($attachment_id > 0) {
                        $src = isset($image_data['url']) ? $image_data['url'] : wp_get_attachment_url($attachment_id);
                        $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                        if (!empty($src)) {
                            $ext_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                            $images[] = array_merge(array(
                                'src' => $src,
                                'alt' => $alt ?: '',
                                'is_filename_alt' => $this->is_filename_alt($alt),
                                'source' => 'elementor',
                                'has_lazy_loading' => false,
                                'render_width' => 0,
                                'render_height' => 0,
                                'attachment_id' => $attachment_id,
                            ), $ext_data);
                        }
                    }
                }
            }
        }

        // Elementor: Check for wp-image-{id} classes in content (backup method)
        preg_match_all('/class=["\'][^"\']*wp-image-(\d+)[^"\']*["\']/si', $content, $wp_image_classes);
        foreach ($wp_image_classes[1] as $attachment_id) {
            $attachment_id = intval($attachment_id);
            if ($attachment_id > 0) {
                $src = wp_get_attachment_url($attachment_id);
                if (!empty($src)) {
                    // Check if we already have this image (by normalized src)
                    $normalized_src = $this->normalize_image_src($src);
                    $already_exists = false;
                    foreach ($images as $existing) {
                        if ($this->normalize_image_src($existing['src']) === $normalized_src) {
                            $already_exists = true;
                            break;
                        }
                    }

                    if (!$already_exists) {
                        $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                        $ext_data = $this->get_extended_image_data($src, $attachment_id, 0, 0);
                        $images[] = array_merge(array(
                            'src' => $src,
                            'alt' => $alt ?: '',
                            'is_filename_alt' => $this->is_filename_alt($alt),
                            'source' => 'wp_image_class',
                            'has_lazy_loading' => false,
                            'render_width' => 0,
                            'render_height' => 0,
                            'attachment_id' => $attachment_id,
                        ), $ext_data);
                    }
                }
            }
        }

        return $images;
    }

    /**
     * Check of alt-tekst een bestandsnaam is
     *
     * @param string $alt Alt-tekst
     * @return bool True als het een bestandsnaam is
     */
    private function is_filename_alt($alt) {
        if (empty($alt)) {
            return false;
        }

        return preg_match('/^(IMG_|DSC_|image|foto|picture|screen)/i', $alt) ||
               preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $alt) ||
               preg_match('/^\d{4,}$/', $alt);
    }

    /**
     * Combineer page builder images met HTML images (vermijd duplicaten)
     *
     * The same image usually comes in twice: from the block (with its
     * attachment) and from the rendered HTML, where the src often does not
     * resolve to the attachment (-scaled, a size, another host). One entry per
     * image: matched on attachment ID (or the wp-image-{id} class of the tag),
     * else on image_src_key(). The first copy stays; a missing or file-name
     * alt, or a tag without lazy loading, the other copy shows is taken over
     * (the rendered tag is what readers get), so dropping a copy never hides a
     * problem.
     *
     * @param array $page_builder_images Images uit page builder shortcodes
     * @param array $html_images Images uit HTML <img> tags
     * @return array Gecombineerde unieke afbeeldingen
     */
    private function merge_images($page_builder_images, $html_images) {
        $merged = array();
        $by_id = array();
        $by_src = array();

        foreach (array($page_builder_images, $html_images) as $pass => $list) {
            foreach ($list as $img) {
                $class_id = isset($img['_class_id']) ? (int) $img['_class_id'] : 0;
                unset($img['_class_id']);
                $id = !empty($img['attachment_id']) ? (int) $img['attachment_id'] : $class_id;
                $key = $this->image_src_key($img['src']);

                $index = null;
                if ($id && isset($by_id[$id])) {
                    $index = $by_id[$id];
                } elseif (isset($by_src[$key])) {
                    $index = $by_src[$key];
                }

                if (null !== $index) {
                    if ($this->alt_problem_rank($img) > $this->alt_problem_rank($merged[$index])) {
                        $merged[$index]['alt'] = $img['alt'];
                        $merged[$index]['is_filename_alt'] = !empty($img['is_filename_alt']);
                    }
                    if (empty($img['has_lazy_loading'])) {
                        $merged[$index]['has_lazy_loading'] = false;
                    }
                    if ($id && !isset($by_id[$id])) {
                        $by_id[$id] = $index;
                    }
                    continue;
                }

                if (1 === $pass) {
                    $img['source'] = 'html';
                }
                $index = count($merged);
                $merged[] = $img;
                if ($id) {
                    $by_id[$id] = $index;
                }
                $by_src[$key] = $index;
            }
        }

        return $merged;
    }

    /**
     * How bad an image's alt is: 2 missing, 1 a file name, 0 fine.
     *
     * @param array $img Image entry
     * @return int
     */
    private function alt_problem_rank($img) {
        if ('' === trim((string) (isset($img['alt']) ? $img['alt'] : ''))) {
            return 2;
        }
        return !empty($img['is_filename_alt']) ? 1 : 0;
    }

    /**
     * Key to recognise one image under several URLs: the path without host,
     * query, size suffix (-300x200) or -scaled, lowercased.
     *
     * @param string $src Image URL
     * @return string
     */
    private function image_src_key($src) {
        $path = wp_parse_url((string) $src, PHP_URL_PATH);
        $path = is_string($path) && '' !== $path ? $path : strtok((string) $src, '?');
        $path = preg_replace('/(?:-scaled)?(?:-\d+x\d+)?(\.[a-z0-9]+)$/i', '$1', $path);
        return strtolower($path);
    }

    /**
     * Normaliseer image src voor vergelijking (verwijder size suffixes)
     *
     * @param string $src Image URL
     * @return string Genormaliseerde URL
     */
    private function normalize_image_src($src) {
        // Verwijder size suffixes zoals -150x150, -300x200, etc.
        $normalized = preg_replace('/-\d+x\d+(\.[a-z]+)$/i', '$1', $src);

        // Verwijder query strings
        $normalized = strtok($normalized, '?');

        return strtolower($normalized);
    }

    /**
     * Haal attachment ID op basis van URL
     *
     * @param string $url Image URL
     * @return int|false Attachment ID of false als niet gevonden
     */
    private function get_attachment_id_from_url($url) {
        global $wpdb;

        if (empty($url)) {
            return false;
        }

        // Probeer eerst de ingebouwde WordPress functie
        $attachment_id = attachment_url_to_postid($url);
        if ($attachment_id) {
            return $attachment_id;
        }

        // Als dat niet werkt, probeer zonder size suffix
        $url_without_size = preg_replace('/-\d+x\d+(\.[a-z]+)$/i', '$1', $url);
        if ($url_without_size !== $url) {
            $attachment_id = attachment_url_to_postid($url_without_size);
            if ($attachment_id) {
                return $attachment_id;
            }
        }

        // Laatste poging: zoek op bestandsnaam in database
        $filename = basename($url);
        $filename = preg_replace('/-\d+x\d+(\.[a-z]+)$/i', '$1', $filename);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on wp_postmeta (only the table identifier is interpolated; user value uses prepare() placeholder with esc_like); request-scoped admin read, caching not applicable
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file'
             AND meta_value LIKE %s
             LIMIT 1",
            '%' . $wpdb->esc_like($filename)
        ));

        return $attachment_id ? intval($attachment_id) : false;
    }

    /**
     * Extraheer links uit content
     *
     * @param string $content HTML content
     * @return array Links opgesplitst in internal en external
     */
    private function extract_links($content) {
        $internal = array();
        $external = array();

        // PHP 8.1+ null-safe check
        if ($content === null || $content === '') {
            return array('internal' => $internal, 'external' => $external);
        }
        $content = (string) $content;

        // Haal de site host op en normaliseer (verwijder www.)
        $site_url = home_url();
        $site_host = wp_parse_url($site_url, PHP_URL_HOST);
        $site_host_normalized = $this->normalize_host($site_host);

        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/si', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $url = $match[1];
            $anchor = wp_strip_all_tags($match[2]);

            // Skip lege URLs, anchors, javascript en mailto
            if (empty($url) || strpos($url, '#') === 0 || strpos($url, 'javascript:') === 0 || strpos($url, 'mailto:') === 0 || strpos($url, 'tel:') === 0) {
                continue;
            }

            // Check of het een spam-link is
            $is_spam = $this->is_spam_link($url);

            $link_data = array(
                'url' => $url,
                'anchor' => $anchor,
                'is_spam' => $is_spam,
            );

            // Bepaal of intern of extern
            $is_internal = $this->is_internal_link($url, $site_host_normalized, $site_url);

            if ($is_internal) {
                $internal[] = $link_data;
            } else {
                $external[] = $link_data;
            }
        }

        return array(
            'internal' => $internal,
            'external' => $external,
        );
    }

    /**
     * Check of een URL een interne link is
     *
     * @param string $url De URL om te checken
     * @param string $site_host_normalized Genormaliseerde site host
     * @param string $site_url Volledige site URL
     * @return bool True als interne link
     */
    private function is_internal_link($url, $site_host_normalized, $site_url) {
        // Relatieve URLs zijn altijd intern
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return true;
        }

        // Protocol-relatieve URLs (//example.com)
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        // URLs die beginnen met de site URL zijn intern
        if (strpos($url, $site_url) === 0) {
            return true;
        }

        // Parse de URL om de host te krijgen
        $link_host = wp_parse_url($url, PHP_URL_HOST);

        // Geen host = relatieve URL = intern
        if (empty($link_host)) {
            return true;
        }

        // Normaliseer de link host en vergelijk
        $link_host_normalized = $this->normalize_host($link_host);

        return $link_host_normalized === $site_host_normalized;
    }

    /**
     * Normaliseer een hostname voor vergelijking
     * Verwijdert www. prefix en converteert naar lowercase
     *
     * @param string $host Hostname
     * @return string Genormaliseerde hostname
     */
    private function normalize_host($host) {
        $host = strtolower($host);

        // Verwijder www. prefix
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }

        return $host;
    }

    /**
     * Check of een link spam-achtig is
     *
     * @param string $url URL om te checken
     * @return bool True als spam-achtig
     */
    private function is_spam_link($url) {
        $spam_patterns = array(
            'casino',
            'poker',
            'viagra',
            'cialis',
            'payday-loan',
            'cheap-',
            'buy-online',
            'free-money',
        );

        $url_lower = strtolower($url);
        foreach ($spam_patterns as $pattern) {
            if (strpos($url_lower, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extraheer alinea's uit content
     *
     * @param string $content HTML content
     * @return array Alinea's met woordaantal
     */
    private function extract_paragraphs($content) {
        $paragraphs = array();

        // Split op p-tags of dubbele newlines
        preg_match_all('/<p[^>]*>(.*?)<\/p>/si', $content, $matches);

        foreach ($matches[1] as $p) {
            $text = wp_strip_all_tags($p);
            $text = trim($text);
            if (!empty($text)) {
                $word_count = str_word_count($text);
                $paragraphs[] = array(
                    'text' => $text,
                    'word_count' => $word_count,
                );
            }
        }

        return $paragraphs;
    }

    /**
     * Extraheer zinnen uit tekst
     *
     * @param string $text Platte tekst
     * @return array Zinnen met woordaantal
     */
    private function extract_sentences($text) {
        $sentences = array();

        // Split op . ! ?
        $parts = preg_split('/[.!?]+/', $text);

        foreach ($parts as $sentence) {
            $sentence = trim($sentence);
            if (!empty($sentence)) {
                $word_count = str_word_count($sentence);
                $sentences[] = array(
                    'text' => $sentence,
                    'word_count' => $word_count,
                );
            }
        }

        return $sentences;
    }

    /**
     * Voer alle checks uit
     *
     * @return array Resultaten per check
     */
    private function run_all_checks() {
        $results = array();

        // Checks die alleen betekenis hebben met een focus-keyword. Zonder
        // keyword zijn ze niet van toepassing: ze tellen niet als verdiend en
        // niet als haalbaar, in plaats van "gratis" te slagen.
        $keyword_checks = array(
            'h1_has_keyword',
            'keyword_in_intro',
            'keyword_frequency',
            'keyword_density',
            'keyword_in_h2',
            'keyword_variants',
            'alt_has_keyword',
            'secondary_keywords',
        );
        $has_keyword = ($this->focus_keyword !== '');
        $secondary = $this->get_secondary_keywords();

        foreach ($this->rules as $category_id => $category) {
            foreach ($category['checks'] as $check_id => $check) {
                $applies = $has_keyword || !in_array($check_id, $keyword_checks, true);
                $ratio = null;
                if ('secondary_keywords' === $check_id && empty($secondary)) {
                    $applies = false;            // none set: the check does not count
                }

                $method = 'check_' . $check_id;
                if (!$applies) {
                    $passed = false; // niet uitgevoerd; telt nergens in mee
                } elseif ('secondary_keywords' === $check_id) {
                    // Partial credit: the share of the secondary keywords that
                    // the text uses. Passed only when it uses all of them.
                    $ratio = $this->secondary_keywords_ratio($secondary);
                    $passed = $ratio >= 1;
                } elseif (method_exists($this, $method)) {
                    $passed = $this->$method();
                } else {
                    $passed = true; // Standaard pass als methode niet bestaat
                }

                $results[$check_id] = array(
                    'category' => $category_id,
                    'label' => $check['label'],
                    'weight' => $check['weight'],
                    'critical' => $check['critical'],
                    'applies' => $applies,
                    'passed' => $passed,
                    'status' => !$applies ? 'na' : ($passed ? 'success' : ($check['critical'] ? 'error' : 'warning')),
                );
                if (null !== $ratio) {
                    $results[$check_id]['ratio'] = $ratio;
                }
            }
        }

        return $this->fold_missing_checks($results);
    }

    /**
     * Checks that look only at something the page lacks measure nothing: with
     * no image, "all images have alt text" passed by default. Since 1.3.13
     * such a check no longer counts as passed. It is marked not applicable and
     * its weight moves to the check that asks for the missing element, so the
     * missing image or subheading costs what all those checks were worth
     * together, and adding it lets them be measured again.
     *
     * @since 1.3.13
     * @param array $results run_all_checks() results.
     * @return array
     */
    private function fold_missing_checks(array $results) {
        $has_h1 = false;
        $has_sub = false;
        foreach ($this->content_data['headings'] as $h) {
            if (1 === (int) $h['level']) {
                $has_h1 = true;
            } else {
                $has_sub = true;
            }
        }

        $groups = array();
        if (empty($this->content_data['images'])) {
            $groups['has_images'] = array('no_images', array(
                'all_have_alt', 'alt_has_keyword', 'no_filename_alts', 'images_optimized_size',
                'images_have_webp', 'images_not_oversized', 'images_have_lazy_loading',
            ));
        }
        if (!$has_h1) {
            $groups['h1_exists'] = array('no_h1', array('h1_length'));
        }
        if (!$has_sub) {
            $deps = array('heading_hierarchy', 'no_duplicate_headings', 'headings_have_content');
            if (!$has_h1) {
                $deps[] = 'no_single_word_headings';  // no heading at all to look at
            }
            $groups['h2_exists'] = array('no_subheadings', $deps);
        }

        foreach ($groups as $gate => $group) {
            if (empty($results[$gate]['applies']) || $results[$gate]['passed']) {
                continue;
            }
            foreach ($group[1] as $check_id) {
                if (empty($results[$check_id]['applies'])) {
                    continue;
                }
                $results[$gate]['weight'] += $results[$check_id]['weight'];
                $results[$check_id]['applies'] = false;
                $results[$check_id]['passed'] = false;
                $results[$check_id]['status'] = 'na';
                $results[$check_id]['na_reason'] = $group[0];
            }
        }

        return $results;
    }

    /**
     * The secondary keywords of the analyzed post, when the author switched
     * them on. Empty for loose HTML (post ID 0).
     *
     * @since 1.3.13
     * @return string[]
     */
    private function get_secondary_keywords() {
        if (!$this->post_id || !class_exists('TamRank_Keywords')
            || '1' !== get_post_meta($this->post_id, '_tamrank_secondary_keywords_enabled', true)) {
            return array();
        }
        $keywords = TamRank_Keywords::get_keywords($this->post_id);
        $out = array();
        foreach ((array) $keywords['secondary'] as $keyword) {
            $keyword = strtolower(trim((string) $keyword));
            if ('' !== $keyword) {
                $out[] = $keyword;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Share of the secondary keywords found in the text, 0 to 1. Same match as
     * the focus keyword (whole words, case and accents ignored).
     *
     * @since 1.3.13
     * @param string[] $keywords get_secondary_keywords() output.
     * @return float
     */
    private function secondary_keywords_ratio(array $keywords) {
        if (empty($keywords)) {
            return 0.0;
        }
        return $this->count_secondary_found($keywords) / count($keywords);
    }

    /**
     * Number of secondary keywords the text uses.
     *
     * @since 1.3.13
     * @param string[] $keywords Keywords.
     * @return int
     */
    private function count_secondary_found(array $keywords) {
        $found = 0;
        foreach ($keywords as $keyword) {
            if (TamRank_Meta_Calculator::keyword_exists($this->content_data['text_content'], $keyword)) {
                $found++;
            }
        }
        return $found;
    }

    // ========================================
    // CHECK METHODES - Koppen & Structuur
    // ========================================

    private function check_h1_exists() {
        $h1_count = 0;
        foreach ($this->content_data['headings'] as $h) {
            if ($h['level'] === 1) {
                $h1_count++;
            }
        }
        return $h1_count === 1;
    }

    private function check_h1_has_keyword() {
        if (empty($this->focus_keyword)) {
            return true; // Skip als geen zoekwoord
        }

        foreach ($this->content_data['headings'] as $h) {
            if ($h['level'] === 1) {
                if (TamRank_Meta_Calculator::keyword_exists($h['text'], $this->focus_keyword)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function check_h1_length() {
        foreach ($this->content_data['headings'] as $h) {
            if ($h['level'] === 1) {
                return mb_strlen($h['text']) <= 70;
            }
        }
        return true; // Geen H1 = check niet van toepassing
    }

    private function check_h2_exists() {
        foreach ($this->content_data['headings'] as $h) {
            if ($h['level'] === 2) {
                return true;
            }
        }
        return false;
    }

    private function check_heading_hierarchy() {
        $previous_level = 0;
        foreach ($this->content_data['headings'] as $h) {
            // Check dat we niet meer dan 1 niveau omhoog springen
            if ($previous_level > 0 && $h['level'] > $previous_level + 1) {
                return false;
            }
            $previous_level = $h['level'];
        }
        return true;
    }

    private function check_no_duplicate_headings() {
        $texts = array();
        foreach ($this->content_data['headings'] as $h) {
            $text = strtolower(trim($h['text']));
            if (in_array($text, $texts)) {
                return false;
            }
            $texts[] = $text;
        }
        return true;
    }

    private function check_headings_have_content() {
        // Vereenvoudigde check: we kunnen dit niet perfect doen zonder DOM parsing
        // We gaan ervan uit dat dit OK is als er headings zijn
        return true;
    }

    private function check_no_single_word_headings() {
        foreach ($this->content_data['headings'] as $h) {
            $words = str_word_count($h['text']);
            if ($words <= 1 && !empty(trim($h['text']))) {
                return false;
            }
        }
        return true;
    }

    // ========================================
    // CHECK METHODES - Zoekwoordgebruik
    // ========================================

    private function check_keyword_in_intro() {
        if (empty($this->focus_keyword)) {
            return true;
        }
        return TamRank_Meta_Calculator::keyword_exists($this->content_data['intro_text'], $this->focus_keyword);
    }

    private function check_keyword_frequency() {
        if (empty($this->focus_keyword)) {
            return true;
        }

        $count = TamRank_Meta_Calculator::keyword_count($this->content_data['text_content'], $this->focus_keyword);

        return $count >= 2;
    }

    private function check_keyword_density() {
        if (empty($this->focus_keyword) || $this->content_data['word_count'] === 0) {
            return true;
        }

        $keyword_count = TamRank_Meta_Calculator::keyword_count($this->content_data['text_content'], $this->focus_keyword);

        // Bereken dichtheid (zoekwoord / totaal woorden * 100)
        $keyword_words = str_word_count($this->focus_keyword);
        $density = ($keyword_count * $keyword_words / $this->content_data['word_count']) * 100;

        // Ideaal is 1-2%
        return $density >= 0.5 && $density <= 3;
    }

    private function check_keyword_in_h2() {
        if (empty($this->focus_keyword)) {
            return true;
        }

        foreach ($this->content_data['headings'] as $h) {
            if ($h['level'] === 2) {
                if (TamRank_Meta_Calculator::keyword_exists($h['text'], $this->focus_keyword)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function check_keyword_variants() {
        if (empty($this->focus_keyword)) {
            return true;
        }

        // Zoek naar varianten (meervoud, synoniemen, gerelateerde woorden)
        // Vereenvoudigd: check of de woorden uit het zoekwoord ook los voorkomen
        $keyword_words = explode(' ', $this->focus_keyword);
        $text_lower = strtolower($this->content_data['text_content']);

        $found_variants = 0;
        foreach ($keyword_words as $word) {
            if (strlen($word) > 3) {
                // Check voor varianten met -en, -s, -ing etc.
                $variants = array(
                    $word . 'en',
                    $word . 's',
                    $word . 'ing',
                    preg_replace('/en$/', '', $word),
                    preg_replace('/s$/', '', $word),
                );

                foreach ($variants as $variant) {
                    if ($variant !== $word && TamRank_Meta_Calculator::keyword_exists($text_lower, $variant)) {
                        $found_variants++;
                    }
                }
            }
        }

        return $found_variants > 0;
    }

    // ========================================
    // CHECK METHODES - Leesbaarheid
    // ========================================

    private function check_intro_is_summary() {
        // Check of intro duidelijke samenvatting is
        // Vereenvoudigd: check lengte en aanwezigheid van relevante woorden
        $intro_word_count = str_word_count($this->content_data['intro_snippet']);
        return $intro_word_count >= 30;
    }

    private function check_intro_length() {
        $intro_word_count = str_word_count($this->content_data['intro_snippet']);
        return $intro_word_count >= 50;
    }

    private function check_no_generic_intro() {
        $generic_phrases = array(
            'welkom op',
            'welkom bij',
            'in dit artikel',
            'in deze blog',
            'we gaan het hebben over',
            'vandaag bespreken we',
        );

        $intro_lower = strtolower($this->content_data['intro_text']);

        foreach ($generic_phrases as $phrase) {
            if (strpos($intro_lower, $phrase) !== false) {
                return false;
            }
        }

        return true;
    }

    private function check_paragraph_length() {
        foreach ($this->content_data['paragraphs'] as $p) {
            if ($p['word_count'] > 150) {
                return false;
            }
        }
        return true;
    }

    private function check_sentence_length() {
        if (empty($this->content_data['sentences'])) {
            return true;
        }

        $total_words = 0;
        $sentence_count = count($this->content_data['sentences']);

        foreach ($this->content_data['sentences'] as $s) {
            $total_words += $s['word_count'];
        }

        $avg_length = $sentence_count > 0 ? $total_words / $sentence_count : 0;

        // Gemiddelde zinslengte onder 25 woorden is goed
        return $avg_length <= 25;
    }

    // ========================================
    // CHECK METHODES - Afbeeldingen
    // ========================================

    private function check_has_images() {
        return count($this->content_data['images']) > 0;
    }

    private function check_all_have_alt() {
        if (empty($this->content_data['images'])) {
            return true;
        }

        foreach ($this->content_data['images'] as $img) {
            if (empty($img['alt'])) {
                return false;
            }
        }
        return true;
    }

    private function check_alt_has_keyword() {
        if (empty($this->focus_keyword) || empty($this->content_data['images'])) {
            return true;
        }

        foreach ($this->content_data['images'] as $img) {
            if (!empty($img['alt']) && TamRank_Meta_Calculator::keyword_exists($img['alt'], $this->focus_keyword)) {
                return true;
            }
        }
        return false;
    }

    private function check_no_filename_alts() {
        foreach ($this->content_data['images'] as $img) {
            // Gewapend zoals class-tamrank-content-tab.php:685 het al deed: dit
            // was de enige consument die de sleutel ongewapend las, en de
            // entries komen uit een handvol producenten plus een filterbare
            // array. De producentkant is los hiervan compleet gemaakt.
            if (!empty($img['is_filename_alt'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check of alle afbeeldingen geoptimaliseerd zijn (<300KB)
     * Pass als minstens 80% van de afbeeldingen <300KB is
     */
    private function check_images_optimized_size() {
        if (empty($this->content_data['images'])) {
            return true;
        }

        $optimized_count = 0;
        $total_with_size = 0;

        foreach ($this->content_data['images'] as $img) {
            if (!empty($img['file_size']) && $img['file_size'] > 0) {
                $total_with_size++;
                $kb = $img['file_size'] / 1024;
                if ($kb <= 300) {
                    $optimized_count++;
                }
            }
        }

        // Als we geen file sizes hebben, geef benefit of the doubt
        if ($total_with_size === 0) {
            return true;
        }

        // Pass als minstens 80% geoptimaliseerd is
        return ($optimized_count / $total_with_size) >= 0.8;
    }

    /**
     * Check of WebP versies beschikbaar zijn
     * Pass als minstens 50% van de non-WebP afbeeldingen een WebP variant heeft
     */
    private function check_images_have_webp() {
        if (empty($this->content_data['images'])) {
            return true;
        }

        $webp_available = 0;
        $non_webp_images = 0;

        foreach ($this->content_data['images'] as $img) {
            $format = $img['format'] ?? '';

            // Skip als het al een WebP afbeelding is
            if ($format === 'webp') {
                $webp_available++;
                continue;
            }

            // Tel non-WebP images
            if (in_array($format, array('jpg', 'jpeg', 'png', 'gif'))) {
                $non_webp_images++;
                if (!empty($img['has_webp'])) {
                    $webp_available++;
                }
            }
        }

        // Als alle images al WebP zijn, pass
        $total_applicable = $non_webp_images + $webp_available;
        if ($total_applicable === 0) {
            return true;
        }

        // Pass als minstens 50% WebP beschikbaar heeft
        return ($webp_available / count($this->content_data['images'])) >= 0.5;
    }

    /**
     * Check of afbeeldingen niet groter zijn dan nodig (2× render size)
     */
    private function check_images_not_oversized() {
        if (empty($this->content_data['images'])) {
            return true;
        }

        $oversized_count = 0;
        $images_with_data = 0;

        foreach ($this->content_data['images'] as $img) {
            // Alleen controleren als we render width EN original width hebben
            if (!empty($img['render_width']) && !empty($img['original_width'])) {
                $images_with_data++;
                if (!empty($img['is_oversized'])) {
                    $oversized_count++;
                }
            }
        }

        // Als we geen data hebben om te controleren, geef benefit of the doubt
        if ($images_with_data === 0) {
            return true;
        }

        // Pass als minder dan 30% oversized is
        return ($oversized_count / $images_with_data) < 0.3;
    }

    /**
     * Check of lazy loading is ingeschakeld
     * Pass als minstens 70% van de afbeeldingen lazy loading heeft
     */
    private function check_images_have_lazy_loading() {
        if (empty($this->content_data['images'])) {
            return true;
        }

        // WordPress 5.5+ voegt automatisch lazy loading toe, dus vaak zijn alle images lazy loaded
        $lazy_count = 0;

        foreach ($this->content_data['images'] as $img) {
            if (!empty($img['has_lazy_loading'])) {
                $lazy_count++;
            }
        }

        // Pass als minstens 70% lazy loading heeft
        return ($lazy_count / count($this->content_data['images'])) >= 0.7;
    }

    // ========================================
    // CHECK METHODES - Links
    // ========================================

    private function check_has_internal_links() {
        return count($this->content_data['internal_links']) > 0;
    }

    private function check_no_broken_links() {
        // Dit vereist HTTP requests en is te zwaar voor real-time
        // We retourneren standaard true
        return true;
    }

    private function check_no_spam_links() {
        foreach ($this->content_data['external_links'] as $link) {
            if ($link['is_spam']) {
                return false;
            }
        }
        return true;
    }

    // ========================================
    // CHECK METHODES - Contentlengte
    // ========================================

    private function check_min_word_count() {
        return $this->content_data['word_count'] >= 300;
    }

    private function check_ideal_length() {
        // Ideale lengte afhankelijk van type (blog: 1000-2000, pagina: 500-1500)
        // Vereenvoudigd: minstens 500 woorden is goed
        return $this->content_data['word_count'] >= 500;
    }

    // ========================================
    // CHECK METHODES - Technische kwaliteit
    // ========================================

    private function check_no_duplicate_content() {
        // Check voor dubbele alinea's
        $texts = array();
        foreach ($this->content_data['paragraphs'] as $p) {
            $normalized = strtolower(trim($p['text']));
            if (strlen($normalized) > 50) {
                if (in_array($normalized, $texts)) {
                    return false;
                }
                $texts[] = $normalized;
            }
        }
        return true;
    }

    private function check_no_text_walls() {
        foreach ($this->content_data['paragraphs'] as $p) {
            if ($p['word_count'] > 200) {
                return false;
            }
        }
        return true;
    }

    private function check_no_caps_headings() {
        foreach ($this->content_data['headings'] as $h) {
            // Check of de hele kop in hoofdletters is
            if (mb_strlen($h['text']) > 3 && $h['text'] === mb_strtoupper($h['text'])) {
                return false;
            }
        }
        return true;
    }

    // ========================================
    // SCORE BEREKENING
    // ========================================

    /**
     * Bereken totaalscore
     *
     * @param array $results Check resultaten
     * @return int Score 0-100
     */
    private function calculate_score($results) {
        // Weighted average per category, renormalised over the categories that
        // actually apply. Within a category the sub-check weights only set the
        // RELATIVE importance of each check; the category's own label weight
        // (Headings 25, Keywords 25, Readability 15, Images 10, Links 20,
        // Length 5 = 100) sets how much that category contributes to the total.
        // This keeps the category weights the single source of truth for the
        // 100-point score and removes the flat-sum drift where raw sub-check
        // weights let a category contribute more or less than its label (Images
        // counted as 20, Links as 5) and capped the max at 95.
        //
        // N/A checks (run_all_checks marks the keyword checks 'applies' => false
        // when there is no focus keyword) drop out of BOTH the earned and the
        // possible total. When that empties a whole category, its label weight is
        // removed from weight_sum too, so the score renormalises over the
        // remaining categories: the ceiling stays 100 instead of silently sinking
        // to 75 (a keyword-less page is scored on what is measurable, not
        // double-punished).
        $weighted   = 0;
        $weight_sum = 0;

        foreach ($this->rules as $category_id => $category) {
            $earned   = 0;
            $possible = 0;

            foreach ($category['checks'] as $check_id => $check) {
                $r = $results[$check_id] ?? null;
                if (!$r || (isset($r['applies']) && !$r['applies'])) {
                    continue;                       // N/A: uit teller en noemer
                }
                $possible += $r['weight'];
                if (isset($r['ratio'])) {
                    $earned += $r['weight'] * $r['ratio'];   // partial credit
                } elseif ($r['passed']) {
                    $earned += $r['weight'];
                }
            }

            if ($possible === 0) {
                continue;                           // hele categorie N/A => ook het
            }                                       // label-gewicht uit de normalisatie

            $weighted   += ($earned / $possible) * $category['weight'];
            $weight_sum += $category['weight'];
        }

        return $weight_sum > 0 ? (int) round(($weighted / $weight_sum) * 100) : 0;
    }

    /**
     * Verzamel top issues (kritieke + hoge impact)
     *
     * @param array $results Check resultaten
     * @return array Top issues
     */
    private function get_top_issues($results) {
        $issues = array();
        $default_labels = array(
            'h1_exists' => 'Exactly one H1 present',
            'has_internal_links' => 'At least one internal link',
            'min_word_count' => 'At least 300 words'
        );

        foreach ($results as $check_id => $check) {
            if (isset($check['applies']) && !$check['applies']) {
                continue; // N/A-checks zijn geen actiepunten
            }
            if (!$check['passed']) {
                $issues[] = array(
                    'id' => $check_id,
                    'title' => tamrank__('issue_' . $check_id, isset($default_labels[$check_id]) ? $default_labels[$check_id] : $check['label']),
                    'description' => $this->get_issue_description($check_id),
                    'tip' => $this->get_issue_tip($check_id),
                    'type' => $check['critical'] ? 'error' : 'warning',
                    'weight' => $check['weight'],
                    'points' => $check['weight'], // Potentiële punten winst
                );
            }
        }

        if ($this->focus_keyword === '') {
            $issues[] = array(
                'id'          => 'no_focus_keyword',
                'title'       => tamrank__('issue_no_focus_keyword', 'No focus keyword set'),
                'description' => __( 'Set a focus keyword to unlock the 7 keyword checks', 'tam-rank' ),
                'tip'         => __( 'Choose the search term this page should rank for and set it in the TamRank meta box. The keyword checks then count toward your score.', 'tam-rank' ),
                'type'        => 'warning',
                'weight'      => 25, // sorteert bovenaan de warnings; label-gewicht keywords-categorie
                'points'      => 25,
            );
        }

        // Sorteer op kritiek en gewicht
        usort($issues, function($a, $b) {
            if ($a['type'] === 'error' && $b['type'] !== 'error') return -1;
            if ($a['type'] !== 'error' && $b['type'] === 'error') return 1;
            return $b['weight'] - $a['weight'];
        });

        return array_slice($issues, 0, 5);
    }

    /**
     * Geef beschrijving voor issue
     *
     * @param string $check_id Check ID
     * @return string Beschrijving
     */
    private function get_issue_description($check_id) {
        $descriptions = array(
            'h1_exists' => __( 'Add exactly one H1 heading to your page', 'tam-rank' ),
            'h1_has_keyword' => __( 'Add your focus keyword to the H1', 'tam-rank' ),
            'h1_length' => __( 'Shorten your H1 to max 70 characters', 'tam-rank' ),
            'h2_exists' => __( 'Add at least one H2 subheading', 'tam-rank' ),
            'heading_hierarchy' => __( 'Ensure logical heading structure (H1 > H2 > H3)', 'tam-rank' ),
            'no_duplicate_headings' => __( 'Use unique text for each heading', 'tam-rank' ),
            'headings_have_content' => __( 'Add content below all headings', 'tam-rank' ),
            'no_single_word_headings' => __( 'Make headings more descriptive (more than one word)', 'tam-rank' ),
            'keyword_in_intro' => __( 'Use your keyword in the first 150 words', 'tam-rank' ),
            'keyword_frequency' => __( 'Use your keyword at least 2 times in the text', 'tam-rank' ),
            'keyword_density' => __( 'Optimize your keyword density (1-2%)', 'tam-rank' ),
            'keyword_in_h2' => __( 'Add your keyword to at least one H2', 'tam-rank' ),
            'keyword_variants' => __( 'Use variations of your keyword', 'tam-rank' ),
            'secondary_keywords' => __( 'Use each secondary keyword in your text', 'tam-rank' ),
            'intro_is_summary' => __( 'Write a clear summary in your intro', 'tam-rank' ),
            'intro_length' => __( 'Make your intro at least 50 words', 'tam-rank' ),
            'no_generic_intro' => __( 'Avoid generic intro text like "Welcome to..."', 'tam-rank' ),
            'paragraph_length' => __( 'Shorten long paragraphs (max 150 words)', 'tam-rank' ),
            'sentence_length' => __( 'Use shorter sentences for better readability', 'tam-rank' ),
            'has_images' => __( 'Add at least one image', 'tam-rank' ),
            'all_have_alt' => __( 'Add alt text to all images', 'tam-rank' ),
            'alt_has_keyword' => __( 'Use your keyword in at least one alt text', 'tam-rank' ),
            'no_filename_alts' => __( 'Replace filenames in alt text with descriptive text', 'tam-rank' ),
            'images_optimized_size' => __( 'Optimize large images (ideally <300KB)', 'tam-rank' ),
            'images_have_webp' => __( 'Make WebP versions available for faster loading', 'tam-rank' ),
            'images_not_oversized' => __( 'Use images at the right scale (not larger than 2× display size)', 'tam-rank' ),
            'images_have_lazy_loading' => __( 'Enable lazy loading for images', 'tam-rank' ),
            'has_internal_links' => __( 'Add at least one internal link', 'tam-rank' ),
            'no_broken_links' => __( 'Fix or remove broken links', 'tam-rank' ),
            'no_spam_links' => __( 'Remove suspicious external links', 'tam-rank' ),
            'min_word_count' => __( 'Write at least 300 words', 'tam-rank' ),
            'ideal_length' => __( 'Write more content for better ranking', 'tam-rank' ),
            'no_duplicate_content' => __( 'Remove duplicate paragraphs or sentences', 'tam-rank' ),
            'no_text_walls' => __( 'Break up long text blocks with whitespace', 'tam-rank' ),
            'no_caps_headings' => __( 'Avoid headings in all caps', 'tam-rank' ),
        );

        $default = isset($descriptions[$check_id]) ? $descriptions[$check_id] : __( 'Improve this point for a higher score', 'tam-rank' );
        return $default;
    }

    /**
     * Geef concrete tip voor issue
     *
     * @param string $check_id Check ID
     * @return string Concrete tip
     */
    private function get_issue_tip($check_id) {
        $tips = array(
            'h1_exists' => __( 'Go to your page title and make sure it is formatted as H1. In Gutenberg: select the text block and choose "Heading" > "H1" in the toolbar. For multiple H1s: change the extra H1s to H2.', 'tam-rank' ),
            'h1_has_keyword' => __( 'Open your H1 heading and include your focus keyword. Example: if your keyword is "website design", use "Professional website design in your city".', 'tam-rank' ),
            'h1_length' => __( 'Keep your H1 short and powerful. Google shows max 60-70 characters. Move extra information to a subheading or intro text.', 'tam-rank' ),
            'h2_exists' => __( 'Divide your content into sections with H2 headings. Think of: "Why [topic]?", "How does it work?", "Benefits", "FAQ".', 'tam-rank' ),
            'heading_hierarchy' => __( 'Use headings in the correct order: H1 → H2 → H3. Never skip from H1 to H3. Each level is a "subchapter" of the level above.', 'tam-rank' ),
            'no_duplicate_headings' => __( 'Give each heading unique, descriptive text. Instead of "More information" twice, use specific titles like "More about our services" and "Contact us".', 'tam-rank' ),
            'headings_have_content' => __( 'Add at least one paragraph of text below each heading. A heading without content below it is confusing for readers and search engines.', 'tam-rank' ),
            'no_single_word_headings' => __( 'Make your headings descriptive and specific. Instead of "Services" use "Our SEO services for small businesses".', 'tam-rank' ),
            'keyword_in_intro' => __( 'Include your focus keyword naturally in your first paragraph. This helps Google understand what your page is about.', 'tam-rank' ),
            'keyword_frequency' => __( 'Use your keyword spread throughout the text. Too few = Google doesn\'t understand the topic. Too many = spam. Aim for 2-5 times per 1000 words.', 'tam-rank' ),
            'keyword_density' => __( 'Your keyword density is not optimal. Ideal is 1-2%. Count your keyword and divide by total words × 100. Adjust if needed.', 'tam-rank' ),
            'keyword_in_h2' => __( 'Include your focus keyword (or a variant) in at least one H2 heading. This confirms to Google that the entire page is relevant for the keyword.', 'tam-rank' ),
            'keyword_variants' => __( 'Use synonyms and related terms. For "website design" also use: "web development", "professional website", "online presence".', 'tam-rank' ),
            'secondary_keywords' => __( 'You set secondary keywords for this page. Work each one into the text where it fits naturally, or remove the ones the page is not about.', 'tam-rank' ),
            'intro_is_summary' => __( 'Start your page with a powerful summary (50-100 words) that immediately clarifies what the reader can expect. Answer: What? For whom? Why?', 'tam-rank' ),
            'intro_length' => __( 'Expand your introduction to at least 50 words. A good intro draws the reader further into the page and provides context for your content.', 'tam-rank' ),
            'no_generic_intro' => __( 'Replace generic text like "Welcome to our website" with specific, valuable information. Start immediately with what the reader wants to know.', 'tam-rank' ),
            'paragraph_length' => __( 'Break long paragraphs into pieces of 3-4 sentences (max 150 words). Use line breaks and whitespace. This greatly improves readability.', 'tam-rank' ),
            'sentence_length' => __( 'Keep sentences under 20 words. Mix short and longer sentences for a pleasant reading rhythm. Read your text aloud: where do you breathe? That\'s where a period goes.', 'tam-rank' ),
            'has_images' => __( 'Add at least 1 relevant image per 300-500 words. Use screenshots, infographics, product photos or stock photos that support your content.', 'tam-rank' ),
            'all_have_alt' => __( 'Click on each image and fill in the "Alt text" field. Describe what is shown: "Team of web designers at work" instead of "team-photo-1".', 'tam-rank' ),
            'alt_has_keyword' => __( 'Include your focus keyword in the alt text of at least one relevant image. Only do this if it naturally fits what the image shows.', 'tam-rank' ),
            'no_filename_alts' => __( 'Replace filename alt texts (IMG_1234.jpg, photo-2.png) with descriptive text. This also helps visually impaired visitors using screen readers.', 'tam-rank' ),
            'images_optimized_size' => __( 'Compress large images with tools like TinyPNG, ShortPixel or the Squoosh webapp. Aim for max 150KB for normal images and 300KB for hero images. Consider a WordPress plugin like Imagify or EWWW Image Optimizer for automatic compression.', 'tam-rank' ),
            'images_have_webp' => __( 'WebP images are up to 30% smaller than JPEG/PNG with the same quality. Install a plugin like WebP Express, Imagify or ShortPixel to automatically generate WebP versions. Modern browsers will then load the smaller WebP version.', 'tam-rank' ),
            'images_not_oversized' => __( 'Don\'t upload images larger than 2× the display size. An image displayed at 400px wide doesn\'t need to be larger than 800px. Scale images down before upload or let WordPress do this automatically with proper image sizes.', 'tam-rank' ),
            'images_have_lazy_loading' => __( 'WordPress 5.5+ automatically adds loading="lazy" to images. Check that your theme doesn\'t disable this. Lazy loading ensures images only load when they come into view, improving initial load time.', 'tam-rank' ),
            'has_internal_links' => __( 'Link to at least 1 other relevant page on your own website. This helps visitors navigate and strengthens your SEO. Use descriptive anchor text.', 'tam-rank' ),
            'no_broken_links' => __( 'Check if all links still work. Fix 404 errors by updating or removing the link. Broken links harm your SEO and user experience.', 'tam-rank' ),
            'no_spam_links' => __( 'Remove links to suspicious websites. External links should point to trustworthy sources. Add rel="nofollow" to sponsored links.', 'tam-rank' ),
            'min_word_count' => __( 'Write at least 300 words for this page. Short pages rarely rank well. Add valuable information that helps your target audience.', 'tam-rank' ),
            'ideal_length' => __( 'For good rankings, 1000+ words is ideal for informational pages. Add sections: explanation, examples, tips, FAQ, or comparisons.', 'tam-rank' ),
            'no_duplicate_content' => __( 'Remove repeated text blocks. Each paragraph should add unique value. Copy-paste from other pages harms your SEO.', 'tam-rank' ),
            'no_text_walls' => __( 'Use paragraphs of 3-4 sentences, bullet points, subheadings and images to break up your text. Nobody reads a wall of text.', 'tam-rank' ),
            'no_caps_headings' => __( 'Write headings in normal spelling (only first letter capitalized). ALL CAPS looks like shouting and is harder to read.', 'tam-rank' ),
        );

        $default = isset($tips[$check_id]) ? $tips[$check_id] : __( 'Adjust this point to improve your content and achieve a higher score.', 'tam-rank' );
        return $default;
    }

    /**
     * Bouw categorieën op voor UI
     *
     * @param array $results Check resultaten
     * @return array Categorieën met checks
     */
    private function build_categories($results) {
        $categories = array();

        foreach ($this->rules as $category_id => $category) {
            $checks = array();
            $passed = 0;
            $total = 0;

            foreach ($category['checks'] as $check_id => $check_config) {
                if (isset($results[$check_id])) {
                    $result = $results[$check_id];
                    $checks[] = array(
                        'id' => $check_id,
                        'label' => $result['label'],
                        'status' => $result['status'],
                    );
                    if ($result['status'] === 'na') {
                        continue; // grijs tonen, niet in passed/total
                    }
                    $total++;
                    if ($result['passed']) {
                        $passed++;
                    }
                }
            }

            $categories[$category_id] = array(
                'title' => $category['title'],
                'icon' => $category['icon'],
                'checks' => $checks,
                'passed' => $passed,
                'total' => $total,
            );
        }

        return $categories;
    }

    /**
     * Bereken statistieken
     *
     * @param array $results Check resultaten
     * @return array Statistieken
     */
    private function calculate_stats($results) {
        $passed = 0;
        $warnings = 0;
        $errors = 0;
        $not_applicable = 0;

        foreach ($results as $check) {
            if (isset($check['applies']) && !$check['applies']) {
                $not_applicable++;
            } elseif ($check['passed']) {
                $passed++;
            } elseif ($check['status'] === 'error') {
                $errors++;
            } else {
                $warnings++;
            }
        }

        return array(
            'passed' => $passed,
            'warnings' => $warnings,
            'errors' => $errors,
            'total' => count($results) - $not_applicable,
            'not_applicable' => $not_applicable,
        );
    }

    /**
     * Figures for the Content tab: what the checks looked at.
     *
     * Only reads content_data, with the same helpers and thresholds the checks
     * use, so a value shown next to a check is the value that check saw. Text
     * excerpts are capped; the tab escapes everything it shows.
     *
     * @return array
     */
    private function build_measurements() {
        $d = $this->content_data;
        $kw = $this->focus_keyword;
        $excerpt = function ($text, $words = 28) {
            $parts = preg_split('/\s+/', trim((string) $text));
            $out = implode(' ', array_slice($parts, 0, $words));
            return count($parts) > $words ? $out . '…' : $out;
        };

        $h1 = array();
        $h2_total = 0;
        $h2_with_kw = 0;
        $levels = array();
        $seen = array();
        $duplicates = array();
        $single_word = array();
        $caps = array();
        $jump = null;
        $previous = 0;
        foreach ($d['headings'] as $h) {
            $level = (int) $h['level'];
            $levels[$level] = isset($levels[$level]) ? $levels[$level] + 1 : 1;
            if (1 === $level) {
                $h1[] = array('text' => $h['text'], 'length' => mb_strlen($h['text']));
            }
            if (2 === $level) {
                $h2_total++;
                if ('' !== $kw && TamRank_Meta_Calculator::keyword_exists($h['text'], $kw)) {
                    $h2_with_kw++;
                }
            }
            $norm = strtolower(trim($h['text']));
            if (in_array($norm, $seen, true) && !in_array($h['text'], $duplicates, true)) {
                $duplicates[] = $h['text'];
            }
            $seen[] = $norm;
            if (str_word_count($h['text']) <= 1 && '' !== trim($h['text'])) {
                $single_word[] = $h['text'];
            }
            if (mb_strlen($h['text']) > 3 && $h['text'] === mb_strtoupper($h['text'])) {
                $caps[] = $h['text'];
            }
            if (null === $jump && $previous > 0 && $level > $previous + 1) {
                $jump = array('from' => $previous, 'to' => $level, 'text' => $h['text']);
            }
            $previous = $level;
        }

        $longest = null;
        $over_150 = 0;
        $over_200 = 0;
        $repeated = null;
        $texts = array();
        foreach ($d['paragraphs'] as $p) {
            if (null === $longest || $p['word_count'] > $longest['words']) {
                $longest = array('words' => $p['word_count'], 'excerpt' => $excerpt($p['text']));
            }
            if ($p['word_count'] > 150) {
                $over_150++;
            }
            if ($p['word_count'] > 200) {
                $over_200++;
            }
            $normalized = strtolower(trim($p['text']));
            if (strlen($normalized) > 50) {
                if (null === $repeated && in_array($normalized, $texts, true)) {
                    $repeated = $excerpt($p['text'], 16);
                }
                $texts[] = $normalized;
            }
        }

        $sentence_words = 0;
        foreach ($d['sentences'] as $sentence) {
            $sentence_words += $sentence['word_count'];
        }
        $sentence_count = count($d['sentences']);

        $generic = '';
        foreach (array('welkom op', 'welkom bij', 'in dit artikel', 'in deze blog', 'we gaan het hebben over', 'vandaag bespreken we') as $phrase) {
            if (strpos(strtolower($d['intro_text']), $phrase) !== false) {
                $generic = $phrase;
                break;
            }
        }

        $keyword = null;
        if ('' !== $kw) {
            $count = TamRank_Meta_Calculator::keyword_count($d['text_content'], $kw);
            $keyword = array(
                'count' => $count,
                'density' => $d['word_count'] > 0 ? round(($count * str_word_count($kw) / $d['word_count']) * 100, 2) : 0,
                'in_intro' => TamRank_Meta_Calculator::keyword_exists($d['intro_text'], $kw),
            );
        }

        $images = array('total' => count($d['images']), 'webp' => 0, 'lazy' => 0, 'with_keyword' => 0, 'heavy' => 0, 'with_size' => 0, 'oversized' => 0);
        foreach ($d['images'] as $img) {
            if ('webp' === ($img['format'] ?? '') || !empty($img['has_webp'])) {
                $images['webp']++;
            }
            if (!empty($img['has_lazy_loading'])) {
                $images['lazy']++;
            }
            if ('' !== $kw && !empty($img['alt']) && TamRank_Meta_Calculator::keyword_exists($img['alt'], $kw)) {
                $images['with_keyword']++;
            }
            if (!empty($img['file_size'])) {
                $images['with_size']++;
                if ($img['file_size'] / 1024 > 300) {
                    $images['heavy']++;
                }
            }
            if (!empty($img['is_oversized'])) {
                $images['oversized']++;
            }
        }

        $spam = 0;
        foreach ($d['external_links'] as $link) {
            if (!empty($link['is_spam'])) {
                $spam++;
            }
        }

        return array(
            'h1' => $h1,
            'heading_levels' => $levels,
            'h2_total' => $h2_total,
            'h2_with_keyword' => $h2_with_kw,
            'duplicate_headings' => $duplicates,
            'single_word_headings' => $single_word,
            'caps_headings' => $caps,
            'heading_jump' => $jump,
            'first_paragraph' => !empty($d['paragraphs']) ? $excerpt($d['paragraphs'][0]['text']) : $excerpt($d['intro_snippet']),
            'paragraph_count' => count($d['paragraphs']),
            'longest_paragraph' => $longest,
            'paragraphs_over_150' => $over_150,
            'paragraphs_over_200' => $over_200,
            'repeated_paragraph' => $repeated,
            'sentence_count' => $sentence_count,
            'sentence_average' => $sentence_count > 0 ? (int) round($sentence_words / $sentence_count) : 0,
            'intro_words' => str_word_count($d['intro_snippet']),
            'generic_opening' => $generic,
            'keyword' => $keyword,
            'images' => $images,
            'spam_links' => $spam,
        );
    }

    // ========================================
    // TAKEN (Content tab v8, since 1.3.12)
    // ========================================
    //
    // Everything below reads $results and content_data and only builds output.
    // The score stays calculate_score() over all 34 checks: a check that is not
    // a task (a measurement, a task switched off for this page type, or one of
    // the five score-only checks) still counts exactly as before.

    /**
     * Checks that keep counting in the score but are never shown: they always
     * pass or measure something the source does not hold (triage v5, "eruit").
     *
     * @since 1.3.12
     */
    const SCORE_ONLY_CHECKS = array(
        'headings_have_content',
        'no_broken_links',
        'images_have_lazy_loading',
        'intro_is_summary',
        'intro_length',
    );

    /**
     * The triage (bouwplan 4.1, triagevoorstel v5): task id, layer, checks,
     * page types where the task is off, page types where it moves layer, and
     * page types it is limited to. Task ids image_alt and internal_links are
     * fixed in docs/content-analyse-v8-contract.md (PRO hooks on them).
     *
     * @since 1.3.12
     * @return array
     */
    private function task_map() {
        return array(
            'main_heading'        => array('layer' => 'basics', 'checks' => array('h1_exists')),
            'spam_link'           => array('layer' => 'basics', 'checks' => array('no_spam_links')),
            'product_photo'       => array('layer' => 'basics', 'checks' => array('has_images'), 'only' => array('product')),
            'add_image'           => array('layer' => 'basics', 'checks' => array('has_images'), 'off' => array('product')),
            'keyword_opening'     => array('layer' => 'found', 'checks' => array('keyword_in_intro')),
            'keyword_heading'     => array('layer' => 'found', 'checks' => array('h1_has_keyword'), 'off' => array('home', 'over', 'contact')),
            'internal_links'      => array('layer' => 'found', 'checks' => array('has_internal_links'), 'off' => array('contact'), 'layer_on' => array('overzicht' => 'basics')),
            'image_alt'           => array('layer' => 'found', 'checks' => array('all_have_alt', 'no_filename_alts')),
            'keyword_too_often'   => array('layer' => 'found', 'checks' => array('keyword_density')),
            'long_paragraph'      => array('layer' => 'finish', 'checks' => array('paragraph_length', 'no_text_walls'), 'off' => array('contact')),
            'subheadings'         => array('layer' => 'finish', 'checks' => array('h2_exists'), 'off' => array('overzicht', 'home', 'contact')),
            'duplicate_paragraph' => array('layer' => 'finish', 'checks' => array('no_duplicate_content')),
            'heavy_image'         => array('layer' => 'finish', 'checks' => array('images_optimized_size', 'images_not_oversized')),
        );
    }

    /**
     * Is a task switched on for this page type?
     *
     * @param array  $def  task_map() entry.
     * @param string $type Page type.
     * @return bool
     */
    private function task_on_for($def, $type) {
        if (!empty($def['only'])) {
            return in_array($type, $def['only'], true);
        }
        return empty($def['off']) || !in_array($type, $def['off'], true);
    }

    /**
     * Build tasks[] for this page type, in list order: layer, then critical,
     * then the summed check weight.
     *
     * @param array $results   run_all_checks() output.
     * @param array $page_type TamRank_Content_Page_Type::resolve() output.
     * @param int   $post_id   Post ID.
     * @param int   $score     The score of this analysis.
     * @return array
     */
    private function build_tasks($results, $page_type, $post_id, $score) {
        $type = isset($page_type['type']) ? $page_type['type'] : 'pagina';
        $layer_order = array('basics' => 0, 'found' => 1, 'finish' => 2);
        $tasks = array();

        foreach ($this->task_map() as $id => $def) {
            if (!$this->task_on_for($def, $type)) {
                continue;
            }
            $layer = isset($def['layer_on'][$type]) ? $def['layer_on'][$type] : $def['layer'];
            $critical = false;
            $weight = 0;
            foreach ($def['checks'] as $check_id) {
                $critical = $critical || !empty($results[$check_id]['critical']);
                $weight += (int) $results[$check_id]['weight'];
            }

            $status = $this->task_status($id, $def, $results);
            $copy = $this->task_copy($id, $status);

            $tasks[] = array(
                'id'       => $id,
                'layer'    => $layer,
                'status'   => $status,
                'critical' => $critical,
                'title'    => $copy['title'],
                'fact'     => 'open' === $status ? $copy['fact'] : '',   // a fact only describes an open problem
                'why'      => $copy['why'],
                'target'   => $this->task_target($id, $post_id),
                'checks'   => $def['checks'],
                'points'   => 'open' === $status ? max(0, $this->score_with_passed($results, $def['checks']) - $score) : 0,
                '_order'   => array($layer_order[$layer], $critical ? 0 : 1, -$weight),
            );
        }

        usort($tasks, function ($a, $b) {
            return $a['_order'] <=> $b['_order'];
        });
        foreach ($tasks as $i => $task) {
            unset($tasks[$i]['_order']);
        }

        return $tasks;
    }

    /**
     * open, done or na for one task.
     *
     * @param string $id      Task id.
     * @param array  $def     task_map() entry.
     * @param array  $results run_all_checks() output.
     * @return string
     */
    private function task_status($id, $def, $results) {
        foreach ($def['checks'] as $check_id) {
            if (empty($results[$check_id]['applies'])) {
                return 'na';                     // keyword checks without a keyword
            }
        }
        $d = $this->content_data;
        $failed = false;
        foreach ($def['checks'] as $check_id) {
            $failed = $failed || !$results[$check_id]['passed'];
        }

        switch ($id) {
            case 'main_heading':
                // Only "no H1" is a task; more than one H1 is a measurement.
                return 0 === $this->count_headings(1) ? 'open' : 'done';
            case 'keyword_heading':
                if (0 === $this->count_headings(1)) {
                    return 'na';                 // main_heading asks for the H1 first
                }
                break;
            case 'keyword_too_often':
                // Only the upper bound of keyword_density is a task.
                if ($d['word_count'] === 0) {
                    return 'na';
                }
                return $this->keyword_density_value() > 3 ? 'open' : 'done';
            case 'subheadings':
                if ($d['word_count'] <= 300) {
                    return 'na';                 // nothing to split below 300 words
                }
                break;
            case 'image_alt':
                if (empty($d['images'])) {
                    return 'na';
                }
                break;
            case 'heavy_image':
                if (!$this->has_image_size_data()) {
                    return 'na';                 // no file data: not measured, not passed
                }
                break;
        }

        return $failed ? 'open' : 'done';
    }

    /**
     * Number of headings of one level.
     *
     * @param int $level 1-6.
     * @return int
     */
    private function count_headings($level) {
        $n = 0;
        foreach ($this->content_data['headings'] as $h) {
            if ((int) $h['level'] === $level) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * Keyword density in percent, the way check_keyword_density() measures it.
     *
     * @return float
     */
    private function keyword_density_value() {
        if ('' === $this->focus_keyword || 0 === $this->content_data['word_count']) {
            return 0.0;
        }
        $count = TamRank_Meta_Calculator::keyword_count($this->content_data['text_content'], $this->focus_keyword);
        return ($count * str_word_count($this->focus_keyword) / $this->content_data['word_count']) * 100;
    }

    /**
     * Does any image carry file size or size-against-spot data?
     *
     * @return bool
     */
    private function has_image_size_data() {
        foreach ($this->content_data['images'] as $img) {
            if (!empty($img['file_size']) || (!empty($img['render_width']) && !empty($img['original_width']))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Images that need a description: empty alt or a file name as alt.
     *
     * @return int
     */
    private function count_images_without_alt() {
        $n = 0;
        foreach ($this->content_data['images'] as $img) {
            if (empty($img['alt']) || !empty($img['is_filename_alt'])) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * A percentage in the plugin language: 0.86% in English, 0,86% in nl, de, fr.
     *
     * @param float $value Percentage.
     * @return string
     */
    private function format_percent($value) {
        $text = number_format((float) $value, 2, '.', '');
        if (function_exists('tamrank_get_language') && in_array(tamrank_get_language(), array('nl', 'de', 'fr'), true)) {
            $text = str_replace('.', ',', $text);
        }
        return $text . '%';
    }

    /**
     * First words of a text.
     *
     * @param string $text  Text.
     * @param int    $words Word cap.
     * @return string
     */
    private function first_words($text, $words = 25) {
        $parts = preg_split('/\s+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
        $out = implode(' ', array_slice($parts, 0, $words));
        return count($parts) > $words ? $out . '…' : $out;
    }

    /**
     * Title, fact and why for one task, in the user's language.
     *
     * Same keys and English copy as the v8 tab strings (get_v8_strings()).
     *
     * @param string $id     Task id.
     * @param string $status open, done or na.
     * @return array {title, fact, why}
     */
    private function task_copy($id, $status) {
        $d = $this->content_data;
        $kw = $this->focus_keyword;

        switch ($id) {
            case 'main_heading':
                return array(
                    'title' => tamrank__('ct8_h1_title', 'Add a main heading'),
                    'fact'  => tamrank__('ct8_h1_fact', 'Your page has no H1. It’s the first thing readers see.'),
                    'why'   => tamrank__('ct8_h1_why', 'Without one clear main heading, a reader has to guess what the page is about.'),
                );
            case 'spam_link':
                $spam = 0;
                foreach ($d['external_links'] as $link) {
                    $spam += empty($link['is_spam']) ? 0 : 1;
                }
                return array(
                    'title' => tamrank__('ct8_spam_title', 'Check your links to other sites'),
                    'fact'  => $spam > 1
                        ? sprintf(tamrank__('ct8_spam_fact_many', '%d links to other sites look like spam.'), $spam)
                        : tamrank__('ct8_spam_fact_one', '1 link to another site looks like spam.'),
                    'why'   => tamrank__('ct8_spam_why', 'Links to dubious sites make a page look less trustworthy.'),
                );
            case 'product_photo':
                return array(
                    'title' => tamrank__('ct8_prod_title', 'Add a product photo'),
                    'fact'  => tamrank__('ct8_prod_fact', 'This product page has no photo yet.'),
                    'why'   => tamrank__('ct8_prod_why', 'Shoppers want to see what they buy before they decide.'),
                );
            case 'add_image':
                return array(
                    'title' => tamrank__('ct8_img_title', 'Add an image'),
                    'fact'  => tamrank__('ct8_img_fact', 'This page has no image yet.'),
                    'why'   => tamrank__('ct8_img_why', 'An image shows what the page is about at a glance and breaks up the text.'),
                );
            case 'keyword_opening':
                return array(
                    'title' => tamrank__('ct8_kwintro_title', 'Use your focus keyword at the start'),
                    'fact'  => sprintf(tamrank__('ct8_kwintro_fact', '“%1$s” isn’t in your first %2$d words yet.'), $kw, min(150, (int) $d['word_count'])),
                    'why'   => tamrank__('ct8_kwintro_why', 'Someone who lands here wants to see right away that they’re in the right place.'),
                );
            case 'keyword_heading':
                $h1 = '';
                foreach ($d['headings'] as $h) {
                    if (1 === (int) $h['level']) {
                        $h1 = $h['text'];
                        break;
                    }
                }
                return array(
                    'title' => tamrank__('ct8_h1kw_title', 'Put your focus keyword in the main heading'),
                    'fact'  => '' === $h1
                        ? tamrank__('ct8_h1kw_fact_none', 'There’s no main heading yet to put it in.')
                        : sprintf(tamrank__('ct8_h1kw_fact', 'Your main heading is “%s”.'), $h1),
                    'why'   => tamrank__('ct8_h1kw_why', 'The main heading is the first line readers check to see if the page fits their search.'),
                );
            case 'internal_links':
                $external = count($d['external_links']);
                if (0 === $external) {
                    $fact = tamrank__('ct8_links_fact', 'Nothing on this page leads to the rest of your site yet.');
                } elseif (1 === $external) {
                    $host = wp_parse_url($d['external_links'][0]['url'], PHP_URL_HOST);
                    $fact = sprintf(tamrank__('ct8_links_fact_ext_one', 'Nothing on this page leads to the rest of your site yet. The only link goes to %s.'), $host ? preg_replace('/^www\./', '', $host) : $d['external_links'][0]['url']);
                } else {
                    $fact = sprintf(tamrank__('ct8_links_fact_ext_many', 'Nothing on this page leads to the rest of your site yet. %d links go to other sites.'), $external);
                }
                return array(
                    'title' => tamrank__('ct8_links_title', 'Link to one of your other pages'),
                    'fact'  => $fact,
                    'why'   => tamrank__('ct8_links_why', 'Readers want somewhere to go next, and search engines follow links to find your other pages.'),
                );
            case 'image_alt':
                $total = count($d['images']);
                $missing = $this->count_images_without_alt();
                if (1 === $total) {
                    $fact = tamrank__('ct8_alts_fact_single', 'Your image has no real description (alt text).');
                } elseif ($missing === $total) {
                    $fact = sprintf(tamrank__('ct8_alts_fact_all', 'None of your %d images has a real description (alt text).'), $total);
                } elseif (1 === $missing) {
                    $fact = sprintf(tamrank__('ct8_alts_fact_one', '1 of %d images has no real description (alt text).'), $total);
                } else {
                    $fact = sprintf(tamrank__('ct8_alts_fact', '%1$d of %2$d images have no real description (alt text).'), $missing, $total);
                }
                return array(
                    'title' => $missing > 1
                        ? sprintf(tamrank__('ct8_alts_title_many', 'Describe %d images'), $missing)
                        : tamrank__('ct8_alts_title_one', 'Describe 1 image'),
                    'fact'  => $fact,
                    'why'   => tamrank__('ct8_alts_why', 'A short description tells screen readers and search engines what the photo shows.'),
                );
            case 'keyword_too_often':
                $count = '' === $kw ? 0 : TamRank_Meta_Calculator::keyword_count($d['text_content'], $kw);
                $density = round($this->keyword_density_value(), 2);
                $density_text = $this->format_percent($density);
                return array(
                    'title' => tamrank__('ct8_kwdens_title_high', 'Use your focus keyword less often'),
                    'fact'  => sprintf(tamrank__('ct8_kwdens_fact', '“%1$s” appears %2$d times in %3$d words (%4$s). The check looks for 0.5 to 3 percent.'), $kw, $count, (int) $d['word_count'], $density_text),
                    'why'   => tamrank__('ct8_kwdens_why_high', 'A phrase repeated too often reads unnatural.'),
                );
            case 'long_paragraph':
                $over = 0;
                $longest = 0;
                foreach ($d['paragraphs'] as $p) {
                    $over += $p['word_count'] > 150 ? 1 : 0;
                    $longest = max($longest, (int) $p['word_count']);
                }
                return array(
                    'title' => tamrank__('ct8_para_title', 'Split a long paragraph'),
                    'fact'  => $over > 1
                        ? sprintf(tamrank__('ct8_para_fact_many', '%1$d paragraphs run over 150 words. The longest is %2$d.'), $over, $longest)
                        : sprintf(tamrank__('ct8_para_fact', 'Your longest paragraph is %d words. The check looks for at most 150.'), $longest),
                    'why'   => tamrank__('ct8_para_why', 'Long blocks read heavy, especially on a phone. Worth doing, not urgent.'),
                );
            case 'subheadings':
                return array(
                    'title' => tamrank__('ct8_h2_title', 'Add subheadings'),
                    'fact'  => tamrank__('ct8_h2_fact', 'Your text has no H2 subheadings yet.'),
                    'why'   => tamrank__('ct8_h2_why', 'Subheadings let readers scan the page and jump to the part they need.'),
                );
            case 'duplicate_paragraph':
                return array(
                    'title' => tamrank__('ct8_dup_title', 'Remove a repeated paragraph'),
                    'fact'  => tamrank__('ct8_dup_fact', 'A paragraph appears twice in your text.'),
                    'why'   => tamrank__('ct8_dup_why', 'Repeated text makes readers wonder if they missed something.'),
                );
            case 'heavy_image':
                $heavy = 0;
                $with_size = 0;
                $oversized = 0;
                foreach ($d['images'] as $img) {
                    if (!empty($img['file_size'])) {
                        $with_size++;
                        $heavy += ($img['file_size'] / 1024 > 300) ? 1 : 0;
                    }
                    $oversized += empty($img['is_oversized']) ? 0 : 1;
                }
                return array(
                    'title' => tamrank__('ct8_heavy_title', 'Make your photos lighter'),
                    'fact'  => $heavy > 0 || 0 === $oversized
                        ? sprintf(tamrank__('ct8_heavy_fact', '%1$d of %2$d photos weigh more than 300 KB.'), $heavy, $with_size)
                        : sprintf(tamrank__('ct8_big_fact', '%d images are much larger than the spot they’re shown in.'), $oversized),
                    'why'   => tamrank__('ct8_heavy_why', 'Heavy photos slow the page down, mostly on a phone.'),
                );
        }

        return array('title' => '', 'fact' => '', 'why' => '');
    }

    /**
     * The evidence of a task: what, where and how much.
     *
     * @param string $id      Task id.
     * @param int    $post_id Post ID.
     * @return array {type, index, snippet, items[]}
     */
    private function task_target($id, $post_id) {
        $d = $this->content_data;
        $first_text = !empty($d['paragraphs']) ? $d['paragraphs'][0]['text'] : $d['intro_snippet'];

        switch ($id) {
            case 'main_heading':
            case 'keyword_opening':
                return array('type' => 'paragraph', 'index' => 0, 'snippet' => $this->first_words($first_text), 'items' => array());

            case 'keyword_heading':
                foreach ($d['headings'] as $i => $h) {
                    if (1 === (int) $h['level']) {
                        return array('type' => 'heading', 'index' => $i, 'snippet' => $h['text'], 'items' => array());
                    }
                }
                return array('type' => 'heading', 'index' => -1, 'snippet' => '', 'items' => array());

            case 'spam_link':
                $items = array();
                foreach ($d['external_links'] as $link) {
                    if (!empty($link['is_spam'])) {
                        $items[] = array('url' => $link['url'], 'anchor' => $link['anchor']);
                    }
                }
                return array('type' => 'link', 'index' => -1, 'snippet' => '', 'items' => $items);

            case 'internal_links':
                $hosts = array();
                foreach ($d['external_links'] as $link) {
                    $host = wp_parse_url($link['url'], PHP_URL_HOST);
                    $hosts[] = $host ? preg_replace('/^www\./', '', $host) : $link['url'];
                }
                return array(
                    'type'    => 'pages',
                    'index'   => -1,
                    'snippet' => implode(', ', array_slice(array_unique($hosts), 0, 3)),
                    'items'   => $this->page_suggestions ? $this->suggest_pages($post_id) : array(),
                );

            case 'image_alt':
            case 'heavy_image':
                $items = array();
                foreach ($d['images'] as $img) {
                    $item = $this->image_item($img);
                    if ('heavy_image' === $id && empty($img['is_oversized']) && (empty($img['file_size']) || $img['file_size'] / 1024 <= 300)) {
                        continue;
                    }
                    $items[] = $item;
                }
                return array('type' => 'image', 'index' => -1, 'snippet' => '', 'items' => $items);

            case 'keyword_too_often':
                $count = '' === $this->focus_keyword ? 0 : TamRank_Meta_Calculator::keyword_count($d['text_content'], $this->focus_keyword);
                return array('type' => 'count', 'index' => -1, 'snippet' => '', 'items' => array(array(
                    'count'   => $count,
                    'words'   => (int) $d['word_count'],
                    'density' => round($this->keyword_density_value(), 2),
                )));

            case 'long_paragraph':
            case 'duplicate_paragraph':
                $items = array();
                $seen = array();
                foreach ($d['paragraphs'] as $i => $p) {
                    if ('long_paragraph' === $id && $p['word_count'] > 150) {
                        $items[] = array('index' => $i, 'snippet' => $this->first_words($p['text']), 'word_count' => (int) $p['word_count']);
                    }
                    if ('duplicate_paragraph' === $id) {
                        $normalized = strtolower(trim($p['text']));
                        if (strlen($normalized) > 50) {
                            if (in_array($normalized, $seen, true)) {
                                $items[] = array('index' => $i, 'snippet' => $this->first_words($p['text']), 'word_count' => (int) $p['word_count']);
                            }
                            $seen[] = $normalized;
                        }
                    }
                }
                $first = $items ? $items[0] : null;
                return array(
                    'type'    => 'paragraph',
                    'index'   => $first ? $first['index'] : -1,
                    'snippet' => $first ? $first['snippet'] : '',
                    'items'   => $items,
                );

            case 'subheadings':
            case 'product_photo':
            case 'add_image':
                return array('type' => 'count', 'index' => -1, 'snippet' => '', 'items' => array(array('words' => (int) $d['word_count'])));
        }

        return array('type' => 'count', 'index' => -1, 'snippet' => '', 'items' => array());
    }

    /**
     * One image row for a task (contract 2: image_alt items).
     *
     * @param array $img content_data image entry.
     * @return array
     */
    private function image_item($img) {
        $alt = isset($img['alt']) ? (string) $img['alt'] : '';
        if ('' === $alt) {
            $alt_state = 'empty';
        } elseif (!empty($img['is_filename_alt'])) {
            $alt_state = 'filename';
        } else {
            $alt_state = 'ok';
        }
        $attachment_id = isset($img['attachment_id']) ? (int) $img['attachment_id'] : 0;
        $src = isset($img['src']) ? (string) $img['src'] : '';
        $path = (string) wp_parse_url($src, PHP_URL_PATH);

        return array(
            'attachment_id' => $attachment_id,
            'src'           => $src,
            'filename'      => '' !== $path ? wp_basename($path) : '',
            'alt'           => $alt,
            'alt_state'     => $alt_state,
            'source'        => isset($img['source']) ? (string) $img['source'] : 'html',
            'block_id'      => $attachment_id ? 'wp-image-' . $attachment_id : '',
            'file_size'     => isset($img['file_size']) ? (int) $img['file_size'] : 0,
            'width'         => isset($img['original_width']) ? (int) $img['original_width'] : 0,
            'height'        => isset($img['original_height']) ? (int) $img['original_height'] : 0,
        );
    }

    /**
     * Three own pages that fit the text (bouwplan 4.8): one search query on the
     * focus keyword, or on the main heading without one.
     *
     * @param int $post_id Post ID to leave out.
     * @return array[] {post_id, title, url, type_label}
     */
    private function suggest_pages($post_id) {
        $search = $this->focus_keyword;
        if ('' === $search) {
            foreach ($this->content_data['headings'] as $h) {
                if (1 === (int) $h['level']) {
                    $search = $h['text'];
                    break;
                }
            }
        }
        if ('' === trim($search) || !class_exists('WP_Query')) {
            return array();
        }

        $post_types = array_values(array_diff(get_post_types(array('public' => true)), array('attachment')));
        $query = new WP_Query(array(
            's'                      => $search,
            'post_type'              => $post_types,
            'post_status'            => 'publish',
            // One extra so the current post can be skipped below.
            'posts_per_page'         => 4,
            'orderby'                => 'relevance',
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_term_cache' => false,
        ));

        $pages = array();
        foreach ($query->posts as $post) {
            if ((int) $post->ID === (int) $post_id) {
                continue;
            }
            if (count($pages) >= 3) {
                break;
            }
            $type = TamRank_Content_Page_Type::resolve($post->ID);
            $pages[] = array(
                'post_id'    => (int) $post->ID,
                'title'      => get_the_title($post),
                'url'        => get_permalink($post),
                'type_label' => $type['label'],
            );
        }
        return $pages;
    }

    /**
     * The score as if the given checks passed. Same calculate_score().
     *
     * @param array    $results   run_all_checks() output.
     * @param string[] $check_ids Checks to treat as passed.
     * @return int
     */
    private function score_with_passed($results, $check_ids) {
        foreach ($check_ids as $check_id) {
            if (isset($results[$check_id]) && !empty($results[$check_id]['applies'])) {
                $results[$check_id]['passed'] = true;
                unset($results[$check_id]['ratio']);
            }
        }
        return $this->calculate_score($results);
    }

    /**
     * The score once every open task is done.
     *
     * Checks that are not an open task keep their result, so this can stay
     * under 100 with nothing left to do (a measurement, a task switched off for
     * this page type, or a score-only check).
     *
     * @param array $results run_all_checks() output.
     * @param array $tasks   build_tasks() output.
     * @return int
     */
    private function score_if_done($results, $tasks) {
        $checks = array();
        foreach ($tasks as $task) {
            if ('open' === $task['status']) {
                $checks = array_merge($checks, $task['checks']);
            }
        }
        return $this->score_with_passed($results, $checks);
    }

    /**
     * layers[]: the three layers in order with the ids of their tasks.
     *
     * @param array $tasks build_tasks() output.
     * @return array
     */
    private function build_layers($tasks) {
        $layers = array(
            'basics' => array(
                'id' => 'basics',
                'label' => tamrank__('ct8_layer_basics', 'The basics'),
                'definition' => tamrank__('ct8_layer_basics_def', 'Without these the page can’t do its job.'),
            ),
            'found' => array(
                'id' => 'found',
                'label' => tamrank__('ct8_layer_found', 'Getting found'),
                'definition' => tamrank__('ct8_layer_found_def', 'Helps readers and search engines see what the page is about and where it leads.'),
            ),
            'finish' => array(
                'id' => 'finish',
                'label' => tamrank__('ct8_layer_finish', 'Finishing touches'),
                'definition' => tamrank__('ct8_layer_finish_def', 'Makes a good page nicer to read. Never urgent.'),
            ),
        );
        foreach ($layers as $id => $layer) {
            $layers[$id]['tasks'] = array();
            $layers[$id]['open_count'] = 0;
        }
        foreach ($tasks as $task) {
            $layers[$task['layer']]['tasks'][] = $task['id'];
            if ('open' === $task['status']) {
                $layers[$task['layer']]['open_count']++;
            }
        }
        return array_values($layers);
    }

    /**
     * works[]: up to three plain lines for What already works.
     *
     * @param array $results run_all_checks() output.
     * @return string[]
     */
    private function build_works($results) {
        $d = $this->content_data;
        $ok = function ($check_id) use ($results) {
            return !empty($results[$check_id]['applies']) && !empty($results[$check_id]['passed']);
        };
        $h2 = $this->count_headings(2);
        $images = count($d['images']);
        $internal = count($d['internal_links']);
        $sentence_words = 0;
        foreach ($d['sentences'] as $sentence) {
            $sentence_words += $sentence['word_count'];
        }
        $avg = count($d['sentences']) ? (int) round($sentence_words / count($d['sentences'])) : 0;

        $candidates = array(
            array($ok('keyword_in_intro'), tamrank__('ct8_kwintro_works', 'Your opening names your focus keyword.')),
            array($h2 > 0, $h2 > 1 ? sprintf(tamrank__('ct8_h2_works_many', '%d subheadings split the page into clear parts.'), $h2) : tamrank__('ct8_h2_works_one', '1 subheading splits the page into parts.')),
            array($ok('h1_has_keyword'), tamrank__('ct8_h1kw_works', 'Your main heading names your focus keyword.')),
            array($ok('sentence_length') && $avg > 0, sprintf(tamrank__('ct8_sent_works', 'Your sentences average %d words: easy to follow.'), $avg)),
            array($images > 0 && $ok('all_have_alt') && $ok('no_filename_alts'), $images > 1 ? sprintf(tamrank__('ct8_alts_works_many', 'All %d images have a description.'), $images) : tamrank__('ct8_alts_works_one', 'Your image has a description.')),
            array($internal > 0, $internal > 1 ? sprintf(tamrank__('ct8_links_works_many', '%d links lead to other pages on your site.'), $internal) : tamrank__('ct8_links_works_one', 'A link leads to another page on your site.')),
            array($ok('paragraph_length') && !empty($d['paragraphs']), tamrank__('ct8_para_works', 'No paragraph runs long.')),
            array($ok('h1_exists'), tamrank__('ct8_h1_works', 'Your page has one main heading.')),
        );

        $works = array();
        foreach ($candidates as $candidate) {
            if ($candidate[0]) {
                $works[] = $candidate[1];
            }
            if (count($works) === 3) {
                break;
            }
        }
        return $works;
    }

    /**
     * measurements[]: every shown check with its value and, when it does not
     * apply, why. The five SCORE_ONLY_CHECKS are left out. status is the
     * check's own result, the one the score counts.
     *
     * @param array $results   run_all_checks() output.
     * @param array $page_type Page type.
     * @return array
     */
    private function build_measurement_list($results, $page_type) {
        $type = isset($page_type['type']) ? $page_type['type'] : 'pagina';
        $owner = array();
        foreach ($this->task_map() as $task_id => $def) {
            foreach ($def['checks'] as $check_id) {
                // has_images belongs to product_photo on a product page and to
                // add_image everywhere else: keep the task that is on here.
                if (!isset($owner[$check_id]) || $this->task_on_for($def, $type)) {
                    $owner[$check_id] = array($task_id, $def);
                }
            }
        }

        $m = $this->build_measurements();
        $list = array();
        foreach ($results as $check_id => $r) {
            if (in_array($check_id, self::SCORE_ONLY_CHECKS, true)) {
                continue;
            }
            $task = null;
            $reason = null;
            if (empty($r['applies'])) {
                $reason = isset($r['na_reason']) ? $r['na_reason'] : ('secondary_keywords' === $check_id && '' !== $this->focus_keyword ? 'none_set' : 'no_keyword');
            } elseif (isset($owner[$check_id])) {
                if ($this->task_on_for($owner[$check_id][1], $type)) {
                    $task = $owner[$check_id][0];
                } else {
                    $reason = 'page_type';
                }
            }
            $list[] = array(
                'id'        => $check_id,
                'category'  => $r['category'],
                'label'     => $r['label'],
                'value'     => $this->measurement_value($check_id, $r, $m),
                'status'    => $r['status'],
                'applies'   => null === $reason,
                'reason_na' => $reason,
                'task'      => $task,
            );
        }
        return $list;
    }

    /**
     * The measured value of one check, as a short plain string.
     *
     * @param string $check_id Check id.
     * @param array  $r        Check result.
     * @param array  $m        build_measurements() output.
     * @return string
     */
    private function measurement_value($check_id, $r, $m) {
        if (!empty($r['na_reason'])) {
            switch ($r['na_reason']) {
                case 'no_images':
                    return tamrank__('ct8_v_no_images', 'No images');
                case 'no_h1':
                    return tamrank__('ct8_v_no_h1', 'No main heading');
                default:
                    return tamrank__('ct8_v_no_subheadings', 'No subheadings');
            }
        }
        if ('secondary_keywords' === $check_id && empty($r['applies']) && '' !== $this->focus_keyword) {
            return tamrank__('ct8_v_no_secondary', 'None set');
        }
        if (empty($r['applies'])) {
            return tamrank__('ct8_v_no_kw', 'Needs a focus keyword');
        }
        $d = $this->content_data;
        $none = tamrank__('ct8_v_none', 'None');
        $yes_no = $r['passed'] ? tamrank__('ct8_v_yes', 'Yes') : tamrank__('ct8_v_no', 'No');
        $of = function ($a, $b) {
            return sprintf(tamrank__('ct8_v_of', '%1$d of %2$d'), $a, $b);
        };
        $images = $m['images'];

        switch ($check_id) {
            case 'h1_exists':
                if (0 === count($m['h1'])) {
                    return tamrank__('ct8_v_no_h1', 'No main heading');
                }
                return count($m['h1']) > 1 ? sprintf(tamrank__('ct8_v_h1s', '%d main headings'), count($m['h1'])) : $m['h1'][0]['text'];
            case 'h1_length':
                return $m['h1'] ? sprintf(tamrank__('ct8_v_chars', '%d characters'), $m['h1'][0]['length']) : tamrank__('ct8_v_no_h1', 'No main heading');
            case 'h2_exists':
                return (string) $m['h2_total'];
            case 'heading_hierarchy':
                return $m['heading_jump'] ? sprintf(tamrank__('ct8_v_skip', 'H%1$d after H%2$d'), $m['heading_jump']['to'], $m['heading_jump']['from']) : tamrank__('ct8_v_in_order', 'In order');
            case 'no_duplicate_headings':
                return $m['duplicate_headings'] ? implode(', ', $m['duplicate_headings']) : $none;
            case 'no_single_word_headings':
                return $m['single_word_headings'] ? implode(', ', $m['single_word_headings']) : $none;
            case 'no_caps_headings':
                return $m['caps_headings'] ? implode(', ', $m['caps_headings']) : $none;
            case 'keyword_frequency':
            case 'keyword_density':
                $density = $m['keyword'] ? $m['keyword']['density'] : 0;
                return sprintf(
                    tamrank__('ct8_v_times', '%1$d times in %2$d words (%3$s)'),
                    $m['keyword'] ? $m['keyword']['count'] : 0,
                    (int) $d['word_count'],
                    $this->format_percent($density)
                );
            case 'keyword_in_h2':
                return $of($m['h2_with_keyword'], $m['h2_total']);
            case 'alt_has_keyword':
                return $of($images['with_keyword'], $images['total']);
            case 'no_generic_intro':
                return '' !== $m['generic_opening'] ? $m['generic_opening'] : $none;
            case 'paragraph_length':
                return $m['longest_paragraph'] ? (string) $m['longest_paragraph']['words'] : '0';
            case 'no_text_walls':
                return (string) $m['paragraphs_over_200'];
            case 'sentence_length':
                return sprintf(tamrank__('ct8_v_avg', '%d words on average'), $m['sentence_average']);
            case 'no_duplicate_content':
                return null !== $m['repeated_paragraph'] ? $m['repeated_paragraph'] : $none;
            case 'has_images':
                return $images['total'] ? (string) $images['total'] : tamrank__('ct8_v_no_images', 'No images');
            case 'all_have_alt':
                return $images['total'] ? $of($images['total'] - $this->count_images_without_alt(), $images['total']) : tamrank__('ct8_v_no_images', 'No images');
            case 'no_filename_alts':
                $filename_alts = 0;
                foreach ($d['images'] as $img) {
                    $filename_alts += empty($img['is_filename_alt']) ? 0 : 1;
                }
                return $images['total'] ? (string) $filename_alts : tamrank__('ct8_v_no_images', 'No images');
            case 'images_optimized_size':
                return $images['with_size'] ? $of($images['with_size'] - $images['heavy'], $images['with_size']) : tamrank__('ct8_v_not_measured', 'Not measured on this page');
            case 'images_not_oversized':
                return $this->has_image_size_data() ? (string) $images['oversized'] : tamrank__('ct8_v_not_measured', 'Not measured on this page');
            case 'images_have_webp':
                return $images['total'] ? $of($images['webp'], $images['total']) : tamrank__('ct8_v_no_images', 'No images');
            case 'has_internal_links':
                return (string) count($d['internal_links']);
            case 'no_spam_links':
                return $m['spam_links'] ? (string) $m['spam_links'] : $none;
            case 'min_word_count':
            case 'ideal_length':
                return (string) $d['word_count'];
            case 'secondary_keywords':
                $secondary = $this->get_secondary_keywords();
                return $of($this->count_secondary_found($secondary), count($secondary));
        }

        return $yes_no;
    }

}
