<?php

namespace Builderius\Bundle\TemplateBundle\Applicant\Provider\Filter;

/**
 * Marker interface for filters that should be applied globally to all applicants,
 * regardless of whether there's a matching condition.
 * 
 * These filters will be called automatically by applicant providers using the
 * existing filterApplicants() method from ApplicantFilterInterface.
 */
interface GlobalApplicantFilterInterface extends ApplicantFilterInterface
{
}