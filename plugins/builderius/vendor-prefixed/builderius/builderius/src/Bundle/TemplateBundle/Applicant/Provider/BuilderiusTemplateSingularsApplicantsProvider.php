<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Traversable;
use WP_Query;

class BuilderiusTemplateSingularsApplicantsProvider extends AbstractBuilderiusTemplateSingularApplicantsProvider
{
    private array $postTypes;

    public function __construct(Traversable $filters, array $postTypes = [])
    {
        parent::__construct($filters);
        $this->postTypes = $postTypes;
    }

    public function setPostTypes(array $postTypes): self
    {
        $this->postTypes = $postTypes;

        return $this;
    }

    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $default_query_args = [
            'lang' => '', // Polylang: disable language filtering
            'suppress_wpml_where_and_join_filter' => true, // WPML's built-in parameter to disable language filtering
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'post_type' => $this->getPostTypes(),
            'post_status' => $this->getDefaultStatuses(),
        ];

        if (empty($conditions)) {
            $posts = $this->runSingleQuery($default_query_args);
        } else {
            $query_args = $default_query_args;
            $this->applyConditionsToQueryArgs($conditions['rules'] ?? [], $query_args);
            $posts = $this->runSingleQuery($query_args);
        }
        

        $applicants = [];
        $frontpageId = (int)get_option('page_on_front');
        $postsPageId = (int)get_option('page_for_posts');
        $showOnFront = get_option('show_on_front');

        foreach ($posts as $post) {
            if ($showOnFront !== 'posts' && $postsPageId && $post->ID === $postsPageId) {
                continue; // Skip posts page as singular applicant
            } elseif ($frontpageId && $showOnFront === 'page' && $post->ID === $frontpageId) {
                $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                    $this->convertPostToApplicant(
                        $post,
                        sprintf('%s: %s', __('Front page', 'builderius'), $post->post_title),
                        'special_pages'
                    );
            } elseif ($post->post_type === 'page') {
                $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                    $this->convertPostToApplicant(
                        $post,
                        sprintf('%s: %s', __('Static page', 'builderius'), $post->post_title),
                        'static_pages'
                    );
            } elseif ($post->post_type === 'post') {
                $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                    $this->convertPostToApplicant(
                        $post,
                        sprintf('%s: %s', __('Blog post', 'builderius'), $post->post_title),
                        'blog_posts'
                    );
            } elseif ($post->post_type === 'attachment') {
                $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                    $this->convertPostToApplicant(
                        $post,
                        sprintf('%s: %s', __('Media', 'builderius'), $post->post_title),
                        'attachment_posts'
                    );
            } else {
                $post_type_object = get_post_type_object($post->post_type);
                $label = $post_type_object && !empty($post_type_object->labels->singular_name)
                    ? $post_type_object->labels->singular_name
                    : ucfirst($post->post_type);
                $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                    $this->convertPostToApplicant(
                        $post,
                        sprintf('%s: %s', $label, $post->post_title),
                        'custom_posts'
                    );
            }
        }

        return $applicants;
    }

    private function getPostTypes(): array
    {
        return !empty($this->postTypes) ? $this->postTypes : get_post_types(['public' => true]);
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
        return $location === 'singulars' || $location === 'entire_site';
    }
}
