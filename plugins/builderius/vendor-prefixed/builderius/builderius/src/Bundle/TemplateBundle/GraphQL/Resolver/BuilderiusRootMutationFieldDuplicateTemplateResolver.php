<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\GraphQL\Resolver\BuilderiusRootMutationFieldCreateCommitResolver;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDuplicateTemplateResolver  implements GraphQLFieldResolverInterface
{
    public function __construct(
        private BuilderiusTemplateFromPostFactory $templateFactory,
        private BuilderiusRootMutationFieldCreateTemplateResolver $templateCreateResolver,
        private BuilderiusRootMutationFieldCreateCommitResolver $commitCreateResolver,
        private EventDispatcherInterface $eventDispatcher,
        private \WP_Query $wpQuery
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function getFieldName(): string
    {
        return 'duplicateTemplate';
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \ArrayObject
    {
        $postToBeDuplicated = BuilderiusTemplatePostType::requireTemplatePost($args['id'] ?? null);
        $this->eventDispatcher->dispatch(
            new PostContainingEvent($postToBeDuplicated),
            'builderius_template_before_duplicate'
        );

        $templateToBeDuplicated = $this->templateFactory->createTemplate($postToBeDuplicated);
        $input = [
            AbstractBuilderiusVCSOwner::TITLE_FIELD => $this->getDuplicatedTitle($templateToBeDuplicated->getTitle()),
            BuilderiusTemplate::TYPE_FIELD => $templateToBeDuplicated->getType(),
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => $templateToBeDuplicated->getTechnology(),
            BuilderiusTemplate::SORT_ORDER_FIELD => $templateToBeDuplicated->getSortOrder(),
            BuilderiusTemplate::SERIALIZED_APPLY_RULES_CONFIG_GRAPHQL =>
                json_encode(
                    $templateToBeDuplicated->getApplyRulesConfig(),
                    JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE
                ),
        ];
        if ($templateToBeDuplicated->getType() === 'hook') {
            $input[BuilderiusTemplate::HOOK_FIELD] = $templateToBeDuplicated->getHook();
            $input[BuilderiusTemplate::HOOK_TYPE_FIELD] = $templateToBeDuplicated->getHookType();
            $input[BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD] = $templateToBeDuplicated->getHookAcceptedArgs();
            $input[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD] = $templateToBeDuplicated->isClearExistingHooks();
        }
        $duplicateTemplateResult =
            $this->templateCreateResolver->resolve($objectValue, ['input' => $input], $context, $info);
        if ($duplicateTemplateResult instanceof \ArrayObject && isset($duplicateTemplateResult['template'])) {
            $duplicatedTemplate = $duplicateTemplateResult['template'];
            $branch = $templateToBeDuplicated->getActiveBranch();
            if ($branch) {
                $commit = $branch->getActiveCommit();
                $newBranch = $duplicatedTemplate->getActiveBranch();
                if ($commit && $newBranch) {
                    $commitInput = [
                        BuilderiusCommit::BRANCH_ID_FIELD => $newBranch->getId(),
                        BuilderiusCommit::SERIALIZED_CONTENT_CONFIG_GRAPHQL =>
                            json_encode(
                                $this->getDuplicatedConfig($commit->getContentConfig()),
                                JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE
                            )
                    ];
                    $this->commitCreateResolver->resolve($objectValue, ['input' => $commitInput], $context, $info);
                }
            }
            // get_post() returns null for a row that is not there, and
            // PostContainingEvent takes a non-nullable \WP_Post — so an
            // unreadable duplicate turned into a TypeError here, after the copy
            // and all of its commits had already been written. Say what actually
            // went wrong instead.
            $duplicatedPost = get_post($duplicatedTemplate->getId());
            if (empty($duplicatedPost)) {
                throw new \Exception(
                    sprintf(
                        'Template was duplicated as %d but that post could not be read back.',
                        (int)$duplicatedTemplate->getId()
                    ),
                    500
                );
            }
            $duplicatedTemplate = $this->templateFactory->createTemplate($duplicatedPost);
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($duplicatedPost),
                'builderius_template_duplicated'
            );

            return new \ArrayObject(['template' => $duplicatedTemplate]);
        }

        return new \ArrayObject(['template' => []]);
    }

    private function getDuplicatedTitle(string $originalTitle): string
    {
        $postsWithSameTitle = $this->wpQuery->query([
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'title' => $originalTitle,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (!empty($postsWithSameTitle)) {
            $tier1 = explode(' (Copy', $originalTitle);
            $realTitle = $tier1[0];
            if (!isset($tier1[1])) {
                $originalTitle = $realTitle . ' (Copy)';
            } elseif ($tier1[1] === ')') {
                $originalTitle = $realTitle . ' (Copy2)';
            } else {
                $tier2 = explode(')', $tier1[1]);
                $originalTitle = $realTitle . ' (Copy' . ((int)$tier2[0] + 1) . ')';
            }
            return $this->getDuplicatedTitle($originalTitle);
        } else {
            return $originalTitle;
        }
    }

    private function getDuplicatedConfig(array $config): array
    {
        $duplicatedConfig = $config;
        $duplicatedConfig['indexes'] = [];
        $duplicatedConfig['modules'] = [];

        $tmp = [];
        foreach ($config['modules'] as $id => $module) {
            $newId = $this->generateIndex();
            $tmp[$id] = $newId;
            $duplicatedConfig['modules'][$newId] = $module;
        }
        foreach ($duplicatedConfig['modules'] as &$module) {
            $module['id'] = $tmp[$module['id']];
            $module['parent'] = $tmp[$module['parent']] ?? '';
        }
        if (isset($config['indexes']['root'])) {
            $duplicatedConfig['indexes']['root'] = [];
            foreach ($config['indexes']['root'] as $k => $idx) {
                $duplicatedConfig['indexes']['root'][$k] = $tmp[$idx];
            }
        }
        foreach ($config['indexes'] as $i => $children) {
            if ($i !== 'root') {
                $duplicatedConfig['indexes'][$tmp[$i]] = [];
                foreach ($children as $n => $key) {
                    $duplicatedConfig['indexes'][$tmp[$i]][$n] = $tmp[$key];
                }
            }
        }

        return $duplicatedConfig;
    }

    private function generateIndex(): string
    {
        return 'u' . substr(bin2hex(random_bytes(9)), 0, 9);
    }
}
