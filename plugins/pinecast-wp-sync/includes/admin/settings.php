<?php

namespace Pinecast\Admin;

use Pinecast\Podcast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Admin settings.
 *
 * The Pinecast settings live under a single menu page (Settings → Pinecast)
 * that routes between three views based on the `action` query arg:
 *
 *   - (no action)  A list of configured podcasts.
 *   - action=new   A form to add a new podcast.
 *   - action=edit  A single podcast's settings.
 *
 * Creating, updating, and deleting podcasts are handled by admin-post.php
 * handlers so we can redirect between views after each action.
 */
class Settings {

    /** @var string Menu/page slug. */
    const SLUG = 'pinecast';


    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        // Add to menu
        add_action('admin_menu', array($this, 'menu'));

        // Form handlers (posted to admin-post.php)
        add_action('admin_post_pinecast_save_podcast', array($this, 'handle_save_podcast'));
        add_action('admin_post_pinecast_delete_podcast', array($this, 'handle_delete_podcast'));
    }


    /**
     * Add to admin menu.
     *
     * @since 1.0.0
     */
    public function menu() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $hook = add_options_page('Pinecast settings', 'Pinecast', 'manage_options', self::SLUG, array($this, 'output'));

        // Runs before any output, so it can safely redirect.
        add_action("load-$hook", array($this, 'maybe_redirect'));
    }


    /**
     * Redirect away from invalid routes before the page renders.
     *
     * @since 2.3.0
     */
    public function maybe_redirect() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $action = isset($_GET['action']) ? $_GET['action'] : '';

        // An edit route pointing at a podcast that doesn't exist goes back to
        // the list rather than rendering an empty form.
        if ($action === 'edit') {
            $id = isset($_GET['podcast']) ? absint($_GET['podcast']) : 0;
            if (!$id || !\Pinecast\get_podcast($id)) {
                wp_safe_redirect($this->page_url(array('message' => 'notfound')));
                exit;
            }
        }
    }


    /**
     * Route the settings page to the correct view.
     *
     * @since 1.0.0
     */
    public function output() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to access this page.', 'pinecast'));
        }

        $action = isset($_GET['action']) ? $_GET['action'] : '';

        switch ($action) {
            case 'new':
                $this->render_add();
                break;

            case 'edit':
                $podcast = \Pinecast\get_podcast(isset($_GET['podcast']) ? absint($_GET['podcast']) : 0);
                if ($podcast instanceof Podcast) {
                    $this->render_edit($podcast);
                } else {
                    $this->render_list();
                }
                break;

            default:
                $this->render_list();
        }
    }


    /**
     * Render the list of podcasts.
     *
     * @since 2.3.0
     */
    private function render_list() {
        $podcasts = \Pinecast\get_podcasts();
        require __DIR__ . '/views/list.php';
    }


    /**
     * Render the "add a podcast" form.
     *
     * @since 2.3.0
     */
    private function render_add() {
        require __DIR__ . '/views/add.php';
    }


    /**
     * Render a single podcast's settings form.
     *
     * @since 2.3.0
     *
     * @param Podcast $podcast Podcast being edited.
     */
    private function render_edit($podcast) {
        require __DIR__ . '/views/edit.php';
    }


    /**
     * Handle creating or updating a podcast.
     *
     * @since 2.3.0
     */
    public function handle_save_podcast() {
        check_admin_referer('pinecast_save_podcast', 'pinecast_nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to do this.', 'pinecast'));
        }

        $src = wp_unslash($_POST);
        $id = isset($src['podcast']) ? absint($src['podcast']) : 0;
        $is_new = !$id;

        if ($is_new) {
            $feed_url = isset($src['feed_url']) ? $src['feed_url'] : '';

            // The front-end enforces an HTML5 URL pattern; this is the
            // server-side backstop.
            if (substr($feed_url, 0, 7) !== 'http://' && substr($feed_url, 0, 8) !== 'https://') {
                wp_safe_redirect($this->page_url(array('action' => 'new', 'message' => 'invalid_url')));
                exit;
            }

            $id = $this->generate_unique_id();
            $podcast = Podcast::create($id, array(
                'name'       => isset($src['name']) ? sanitize_text_field($src['name']) : '',
                'feed_url'   => $feed_url,
                'author_id'  => !empty($src['author_id']) ? absint($src['author_id']) : null,
                'categories' => $this->normalize_terms(isset($src['categories']) ? $src['categories'] : array()),
                // New shows default to the Pinecast "minimal" player, matching
                // the plugin's prior behaviour for newly-added feeds.
                'player_type' => 'minimal',
            ));
            $podcast->update();

            wp_safe_redirect($this->page_url(array('action' => 'edit', 'podcast' => $id, 'message' => 'created')));
            exit;
        }

        $podcast = \Pinecast\get_podcast($id);
        if (!($podcast instanceof Podcast)) {
            wp_safe_redirect($this->page_url(array('message' => 'notfound')));
            exit;
        }

        $this->apply_fields($podcast, $src)->update();

        wp_safe_redirect($this->page_url(array('action' => 'edit', 'podcast' => $id, 'message' => 'saved')));
        exit;
    }


    /**
     * Handle deleting a podcast.
     *
     * @since 2.3.0
     */
    public function handle_delete_podcast() {
        $id = isset($_REQUEST['podcast']) ? absint($_REQUEST['podcast']) : 0;

        check_admin_referer('pinecast_delete_podcast_' . $id);

        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to do this.', 'pinecast'));
        }

        $podcast = \Pinecast\get_podcast($id);
        if ($podcast instanceof Podcast) {
            $podcast->delete();
        }

        wp_safe_redirect($this->page_url(array('message' => 'deleted')));
        exit;
    }


    /**
     * Apply submitted fields to a podcast.
     *
     * Shared by the edit save path. Does not touch the feed URL, which is
     * write-once (rendered readonly, and preserved by Podcast::update()).
     *
     * @since 2.3.0
     *
     * @param Podcast $podcast Podcast to update.
     * @param array   $src     Unslashed request data.
     * @return Podcast The same podcast, for chaining (caller calls ->update()).
     */
    private function apply_fields(Podcast $podcast, array $src) {
        $name = isset($src['name']) ? sanitize_text_field($src['name']) : '';
        if ($name === '') {
            $name = __('A podcast without an interesting name', 'pinecast');
        }

        $podcast
            ->set_name($name)
            ->set_category_ids($this->normalize_terms(isset($src['categories']) ? $src['categories'] : array()))
            ->set_tag_ids($this->normalize_terms(isset($src['tags']) ? $src['tags'] : array()))
            ->set_featured_image(isset($src['featured_image']))
            ->set_sync_option(isset($src['sync_option']) ? $src['sync_option'] : 'sync_all')
            ->set_author_id(!empty($src['author_id']) ? absint($src['author_id']) : null)
            ->set_player_type(isset($src['player_type']) ? $src['player_type'] : 'wordpress')
            ->set_import_as_draft(isset($src['import_as_draft']))
            ->set_transcripts(isset($src['transcripts']) ? $src['transcripts'] : 'off')
            ->set_chapters(isset($src['chapters']) ? $src['chapters'] : 'off');

        return $podcast;
    }


    /**
     * Normalize a submitted list of term IDs to a clean array of ints.
     *
     * Drops the empty-string sentinel emitted by the "No categories/No tags"
     * checkbox (which would otherwise be stored as a bogus term ID of 0).
     *
     * @since 2.3.0
     *
     * @param mixed $raw Raw submitted value.
     * @return int[] Sanitized term IDs.
     */
    private function normalize_terms($raw) {
        return array_values(array_filter(array_map('intval', (array) $raw)));
    }


    /**
     * Generate a podcast ID that isn't already in use.
     *
     * @since 2.3.0
     *
     * @return int A unique 8-digit podcast ID.
     */
    private function generate_unique_id() {
        do {
            $id = mt_rand(10000000, 99999999);
        } while (\Pinecast\get_podcast($id));

        return $id;
    }


    /**
     * Build a URL to the settings page.
     *
     * @since 2.3.0
     *
     * @param array $args Additional query args (e.g. action, podcast, message).
     * @return string Admin URL.
     */
    private function page_url($args = array()) {
        $url = admin_url('options-general.php?page=' . self::SLUG);

        if (!empty($args)) {
            $url = add_query_arg($args, $url);
        }

        return $url;
    }


    /**
     * Echo a whitelisted notice based on the `message` query arg.
     *
     * @since 2.3.0
     */
    private function message_notice() {
        if (empty($_GET['message'])) {
            return;
        }

        $messages = array(
            'created'     => array('success', __('Podcast added. Configure its remaining settings below.', 'pinecast')),
            'saved'       => array('success', __('Settings saved.', 'pinecast')),
            'deleted'     => array('success', __('Podcast deleted.', 'pinecast')),
            'invalid_url' => array('error', __('Please enter a valid feed URL beginning with http:// or https://.', 'pinecast')),
            'notfound'    => array('error', __('That podcast could not be found.', 'pinecast')),
        );

        $key = $_GET['message'];
        if (!isset($messages[$key])) {
            return;
        }

        list($type, $text) = $messages[$key];
        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            esc_attr($type),
            esc_html($text)
        );
    }


    /**
     * Echo the Pinecast logo used as the page heading.
     *
     * @since 2.3.0
     */
    private function logo() {
?>
        <h1 aria-label="Pinecast" class="pinecast-logo">
            <svg width="186" height="40" viewBox="0 0 930 200" fill="none" xmlns="http://www.w3.org/2000/svg" style="display: block; padding: 12px 0 4px;">
                <g fill="#090909">
                    <path d="M22.4406 176.215C16.289 167.509 11.4109 157.982 7.97894 147.915C4.00737 136.293 2.00001 124.13 2.00001 111.73C1.97842 50.1188 52.0547 0 113.614 0C175.173 0 225.249 50.1188 225.249 111.73C225.249 124.109 223.242 136.293 219.27 147.915C215.838 157.982 210.96 167.488 204.809 176.215L185.642 162.649C190.498 155.757 194.34 148.261 197.06 140.311C200.19 131.151 201.787 121.517 201.787 111.73C201.787 63.059 162.222 23.4824 113.614 23.4824C65.0054 23.4824 25.4409 63.0806 25.4409 111.73C25.4409 121.517 27.0381 131.13 30.1679 140.311C32.8875 148.239 36.7296 155.757 41.5861 162.649L22.419 176.215H22.4406Z"/>
                    <path d="M125.365 45.3594H101.902V199.993H125.365V45.3594Z"/>
                    <path d="M52.6836 124.945V101.462C79.7938 101.462 101.853 76.2948 101.853 45.3594H125.316C125.316 89.2565 92.7446 124.945 52.6836 124.945Z"/>
                    <path d="M174.488 124.945C134.448 124.945 101.855 89.2349 101.855 45.3594H125.318C125.318 76.2948 147.377 101.462 174.488 101.462V124.945Z"/>
                    <path d="M41.5508 186.122V162.64C74.8126 162.64 101.88 131.877 101.88 94.0938H125.342C125.342 144.839 87.7418 186.122 41.5508 186.122Z"/>
                    <path d="M185.694 186.122C139.481 186.122 101.902 144.839 101.902 94.0938H125.365C125.365 131.899 152.432 162.64 185.694 162.64V186.122Z"/>
                    <path d="M283.738 176.232V45.75H334.958C344.154 45.75 352.118 47.5214 358.896 51.0643C365.652 54.6072 370.854 59.6407 374.437 66.1648C378.041 72.6889 379.833 80.3579 379.833 89.1935C379.833 97.5106 377.998 104.92 374.329 111.38C370.659 117.839 365.328 122.872 358.313 126.48C351.298 130.088 342.88 131.881 333.081 131.881H308.129V111.38H328.44C336.254 111.38 342.233 109.479 346.312 105.698C350.413 101.918 352.464 96.4089 352.464 89.1935C352.464 82.367 350.543 77.1823 346.701 73.6394C342.858 70.0965 337.505 68.3251 330.685 68.3251H310.568V176.253H283.738V176.232Z"/>
                    <path d="M397.314 69.4064C393.084 69.4064 389.522 68.0455 386.608 65.3019C383.694 62.5799 382.227 59.2099 382.227 55.2349C382.227 51.26 383.651 47.7819 386.5 45.1679C389.349 42.554 392.954 41.2578 397.293 41.2578C401.631 41.2578 405.171 42.554 407.912 45.1679C410.632 47.7819 412.013 51.1304 412.013 55.2349C412.013 59.3395 410.589 62.5583 407.74 65.3019C404.89 68.0455 401.415 69.4064 397.314 69.4064ZM384.277 176.211V82.2602H410.157V176.211H384.277Z"/>
                    <path d="M418.504 176.23V82.279H443.823V102.607L444.017 103.731V176.23H418.504ZM481.078 123.109C481.078 115.656 479.739 110.147 477.084 106.604C474.408 103.061 470.026 101.29 463.961 101.29C457.896 101.29 452.715 103.471 449.24 107.814C445.765 112.156 444.017 118.14 444.017 125.701L441.599 102.78C443.585 95.6944 447.363 90.0344 452.953 85.8218C458.543 81.5877 465.558 79.4922 473.998 79.4922C480.711 79.4922 486.495 81.0044 491.417 84.0504C496.316 87.0964 500.115 91.4386 502.77 97.0986C505.447 102.759 506.763 109.499 506.763 117.319V176.23H481.056V123.109H481.078Z"/>
                    <path d="M566.162 179.039C555.608 179.039 546.326 176.986 538.318 172.882C530.31 168.777 524.094 162.944 519.691 155.362C515.288 147.779 513.086 138.9 513.086 128.704C513.086 119.134 515.05 110.622 518.957 103.169C522.864 95.716 528.454 89.9048 535.728 85.7354C543.002 81.5661 551.658 79.4922 561.716 79.4922C570.523 79.4922 578.207 81.1772 584.725 84.5257C591.244 87.8741 596.208 92.8212 599.619 99.3453C603.029 105.869 604.734 113.733 604.734 122.936V135.228H531.735L531.541 119.76H586.107L582.006 123.497V120.516C582.006 116.174 581.185 112.437 579.588 109.326C577.969 106.215 575.638 103.86 572.595 102.24C569.551 100.62 565.99 99.8206 561.889 99.8206C556.924 99.8206 552.758 100.879 549.413 102.996C546.067 105.113 543.585 108.094 541.966 111.94C540.347 115.785 539.484 120.387 539.354 125.722L538.793 129.265C538.923 138.339 541.793 145.424 547.449 150.523C553.104 155.621 561.198 158.17 571.753 158.17C577.084 158.17 582.329 157.371 587.488 155.751C592.647 154.13 597.136 151.97 601 149.226V169.166C597.158 172.018 592.215 174.394 586.193 176.252C580.171 178.11 573.501 179.039 566.162 179.039Z"/>
                    <path d="M659.373 179.21C649.185 179.21 640.227 177.029 632.457 172.686C624.686 168.344 618.707 162.403 614.477 154.886C610.246 147.368 608.152 138.77 608.152 129.07C608.152 119.37 610.268 110.924 614.477 103.341C618.707 95.7583 624.751 89.8607 632.629 85.6265C640.508 81.414 649.616 79.2969 659.912 79.2969C666.236 79.2969 671.892 79.9882 676.856 81.3492C681.821 82.7101 686.224 84.46 690.087 86.5771V110.621C686.245 107.64 682.166 105.436 677.892 104.011C673.618 102.585 668.805 101.872 663.452 101.872C657.495 101.872 652.336 103.017 647.997 105.328C643.659 107.64 640.292 110.837 637.939 114.92C635.586 119.025 634.399 123.691 634.399 128.897C634.399 134.104 635.586 139.18 637.939 143.35C640.292 147.519 643.745 150.803 648.278 153.222C652.811 155.642 658.293 156.851 664.769 156.851C669.733 156.851 674.503 156.052 679.101 154.432C683.698 152.812 687.605 150.695 690.843 148.102V170.85C686.375 173.594 681.497 175.668 676.23 177.093C670.942 178.519 665.33 179.232 659.373 179.232V179.21Z"/>
                    <path d="M726.047 179.039C719.961 179.039 714.521 177.742 709.751 175.128C704.981 172.514 701.204 168.907 698.484 164.327C695.743 159.726 694.383 154.584 694.383 148.859C694.383 142.638 695.807 137.28 698.657 132.743C701.506 128.207 705.477 124.707 710.571 122.201C715.665 119.717 721.493 118.464 728.076 118.464C734.66 118.464 740.423 119.825 745.02 122.568C749.618 125.312 752.963 128.898 755.079 133.37L752.294 138.403V124.232C752.294 116.779 750.222 111.054 746.056 107.079C741.89 103.104 736.019 101.117 728.465 101.117C722.745 101.117 717.457 102.11 712.535 104.098C707.636 106.085 703.254 108.872 699.412 112.48V89.9264C704.139 86.7076 709.384 84.1584 715.147 82.279C720.91 80.3995 727.17 79.4922 733.861 79.4922C743.056 79.4922 750.934 81.1988 757.518 84.6121C764.101 88.0254 769.087 92.886 772.519 99.1509C775.929 105.437 777.635 112.912 777.635 121.618V176.23H752.316V154.411L754.928 158.516C753.071 164.845 749.596 169.857 744.502 173.53C739.408 177.202 733.257 179.039 726.069 179.039H726.047ZM735.545 161.519C739.02 161.519 742.063 160.892 744.675 159.661C747.287 158.429 749.272 156.679 750.632 154.433C751.992 152.208 752.683 149.767 752.683 147.174C752.683 143.199 751.129 139.894 748.021 137.302C744.912 134.688 740.811 133.392 735.739 133.392C730.407 133.392 726.242 134.666 723.263 137.215C720.284 139.764 718.795 143.156 718.795 147.369C718.795 151.581 720.284 155.167 723.263 157.716C726.242 160.266 730.343 161.54 735.545 161.54V161.519Z"/>
                    <path d="M819.478 179.039C812.657 179.039 806.225 178.11 800.203 176.252C794.181 174.394 788.504 171.586 783.151 167.87V146.613C787.986 150.458 793.447 153.504 799.534 155.751C805.621 157.976 811.319 159.099 816.672 159.099C821.507 159.099 825.198 158.235 827.745 156.485C830.292 154.757 831.565 152.143 831.565 148.665C831.565 146.31 830.788 144.323 829.234 142.702C827.68 141.082 825.112 139.786 821.507 138.792L806.786 134.688C798.843 132.571 792.886 129.352 788.914 124.988C784.943 120.646 782.957 115.115 782.957 108.397C782.957 99.6909 786.411 92.7132 793.296 87.4205C800.181 82.1494 809.398 79.4922 820.946 79.4922C827.529 79.4922 833.443 80.2915 838.732 81.9117C843.998 83.5319 848.747 85.7138 852.977 88.4358V109.131C848.747 106.021 844.041 103.623 838.818 101.959C833.594 100.274 828.328 99.4533 822.996 99.4533C818.399 99.4533 814.924 100.145 812.571 101.506C810.218 102.867 809.031 104.919 809.031 107.662C809.031 109.888 809.83 111.767 811.449 113.258C813.067 114.748 815.614 115.936 819.09 116.8L833.616 120.538C841.926 122.525 848.078 125.852 852.049 130.518C856.021 135.185 858.007 140.996 858.007 147.952C858.007 154.044 856.431 159.445 853.258 164.176C850.085 168.907 845.595 172.558 839.746 175.172C833.918 177.786 827.141 179.082 819.435 179.082L819.478 179.039Z"/>
                    <path d="M878.465 176.2V120.637V103.312H856.492V82.2488H878.465V57.8375L904.173 51.5078V82.2488H928.369V103.312H904.173V120.637V176.2H878.465Z"/>
                </g>
            </svg>
        </h1>
<?php
    }
}
