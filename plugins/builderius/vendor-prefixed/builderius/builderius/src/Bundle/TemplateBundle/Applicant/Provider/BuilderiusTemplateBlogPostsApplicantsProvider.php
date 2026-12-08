<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use WP_Query;

class BuilderiusTemplateBlogPostsApplicantsProvider extends AbstractBuilderiusTemplateSingularApplicantsProvider
{
    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $default_query_args = [
            'lang' => '', // Polylang: disable language filtering
            'suppress_wpml_where_and_join_filter' => true, // WPML's built-in parameter to disable language filtering
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'post_type' => ['post'],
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
        foreach ($posts as $post) {
            $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                $this->convertPostToApplicant(
                    $post,
                    sprintf('%s: %s', __('Blog post', 'builderius'), $post->post_title),
                    'blog_posts'
                );
        }

        return $applicants;
    }

    private function processConditionsAndQueries(array $default_query_args, array $conditions): array
    {
        $conjunction = $conditions['condition'] ?? 'and';
        $rules = $conditions['rules'] ?? [];
        $all_posts = [];

        if ($conjunction === 'and') {
            $query_args = $default_query_args;
            $this->applyConditionsToQueryArgs($rules, $query_args);
            $all_posts = $this->runSingleQuery($query_args);
        } elseif ($conjunction === 'or') {
            foreach ($rules as $rule) {
                $query_args = $default_query_args;
                if (isset($rule['rules'])) {
                    $this->applyConditionsToQueryArgs($rule['rules'], $query_args);
                } else {
                    $this->applySingleCondition($rule, $query_args);
                }
                $posts = $this->runSingleQuery($query_args);
                $all_posts = array_merge($all_posts, $posts);
            }
        }

        return $all_posts;
    }

    private function runSingleQuery(array $query_args): array
    {
        $query = new WP_Query($query_args);
        return $query->posts;
    }

    /**
     * Returns the default post statuses.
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
        return $location === 'blog_posts';
    }
}