<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\TemplateBundle\Applicant\Provider\BuilderiusTemplateLocationApplicantsProviderInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusComponentCurrentApplicantResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'current_applicant';
    protected array $typeNames = ['BuilderiusComponent'];

    public function __construct(
        private BuilderiusTemplateLocationApplicantsProviderInterface $entireSiteApplicants
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        if ($objectValue instanceof BuilderiusComponentInterface) {
            $id = $objectValue->getId();
            $recentApplicantUrl = get_post_meta($id, 'recent_applicant_url', true);
            if ($recentApplicantUrl) {
                return $recentApplicantUrl;
            }
            foreach ($this->entireSiteApplicants->getApplicants('entire_site') as $applicant) {
                return $applicant->getUrl();
            }
        }

        return null;
    }
}