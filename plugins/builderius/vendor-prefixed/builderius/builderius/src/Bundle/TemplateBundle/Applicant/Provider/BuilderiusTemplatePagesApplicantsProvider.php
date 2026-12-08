<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use WP_Query;

class BuilderiusTemplatePagesApplicantsProvider extends AbstractBuilderiusTemplateSingularApplicantsProvider
{
    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $default_query_args = [
            'lang' => '', // Polylang: disable language filtering
            'suppress_wpml_where_and_join_filter' => true, // WPML's built-in parameter to disable language filtering
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'post_type' => ['page'],
            'post_status' => $this->getDefaultStatuses(),
        ];

        if (empty($conditions)) {
            $posts = $this->runSingleQuery($default_query_args);
        } else {
            // Handle "AND" and "OR" conditions
            $merged_posts = $this->processConditionsAndQueries($default_query_args, $conditions);

            // Remove duplicate posts based on ID
            $posts = array_unique($merged_posts, SORT_REGULAR);
        }
        

        $applicants = [];
        $frontpageId = get_option('page_on_front');
        $postsPageId = get_option('page_for_posts');
        $showOnFront = get_option('show_on_front');

        foreach ($posts as $post) {
            if ($showOnFront !== 'posts' && $postsPageId && $post->ID === (int)$postsPageId) {
                continue;
            } else {
                if ($frontpageId && $showOnFront === 'page' && (int)$post->ID == (int)$frontpageId) {
                    $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                        $this->convertPostToApplicant(
                            $post,
                            sprintf('%s: %s', __('Front page', 'builderius'), $post->post_title),
                            'special_pages'
                        );
                } else {
                    $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                        $this->convertPostToApplicant(
                            $post,
                            sprintf('%s: %s', __('Static page', 'builderius'), $post->post_title),
                            'static_pages'
                        );
                }
            }
        }

        return $applicants;
    }

    /**
     * Process conditions and handle multiple queries for "OR" condition.
     *
     * @param array $default_query_args
     * @param array $conditions
     * @return array
     */
    private function processConditionsAndQueries(array $default_query_args, array $conditions): array
    {
        $conjunction = $conditions['condition'] ?? 'and';
        $rules = $conditions['rules'] ?? [];
        $all_posts = [];

        if ($conjunction === 'and') {
            // Single query modified by all "AND" conditions
            $query_args = $default_query_args;
            $this->applyConditionsToQueryArgs($rules, $query_args);
            $all_posts = $this->runSingleQuery($query_args);
        } elseif ($conjunction === 'or') {
            // Multiple queries for each "OR" rule
            foreach ($rules as $rule) {
                $query_args = $default_query_args;
                if (isset($rule['rules'])) {
                    // Nested rules
                    $this->applyConditionsToQueryArgs($rule['rules'], $query_args);
                } else {
                    // Single condition
                    $this->applySingleCondition($rule, $query_args);
                }
                $posts = $this->runSingleQuery($query_args);
                $all_posts = array_merge($all_posts, $posts);
            }
        }

        return $all_posts;
    }

    /**
     * Runs a single WP_Query and returns posts.
     *
     * @param array $query_args
     * @return array
     */
    private function runSingleQuery(array $query_args): array
    {
        $query = new WP_Query($query_args);
        return $query->posts;
    }


    /**
     * Returns the default post statuses.
     *
     * @return array
     */
    private function getDefaultStatuses(): array
    {
        $statuses = get_post_stati();
        unset($statuses['auto-draft']);

        return $statuses;
    }

    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location,
        array $conditions = []
    ): array {
        return $this->getApplicants($location, $conditions);
    }

    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === 'pages';
    }
}