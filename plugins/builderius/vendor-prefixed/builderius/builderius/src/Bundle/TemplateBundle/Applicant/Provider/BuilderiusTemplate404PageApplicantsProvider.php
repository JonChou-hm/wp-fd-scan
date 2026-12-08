<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;

class BuilderiusTemplate404PageApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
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
        $applicants['singular.single.page.error_404'] =
            new BuilderiusTemplateApplicant([
                BuilderiusTemplateApplicant::LABEL_FIELD => __('Error 404 Page', 'builderius'),
                BuilderiusTemplateApplicant::URL_FIELD => sprintf('%s?p=-1', get_site_url()),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => 'special_pages',
                BuilderiusTemplateApplicant::SORT_ORDER_FIELD => 100
            ]);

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
        return [];
    }


    /**
     * @inheritDoc
     */
    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === '404' || $location === 'entire_site';
    }
}