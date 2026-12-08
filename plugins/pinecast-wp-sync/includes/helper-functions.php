<?php

namespace Pinecast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Get the podcast feeds.
 *
 * @return Podcast[] List of podcasts.
 */
function get_podcasts() {
    $podcast_feeds = get_option('pinecast_feeds', array());

    $podcasts = array_map(function ($data, $id) {
        return Podcast::create($id, $data);
    }, $podcast_feeds, array_keys($podcast_feeds));

    return $podcasts;
}


/**
 * Get a podcast.
 *
 * Get the podcast object based on the ID.
 *
 * @param int $id ID of the podcast.
 * @return Podcast|bool Podcast object when found, false otherwise.
 */
function get_podcast($id) {
    $podcast = array_reduce(get_podcasts(), function ($value, $podcast) use ($id) {
        return $podcast->get_id() == $id ? $podcast : $value;
    }, false);

    return $podcast;
}


/**
 * Human-readable "last synced" label.
 *
 * @param string $last ISO-8601 timestamp, or empty when never synced.
 * @return string Display string (e.g. "2 hours ago" or "Never").
 */
function format_last_updated($last) {
    if (empty($last)) {
        return __('Never', 'pinecast');
    }

    $timestamp = strtotime($last);
    if (!$timestamp) {
        return $last;
    }

    return sprintf(
        /* translators: %s: human-readable time difference, e.g. "2 hours". */
        __('%s ago', 'pinecast'),
        human_time_diff($timestamp, time())
    );
}
