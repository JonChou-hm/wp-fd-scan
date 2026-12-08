<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;

class BuilderiusTemplateSearchResultsPageApplicantsProvider extends AbstractBuilderiusTemplateApplicantsProvider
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
        $applicants['search_results?s=\'\''] =
            new BuilderiusTemplateApplicant([
                BuilderiusTemplateApplicant::LABEL_FIELD => __('Search Results page', 'builderius'),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => 'search_results',
                BuilderiusTemplateApplicant::URL_FIELD => get_search_link(' ')
            ]);

        return $applicants;
    }

    /**
     * @inheritDoc
     */
    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location, array $conditions = []): array
    {
        return [];
    }


    /**
     * @inheritDoc
     */
    public function isApplicable(string $location, array $conditions = []): bool
    {
        return $location === 'search_results' || $location === 'archives' || $location === 'entire_site';
    }
}