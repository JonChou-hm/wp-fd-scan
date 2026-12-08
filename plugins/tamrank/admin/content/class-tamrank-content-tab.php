<?php
/**
 * Tam Rank™ Content Tab
 *
 * Rendert de Content tab in de meta box met score overzicht,
 * aanbevelingen en gedetailleerde checks.
 *
 * @package TamRank
 * @subpackage Content
 * @since 6.2.2
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Content_Tab
{

    /**
     * Singleton instance
     *
     * @var TamRank_Content_Tab
     */
    private static $instance = null;

    /**
     * User meta: "How this works" was dismissed (one time per user).
     */
    const HOWTO_META = 'tamrank_content_howto_dismissed';

    /**
     * Content Analyzer instance
     *
     * @var TamRank_Content_Analyzer
     */
    private $analyzer;

    /**
     * The analyzer, loaded and made on first use.
     *
     * @return TamRank_Content_Analyzer
     */
    private function analyzer()
    {
        if (!$this->analyzer) {
            require_once dirname(__FILE__) . '/class-tamrank-content-analyzer.php';
            $this->analyzer = new TamRank_Content_Analyzer();
            // The tab shows the link task with three own pages; bulk callers do not.
            $this->analyzer->set_page_suggestions(true);
        }
        return $this->analyzer;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        // The analyzer (~180 KB) loads on first use (analyzer()), not on every
        // admin request: only the editor's content tab and its AJAX need it.

        // Registreer scripts en styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        // AJAX handlers — content analysis stays in FREE. The three AI internal-link
        // handlers (generate / poll / save) moved to tam-rank-pro (cluster-7b strip).
        add_action('wp_ajax_tamrank_analyze_content', array($this, 'ajax_analyze_content'));
        add_action('wp_ajax_tamrank_content_howto_dismiss', array($this, 'ajax_dismiss_howto'));
        add_action('wp_ajax_tamrank_content_save_alt', array($this, 'ajax_save_alt'));
    }

    /**
     * Get singleton instance
     *
     * @return TamRank_Content_Tab
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Enqueue scripts en styles voor de Content tab
     *
     * @param string $hook Huidige admin pagina
     */
    public function enqueue_assets($hook)
    {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        // CSS
        wp_enqueue_style(
            'tamrank-content-tab',
            TAM_RANK_PLUGIN_URL . 'assets/css/content-tab.css',
            array('tamrank-variables'),
            TAM_RANK_VERSION . '.10'
        );

        // The copy-link chips and the page-type Change button use
        // data-tr-tooltip; the editor is no TamRank screen, so the shared
        // tooltip script and style are not there unless the tab brings them.
        if (wp_style_is('tamrank-tooltip-css', 'registered')) {
            wp_enqueue_style('tamrank-tooltip-css');
        }
        wp_enqueue_script(
            'tamrank-tooltip',
            TAM_RANK_PLUGIN_URL . 'assets/js/tr-tooltip.js',
            array(),
            TAM_RANK_VERSION,
            true
        );

        // The PRO AI-links panel shell keeps its pre-v8 rules, only where PRO renders it.
        if ($this->pro_links_panel_enabled()) {
            wp_enqueue_style(
                'tamrank-content-tab-pro-panel',
                TAM_RANK_PLUGIN_URL . 'assets/css/content-tab-pro-panel.css',
                array('tamrank-variables'),
                TAM_RANK_VERSION . '.1'
            );
        }

        // JavaScript
        wp_enqueue_script(
            'tamrank-content-tab',
            TAM_RANK_PLUGIN_URL . 'assets/js/content-tab.js',
            array('jquery', 'tam-rank-toast'),
            TAM_RANK_VERSION . '.23',
            true
        );

        // Cluster id is used for the localized data below. The cluster graph
        // itself (D3 + graph engine + its CSS) is a PRO feature: PRO builds the
        // cluster data and enqueues the renderer when it hooks
        // tamrank_content_ai_links_panel. FREE no longer ships or orchestrates it.
        $post_cluster_id = get_post_meta(get_the_ID(), '_tamrank_cluster_id', true);
        $current_post = get_post();

        // Localize script met benodigde data
        // The fetch cooldown below comes from the analyzer class.
        $this->analyzer();
        wp_localize_script('tamrank-content-tab', 'tamRankContent', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('tamrank_content_nonce'),
            'postId' => get_the_ID(),
            'postTitle' => get_the_title(),
            'clusterName' => get_post_meta(get_the_ID(), '_tamrank_cluster_name', true) ?: '',
            'clusterId' => $post_cluster_id ?: '',
            // v8 layout: its copy, whether "How this works" still shows, and
            // whether the quiet PRO lines show (not when PRO renders its panel).
            'v8' => self::get_v8_strings(),
            'howtoDismissed' => $this->howto_dismissed(),
            // Re-analyze waits this long between two page fetches (the server's hard brake).
            'fetchCooldown' => class_exists('TamRank_Content_Analyzer') ? TamRank_Content_Analyzer::FORCED_FETCH_COOLDOWN : 30,
            // Seconds that brake still runs for this post right now (0 = none).
            'fetchWait' => class_exists('TamRank_Content_Analyzer') ? TamRank_Content_Analyzer::fetch_wait_left(get_the_ID()) : 0,
            'showProLines' => !$this->pro_links_panel_enabled(),
            // Show in text / Also put it on the image: a page builder edits
            // outside this screen, so the tab opens the page instead.
            'builder' => $current_post ? self::builder_name($current_post) : '',
            'pageUrl' => $current_post ? self::page_url($current_post) : '',
            // The pre-v8 keys below stay: PRO reads tamRankContent.strings.
            'strings' => array(
                'analyzing' => __('Analyzing...', 'tam-rank'),
                'analyzeButton' => __('Analyze Content', 'tam-rank'),
                'reanalyze' => __('Re-analyze', 'tam-rank'),
                'noContent' => __('First add content to the page', 'tam-rank'),
                'excellent' => __('Excellent', 'tam-rank'),
                'good' => __('Good', 'tam-rank'),
                'attention' => __('Attention', 'tam-rank'),
                'improve' => __('Improve', 'tam-rank'),
                'critical' => __('Critical', 'tam-rank'),
                'warning' => __('Improvement', 'tam-rank'),
                'error' => __('Critical', 'tam-rank'),
                'improvements' => __('improvement(s)', 'tam-rank'),
                'criticalIssues' => __('critical issue(s)', 'tam-rank'),

                // Analysis Results
                'noHeadings' => tamrank__('no_headings_found', 'No headings found'),
                'noImages' => tamrank__('no_images_found', 'No images found'),
                'noInternalLinks' => tamrank__('no_internal_links_found', 'No internal links found'),
                'noExternalLinks' => tamrank__('no_external_links_found', 'No external links found'),
                'noIssuesGoodJob' => tamrank__('no_issues_good_job', 'Great! No issues found. Your content is well optimized.'),
                'noAltText' => tamrank__('no_alt_text', 'No alt text'),
                'sizeUnknown' => tamrank__('size_unknown', 'Unknown'),
                'noWebP' => tamrank__('no_webp', 'No WebP'),
                'noLazy' => tamrank__('no_lazy', 'No lazy'),
                'noAnchorText' => tamrank__('no_anchor_text', 'No anchor text'),
                'internalLinksLabel' => tamrank__('internal_links_label', 'Internal links'),
                'externalLinksLabel' => tamrank__('external_links_label', 'External links'),
                'analysisFailed' => tamrank__('analysis_failed', 'Analysis failed'),
                'analysisError' => tamrank__('analysis_error', 'An error occurred during analysis'),
                'statusOk' => tamrank__('status_ok', 'OK'),
                'statusWarning' => tamrank__('status_warning', 'Warning'),
                'statusError' => tamrank__('status_error', 'Error'),
                'statusUnknown' => tamrank__('status_unknown', 'Unknown'),
                'allChecks' => tamrank__('All checks', 'All checks'),
                'passed' => tamrank__('passed', 'passed'),
                // Wave 3 additions
                'words' => tamrank__('words', 'words'),
                'images_count_label' => tamrank__('images_count_label', 'Images (%d)'),
                'critical_issue_singular' => tamrank__('critical_issue_singular', 'Critical issue'),
                'critical_issues_plural' => tamrank__('critical_issues_plural', 'Critical issues'),
                'improvement_singular' => tamrank__('improvement_singular', 'Improvement point'),
                'improvement_plural' => tamrank__('improvement_plural', 'Improvement points'),
            )
        ));
    }

    /**
     * AJAX handler voor content analyse
     */
    public function ajax_analyze_content()
    {
        // Controleer nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tamrank_content_nonce')) {
            wp_send_json_error(array('message' => tamrank__('error_security_token', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
        }

        // Controleer post ID en rechten
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        // Haal content op - wp_unslash verwijdert escaping, wp_kses_post stript onveilige
        // markup (script/iframe/event-handlers) voordat de analyzer the_content/do_shortcode
        // draait. wp_kses_post laat tekst, koppen, links, images en shortcode-tekst intact,
        // dus de SEO-score blijft gelijk; alleen niet-toegestane HTML wordt verwijderd.
        // PHP 8.1+ null-safe: zorg dat content en focus_keyword altijd strings zijn.
        $content = isset($_POST['content']) ? (string) wp_kses_post(wp_unslash($_POST['content'])) : '';
        $focus_keyword = isset($_POST['focus_keyword']) ? sanitize_text_field((string) wp_unslash($_POST['focus_keyword'])) : '';

        // Altijd proberen de post content te gebruiken als bron van waarheid
        // Dit werkt beter omdat we daar de originele shortcodes/block comments hebben
        $post = get_post($post_id);
        $source = 'editor';
        if ($post && !empty($post->post_content)) {
            // PHP 8.1+ null-safe: cast naar string
            $post_content = (string) $post->post_content;

            // Check welk type content we hebben
            $has_divi = strpos($post_content, '[et_pb_') !== false;
            $has_wpbakery = strpos($post_content, '[vc_') !== false;
            $has_gutenberg = strpos($post_content, '<!-- wp:') !== false;
            $has_elementor = strpos($post_content, 'data-elementor') !== false || strpos($post_content, 'elementor-element') !== false;

            // Als de post page builder content bevat, gebruik de post content als primaire bron
            // De analyzer zal de shortcodes/blocks parsen voor images
            if ($has_divi || $has_wpbakery || $has_gutenberg) {
                // Geef de ruwe post content mee - analyzer pakt hier de shortcodes/blocks uit
                $content = $post_content;
                $source = 'saved_post';
            } elseif ($has_elementor) {
                // Voor Elementor: combineer post content met JS content voor maximale detectie
                // Elementor slaat data op in post_content maar ook in _elementor_data meta
                $elementor_data = get_post_meta($post_id, '_elementor_data', true);
                if (!empty($elementor_data)) {
                    // Elementor data is JSON - extraheer image IDs
                    $content = $post_content . ' ' . $this->extract_elementor_images_from_data($elementor_data);
                } else {
                    $content = $post_content;
                }
                $source = 'saved_post';
            } elseif ($content !== '' && strpos($content, '<img') === false && strpos($post_content, '<img') !== false) {
                // Content van JS bevat geen images maar post_content wel - gebruik post_content
                $content = $post_content;
                $source = 'saved_post';
            }
        }

        // Een expliciete heranalyse mag de vijf-minutenrem op de paginafetch
        // overslaan: wie zelf op de knop drukt vraagt om een verse meting. De
        // automatische heranalyse na een typepauze stuurt dit nooit mee, en dat
        // is precies de reeks die geen reeks paginarenders mag worden.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- de nonce is bovenaan deze methode al geverifieerd.
        $force_fetch = isset($_POST['force_fetch']) && '1' === sanitize_text_field(wp_unslash($_POST['force_fetch']));
        $this->analyzer()->set_force_page_fetch($force_fetch);
        $this->analyzer()->set_input_source($source);

        // Voer analyse uit
        $result = $this->analyzer()->analyze($content, $focus_keyword, $post_id);

        wp_send_json_success($result);
    }

    /**
     * Dismiss "How this works" for the current user, for good.
     */
    public function ajax_dismiss_howto()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tamrank_content_nonce')) {
            wp_send_json_error(array('message' => tamrank__('error_security_token', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
        }
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }
        update_user_meta(get_current_user_id(), self::HOWTO_META, 1);
        wp_send_json_success();
    }

    /**
     * Save the description of one image from the image task (bouwplan 4.7).
     *
     * Two capability checks: edit_post on the post being edited and on the
     * attachment. The write itself goes through TamRank_Alt_Writer, the one
     * path PRO Describe uses too. Never touches post_content.
     */
    public function ajax_save_alt()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tamrank_content_nonce')) {
            wp_send_json_error(array('message' => tamrank__('error_security_token', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'), 403);
        }
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
        if (!$post_id || !$attachment_id || !current_user_can('edit_post', $post_id) || !current_user_can('edit_post', $attachment_id)) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'), 403);
        }

        $alt = isset($_POST['alt']) ? sanitize_text_field(wp_unslash($_POST['alt'])) : '';
        $result = TamRank_Alt_Writer::write($attachment_id, $alt, 'content_tab');
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message(), 'code' => $result->get_error_code()), 400);
        }

        wp_send_json_success(array(
            'attachment_id' => $attachment_id,
            'alt' => (string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
        ));
    }

    /**
     * The page builder that owns this post's layout, or '' for the block or
     * classic editor.
     *
     * @param WP_Post $post Post.
     * @return string elementor|divi|wpbakery|beaver|fusion|''
     */
    public static function builder_name($post)
    {
        $content = (string) $post->post_content;
        if ('builder' === get_post_meta($post->ID, '_elementor_edit_mode', true)) {
            return 'elementor';
        }
        if ('on' === get_post_meta($post->ID, '_et_pb_use_builder', true) || false !== strpos($content, '[et_pb_')) {
            return 'divi';
        }
        if (false !== strpos($content, '[vc_')) {
            return 'wpbakery';
        }
        if (get_post_meta($post->ID, '_fl_builder_enabled', true)) {
            return 'beaver';
        }
        if (false !== strpos($content, '[fusion_')) {
            return 'fusion';
        }
        return '';
    }

    /**
     * Where "Show on page" goes: the permalink, or the preview while the post
     * is not published.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private static function page_url($post)
    {
        if ('publish' === $post->post_status) {
            return (string) get_permalink($post);
        }
        return (string) get_preview_post_link($post);
    }

    /**
     * Whether the current user dismissed "How this works".
     *
     * @return bool
     */
    private function howto_dismissed()
    {
        return (bool) get_user_meta(get_current_user_id(), self::HOWTO_META, true);
    }

    /**
     * Whether PRO renders its AI internal-links panel in this tab.
     *
     * Gated through a filter (default false), NOT a direct can_use() call: on a
     * FREE-only install premium_active can be stale-true (the LicenseManager that
     * clears it lives in PRO), so a can_use() gate would fire the action with no
     * PRO listener and render an empty panel. The filter only flips true when PRO
     * is present AND licensed.
     *
     * @return bool
     */
    private function pro_links_panel_enabled()
    {
        return (bool) apply_filters('tamrank_content_ai_links_enabled', false);
    }

    /**
     * The v8 copy, English source per key. One list for the localized script and
     * for tests/content-tab-i18n-parity.php, which checks nl, de and fr for every
     * key here. Placeholders are filled in content-tab.js (%s, %d, %1$s ...).
     *
     * @return array<string,string> key => translated string
     */
    public static function get_v8_strings()
    {
        return array(
            // Layers
            'ct8_layer_basics' => tamrank__('ct8_layer_basics', 'The basics'),
            'ct8_layer_basics_def' => tamrank__('ct8_layer_basics_def', 'Without these the page can’t do its job.'),
            'ct8_layer_found' => tamrank__('ct8_layer_found', 'Getting found'),
            'ct8_layer_found_def' => tamrank__('ct8_layer_found_def', 'Helps readers and search engines see what the page is about and where it leads.'),
            'ct8_layer_finish' => tamrank__('ct8_layer_finish', 'Finishing touches'),
            'ct8_layer_finish_def' => tamrank__('ct8_layer_finish_def', 'Makes a good page nicer to read. Never urgent.'),

            // Head
            'ct8_score_label' => tamrank__('ct8_score_label', 'Content score'),
            'ct8_for_keyword' => tamrank__('ct8_for_keyword', 'for “%s”'),
            'ct8_no_keyword' => tamrank__('ct8_no_keyword', 'No focus keyword yet. Set one in the SEO tab to check how the text uses it.'),
            'ct8_no_score' => tamrank__('ct8_no_score', 'No score yet. Set a focus keyword in the SEO tab to see how well your text uses it.'),
            'ct8_set_keyword' => tamrank__('ct8_set_keyword', 'Set focus keyword'),
            'ct8_upd_save' => tamrank__('ct8_upd_save', 'Updates when you save the page'),
            'ct8_upd_type' => tamrank__('ct8_upd_type', 'Updates while you write'),
            'ct8_reanalyze' => tamrank__('ct8_reanalyze', 'Re-analyze'),
            'ct8_analyzing' => tamrank__('ct8_analyzing', 'Analyzing'),
            'ct8_error' => tamrank__('ct8_error', 'Couldn’t analyze just now. Try again.'),
            'ct8_reanalyzed' => tamrank__('ct8_reanalyzed', 'Analysis updated.'),
            /* translators: %d: seconds until the page can be fetched again */
            'ct8_again_in' => tamrank__('ct8_again_in', 'Again in %d s'),
            /* translators: %d: seconds until the page can be fetched again */
            'ct8_throttled' => tamrank__('ct8_throttled', 'TamRank just fetched this page, so this analysis used what it already had. You can analyze again in %d seconds.'),
            // The live page could not be read (1.3.15): gated = coming-soon,
            // maintenance or login gate (401/403/503); error = no answer.
            'ct8_fetchfail_title' => tamrank__('ct8_fetchfail_title', 'We couldn’t view your page.'),
            'ct8_fetchfail_gated' => tamrank__('ct8_fetchfail_gated', 'Your site is currently only visible to you (for example because of a "coming soon" or maintenance mode). Because of that we miss your title and images, and some of the tips below aren’t right.'),
            'ct8_fetchfail_error' => tamrank__('ct8_fetchfail_error', 'Your site didn’t respond when we tried to open it. Because of that we miss your title and images, and some of the tips below aren’t right.'),
            'ct8_fetchfail_retry' => tamrank__('ct8_fetchfail_retry', 'Is your site live? Then click "Re-analyze".'),
            /* translators: %s: HTTP status or error code, e.g. "HTTP 503" */
            'ct8_fetchfail_tech' => tamrank__('ct8_fetchfail_tech', 'Technical info: %s'),
            'ct8_band_excellent' => tamrank__('ct8_band_excellent', 'Excellent'),
            'ct8_band_good' => tamrank__('ct8_band_good', 'Good'),
            'ct8_band_attention' => tamrank__('ct8_band_attention', 'Needs attention'),
            'ct8_band_improve' => tamrank__('ct8_band_improve', 'Improve'),

            // The sentence
            'ct8_s_none' => tamrank__('ct8_s_none', 'Nothing to change. Your text is in good shape.'),
            'ct8_s_kw_only' => tamrank__('ct8_s_kw_only', 'Nothing else to change. Set a focus keyword to check how the text uses it.'),
            'ct8_s_start' => tamrank__('ct8_s_start', 'Start with %s.'),
            'ct8_s_more_one' => tamrank__('ct8_s_more_one', 'One more thing after that.'),
            'ct8_s_more_many' => tamrank__('ct8_s_more_many', '%s more things after that.'),
            'ct8_s_good' => tamrank__('ct8_s_good', 'Your text is in good shape.'),
            'ct8_s_basics_ok' => tamrank__('ct8_s_basics_ok', 'The basics are in place.'),
            'ct8_s_one_touch' => tamrank__('ct8_s_one_touch', 'One finishing touch left: %s.'),
            'ct8_s_touches' => tamrank__('ct8_s_touches', '%1$s finishing touches left, starting with %2$s.'),
            'ct8_s_one_thing' => tamrank__('ct8_s_one_thing', 'One thing left: %s.'),
            'ct8_s_things' => tamrank__('ct8_s_things', '%1$s things left, starting with %2$s.'),
            'ct8_num_2' => tamrank__('ct8_num_2', 'Two'),
            'ct8_num_3' => tamrank__('ct8_num_3', 'Three'),
            'ct8_num_4' => tamrank__('ct8_num_4', 'Four'),
            'ct8_num_5' => tamrank__('ct8_num_5', 'Five'),
            'ct8_num_6' => tamrank__('ct8_num_6', 'Six'),
            'ct8_num_7' => tamrank__('ct8_num_7', 'Seven'),
            'ct8_num_8' => tamrank__('ct8_num_8', 'Eight'),
            'ct8_num_9' => tamrank__('ct8_num_9', 'Nine'),

            // How this works
            'ct8_howto' => tamrank__('ct8_howto', 'How this works'),
            'ct8_howto_1' => tamrank__('ct8_howto_1', 'Pick a task below'),
            'ct8_howto_2' => tamrank__('ct8_howto_2', 'Change it in your text'),
            'ct8_howto_3' => tamrank__('ct8_howto_3', 'Save the page, the list and score follow'),
            'ct8_howto_3_nokw' => tamrank__('ct8_howto_3_nokw', 'Save the page, the list follows'),
            'ct8_got_it' => tamrank__('ct8_got_it', 'Got it'),

            // Task furniture
            'ct8_toggle' => tamrank__('ct8_toggle', 'Show or hide details'),
            'ct8_why' => tamrank__('ct8_why', 'Why:'),
            'ct8_in_text' => tamrank__('ct8_in_text', 'In your text'),
            'ct8_these_images' => tamrank__('ct8_these_images', 'These images'),
            'ct8_this_image' => tamrank__('ct8_this_image', 'This image'),
            'ct8_these_links' => tamrank__('ct8_these_links', 'Links in your text'),
            'ct8_these_headings' => tamrank__('ct8_these_headings', 'Your subheadings'),
            'ct8_starts_para' => tamrank__('ct8_starts_para', 'Your text starts with'),
            'ct8_longest_para' => tamrank__('ct8_longest_para', 'Your longest paragraph'),
            'ct8_repeated_para' => tamrank__('ct8_repeated_para', 'This paragraph appears twice'),
            'ct8_first_words' => tamrank__('ct8_first_words', 'first %d words'),
            'ct8_words_n' => tamrank__('ct8_words_n', '%d words'),
            'ct8_img_no_alt' => tamrank__('ct8_img_no_alt', 'No description yet'),
            'ct8_img_view' => tamrank__('ct8_img_view', 'View %s larger'),
            'ct8_img_view_close' => tamrank__('ct8_img_view_close', 'Close'),
            'ct8_img_filename' => tamrank__('ct8_img_filename', 'Uses its file name: “%s”'),
            'ct8_img_no_webp' => tamrank__('ct8_img_no_webp', 'Not available as WebP'),
            'ct8_img_no_lazy' => tamrank__('ct8_img_no_lazy', 'Loads straight away'),
            'ct8_img_oversized' => tamrank__('ct8_img_oversized', 'Larger than the spot it’s shown in'),
            'ct8_alt_hint' => tamrank__('ct8_alt_hint', 'Add the description in the image settings of your editor or in the media library.'),
            'ct8_link_hint' => tamrank__('ct8_link_hint', 'Link a phrase to one of your other pages, so readers can go deeper.'),
            'ct8_pro_links' => tamrank__('ct8_pro_links', 'PRO finds sentences in your text that could link to your other posts.'),
            'ct8_pro_alts' => tamrank__('ct8_pro_alts', 'PRO looks at the photo and writes the description for you.'),

            // Footer
            'ct8_works' => tamrank__('ct8_works', 'What already works'),
            'ct8_pass_one' => tamrank__('ct8_pass_one', '1 check passes in total'),
            'ct8_pass_many' => tamrank__('ct8_pass_many', '%d checks pass in total'),
            'ct8_na_one' => tamrank__('ct8_na_one', '1 doesn’t apply here'),
            'ct8_na_many' => tamrank__('ct8_na_many', '%d don’t apply here'),
            'ct8_kw_off' => tamrank__('ct8_kw_off', '%d keyword checks off until you set a focus keyword'),
            'ct8_see_measured' => tamrank__('ct8_see_measured', 'See what was measured'),
            'ct8_hide_measured' => tamrank__('ct8_hide_measured', 'Hide what was measured'),
            'ct8_task_above' => tamrank__('ct8_task_above', 'task above'),
            'ct8_kw_group_off' => tamrank__('ct8_kw_group_off', 'No focus keyword on this page. Set one in the SEO tab if you want these.'),

            // Measured values
            'ct8_v_none' => tamrank__('ct8_v_none', 'None'),
            'ct8_v_yes' => tamrank__('ct8_v_yes', 'Yes'),
            'ct8_v_no' => tamrank__('ct8_v_no', 'No'),
            'ct8_v_in_order' => tamrank__('ct8_v_in_order', 'In order'),
            'ct8_v_not_live' => tamrank__('ct8_v_not_live', 'Not checked while you edit'),
            'ct8_v_assumed' => tamrank__('ct8_v_assumed', 'Not measured, counted as fine'),
            'ct8_v_no_kw' => tamrank__('ct8_v_no_kw', 'Needs a focus keyword'),
            'ct8_v_chars' => tamrank__('ct8_v_chars', '%d characters'),
            'ct8_v_of' => tamrank__('ct8_v_of', '%1$d of %2$d'),
            'ct8_v_times' => tamrank__('ct8_v_times', '%1$d times in %2$d words (%3$s)'),
            'ct8_v_avg' => tamrank__('ct8_v_avg', '%d words on average'),
            'ct8_v_no_h1' => tamrank__('ct8_v_no_h1', 'No main heading'),
            'ct8_v_h1s' => tamrank__('ct8_v_h1s', '%d main headings'),
            'ct8_v_skip' => tamrank__('ct8_v_skip', 'H%1$d after H%2$d'),
            'ct8_v_not_measured' => tamrank__('ct8_v_not_measured', 'Not measured on this page'),
            'ct8_v_no_images' => tamrank__('ct8_v_no_images', 'No images'),
            'ct8_v_no_subheadings' => tamrank__('ct8_v_no_subheadings', 'No subheadings'),
            'ct8_v_no_secondary' => tamrank__('ct8_v_no_secondary', 'None set'),

            // Tasks: title, how the sentence names it (noun), fact, why, what-works line
            'ct8_h1_title' => tamrank__('ct8_h1_title', 'Add a main heading'),
            'ct8_h1_title_many' => tamrank__('ct8_h1_title_many', 'Keep one main heading'),
            'ct8_h1_noun' => tamrank__('ct8_h1_noun', 'a main heading'),
            'ct8_h1_noun_many' => tamrank__('ct8_h1_noun_many', 'one main heading'),
            'ct8_h1_fact' => tamrank__('ct8_h1_fact', 'Your page has no H1. It’s the first thing readers see.'),
            'ct8_h1_fact_many' => tamrank__('ct8_h1_fact_many', 'Your page has %d H1 headings. Readers expect one.'),
            'ct8_h1_why' => tamrank__('ct8_h1_why', 'Without one clear main heading, a reader has to guess what the page is about.'),
            'ct8_h1_works' => tamrank__('ct8_h1_works', 'Your page has one main heading.'),

            'ct8_words_title' => tamrank__('ct8_words_title', 'Write more text'),
            'ct8_words_noun' => tamrank__('ct8_words_noun', 'more text'),
            'ct8_words_fact' => tamrank__('ct8_words_fact', 'The page has %d words. The check looks for at least 300.'),
            'ct8_words_why' => tamrank__('ct8_words_why', 'With very little text, readers and search engines have little to go on.'),
            'ct8_words_works' => tamrank__('ct8_words_works', '%d words: enough to work with.'),

            'ct8_kwintro_title' => tamrank__('ct8_kwintro_title', 'Use your focus keyword at the start'),
            'ct8_kwintro_noun' => tamrank__('ct8_kwintro_noun', 'your keyword in the opening'),
            'ct8_kwintro_fact' => tamrank__('ct8_kwintro_fact', '“%1$s” isn’t in your first %2$d words yet.'),
            'ct8_kwintro_why' => tamrank__('ct8_kwintro_why', 'Someone who lands here wants to see right away that they’re in the right place.'),
            'ct8_kwintro_works' => tamrank__('ct8_kwintro_works', 'Your opening names your focus keyword.'),

            'ct8_h1kw_title' => tamrank__('ct8_h1kw_title', 'Put your focus keyword in the main heading'),
            'ct8_h1kw_noun' => tamrank__('ct8_h1kw_noun', 'your keyword in the main heading'),
            'ct8_h1kw_fact' => tamrank__('ct8_h1kw_fact', 'Your main heading is “%s”.'),
            'ct8_h1kw_fact_none' => tamrank__('ct8_h1kw_fact_none', 'There’s no main heading yet to put it in.'),
            'ct8_h1kw_why' => tamrank__('ct8_h1kw_why', 'The main heading is the first line readers check to see if the page fits their search.'),
            'ct8_h1kw_works' => tamrank__('ct8_h1kw_works', 'Your main heading names your focus keyword.'),

            'ct8_links_title' => tamrank__('ct8_links_title', 'Link to one of your other pages'),
            'ct8_links_noun' => tamrank__('ct8_links_noun', 'a link to another page'),
            'ct8_links_fact' => tamrank__('ct8_links_fact', 'Nothing on this page leads to the rest of your site yet.'),
            'ct8_links_fact_ext_one' => tamrank__('ct8_links_fact_ext_one', 'Nothing on this page leads to the rest of your site yet. The only link goes to %s.'),
            'ct8_links_fact_ext_many' => tamrank__('ct8_links_fact_ext_many', 'Nothing on this page leads to the rest of your site yet. %d links go to other sites.'),
            'ct8_links_why' => tamrank__('ct8_links_why', 'Readers want somewhere to go next, and search engines follow links to find your other pages.'),
            'ct8_links_works_one' => tamrank__('ct8_links_works_one', 'A link leads to another page on your site.'),
            'ct8_links_works_many' => tamrank__('ct8_links_works_many', '%d links lead to other pages on your site.'),

            'ct8_alts_title_one' => tamrank__('ct8_alts_title_one', 'Describe 1 image'),
            'ct8_alts_title_many' => tamrank__('ct8_alts_title_many', 'Describe %d images'),
            'ct8_alts_noun' => tamrank__('ct8_alts_noun', 'the image descriptions'),
            'ct8_alts_fact' => tamrank__('ct8_alts_fact', '%1$d of %2$d images have no real description (alt text).'),
            'ct8_alts_fact_one' => tamrank__('ct8_alts_fact_one', '1 of %d images has no real description (alt text).'),
            'ct8_alts_fact_single' => tamrank__('ct8_alts_fact_single', 'Your image has no real description (alt text).'),
            'ct8_alts_fact_all' => tamrank__('ct8_alts_fact_all', 'None of your %d images has a real description (alt text).'),
            'ct8_alts_why' => tamrank__('ct8_alts_why', 'A short description tells screen readers and search engines what the photo shows.'),
            'ct8_alts_works_one' => tamrank__('ct8_alts_works_one', 'Your image has a description.'),
            'ct8_alts_works_many' => tamrank__('ct8_alts_works_many', 'All %d images have a description.'),

            'ct8_h2_title' => tamrank__('ct8_h2_title', 'Add subheadings'),
            'ct8_h2_noun' => tamrank__('ct8_h2_noun', 'subheadings'),
            'ct8_h2_fact' => tamrank__('ct8_h2_fact', 'Your text has no H2 subheadings yet.'),
            'ct8_h2_why' => tamrank__('ct8_h2_why', 'Subheadings let readers scan the page and jump to the part they need.'),
            'ct8_h2_works_one' => tamrank__('ct8_h2_works_one', '1 subheading splits the page into parts.'),
            'ct8_h2_works_many' => tamrank__('ct8_h2_works_many', '%d subheadings split the page into clear parts.'),

            'ct8_kwh2_title' => tamrank__('ct8_kwh2_title', 'Use your focus keyword in a subheading'),
            'ct8_kwh2_noun' => tamrank__('ct8_kwh2_noun', 'your keyword in a subheading'),
            'ct8_kwh2_fact' => tamrank__('ct8_kwh2_fact', 'None of your %1$d subheadings (H2) mentions “%2$s”.'),
            'ct8_kwh2_fact_none' => tamrank__('ct8_kwh2_fact_none', 'There are no H2 subheadings yet to put it in.'),
            'ct8_kwh2_why' => tamrank__('ct8_kwh2_why', 'A subheading with the keyword tells readers this part answers their question.'),
            'ct8_kwh2_works' => tamrank__('ct8_kwh2_works', 'A subheading names your focus keyword.'),

            'ct8_kwfreq_title' => tamrank__('ct8_kwfreq_title', 'Mention your focus keyword once more'),
            'ct8_kwfreq_noun' => tamrank__('ct8_kwfreq_noun', 'one more mention of your keyword'),
            'ct8_kwfreq_fact_zero' => tamrank__('ct8_kwfreq_fact_zero', '“%s” doesn’t appear in the text yet. The check looks for at least 2 times.'),
            'ct8_kwfreq_fact_one' => tamrank__('ct8_kwfreq_fact_one', '“%s” appears once. The check looks for at least 2 times.'),
            'ct8_kwfreq_why' => tamrank__('ct8_kwfreq_why', 'Naming the topic more than once shows what the page is about.'),
            'ct8_kwfreq_works' => tamrank__('ct8_kwfreq_works', 'Your focus keyword appears %d times.'),

            'ct8_kwdens_title_low' => tamrank__('ct8_kwdens_title_low', 'Use your focus keyword a bit more'),
            'ct8_kwdens_title_high' => tamrank__('ct8_kwdens_title_high', 'Use your focus keyword less often'),
            'ct8_kwdens_noun_low' => tamrank__('ct8_kwdens_noun_low', 'a few more mentions of your keyword'),
            'ct8_kwdens_noun_high' => tamrank__('ct8_kwdens_noun_high', 'fewer mentions of your keyword'),
            'ct8_kwdens_fact' => tamrank__('ct8_kwdens_fact', '“%1$s” appears %2$d times in %3$d words (%4$s). The check looks for 0.5 to 3 percent.'),
            'ct8_kwdens_why_low' => tamrank__('ct8_kwdens_why_low', 'Mentioning the topic a few times keeps the page clearly about it.'),
            'ct8_kwdens_why_high' => tamrank__('ct8_kwdens_why_high', 'A phrase repeated too often reads unnatural.'),
            'ct8_kwdens_works' => tamrank__('ct8_kwdens_works', 'Your focus keyword makes up %s of the text: natural.'),

            'ct8_kwvar_title' => tamrank__('ct8_kwvar_title', 'Use other forms of your focus keyword'),
            'ct8_kwvar_noun' => tamrank__('ct8_kwvar_noun', 'other forms of your keyword'),
            'ct8_kwvar_fact' => tamrank__('ct8_kwvar_fact', 'The text uses no other forms of the words in “%s”, like a plural.'),
            'ct8_kwvar_why' => tamrank__('ct8_kwvar_why', 'Other forms of the same words read naturally and still say what the page is about.'),
            'ct8_kwvar_works' => tamrank__('ct8_kwvar_works', 'Other forms of your focus keyword appear in the text.'),

            'ct8_altkw_title' => tamrank__('ct8_altkw_title', 'Use your focus keyword in an image description'),
            'ct8_altkw_noun' => tamrank__('ct8_altkw_noun', 'your keyword in an image description'),
            'ct8_altkw_fact' => tamrank__('ct8_altkw_fact', 'None of your image descriptions mentions “%s”.'),
            'ct8_altkw_why' => tamrank__('ct8_altkw_why', 'A description with the keyword ties the photo to the topic of the page.'),
            'ct8_altkw_works' => tamrank__('ct8_altkw_works', 'An image description names your focus keyword.'),

            'ct8_order_title' => tamrank__('ct8_order_title', 'Put the headings in order'),
            'ct8_order_noun' => tamrank__('ct8_order_noun', 'the heading order'),
            'ct8_order_fact' => tamrank__('ct8_order_fact', 'An H%1$d follows an H%2$d at “%3$s”, so a level is skipped.'),
            'ct8_order_why' => tamrank__('ct8_order_why', 'Headings in order help readers and screen readers follow the structure.'),
            'ct8_order_works' => tamrank__('ct8_order_works', 'Your headings are in order.'),

            'ct8_spam_title' => tamrank__('ct8_spam_title', 'Check your links to other sites'),
            'ct8_spam_noun' => tamrank__('ct8_spam_noun', 'a check of your links to other sites'),
            'ct8_spam_fact_one' => tamrank__('ct8_spam_fact_one', '1 link to another site looks like spam.'),
            'ct8_spam_fact_many' => tamrank__('ct8_spam_fact_many', '%d links to other sites look like spam.'),
            'ct8_spam_why' => tamrank__('ct8_spam_why', 'Links to dubious sites make a page look less trustworthy.'),
            'ct8_spam_works' => tamrank__('ct8_spam_works', 'Your links to other sites look fine.'),

            'ct8_para_title' => tamrank__('ct8_para_title', 'Split a long paragraph'),
            'ct8_para_noun' => tamrank__('ct8_para_noun', 'the long paragraph'),
            'ct8_para_fact' => tamrank__('ct8_para_fact', 'Your longest paragraph is %d words. The check looks for at most 150.'),
            'ct8_para_fact_many' => tamrank__('ct8_para_fact_many', '%1$d paragraphs run over 150 words. The longest is %2$d.'),
            'ct8_para_why' => tamrank__('ct8_para_why', 'Long blocks read heavy, especially on a phone. Worth doing, not urgent.'),
            'ct8_para_works' => tamrank__('ct8_para_works', 'No paragraph runs long.'),

            'ct8_wall_title' => tamrank__('ct8_wall_title', 'Break up a block of text'),
            'ct8_wall_noun' => tamrank__('ct8_wall_noun', 'the block of text'),
            'ct8_wall_fact_one' => tamrank__('ct8_wall_fact_one', 'One paragraph runs over 200 words.'),
            'ct8_wall_fact_many' => tamrank__('ct8_wall_fact_many', '%d paragraphs run over 200 words.'),
            'ct8_wall_works' => tamrank__('ct8_wall_works', 'No block of text runs over 200 words.'),

            'ct8_heavy_title' => tamrank__('ct8_heavy_title', 'Make your photos lighter'),
            'ct8_heavy_noun' => tamrank__('ct8_heavy_noun', 'lighter photos'),
            'ct8_heavy_fact' => tamrank__('ct8_heavy_fact', '%1$d of %2$d photos weigh more than 300 KB.'),
            'ct8_heavy_why' => tamrank__('ct8_heavy_why', 'Heavy photos slow the page down, mostly on a phone.'),
            'ct8_heavy_works' => tamrank__('ct8_heavy_works', 'Your photos are light enough.'),

            'ct8_webp_title' => tamrank__('ct8_webp_title', 'Offer your images as WebP'),
            'ct8_webp_noun' => tamrank__('ct8_webp_noun', 'WebP images'),
            'ct8_webp_fact' => tamrank__('ct8_webp_fact', 'Only %1$d of %2$d images are available as WebP.'),
            'ct8_webp_why' => tamrank__('ct8_webp_why', 'WebP files are smaller, so the page loads faster.'),
            'ct8_webp_works' => tamrank__('ct8_webp_works', '%1$d of %2$d images are available as WebP.'),

            'ct8_big_title' => tamrank__('ct8_big_title', 'Use smaller image sizes'),
            'ct8_big_noun' => tamrank__('ct8_big_noun', 'smaller image sizes'),
            'ct8_big_fact' => tamrank__('ct8_big_fact', '%d images are much larger than the spot they’re shown in.'),
            'ct8_big_why' => tamrank__('ct8_big_why', 'A photo larger than its spot costs load time and shows no extra detail.'),
            'ct8_big_works' => tamrank__('ct8_big_works', 'Your images are not larger than needed.'),

            'ct8_lazy_title' => tamrank__('ct8_lazy_title', 'Let images load when they’re needed'),
            'ct8_lazy_noun' => tamrank__('ct8_lazy_noun', 'lazy loading for images'),
            'ct8_lazy_fact' => tamrank__('ct8_lazy_fact', '%1$d of %2$d images load straight away.'),
            'ct8_lazy_why' => tamrank__('ct8_lazy_why', 'Images further down can wait until the reader gets there, so the top loads faster.'),
            'ct8_lazy_works' => tamrank__('ct8_lazy_works', 'Images further down load when they’re needed.'),

            'ct8_img_title' => tamrank__('ct8_img_title', 'Add an image'),
            'ct8_img_noun' => tamrank__('ct8_img_noun', 'an image'),
            'ct8_img_fact' => tamrank__('ct8_img_fact', 'The page has no images yet.'),
            'ct8_img_why' => tamrank__('ct8_img_why', 'A photo helps readers picture what you describe.'),
            'ct8_img_works_one' => tamrank__('ct8_img_works_one', '1 image supports the text.'),
            'ct8_img_works_many' => tamrank__('ct8_img_works_many', '%d images support the text.'),

            'ct8_introlen_title' => tamrank__('ct8_introlen_title', 'Write a longer opening'),
            'ct8_introlen_noun' => tamrank__('ct8_introlen_noun', 'a longer opening'),
            'ct8_introlen_fact' => tamrank__('ct8_introlen_fact', 'Your opening is %d words. The check looks for at least 50.'),
            'ct8_introlen_why' => tamrank__('ct8_introlen_why', 'A full opening tells readers what they get before they scroll.'),
            'ct8_introlen_works' => tamrank__('ct8_introlen_works', 'Your opening is long enough.'),

            'ct8_introsum_title' => tamrank__('ct8_introsum_title', 'Open with a short summary'),
            'ct8_introsum_noun' => tamrank__('ct8_introsum_noun', 'a short summary at the start'),
            'ct8_introsum_fact' => tamrank__('ct8_introsum_fact', 'Your opening is %d words. The check looks for at least 30 to sum up the page.'),
            'ct8_introsum_why' => tamrank__('ct8_introsum_why', 'Readers decide in the first lines whether the page is for them.'),
            'ct8_introsum_works' => tamrank__('ct8_introsum_works', 'Your opening sums up the page.'),

            'ct8_stock_title' => tamrank__('ct8_stock_title', 'Start without a stock phrase'),
            'ct8_stock_noun' => tamrank__('ct8_stock_noun', 'an opening without a stock phrase'),
            'ct8_stock_fact' => tamrank__('ct8_stock_fact', 'Your text opens with “%s”. Readers tend to skip phrases like that.'),
            'ct8_stock_why' => tamrank__('ct8_stock_why', 'The first words are the best place for what the page offers.'),
            'ct8_stock_works' => tamrank__('ct8_stock_works', 'Your opening skips stock phrases.'),

            'ct8_sent_title' => tamrank__('ct8_sent_title', 'Shorten some sentences'),
            'ct8_sent_noun' => tamrank__('ct8_sent_noun', 'shorter sentences'),
            'ct8_sent_fact' => tamrank__('ct8_sent_fact', 'Your sentences average %d words. The check looks for at most 25.'),
            'ct8_sent_why' => tamrank__('ct8_sent_why', 'Shorter sentences are easier to follow, especially on a phone.'),
            'ct8_sent_works' => tamrank__('ct8_sent_works', 'Your sentences average %d words: easy to follow.'),

            'ct8_dup_title' => tamrank__('ct8_dup_title', 'Remove a repeated paragraph'),
            'ct8_dup_noun' => tamrank__('ct8_dup_noun', 'the repeated paragraph'),
            'ct8_dup_fact' => tamrank__('ct8_dup_fact', 'A paragraph appears twice in your text.'),
            'ct8_dup_why' => tamrank__('ct8_dup_why', 'Repeated text makes readers wonder if they missed something.'),
            'ct8_dup_works' => tamrank__('ct8_dup_works', 'No paragraph is repeated.'),

            'ct8_duph_title' => tamrank__('ct8_duph_title', 'Give each heading its own text'),
            'ct8_duph_noun' => tamrank__('ct8_duph_noun', 'headings with their own text'),
            'ct8_duph_fact' => tamrank__('ct8_duph_fact', 'Two headings have the same text: “%s”.'),
            'ct8_duph_why' => tamrank__('ct8_duph_why', 'Different headings help readers tell the parts apart.'),
            'ct8_duph_works' => tamrank__('ct8_duph_works', 'Every heading has its own text.'),

            'ct8_oneword_title' => tamrank__('ct8_oneword_title', 'Make a one-word heading clearer'),
            'ct8_oneword_noun' => tamrank__('ct8_oneword_noun', 'a clearer one-word heading'),
            'ct8_oneword_fact_one' => tamrank__('ct8_oneword_fact_one', 'The heading “%s” is a single word.'),
            'ct8_oneword_fact_many' => tamrank__('ct8_oneword_fact_many', '%1$d headings are a single word, like “%2$s”.'),
            'ct8_oneword_why' => tamrank__('ct8_oneword_why', 'A few more words tell readers what the part is about.'),
            'ct8_oneword_works' => tamrank__('ct8_oneword_works', 'No heading is a single word.'),

            'ct8_caps_title' => tamrank__('ct8_caps_title', 'Write a heading in normal case'),
            'ct8_caps_noun' => tamrank__('ct8_caps_noun', 'a heading in normal case'),
            'ct8_caps_fact' => tamrank__('ct8_caps_fact', '“%s” is written in capitals.'),
            'ct8_caps_why' => tamrank__('ct8_caps_why', 'Text in capitals reads like shouting and is harder to read.'),
            'ct8_caps_works' => tamrank__('ct8_caps_works', 'No heading is written in capitals.'),

            'ct8_h1len_title' => tamrank__('ct8_h1len_title', 'Shorten the main heading'),
            'ct8_h1len_noun' => tamrank__('ct8_h1len_noun', 'a shorter main heading'),
            'ct8_h1len_fact' => tamrank__('ct8_h1len_fact', 'Your main heading is %d characters. The check looks for at most 70.'),
            'ct8_h1len_why' => tamrank__('ct8_h1len_why', 'A short main heading is quick to read and fits on a phone screen.'),
            'ct8_h1len_works' => tamrank__('ct8_h1len_works', 'Your main heading is %d characters.'),

            'ct8_depth_title' => tamrank__('ct8_depth_title', 'Add more depth'),
            'ct8_depth_noun' => tamrank__('ct8_depth_noun', 'more depth'),
            'ct8_depth_fact' => tamrank__('ct8_depth_fact', 'The page has %d words. The check looks for 500 or more.'),
            'ct8_depth_why' => tamrank__('ct8_depth_why', 'More depth helps readers who want the full picture. Only if you have more to say.'),
            'ct8_depth_works' => tamrank__('ct8_depth_works', '%d words: room for depth.'),
            // Page type and product photo (analyzer tasks, since 1.3.12).
            'ct8_pt_artikel' => tamrank__('ct8_pt_artikel', 'article'),
            'ct8_pt_pagina' => tamrank__('ct8_pt_pagina', 'page'),
            'ct8_pt_product' => tamrank__('ct8_pt_product', 'product page'),
            'ct8_pt_overzicht' => tamrank__('ct8_pt_overzicht', 'overview page'),
            'ct8_pt_home' => tamrank__('ct8_pt_home', 'your homepage'),
            'ct8_pt_over' => tamrank__('ct8_pt_over', 'about page'),
            'ct8_pt_contact' => tamrank__('ct8_pt_contact', 'contact page'),
            'ct8_pt_read_artikel' => tamrank__('ct8_pt_read_artikel', 'Read as an article'),
            'ct8_pt_read_pagina' => tamrank__('ct8_pt_read_pagina', 'Read as a page'),
            'ct8_pt_read_product' => tamrank__('ct8_pt_read_product', 'Read as a product page'),
            'ct8_pt_read_overzicht' => tamrank__('ct8_pt_read_overzicht', 'Read as an overview page'),
            'ct8_pt_read_home' => tamrank__('ct8_pt_read_home', 'Read as your homepage'),
            'ct8_pt_read_over' => tamrank__('ct8_pt_read_over', 'Read as an about page'),
            'ct8_pt_read_contact' => tamrank__('ct8_pt_read_contact', 'Read as a contact page'),
            'ct8_prod_title' => tamrank__('ct8_prod_title', 'Add a product photo'),
            'ct8_prod_fact' => tamrank__('ct8_prod_fact', 'This product page has no photo yet.'),
            'ct8_prod_why' => tamrank__('ct8_prod_why', 'Shoppers want to see what they buy before they decide.'),
            'ct8_prod_noun' => tamrank__('ct8_prod_noun', 'a product photo'),
            'ct8_img_title' => tamrank__('ct8_img_title', 'Add an image'),
            'ct8_img_fact' => tamrank__('ct8_img_fact', 'This page has no image yet.'),
            'ct8_img_why' => tamrank__('ct8_img_why', 'An image shows what the page is about at a glance and breaks up the text.'),
            'ct8_img_noun' => tamrank__('ct8_img_noun', 'an image'),

            // The tab around the analyzer tasks (brief B, since 1.3.12).
            'ct8_change' => tamrank__('ct8_change', 'Change'),
            'ct8_change_title' => tamrank__('ct8_change_title', 'Pick the page type in the Schema tab'),
            'ct8_when_done' => tamrank__('ct8_when_done', '%d when the list is done'),
            'ct8_show_in_text' => tamrank__('ct8_show_in_text', 'Show in text'),
            'ct8_show_on_page' => tamrank__('ct8_show_on_page', 'Show on page'),
            'ct8_not_found' => tamrank__('ct8_not_found', 'Couldn’t find this spot in the editor.'),
            'ct8_block_only' => tamrank__('ct8_block_only', 'The block is selected, but the exact spot in it couldn’t be highlighted.'),
            'ct8_pages_fit' => tamrank__('ct8_pages_fit', 'Pages on your site that fit this text'),
            'ct8_link_hint_pages' => tamrank__('ct8_link_hint_pages', 'Link a phrase to one of these, so readers can go deeper.'),
            'ct8_link_copy' => tamrank__('ct8_link_copy', 'Copy the link to this page'),
            'ct8_link_copied' => tamrank__('ct8_link_copied', 'Link copied. Select a phrase in your text and press %s.'),
            'ct8_link_copy_failed' => tamrank__('ct8_link_copy_failed', 'Couldn’t copy the link. The address is %s.'),
            'ct8_alt_placeholder' => tamrank__('ct8_alt_placeholder', 'What does the photo show?'),
            'ct8_alt_label' => tamrank__('ct8_alt_label', 'Description of %s'),
            'ct8_alt_in_text' => tamrank__('ct8_alt_in_text', 'Also put it on the image in your text'),
            'ct8_save' => tamrank__('ct8_save', 'Save'),
            'ct8_saving' => tamrank__('ct8_saving', 'Saving'),
            'ct8_alt_saved_lib' => tamrank__('ct8_alt_saved_lib', 'Saved with the image in your library. The image in your text keeps its own description.'),
            'ct8_alt_saved_both' => tamrank__('ct8_alt_saved_both', 'Saved with the image in your library and on the image in your text. Update the page to apply it.'),
            'ct8_alt_err_save' => tamrank__('ct8_alt_err_save', 'Couldn’t save the description. Try again.'),
            'ct8_alt_err_image' => tamrank__('ct8_alt_err_image', 'This image is not in your media library.'),
            'ct8_alt_err_empty' => tamrank__('ct8_alt_err_empty', 'Type a description first.'),
            'ct8_alt_external' => tamrank__('ct8_alt_external', 'This image isn’t in your media library. Add the description in your editor.'),
            'ct8_na_type' => tamrank__('ct8_na_type', 'Not a task for this type of page'),
        );
    }

    /**
     * Render de Content tab content
     *
     * PHP renders the frame, the score line and the first analysis as JSON;
     * content-tab.js draws the sentence, the list and the footer from that JSON
     * straight away, and redraws from every later analysis (one render path).
     *
     * @param WP_Post $post Het huidige post object
     */
    public function render($post)
    {
        // Haal focus zoekwoord op
        $focus_keyword = get_post_meta($post->ID, '_tam_rank_focus_keyword', true);

        // Initiële analyse (server-side)
        // We gebruiken de ruwe post_content - de analyzer zal shortcodes renderen indien nodig
        // PHP 8.1+ null-safe: zorg dat content altijd een string is
        $content = isset($post->post_content) ? (string) $post->post_content : '';

        // Voor Divi/page builders: haal ook de gerenderde content op voor betere image detectie
        // Dit zorgt ervoor dat [et_pb_image] shortcodes worden omgezet naar <img> tags
        if ($content !== '' && (strpos($content, '[et_pb_') !== false || strpos($content, '[vc_') !== false)) {
            // Render de content via the_content filter om shortcodes te verwerken
            $rendered_content = apply_filters('the_content', $content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core 'the_content' filter, not a custom plugin hook
            // Gebruik de gerenderde content als die img tags bevat
            if (strpos($rendered_content, '<img') !== false) {
                $content = $rendered_content;
            }
        }

        $this->analyzer()->set_input_source('saved_post');
        $initial_analysis = $this->analyzer()->analyze($content, $focus_keyword, $post->ID);
        $score = intval($initial_analysis['score']);
        $band = $this->get_score_band($score);
        $strings = self::get_v8_strings();
        ?>

        <div class="tam-content-tab tr-ct" id="tam-content-tab" data-tr-content-score="<?php echo esc_attr($score); ?>">
            <div class="tr-ct__panel">
                <div class="tr-ct__card" id="tr-ct-card" aria-live="polite">
                    <div class="tr-ct__head">
                        <div>
                            <?php if (tam_rank_post_has_focus_keyword($post->ID)) : ?>
                            <div class="tr-ct__meta">
                                <span class="tr-ct__eyebrow"><?php echo esc_html($strings['ct8_score_label']); ?></span>
                                <span class="tr-ct__sc"><b id="content-score-value"><?php echo esc_html($score); ?></b><small>/100</small></span>
                                <span class="tr-ct__band" data-band="<?php echo esc_attr($band); ?>"><?php echo esc_html($strings['ct8_band_' . $band]); ?></span>
                                <?php if (!empty($initial_analysis['page_type']['read_as'])) : ?>
                                <span class="tr-ct__sep" aria-hidden="true">·</span><span><?php echo esc_html($initial_analysis['page_type']['read_as']); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php else : ?>
                            <?php // No focus keyword: no score, one quiet line (content-tab.js adds the link). ?>
                            <div class="tr-ct__meta tr-ct__meta--nokw"><span class="tr-ct__eyebrow"><?php echo esc_html($strings['ct8_score_label']); ?></span><span class="tr-ct__sep" aria-hidden="true">·</span><span><?php echo esc_html($strings['ct8_no_score']); ?></span></div>
                            <?php endif; ?>
                        </div>
                        <div class="tr-ct__actions">
                            <button type="button" id="content-reanalyze-btn" class="tr-btn tr-btn--ghost tr-btn--sm">
                                <?php echo wp_kses($this->render_inline_icon('refresh'), tam_rank_kses_svg()); ?>
                                <span><?php echo esc_html($strings['ct8_reanalyze']); ?></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            // PRO slot per task (docs/content-analyse-v8-contract.md section 5):
            // once per task of this first analysis, done tasks included. The
            // element is parked here; content-tab.js moves it under the
            // evidence of its task on every render, so PRO state in it survives
            // a re-analysis.
            ?>
            <div class="tr-ct__slots" id="tr-ct-slots" hidden>
                <?php foreach ((array) $initial_analysis['tasks'] as $task) : ?>
                    <div class="tr-task-slot" data-task-id="<?php echo esc_attr($task['id']); ?>"><?php
                        /**
                         * Markup for one task of the Content tab, shown under its evidence.
                         *
                         * @since 1.3.12
                         * @param string  $task_id Task id, see the contract (image_alt, internal_links, ...).
                         * @param WP_Post $post    The post being edited.
                         * @param array   $task    The task from the first analysis.
                         */
                        do_action('tamrank_content_task_actions', $task['id'], $post, $task);
                    ?></div>
                <?php endforeach; ?>
            </div>
            <script type="application/json" id="tr-ct-initial"><?php echo wp_json_encode($initial_analysis, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

            <?php if ($this->pro_links_panel_enabled()) : ?>
                <!-- AI Internal Linking Suggester: PRO renders the working panel (TamRank_Pro_Content_Links). -->
                <div class="tr-ct__below" id="tr-ct-below">
                    <div class="tam-content-accordion">
                        <button type="button" class="tam-content-accordion-header" data-target="content-ai-links">
                            <?php echo wp_kses($this->render_inline_icon('link'), tam_rank_kses_svg()); ?>
                            <span><?php echo esc_html(tamrank__('AI Internal Link Suggestions', 'AI Internal Link Suggestions')); ?></span>
                            <span class="tam-ai-badge">PRO</span>
                            <?php echo wp_kses($this->render_inline_icon('chevron-down'), tam_rank_kses_svg()); ?>
                        </button>
                        <div class="tam-content-accordion-content" id="content-ai-links" style="display: none;">
                            <?php
                            // Third arg is null: PRO (TamRank_Pro_Content_Links::render_panel)
                            // builds its own cluster graph data and enqueues the renderer.
                            do_action('tamrank_content_ai_links_panel', $post, null);
                            ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Score band, same thresholds as before (the band names did not change).
     *
     * @param int $score Score waarde
     * @return string excellent|good|attention|improve
     */
    private function get_score_band($score)
    {
        if ($score >= 80)
            return 'excellent';
        if ($score >= 60)
            return 'good';
        if ($score >= 40)
            return 'attention';
        return 'improve';
    }

    /**
     * Render inline SVG icon
     *
     * @param string $icon Icon naam
     * @return string SVG HTML
     */
    private function render_inline_icon($icon)
    {
        $icons = array(
            'refresh' => '<svg class="tam-icon tam-icon-refresh" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>',

            'chevron-down' => '<svg class="tam-icon tam-icon-chevron tam-accordion-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',

            'link' => '<svg class="tam-icon tam-icon-link" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M10 13A5 5 0 007.54 17.54L7.54 17.54A5 5 0 0014 17.54L16 15.54M14 11A5 5 0 0016.46 6.46L16.46 6.46A5 5 0 0010 6.46L8 8.46" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        );

        return isset($icons[$icon]) ? $icons[$icon] : '';
    }

    /**
     * Extraheer image IDs uit Elementor JSON data
     *
     * @param string $elementor_data Elementor JSON data string
     * @return string Pseudo-content met wp-image classes voor detectie
     */
    private function extract_elementor_images_from_data($elementor_data)
    {
        $pseudo_content = '';

        // Decode JSON data
        $data = json_decode($elementor_data, true);
        if (!is_array($data)) {
            return '';
        }

        // Recursief zoeken naar image IDs
        $image_ids = $this->find_elementor_image_ids($data);

        // Genereer pseudo-content met wp-image classes zodat de analyzer ze kan vinden
        foreach ($image_ids as $id) {
            $pseudo_content .= ' <img class="wp-image-' . intval($id) . '" src="placeholder" /> ';
        }

        return $pseudo_content;
    }

    /**
     * Recursief zoeken naar image IDs in Elementor data structuur
     *
     * @param array $data Elementor data array
     * @return array Array van image IDs
     */
    private function find_elementor_image_ids($data)
    {
        $ids = array();

        if (!is_array($data)) {
            return $ids;
        }

        foreach ($data as $key => $value) {
            // Check voor image object met id
            if ($key === 'image' && is_array($value) && isset($value['id'])) {
                $ids[] = intval($value['id']);
            }
            // Check voor background_image
            elseif ($key === 'background_image' && is_array($value) && isset($value['id'])) {
                $ids[] = intval($value['id']);
            }
            // Check voor _id (Elementor image widget)
            elseif ($key === 'id' && is_numeric($value) && isset($data['url']) && strpos($data['url'], 'uploads') !== false) {
                $ids[] = intval($value);
            }
            // Recursief zoeken in nested arrays
            elseif (is_array($value)) {
                $nested_ids = $this->find_elementor_image_ids($value);
                $ids = array_merge($ids, $nested_ids);
            }
        }

        return array_unique($ids);
    }
}
