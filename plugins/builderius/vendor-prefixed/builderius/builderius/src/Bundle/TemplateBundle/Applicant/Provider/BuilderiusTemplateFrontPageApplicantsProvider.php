<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;

class BuilderiusTemplateFrontPageApplicantsProvider extends AbstractBuilderiusTemplateSingularApplicantsProvider
{
    public function __construct(private \WP_Query $wpQuery, \Traversable $filters)
    {
        parent::__construct($filters);
    }

    protected function getBaseApplicants(string $location, array $conditions = []): array
    {
        $frontpageId = get_option('page_on_front');
        $showOnFront = get_option('show_on_front');
        if (!$frontpageId || $showOnFront !== 'page') {
            return [];
        }
        $statuses = get_post_stati();
        unset($statuses['auto-draft']);

        $posts = $this->wpQuery->query([
            'lang' => '',
            'posts_per_page' => -1,
            'post_type' => ['page'],
            'page_id' => $frontpageId,
            'post_status' => $statuses,
        ]);
        $applicants = [];
        foreach ($posts as $post) {
            $applicants[sprintf('singular.single.%s.%s', $post->post_type, $post->ID)] =
                $this->convertPostToApplicant(
                    $post,
                    sprintf('%s: %s', __('Front Page', 'builderius'), $post->post_title),
                    'special_pages'
                );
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
        return $location === 'front_page' || $location === 'entire_site';
    }
}