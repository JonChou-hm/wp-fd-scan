<?php

namespace Builderius\Bundle\VCSBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\VCSBundle\Pruner\BuilderiusCommitGroupPruner;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

/**
 * How many save points this site keeps.
 *
 * One number, because there is only one thing to decide: a commit GROUP is
 * what one Save produces and what the Commits tab lists, so the count a person
 * recognises is the count they should be setting. The per-branch commit
 * allowance underneath it is machinery, not a choice.
 *
 * The bounds are not presentational - {@see BuilderiusCommitGroupPruner::limit()}
 * clamps to the same range when it reads the option, so a value written round
 * this endpoint (wp-cli, another plugin) cannot push the site outside it
 * either.
 */
class BuilderiusHistorySettingsEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'builderius/v1';
    const REST_BASE = 'history-settings';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private BuilderiusCommitGroupPruner $pruner
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'read'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'save'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function read(): \WP_REST_Response
    {
        return new \WP_REST_Response($this->payload());
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $request->get_json_params();
        $value = is_array($data) && isset($data['commitGroupsLimit']) ? $data['commitGroupsLimit'] : null;

        if ($value === null || $value === '' || !is_numeric($value)) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('Enter how many save points to keep.', 'builderius'),
            ], 400);
        }

        $value = (int) $value;
        if ($value < BuilderiusCommitGroupPruner::MIN_LIMIT || $value > BuilderiusCommitGroupPruner::MAX_LIMIT) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => sprintf(
                    /* translators: 1: lowest allowed, 2: highest allowed */
                    __('Keep between %1$d and %2$d save points.', 'builderius'),
                    BuilderiusCommitGroupPruner::MIN_LIMIT,
                    BuilderiusCommitGroupPruner::MAX_LIMIT
                ),
            ], 400);
        }

        update_option(BuilderiusCommitGroupPruner::OPTION, $value);

        /*
         * Applied now rather than at the next save.
         *
         * Lowering the number is an instruction about the history that exists,
         * not only about the history to come. Waiting would leave the page
         * reporting a count it had just been told to reduce, and the person
         * wondering whether the setting took.
         */
        $removed = $this->pruner->prune();

        return new \WP_REST_Response(array_merge($this->payload(), [
            'success' => true,
            'removed' => count($removed),
        ]));
    }

    /**
     * @return array{commitGroupsLimit:int, min:int, max:int, current:int}
     */
    private function payload(): array
    {
        return [
            'commitGroupsLimit' => BuilderiusCommitGroupPruner::limit(),
            'min' => BuilderiusCommitGroupPruner::MIN_LIMIT,
            'max' => BuilderiusCommitGroupPruner::MAX_LIMIT,
            // What is stored right now, so the page can say what the number
            // means in practice instead of only what it will allow.
            'current' => $this->pruner->count(),
        ];
    }
}
