<?php

namespace Pinecast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

class Podcast {

    /** @var string[] Valid transcript display options. */
    const TRANSCRIPT_OPTIONS = array('off', 'link', 'collapsed', 'inline_above', 'inline_below');

    /** @var string[] Valid chapters display options. */
    const CHAPTERS_OPTIONS = array('off', 'collapsed', 'inline_above', 'inline_below');

    /** @var string[] Attributes of the embed player's <iframe> (see get_pinecast_embed_code()). */
    const EMBED_IFRAME_ATTRIBUTES = array('src', 'seamless', 'height', 'style', 'class', 'data-pinecast-episode', 'frameborder', 'width');

    /** @var string Hosts of the feed URLs that are rewritten between RSS and JSON Feed, as a regex. */
    const FEED_HOSTS = '(?:next\\.)?pinecast\\.com';

    /** @var int ID of the podcast. */
    private $id = null;

    /** @var string Name of the podcast. */
    private $name = null;

    /** @var string Podcast feed URL. */
    private $feed_url = null;

    /** @var int[] Category IDs */
    private $categories = [];

    /** @var int[] Tag IDs */
    private $tags = [];

    /** @var bool Featured image usage */
    private $featured_image = true;

    /** @var string Last time the podcast was synced. */
    private $last_updated = null;

    /** @var string Whether to sync new, recent, or all episodes */
    private $sync_option = 'sync_all';

    /** @var int|null Author ID for posts created from this feed */
    private $author_id = null;

    /** @var string Player type to use for episodes */
    private $player_type = 'wordpress';

    /** @var bool Whether to import episodes as draft posts */
    private $import_as_draft = false;

    /** @var string How to display episode transcripts (one of TRANSCRIPT_OPTIONS) */
    private $transcripts = 'off';

    /** @var string How to display episode chapters (one of CHAPTERS_OPTIONS) */
    private $chapters = 'off';

    /** @var object|null Decoded feed, once it has been fetched. */
    private $feed_data_cache = null;

    /** @var string|null Why the last sync could not read the feed, or null when it could. */
    private $last_error = null;


    /**
     * Constructor.
     */
    public function __construct() {
    }


    /**
     * Get feed ID.
     *
     * @return int Feed ID.
     */
    public function get_id() {
        return $this->id;
    }


    /**
     * Set podcast ID.
     *
     * @param int $id Podcast ID.
     * @return Podcast $this Current object.
     */
    private function set_id($id) {
        $this->id = function_exists('absint') ? absint($id) : intval($id);

        return $this;
    }


    /**
     * Setup podcast.
     */
    public static function create($id, $data) {
        $podcast = new Podcast;

        $podcast
            ->set_id($id)
            ->set_name($data['name'] ?? '')
            ->set_feed_url($data['feed_url'] ?? '')
            ->set_category_ids($data['categories'] ?? array())
            ->set_tag_ids($data['tags'] ?? array())
            ->set_featured_image($data['featured_image'] ?? true)
            ->set_sync_option($data['sync_option'] ?? 'sync_all')
            ->set_author_id($data['author_id'] ?? null)
            ->set_player_type($data['player_type'] ?? 'wordpress')
            ->set_import_as_draft($data['import_as_draft'] ?? false)
            ->set_transcripts($data['transcripts'] ?? 'off')
            ->set_chapters($data['chapters'] ?? 'off')
            ->set_last_updated($data['last_updated'] ?? '')
            ->set_last_error($data['last_error'] ?? null);

        return $podcast;
    }


    /**
     * Save changes made.
     *
     * @return bool True on success, false otherwise.
     */
    public function update() {
        $podcasts = get_option('pinecast_feeds', []);

        $existing = $podcasts[$this->get_id()] ?? null;
        $podcasts[$this->get_id()] = [
            'id'              => $this->get_id(),
            'name'            => $this->get_name(),
            'feed_url'        => $existing ? $existing['feed_url'] : $this->get_feed_url(),
            'categories'      => $this->get_category_ids(),
            'tags'            => $this->get_tag_ids(),
            'featured_image'  => $this->use_featured_image(),
            'last_updated'    => $this->get_last_updated(),
            'sync_option'     => $this->get_sync_option(),
            'author_id'       => $this->get_author_id(),
            'player_type'     => $this->get_player_type(),
            'import_as_draft' => $this->get_import_as_draft(),
            'transcripts'     => $this->get_transcripts(),
            'chapters'        => $this->get_chapters(),
            'last_error'      => $this->get_last_error(),
        ];

        update_option('pinecast_feeds', $podcasts);

        return true;
    }


    /**
     * Delete podcast.
     *
     * @return bool True on success, false otherwise.
     */
    public function delete() {
        $podcasts = get_option('pinecast_feeds', array());

        if (isset($podcasts[$this->get_id()])) {
            unset($podcasts[$this->get_id()]);
        }

        update_option('pinecast_feeds', $podcasts);

        global $wpdb;
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->prefix}postmeta WHERE meta_key = '_pinecast_feed' AND meta_value = %s",
                $this->feed_url
            ),
            OBJECT_K
        );
        $existing_episode_ids = array_keys($results);
        foreach ($existing_episode_ids as $id) {
            wp_delete_post($id);
        }

        return true;
    }


    /**
     * Get podcast name.
     *
     * @return string Podcast name.
     */
    public function get_name() {
        return $this->name;
    }


    /**
     * Set podcast name.
     *
     * @param string $name Podcast name.
     * @return Podcast $this Current object.
     */
    public function set_name($name) {
        $this->name = sanitize_text_field($name);

        return $this;
    }

    /**
     * Get feed URL.
     *
     * @return string The feed URL.
     */
    public function get_feed_url() {
        $url = preg_replace(
            '/^https:\\/\\/(' . self::FEED_HOSTS . ')\\/jsonfeed\\//',
            'https://$1/feed/',
            $this->feed_url
        );

        return $url;
    }


    /**
     * Set feed URL.
     *
     * @param string $url Feed url.
     * @return Podcast $this Current object.
     */
    public function set_feed_url($url) {
        $url = preg_replace_callback(
            '/^https:\\/\\/(' . self::FEED_HOSTS . ')\\/feed\\//i',
            function ($matches) {
                return 'https://' . strtolower($matches[1]) . '/jsonfeed/';
            },
            $url
        );
        $this->feed_url = esc_url_raw($url);

        return $this;
    }


    /**
     * Get the episodes that have a post.
     *
     * Only post meta of posts that still exist is used. Meta left behind by a
     * post that was removed from the database (for example, during a site
     * migration) would otherwise make the sync try to update a post that is
     * not there, and the episode would never get a post again.
     *
     * @return object[] Rows with meta_value (Pinecast episode ID) and post_id, keyed by episode ID.
     */
    private function get_synced_episodes() {
        global $wpdb;

        return $wpdb->get_results(
            "SELECT pm.meta_value, pm.post_id FROM {$wpdb->prefix}postmeta pm"
            . " INNER JOIN {$wpdb->prefix}posts p ON p.ID = pm.post_id"
            . " WHERE pm.meta_key = '_pinecast_id'",
            OBJECT_K
        );
    }


    /**
     * Get the actual feed.
     *
     * Get the feed from Pinecast with the podcast episodes. The feed is fetched
     * once per Podcast object. When the feed cannot be read, the reason is kept
     * (see get_last_error()) and null is returned.
     *
     * @return object|null The decoded feed, or null when it could not be read.
     */
    public function get_feed() {
        if ($this->feed_data_cache !== null) {
            return $this->feed_data_cache;
        }

        $response = wp_remote_get(
            $this->feed_url,
            [
                'user-agent' => 'WordPress; Pinecast Sync Plugin',
                // Large feeds can take longer than the default of 5 seconds.
                'timeout'    => 30,
            ]
        );

        if (is_wp_error($response)) {
            $this->last_error = sprintf(
                /* translators: %s: error message from WordPress's HTTP API */
                __('Could not get the feed: %s', 'pinecast'),
                $response->get_error_message()
            );
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->last_error = sprintf(
                /* translators: %d: HTTP status code */
                __('The feed URL returned HTTP status %d.', 'pinecast'),
                $code
            );
            return null;
        }

        $feed = json_decode(wp_remote_retrieve_body($response));
        if (!is_object($feed) || !isset($feed->items) || !is_array($feed->items)) {
            $this->last_error = __('The feed URL did not return a podcast feed that the plugin can read. Use the RSS feed URL from your Pinecast dashboard.', 'pinecast');
            return null;
        }

        $this->last_error = null;
        $this->feed_data_cache = $feed;

        return $feed;
    }


    /**
     * Get the last sync error.
     *
     * @return string|null Why the last sync could not read the feed, or null when it could.
     */
    public function get_last_error() {
        return $this->last_error;
    }


    /**
     * Set the last sync error.
     *
     * @param string|null $error Why the last sync could not read the feed, or null.
     * @return Podcast $this Current object.
     */
    public function set_last_error($error) {
        $this->last_error = ($error === null || $error === '') ? null : (string) $error;

        return $this;
    }


    /**
     * Get last updated.
     *
     * @return string Time the podcast was last updated/synced.
     */
    public function get_last_updated() {
        return $this->last_updated;
    }


    /**
     * Get the sync option
     *
     * @return string
     */
    public function get_sync_option() {
        return $this->sync_option;
    }


    /**
     * Update last updated.
     *
     * @param string|null $time The time the podcast was last updated on the site. Omit to use current time.
     * @return Podcast Current object.
     */
    public function set_last_updated($time = null) {
        if ($time === null) {
            $time = date('c');
        }

        if (!empty($time)) {
            $this->last_updated = $time;
        }

        return $this;
    }


    /**
     * Update the sync option.
     *
     * @param string $option Whether to sync new, recent, or all episodes
     * @return Podcast Current object.
     */
    public function set_sync_option($option) {
        $this->sync_option = $option;
        return $this;
    }

    /**
     * Get author ID.
     *
     * @return int|null Author ID.
     */
    public function get_author_id() {
        return $this->author_id;
    }

    /**
     * Set author ID.
     *
     * @param int|null $author_id Author ID.
     * @return Podcast $this Current object.
     */
    public function set_author_id($author_id) {
        if ($author_id === null || $author_id === '') {
            $this->author_id = null;
        } else {
            $this->author_id = absint($author_id);
        }

        return $this;
    }

    /**
     * Get player type.
     *
     * @return string Player type.
     */
    public function get_player_type() {
        return $this->player_type;
    }

    /**
     * Set player type.
     *
     * @param string $player_type Player type.
     * @return Podcast $this Current object.
     */
    public function set_player_type($player_type) {
        $this->player_type = sanitize_text_field($player_type);
        return $this;
    }

    /**
     * Get import as draft setting.
     *
     * @return bool Whether episodes should be imported as drafts.
     */
    public function get_import_as_draft() {
        return $this->import_as_draft;
    }

    /**
     * Set import as draft setting.
     *
     * @param bool $import_as_draft Whether to import episodes as drafts.
     * @return Podcast $this Current object.
     */
    public function set_import_as_draft($import_as_draft) {
        $this->import_as_draft = (bool) $import_as_draft;
        return $this;
    }


    /**
     * Get transcript display option.
     *
     * @return string One of TRANSCRIPT_OPTIONS.
     */
    public function get_transcripts() {
        return $this->transcripts;
    }


    /**
     * Set transcript display option.
     *
     * @param string $value One of TRANSCRIPT_OPTIONS; invalid values fall back to 'off'.
     * @return Podcast $this Current object.
     */
    public function set_transcripts($value) {
        $this->transcripts = in_array($value, self::TRANSCRIPT_OPTIONS, true) ? $value : 'off';

        return $this;
    }


    /**
     * Get chapters display option.
     *
     * @return string One of CHAPTERS_OPTIONS.
     */
    public function get_chapters() {
        return $this->chapters;
    }


    /**
     * Set chapters display option.
     *
     * @param string $value One of CHAPTERS_OPTIONS; invalid values fall back to 'off'.
     * @return Podcast $this Current object.
     */
    public function set_chapters($value) {
        $this->chapters = in_array($value, self::CHAPTERS_OPTIONS, true) ? $value : 'off';

        return $this;
    }


    /**
     * Get category IDs.
     *
     * Get the category ID(s) to assign to this podcast's episodes.
     *
     * @return int[] The category IDs.
     */
    public function get_category_ids() {
        return $this->categories;
    }


    /**
     * Set category IDs.
     *
     * @param int[] $ids Category IDs to set.
     * @return Podcast $this Current object.
     */
    public function set_category_ids($ids = array()) {
        $this->categories = array_map('intval', $ids);

        return $this;
    }


    /**
     * Get tag IDs.
     *
     * Get the tag ID(s) to assign to this podcast's episodes.
     *
     * @return int[] The tag IDs.
     */
    public function get_tag_ids() {
        return $this->tags;
    }


    /**
     * Set tag IDs.
     *
     * @param int[] $ids Tag IDs to set.
     * @return Podcast $this Current object.
     */
    public function set_tag_ids($ids = array()) {
        $this->tags = array_map('intval', $ids);

        return $this;
    }


    /**
     * Get featured image usage.
     *
     * Get whether or not the featured image should be set to the episode image.
     *
     * @return mixed
     */
    public function use_featured_image() {
        return $this->featured_image;
    }


    /**
     * Set featured image usage.
     *
     * @param bool $value Whether or not to use episode images as featured image.
     * @return Podcast $this Current object.
     */
    public function set_featured_image($value) {
        $this->featured_image = (bool) $value;

        return $this;
    }


    /**
     * Check if episodes can be synced.
     *
     * Checks if the feed URL is entered and valid. Does NOT check
     * validity of feed itself.
     *
     * @return bool Whether the episodes can be synced.
     */
    public function can_sync() {
        return !empty($this->get_feed_url());
    }


    /**
     * Synchronize episodes.
     *
     * Synchronize the podcast episodes, create new posts if they don't exist yet.
     *
     * @param bool $fresh Bypass the transcript and chapters caches and re-fetch them.
     * @return bool True when the feed was read, false when it could not be (see get_last_error()).
     */
    public function sync_episodes($fresh = false) {
        $feed = $this->get_feed();

        if ($feed === null) {
            return false;
        }

        if (empty($feed->items)) {
            return true;
        }

        $existing_episodes_by_pinecast_id = $this->get_synced_episodes();


        foreach ($feed->items as $episode) {
            if (isset($existing_episodes_by_pinecast_id[$episode->id])) {
                if ($this->should_sync_episode($episode)) {
                    $this->update_episode_post($episode, $existing_episodes_by_pinecast_id[$episode->id]->post_id, $fresh);
                }
            } else {
                $this->create_episode_post($episode, $fresh);
            }
        }

        return true;
    }


    /**
     * @param object $episode
     * @return boolean
     */
    private function should_sync_episode($episode) {
        $sync_option = $this->get_sync_option();
        if ($sync_option === 'sync_new') {
            return false;
        }
        if ($sync_option === 'sync_recent') {
            $recent_date = date('c', strtotime('-1 month'));
            return $recent_date < date('c', strtotime($episode->date_published));
        }
        return true;
    }

    /**
     * Synchronize episode artwork.
     */
    public function sync_artwork() {
        $feed = $this->get_feed();

        if (empty($feed->items)) {
            return;
        }

        $results = $this->get_synced_episodes();
        $existing_episode_ids = array_keys($results);

        $start_time = time();
        foreach ($feed->items as $episode) {
            if (!in_array($episode->id, $existing_episode_ids)) {
                continue;
            }
            if ($this->use_featured_image()) {
                $this->update_episode_artwork($episode, $results[$episode->id]->post_id);
            } else {
                $this->clear_episode_artwork($results[$episode->id]->post_id);
            }

            // Short-circuit if this is taking way too long.
            $now_time = time();
            if ($now_time - $start_time > 25) {
                break;
            }
        }
    }


    /**
     * Gets the data for a post
     *
     * @param object $data Data provided through the RSS feed.
     * @param bool $fresh Bypass the transcript and chapters caches and re-fetch them.
     * @return array Blob of post data for wp_insert_post or wp_update_post
     */
    private function get_post_data($data, $fresh = false) {
        $audio_attachment = reset($data->attachments);
        $audio_url = remove_query_arg(array('source', 'ext'), $audio_attachment->url) ?? '';

        // Determine the content based on player type
        $player_content = '';
        if ($this->get_player_type() === 'wordpress') {
            $player_content = '[audio src="' . $audio_url . '" preload="none"]';
        } else {
            // Use Pinecast embed player
            $player_content = $this->get_pinecast_embed_code($data->id, $this->get_player_type());
        }

        $post_data = apply_filters('pinecast/create_episode_args', array(
            'post_title'    => sanitize_text_field($data->title),
            'post_content'  => $player_content . '<br>' . $this->get_episode_content($data, $fresh),
            'post_status'   => $this->get_import_as_draft() ? 'draft' : 'publish',
            'post_date_gmt'     => date('Y-m-d H:i:s', strtotime($data->date_published)),
            'post_category' => $this->get_category_ids(),
            'tags_input'    => $this->get_tag_ids(),
            'meta_input'    => array(
                '_pinecast_id' => $data->id,
                '_pinecast_feed' => $this->feed_url,
            ),
        ), $this, $data);

        // Set author if specified and valid
        if ($this->get_author_id() && is_author($this->get_author_id())) {
            $post_data['post_author'] = $this->get_author_id();
        }

        return $post_data;
    }


    /**
     * Build the post body below the player: the show notes, plus the episode
     * chapters and transcript in the configured positions (if any).
     *
     * Top to bottom: collapsed blocks (right under the player), blocks above
     * the show notes, the show notes, then blocks below them. Where both are
     * in the same place, the chapters go first and the transcript, which is
     * far longer, goes last.
     *
     * @param object $data Episode data provided through the feed.
     * @param bool $fresh Bypass the transcript and chapters caches and re-fetch them.
     * @return string HTML for the post body.
     */
    private function get_episode_content($data, $fresh = false) {
        $show_notes = wp_kses_post($data->content_html);

        // The HTML that goes in each place around the show notes.
        $parts = array('collapsed' => '', 'above' => '', 'below' => '');

        $chapters_mode = $this->get_chapters();
        if (in_array($chapters_mode, array('collapsed', 'inline_above', 'inline_below'), true)) {
            $chapters_html = $this->get_chapters_html($data, $fresh);
            if ($chapters_html) {
                $this->place_block($parts, $chapters_mode, __('Chapters', 'pinecast'), $chapters_html);
            }
        }

        $mode = $this->get_transcripts();
        if ($mode === 'link') {
            // The short link is only present in the feed when short links are
            // enabled for the podcast on Pinecast.
            $transcript_url = isset($data->_pinecast->transcript_url) ? $data->_pinecast->transcript_url : null;
            if ($transcript_url) {
                $parts['above'] .= '<p><a href="' . esc_url($transcript_url) . '">' . esc_html__('Read the episode transcript', 'pinecast') . '</a></p>';
            }
        } elseif (in_array($mode, array('collapsed', 'inline_above', 'inline_below'), true)) {
            $transcript_html = $this->get_transcript_html($data, $fresh);
            if ($transcript_html) {
                $this->place_block($parts, $mode, __('Transcript', 'pinecast'), $transcript_html);
            }
        }

        return $parts['collapsed'] . $parts['above'] . $show_notes . $parts['below'];
    }


    /**
     * Add a block of HTML (a transcript or the chapters) to the place around
     * the show notes that its display option names.
     *
     * @param string[] $parts HTML for the 'collapsed', 'above' and 'below' places; added to.
     * @param string $mode One of 'collapsed', 'inline_above' and 'inline_below'.
     * @param string $label Summary of the <details> element that holds the block when collapsed.
     * @param string $html The block's HTML.
     */
    private function place_block(&$parts, $mode, $label, $html) {
        switch ($mode) {
            case 'collapsed':
                $parts['collapsed'] .= '<details><summary>' . esc_html($label) . '</summary>' . $html . '</details>';
                break;
            case 'inline_above':
                $parts['above'] .= $html . '<hr>';
                break;
            case 'inline_below':
                $parts['below'] .= '<hr>' . $html;
                break;
        }
    }


    /**
     * Find an attachment of the episode in the feed by its MIME type.
     *
     * @param object $data Episode data provided through the feed.
     * @param string $mime_type MIME type of the attachment.
     * @return string|null URL of the attachment, if the episode has one.
     */
    private function find_attachment_url($data, $mime_type) {
        if (empty($data->attachments)) {
            return null;
        }
        foreach ($data->attachments as $attachment) {
            if (isset($attachment->mime_type, $attachment->url) && $attachment->mime_type === $mime_type) {
                return $attachment->url;
            }
        }
        return null;
    }


    /**
     * Find the episode's WebVTT transcript attachment in the feed.
     *
     * @param object $data Episode data provided through the feed.
     * @return string|null URL of the WebVTT transcript, if the episode has one.
     */
    private function get_transcript_vtt_url($data) {
        return $this->find_attachment_url($data, 'text/vtt');
    }


    /**
     * Find the episode's JSON chapters attachment in the feed.
     *
     * @param object $data Episode data provided through the feed.
     * @return string|null URL of the JSON chapters, if the episode has them.
     */
    private function get_chapters_json_url($data) {
        return $this->find_attachment_url($data, 'application/json+chapters');
    }


    /**
     * Fetch the episode's transcript and convert it to HTML.
     *
     * @param object $data Episode data provided through the feed.
     * @param bool $fresh Bypass the cache and re-fetch the transcript.
     * @return string|null Transcript HTML, or null if unavailable.
     */
    private function get_transcript_html($data, $fresh = false) {
        $vtt_url = $this->get_transcript_vtt_url($data);
        if (!$vtt_url) {
            return null;
        }

        return $this->get_remote_html($vtt_url, 'pinecast_vtt_', $fresh, function ($body) {
            return Vtt::to_html($body);
        });
    }


    /**
     * Fetch the episode's chapters and convert them to HTML.
     *
     * @param object $data Episode data provided through the feed.
     * @param bool $fresh Bypass the cache and re-fetch the chapters.
     * @return string|null Chapters HTML, or null if unavailable.
     */
    private function get_chapters_html($data, $fresh = false) {
        $json_url = $this->get_chapters_json_url($data);
        if (!$json_url) {
            return null;
        }

        return $this->get_remote_html($json_url, 'pinecast_chapters_', $fresh, function ($body) {
            return Chapters::to_html(Chapters::parse($body));
        });
    }


    /**
     * Fetch a file linked from the feed and convert it to HTML.
     *
     * Results are cached for a few hours so hourly syncs don't re-download
     * every transcript and chapter list; a manual sync bypasses the cache to
     * pick up edits.
     *
     * @param string $url URL of the file.
     * @param string $cache_prefix Prefix of the transient that caches the result.
     * @param bool $fresh Bypass the cache and re-fetch the file.
     * @param callable $to_html Takes the file's contents and returns HTML, or null if there is none.
     * @return string|null HTML, or null if unavailable.
     */
    private function get_remote_html($url, $cache_prefix, $fresh, $to_html) {
        $cache_key = $cache_prefix . md5($url);
        if (!$fresh) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                return $cached === '' ? null : $cached;
            }
        }

        $response = wp_remote_get($url, array(
            'user-agent' => 'WordPress; Pinecast Sync Plugin',
            'timeout'    => 10,
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // Fall back to any cached copy; otherwise retry on the next sync.
            $cached = get_transient($cache_key);
            return empty($cached) ? null : $cached;
        }

        $html = call_user_func($to_html, wp_remote_retrieve_body($response));
        set_transient($cache_key, $html === null ? '' : $html, 6 * HOUR_IN_SECONDS);

        return $html;
    }


    /**
     * Create episode post.
     *
     * Create a new post for a episode.
     *
     * @param array $data Data provided through the RSS feed.
     * @param bool $fresh Bypass the transcript and chapters caches and re-fetch them.
     * @return bool|int Created post ID. False on failure.
     */
    private function create_episode_post($data, $fresh = false) {
        $post_data = $this->get_post_data($data, $fresh);
        $post_id = $this->insert_post($post_data);

        if (is_wp_error($post_id)) {
            return false;
        }

        do_action('pinecast/create_episode', $post_id, $data);

        return $post_id;
    }


    /**
     * Update episode post.
     *
     * @param array $data Data provided through the RSS feed.
     * @param int $id The ID of the existing post
     * @param bool $fresh Bypass the transcript and chapters caches and re-fetch them.
     * @return bool|int Created post ID. False on failure.
     */
    private function update_episode_post($data, $id, $fresh = false) {
        $post_data = $this->get_post_data($data, $fresh);
        $post_data['ID'] = $id;
        if (has_excerpt($id)) {
            $post_data['post_excerpt'] = get_the_excerpt($id);
        }
        $post_id = $this->insert_post($post_data);

        if (is_wp_error($post_id)) {
            return false;
        }

        do_action('pinecast/update_episode', $post_id, $data);

        return $post_id;
    }


    /**
     * Save an episode post with wp_insert_post(), keeping the embed player.
     *
     * When the user saving a post may not post unfiltered HTML, WordPress runs
     * the post through kses, which removes <iframe>s, so the embed player was
     * lost. The hourly sync runs with no user, and a manual sync can run as a
     * user without that right (on multisite, or with DISALLOW_UNFILTERED_HTML).
     * While the post is saved, kses also allows an <iframe> with the
     * attributes of the embed code. The show notes went through
     * wp_kses_post() before this, so any <iframe>s in them are already gone.
     *
     * @param array $post_data Post data for wp_insert_post().
     * @return int|\WP_Error What wp_insert_post() returns.
     */
    private function insert_post($post_data) {
        add_filter('wp_kses_allowed_html', array(__CLASS__, 'allow_embed_iframe'), 10, 2);
        try {
            return wp_insert_post($post_data);
        } finally {
            remove_filter('wp_kses_allowed_html', array(__CLASS__, 'allow_embed_iframe'), 10);
        }
    }


    /**
     * Allow the embed player's <iframe> in post content. Hooked to
     * `wp_kses_allowed_html` only while insert_post() saves a post.
     *
     * @param array $tags Allowed tags and their attributes.
     * @param string|array $context Context that kses is filtering for.
     * @return array The tags, with <iframe> and the embed code's attributes allowed in posts.
     */
    public static function allow_embed_iframe($tags, $context) {
        if ($context !== 'post') {
            return $tags;
        }

        $iframe = isset($tags['iframe']) && is_array($tags['iframe']) ? $tags['iframe'] : array();
        $tags['iframe'] = array_merge($iframe, array_fill_keys(self::EMBED_IFRAME_ATTRIBUTES, true));

        return $tags;
    }


    /**
     * Update episode's artwork.
     *
     * @param object $data Data provided through the RSS feed.
     * @param int $post_id The ID of the existing post
     */
    private function update_episode_artwork($data, $post_id) {
        if (empty($data->image)) {
            return;
        }
        $image_url = $data->image;
        $original_image_url = $image_url;

        require_once ABSPATH . 'wp-includes/post.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $existing_image = get_post_meta($post_id, '_pinecast_image', true);
        if ($existing_image === $image_url) {
            // Don't update if it hasn't changed.
            return;
        } elseif ($existing_image) {
            // If there was an existing image that's not the current image, delete it.
            delete_post_thumbnail($post_id);
            delete_post_meta($post_id, '_pinecast_image');
        } elseif (has_post_thumbnail($post_id)) {
            // If there was an existing image that's not from Pinecast,
            // don't overwrite it.
            return;
        }

        // Rewrite the image URL to use the cropped version from the CDN, if it's
        // using the Pinecast CDN.
        if (strpos($image_url, 'https://storage.pinecast.net/podcasts/') === 0) {
            $image_url = str_replace(
                'https://storage.pinecast.net/podcasts/',
                'https://storage.pinecast.net/cdn-cgi/image/w=1280,h=1280,fit=scale-down,anim=false,onerror=redirect,metadata=none/podcasts/',
                $image_url
            );
        }

        // Download file to temp dir
        $temp_file = download_url($image_url, $timeout_seconds = 10);
        if (is_wp_error($temp_file)) {
            return;
        }

        $file = array(
            'name'     => basename($image_url),
            // mime_content_type() needs PHP's fileinfo extension, which some hosts leave out.
            'type'     => function_exists('mime_content_type') ? mime_content_type($temp_file) : '',
            'tmp_name' => $temp_file,
            'error'    => 0,
            'size'     => filesize($temp_file),
        );

        // Move temporary file to uploads directory
        $attachment_id = media_handle_sideload($file, $post_id);

        update_post_meta($post_id, '_pinecast_image', $original_image_url);
        set_post_thumbnail($post_id, $attachment_id);
        do_action('pinecast/update_episode_artwork', $post_id);
    }

    /**
     * Clear episode's artwork.
     *
     * @param int $post_id The ID of the existing post
     */
    private function clear_episode_artwork($post_id) {
        // Delete the post image if there's a thumbnail and it's from Pinecast.
        if (has_post_thumbnail($post_id) && get_post_meta($post_id, '_pinecast_image', true)) {
            delete_post_thumbnail($post_id);
            delete_post_meta($post_id, '_pinecast_image');
            do_action('pinecast/clear_episode_artwork', $post_id);
        }
    }

    /**
     * Get Pinecast embed code for an episode.
     *
     * Keep EMBED_IFRAME_ATTRIBUTES up to date with the attributes used here:
     * when kses filters the saved post, it removes any other attribute (see
     * insert_post()).
     *
     * @param string $episode_id The episode ID.
     * @param string $theme The player theme.
     * @return string The embed HTML code.
     */
    public function get_pinecast_embed_code($episode_id, $theme) {
        $hostname = 'pinecast.com';
        $player_path = $this->get_player_path($episode_id, $theme);
        $player_height = $this->get_player_height($theme);
        
        return sprintf(
            '<iframe src="https://%s%s" seamless height="%s" style="border:0" class="pinecast-embed" data-pinecast-episode="%s" frameborder="0" width="100%%"></iframe>',
            $hostname,
            $player_path,
            $player_height,
            esc_attr($episode_id)
        );
    }

    /**
     * Get the player path for an episode.
     *
     * @param string $episode_id The episode ID.
     * @param string $theme The player theme.
     * @return string The player path.
     */
    private function get_player_path($episode_id, $theme) {
        return sprintf('/player/%s?theme=%s', $episode_id, urlencode($theme));
    }

    /**
     * Get the player height based on theme.
     *
     * @param string $theme The player theme.
     * @return string The player height.
     */
    private function get_player_height($theme) {
        $heights = array(
            'minimal' => '60',
            'thick' => '200',
            'flat' => '200',
            'whitePlastic' => '120',
            'slim' => '20',
        );
        
        return $heights[$theme] ?? '200';
    }
}
