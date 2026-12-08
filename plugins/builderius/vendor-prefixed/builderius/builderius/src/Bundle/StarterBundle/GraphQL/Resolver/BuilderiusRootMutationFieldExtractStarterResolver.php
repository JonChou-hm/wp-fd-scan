<?php

namespace Builderius\Bundle\StarterBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ImportExportBundle\Ajax\BuilderiusReleaseImportAjaxRequestHandler;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldDeleteReleaseResolver;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldExtractReleaseResolver;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldPublishReleaseResolver;
use Builderius\Bundle\StarterBundle\Provider\BuilderiusStartersProviderInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootMutationFieldExtractStarterResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'extractStarter';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private BuilderiusStartersProviderInterface $startersProvider,
        private BuilderiusReleaseImportAjaxRequestHandler $releaseImportHandler,
        private BuilderiusRootMutationFieldPublishReleaseResolver $releasePublishResolver,
        private BuilderiusRootMutationFieldExtractReleaseResolver $releaseExtractResolver,
        private BuilderiusRootMutationFieldDeleteReleaseResolver $releaseDeleteResolver
    ) {
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        return $this->process($args);
    }

    /**
     * @throws \Exception
     */
    public function process($args): array
    {
        $starter = $this->startersProvider->getStarter($args['name']);
        if (!$starter) {
            throw new \Exception('Invalid Starter name.', 400);
        }
        $releaseData = $this->releaseImportHandler->processReleaseArchive($starter->getReleaseUrl());
        $releaseId = $releaseData['release']['data']['release']['id'];

        $this->releaseExtractResolver->process(['id' => $releaseId]);
        if($starter->isPublishable()) {
            if (isset($args['publish']) && $args['publish'] === true) {
                $this->releasePublishResolver->process(['id' => $releaseId]);
            }
        } else {
            $this->releaseDeleteResolver->process(['id' => $releaseId]);
        }

        return ['result' => true, 'message' => __('Starter was installed successfully.', 'builderius')];
    }
}
