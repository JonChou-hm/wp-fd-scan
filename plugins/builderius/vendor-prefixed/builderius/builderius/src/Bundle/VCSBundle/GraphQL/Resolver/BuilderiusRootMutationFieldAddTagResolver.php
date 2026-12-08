<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSTagEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldAddTagResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusCommitFromPostFactory $commitFactory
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

    public function getFieldName(): string
    {
        return 'addTag';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $input = $args['input'];
        $commitPost = get_post((int)$input['commit_id']);
        if (!$commitPost || $commitPost->post_type !== BuilderiusCommitPostType::POST_TYPE) {
            throw new \Exception('No Commit with provided commit_id.', 400);
        }
        $event = new BuilderiusVCSTagEvent(
            $this->commitFactory->createCommit($commitPost),
            $input['tag']
        );
        $this->eventDispatcher->dispatch(
            $event,
            'builderius_commit_before_tag_adding'
        );

        wp_insert_term($input['tag'], BuilderiusVCSTagTaxonomy::NAME);
        wp_set_post_terms($commitPost->ID, [$input['tag']], BuilderiusVCSTagTaxonomy::NAME, true);
        $event = new BuilderiusVCSTagEvent(
            $this->commitFactory->createCommit($commitPost),
            $input['tag']
        );
        $this->eventDispatcher->dispatch(
            $event,
            'builderius_commit_tag_added'
        );

        $commit = $this->commitFactory->createCommit($commitPost);

        return new \ArrayObject(['commit' => $commit]);
    }
}