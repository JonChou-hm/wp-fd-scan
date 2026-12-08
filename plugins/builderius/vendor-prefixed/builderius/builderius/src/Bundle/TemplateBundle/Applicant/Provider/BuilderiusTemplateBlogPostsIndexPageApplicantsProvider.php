<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;

class BuilderiusTemplateBlogPostsIndexPageApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
{
    public function __construct(\Traversable $filters)
    {
        parent::__construct($filters);
    }
    /**
     * @inheritDoc
     */
    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $applicants = [];
        $postsPageId = get_option('page_for_posts');
        $showOnFront = get_option('show_on_front');
        if ($showOnFront === 'posts') {
            $applicants['blog_posts_home'] =
            new BuilderiusTemplateApplicant([
                BuilderiusTemplateApplicant::LABEL_FIELD => __('Blog Posts Index Page', 'builderius'),
                BuilderiusTemplateApplicant::URL_FIELD => get_site_url(),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => 'special_pages',
                BuilderiusTemplateApplicant::SORT_ORDER_FIELD => 20
            ]);
        } elseif ($postsPageId) {
            $applicants['blog_posts_home'] =
                new BuilderiusTemplateApplicant([
                    BuilderiusTemplateApplicant::LABEL_FIELD => __('Blog Posts Index Page', 'builderius'),
                    BuilderiusTemplateApplicant::URL_FIELD => get_permalink($postsPageId),
                    BuilderiusTemplateApplicant::CATEGORY_FIELD => 'special_pages',
                    BuilderiusTemplateApplicant::SORT_ORDER_FIELD => 20
                ]);
        }

        return $applicants;
    }

    /**
     * @inheritDoc
     */
    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location, array $conditions = []
    ): array
    {
        // TODO: Implement getChangeSetApplicants() method.
        return [];
    }


    /**
     * @inheritDoc
     */
    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === 'home' || $location === 'entire_site';
    }
}