<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailablePostsProvider extends AbstractLocationConditionArgumentsProvider
{
    const CACHE_KEY = 'builderius_available_posts_for_location_condition';

    private array $queryArguments = [
        'posts_per_page' => -1,
        'lang' => '',
        'suppress_wpml_where_and_join_filter' => true, // WPML's built-in parameter to disable language filtering
    ];

    private \WP_Query $wpQuery;

    public function __construct(array $queryArguments = [], private string $field = 'ID')
    {
        foreach ($queryArguments as $key => $value) {
            $this->queryArguments[$key] = $value;
        }
    }

    public function setQueryArguments(array $queryArguments = []): static
    {
        foreach ($queryArguments as $key => $value) {
            $this->queryArguments[$key] = $value;
        }

        return $this;
    }

    public function setField(string $field): static
    {
        $this->field = $field;

        return $this;
    }

    public function setWpQuery(\WP_Query $wpQuery): static
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    /**
     * @throws \Exception
     */
    public function getArguments(): array
    {
        if (!isset($this->queryArguments['post_type'])) {
            throw new \Exception('Missing required "post_type" query argument');
        }
        $postType = $this->queryArguments['post_type'];
        $results = wp_cache_get(self::CACHE_KEY);
        if (false === $results ||
            !isset($results[$postType]) ||
            !isset($results[$postType][$this->field]) ||
            !isset($results[$postType][$this->field]['sorted']))
        {
            if(!is_array($results)) {
                $results = [];
            }
            $stat = get_post_stati();
            unset($stat['auto-draft']);
            unset($stat['trash']);

            $this->queryArguments['post_status'] = $stat;
            if (!isset($results[$postType]['objects'])) {
                $posts = $this->wpQuery->query($this->queryArguments);
            } else {
                $posts = $results[$postType]['objects'];
            }
            $postObjects = [];
            if (!empty($posts)) {
                foreach ($posts as $post) {
                    if (!isset($results[$postType]['objects'])) {
                        $postObjects[$post->ID] = $post;
                    }
                    if ($this->field === 'post_title') {
                        $title = $post->post_title;
                    } else {
                        $fieldValue = $post->{$this->field};
                        // Decode URL-encoded post names for display
                        if ($this->field === 'post_name') {
                            $fieldValue = urldecode($fieldValue);
                        }
                        $title = sprintf(
                            '%s%s (%s)',
                            $this->field === 'ID' ? '#' : '',
                            $fieldValue,
                            $post->post_title
                        );
                    }
                    $results[$postType][$this->field]['not_sorted'][$post->ID] = [
                        'value' => $post->{$this->field},
                        'title' => $title
                    ];
                    $results[$postType][$this->field]['sorted'][$post->ID] =
                        $results[$postType][$this->field]['not_sorted'][$post->ID];
                }
            } else {
                $results[$postType]['objects'] = [];
                $results[$postType][$this->field]['not_sorted'] = [];
                $results[$postType][$this->field]['sorted'] = [];
            }
            if (!isset($results[$postType]['objects']) && !empty($postObjects)) {
                $results[$postType]['objects'] = $postObjects;
            }
            $results[$postType][$this->field]['sorted'] = $this->sort($results[$postType][$this->field]['sorted']);
            wp_cache_set(self::CACHE_KEY, $results);
        }
        return $results[$postType][$this->field]['sorted'];
    }
}
