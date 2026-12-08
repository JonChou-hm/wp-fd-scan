<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Applicant;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

interface BuilderiusTemplateApplicantsProviderInterface
{
    /**
     * @return BuilderiusTemplateApplicantInterface[]
     */
    public function getApplicants(?array $applyRulesConfig = null): array;
}