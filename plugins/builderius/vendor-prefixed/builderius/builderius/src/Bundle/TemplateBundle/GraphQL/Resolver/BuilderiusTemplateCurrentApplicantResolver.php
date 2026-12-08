<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusTemplateCurrentApplicantResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private BuilderiusTemplateApplicantsResolver $builderiusTemplateApplicantsResolver
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusTemplate'];
    }

    public function getFieldName(): string
    {
        return 'current_applicant';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        /** @var BuilderiusTemplateInterface $template */
        $template = $objectValue;
        if ($template) {
            $id = $template->getId();
            $applicants = $this->builderiusTemplateApplicantsResolver->resolve($objectValue, [], $context, $info);
            if (!empty($applicants)) {
                $recentApplicantUrl = get_post_meta($id, 'recent_applicant_url', true);
                if ($recentApplicantUrl) {
                    return $recentApplicantUrl;
                }

                return $applicants[0];
            }
        }

        return [
            'name' => null,
            BuilderiusTemplateApplicant::LABEL_FIELD => null,
            BuilderiusTemplateApplicant::URL_FIELD => null,
            BuilderiusTemplateApplicant::CATEGORY_FIELD => null,
            BuilderiusTemplateApplicant::SORT_ORDER_FIELD => null,
            BuilderiusTemplateApplicant::NOTICES_FIELD => []
        ];
    }
}