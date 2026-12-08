<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider;

use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantChangeSetInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicantInterface;

interface BuilderiusTemplateLocationApplicantsProviderInterface
{
    /**
     * @param string $location
     * @param array $conditions
     * @return BuilderiusTemplateApplicantInterface[]
     */
    public function getApplicants(
        string $location,
        array $conditions = []
    ): array;

    /**
     * @param BuilderiusTemplateApplicantChangeSetInterface $changeset
     * @param string $location
     * @param array $conditions
     * @return BuilderiusTemplateApplicantInterface[]
     */
    public function getChangeSetApplicants(
        BuilderiusTemplateApplicantChangeSetInterface $changeset,
        string $location,
        array $conditions = []
    ): array;

    /**
     * @param string $location
     * @param array $conditions
     * @return bool
     */
    public function isApplicable(
        string $location,
        array $conditions = []
    ): bool;
}