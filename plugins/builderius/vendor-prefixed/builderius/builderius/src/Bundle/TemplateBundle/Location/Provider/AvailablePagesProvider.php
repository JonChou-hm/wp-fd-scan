<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailablePagesProvider extends AbstractLocationConditionArgumentsProvider
{
    const CACHE_KEY = 'builderius_available_pages_for_location_condition';

    private \WP_Query $wpQuery;

    public function __construct(private string $field = 'ID')
    {
    }

    public function setWpQuery(\WP_Query $wpQuery): static
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    public function getArguments(): array
    {
        $stat = get_post_stati();
        unset($stat['auto-draft']);
        unset($stat['trash']);

        $queryArguments = [
            'posts_per_page' => -1,
            'post_type' => 'page',
            'lang' => '',
            'suppress_wpml_where_and_join_filter' => true, // WPML's built-in parameter to disable language filtering
            'post_status' => $stat
        ];
        $results = [];
        $postsPageId = get_option('page_for_posts');
        $showOnFront = get_option('show_on_front');
        $cachedPages = wp_cache_get(self::CACHE_KEY);
        if (false === $cachedPages) {
            $pages = $this->wpQuery->query($queryArguments);
        } else {
            $pages = $cachedPages;
        }
        $pagesByKeys = [];
        foreach ($pages as $page) {
            if (false === $cachedPages) {
                $pagesByKeys[$page->ID] = $page;
            }
            if ($showOnFront !== 'posts' && $postsPageId && $page->ID === (int)$postsPageId) {
                continue;
            } else {
                if ($this->field === 'post_title') {
                    $title = $page->post_title;
                } else {
                    $title = sprintf(
                        '%s%s (%s)',
                        $this->field === 'ID' ? '#' : '',
                        $page->{$this->field},
                        $page->post_title
                    );
                }
                $results[] = [
                    'value' => $page->{$this->field},
                    'title' => $title
                ];
            }
        }
        if (!empty($pagesByKeys)) {
            wp_cache_set(self::CACHE_KEY, $pagesByKeys);
        }

        return $this->sort($results);
    }
}
