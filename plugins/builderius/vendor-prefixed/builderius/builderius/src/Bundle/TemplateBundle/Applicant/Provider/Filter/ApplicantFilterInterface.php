<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

interface ApplicantFilterInterface extends ConditionsFilterInterface
{
    /**
     * Filters the fetched applicants after they have been retrieved.
     *
     * @param BuilderiusTemplateApplicantInterface[] $applicants
     * @param array $condition
     */
    public function filterApplicants(array &$applicants, array $condition): void;
}