<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Applicant;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\Provider\BuilderiusTemplateLocationApplicantsProviderInterface;
use Builderius\Bundle\TemplateBundle\Hook\AbstractTemplateApplicantsCacheUpdateHook;

class BuilderiusTemplateChangeSetApplicantsProvider implements BuilderiusTemplateChangeSetApplicantsProviderInterface
{
    public function __construct(
        private BuilderiusTemplateLocationApplicantsProviderInterface $applicantsProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        ?array $applyRulesConfig = null
    ): array
    {
        $applicants = [];
        if (empty($applyRulesConfig)) {
            return $applicants;
        }
        $location = $applyRulesConfig['location'];
        $conditions = $applyRulesConfig['conditions'] ?? [];

        $applicants = $this->applicantsProvider->getChangeSetApplicants($changeset, $location, $conditions);
        uasort($applicants, [AbstractTemplateApplicantsCacheUpdateHook::class, 'sortApplicants']);

        return $applicants;
    }
}