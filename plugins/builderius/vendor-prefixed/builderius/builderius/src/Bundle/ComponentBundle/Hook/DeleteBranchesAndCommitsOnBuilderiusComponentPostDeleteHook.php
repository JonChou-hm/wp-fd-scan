<?php

namespace Builderius\Bundle\ComponentBundle\Hook;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\VCSBundle\Context\BuilderiusCheckoutContext;
use Builderius\Bundle\VCSBundle\Converter\BuilderiusVCSOwnerToAttributesConverter;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Manager\BuilderiusDeletedOwnersTermMetaManager;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

/**
 * Component analog of the template delete cascade: on permanent deletion of a
 * component post, either DETACH (entity referenced by commit groups outside a
 * checkout — stash identity, keep branches/commits) or destroy the VCS graph.
 */
class DeleteBranchesAndCommitsOnBuilderiusComponentPostDeleteHook extends AbstractAction
{
    /**
     * @var \WP_Query
     */
    private $wpQuery;

    /**
     * @var BuilderiusBranchFromPostFactory
     */
    private $branchFactory;

    /**
     * @var BuilderiusComponentFromPostFactory
     */
    private $componentFactory;

    /**
     * @var BuilderiusVCSOwnerToAttributesConverter
     */
    private $ownerToAttributesConverter;

    /**
     * @var BuilderiusDeletedOwnersTermMetaManager
     */
    private $deletedOwnersTermMetaManager;

    /**
     * @return $this
     */
    public function setWpQuery(\WP_Query $wpQuery)
    {
        $this->wpQuery = $wpQuery;

        return $this;
    }

    /**
     * @return $this
     */
    public function setBranchFactory(BuilderiusBranchFromPostFactory $branchFactory)
    {
        $this->branchFactory = $branchFactory;

        return $this;
    }

    /**
     * @return $this
     */
    public function setComponentFactory(BuilderiusComponentFromPostFactory $componentFactory)
    {
        $this->componentFactory = $componentFactory;

        return $this;
    }

    /**
     * @return $this
     */
    public function setOwnerToAttributesConverter(BuilderiusVCSOwnerToAttributesConverter $converter)
    {
        $this->ownerToAttributesConverter = $converter;

        return $this;
    }

    /**
     * @return $this
     */
    public function setDeletedOwnersTermMetaManager(BuilderiusDeletedOwnersTermMetaManager $manager)
    {
        $this->deletedOwnersTermMetaManager = $manager;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $postId = $args[0];
        $componentPost = $this->wpQuery->query([
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'p' => $postId,
            'post_status' => get_post_stati()
        ]);
        if ($componentPost) {
            $builderiusBranchPosts = $this->wpQuery->query([
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_parent' => $postId,
                'post_status' => get_post_stati()
            ]);
            if (!empty($builderiusBranchPosts)) {
                if (!BuilderiusCheckoutContext::isActive()) {
                    $referencingTags = [];
                    foreach ($builderiusBranchPosts as $builderiusBranchPost) {
                        $builderiusBranch = $this->branchFactory->createBranch($builderiusBranchPost);
                        foreach ($builderiusBranch->getCommits() as $builderiusCommit) {
                            $terms = wp_get_post_terms(
                                $builderiusCommit->getId(),
                                BuilderiusVCSTagTaxonomy::NAME,
                                ['fields' => 'slugs']
                            );
                            if (is_wp_error($terms)) {
                                continue;
                            }
                            foreach ($terms as $term) {
                                if (str_starts_with($term, 'save_')) {
                                    $referencingTags[$term] = true;
                                }
                            }
                        }
                    }
                    if (!empty($referencingTags)) {
                        $owner = $this->componentFactory->createComponent(reset($componentPost));
                        if ($owner) {
                            $attributes = $this->ownerToAttributesConverter->convert($owner);
                            foreach (array_keys($referencingTags) as $tagSlug) {
                                $this->deletedOwnersTermMetaManager->addDeletedOwner($tagSlug, $postId, $attributes);
                            }

                            return; // keep branches + commits — groups still reference them
                        }
                    }
                }
                $ids = [];
                foreach ($builderiusBranchPosts as $builderiusBranchPost) {
                    $builderiusBranch = $this->branchFactory->createBranch($builderiusBranchPost);
                    $ids[] = $builderiusBranch->getId();
                    foreach ($builderiusBranch->getCommits() as $builderiusCommit) {
                        $ids[] = $builderiusCommit->getId();
                    }
                }
                if (!empty($ids)) {
                    global $wpdb;
                    $deletePostsQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.ID IN (%3$s)',
                        $wpdb->posts,
                        $wpdb->posts,
                        join(',', $ids)
                    );
                    $deletePostsMetaQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.post_id IN (%3$s)',
                        $wpdb->postmeta,
                        $wpdb->postmeta,
                        join(',', $ids)
                    );
                    $deletePostsTermsQuery = $wpdb->prepare(
                        'DELETE FROM %1$s WHERE %2$s.object_id IN (%3$s)',
                        $wpdb->term_relationships,
                        $wpdb->term_relationships,
                        join(',', $ids)
                    );
                    $wpdb->query($deletePostsQuery);
                    $wpdb->query($deletePostsMetaQuery);
                    $wpdb->query($deletePostsTermsQuery);
                }
            }
        }
    }
}
