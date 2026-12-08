<?php

namespace Builderius\Bundle\TemplateBundle\Applicant;

interface BuilderiusParametersAwareTemplateApplicantInterface
{
    public function getParameters(): array;

    public function setParameters(array $parameters): static;
}