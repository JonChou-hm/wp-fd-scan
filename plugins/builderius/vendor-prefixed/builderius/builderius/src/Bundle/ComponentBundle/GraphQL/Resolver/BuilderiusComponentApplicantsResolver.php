<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\TemplateBundle\Applicant\BuilderiusTemplateApplicant;
use Builderius\Bundle\TemplateBundle\Applicant\Provider\BuilderiusTemplateLocationApplicantsProviderInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusComponentApplicantsResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'applicants';
    protected array $typeNames = ['BuilderiusComponent'];

    public function __construct(
        private BuilderiusTemplateLocationApplicantsProviderInterface $entireSiteApplicants
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $data = [];
        foreach ($this->entireSiteApplicants->getApplicants('entire_site') as $k => $applicant) {
            $data[] = [
                'name' => $k,
                BuilderiusTemplateApplicant::LABEL_FIELD => __($applicant->getLabel(), 'builderius'),
                BuilderiusTemplateApplicant::URL_FIELD => $applicant->getUrl(),
                BuilderiusTemplateApplicant::CATEGORY_FIELD => __($applicant->getCategory(), 'builderius'),
                BuilderiusTemplateApplicant::SORT_ORDER_FIELD => $applicant->getSortOrder()
            ];
        }
        if (isset($args['limit'])) {
            return array_slice($data, 0, $args['limit']);
        }

        return $data;
    }
}