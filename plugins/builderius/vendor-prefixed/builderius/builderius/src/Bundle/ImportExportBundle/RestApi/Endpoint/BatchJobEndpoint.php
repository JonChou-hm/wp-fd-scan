<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class BatchJobEndpoint implements RestApiEndpointInterface, ConditionAwareInterface
{
    use ConditionAwareTrait;

    const NAMESPACE = 'builderius/v1';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/batch-job/status', [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'status'],
                'permission_callback' => [$this, 'permissionCheck'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/batch-job/cancel', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'cancel'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'job_id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);
    }

    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function status(\WP_REST_Request $request): \WP_REST_Response
    {
        $id = (string) $request->get_param('job_id');
        if ($id !== '') {
            $job = BatchJob::find($id);

            return $job === null
                ? new \WP_REST_Response(['status' => 'idle'], 200)
                : new \WP_REST_Response($job->toPublicArray(), 200);
        }

        /*
         * No id: the newest job, with all of them alongside it.
         *
         * More than one can exist now, so "the" job is not a question with one
         * answer. The newest is kept at the top level because every caller of
         * this endpoint predates concurrency and reads it there; `jobs` is for
         * anything that needs the truth. A caller that knows which job it
         * started should pass `job_id` and not guess.
         */
        $jobs = BatchJob::all();
        $public = array_map(static fn (BatchJob $job): array => $job->toPublicArray(), $jobs);

        if (!$public) {
            return new \WP_REST_Response(['status' => 'idle', 'jobs' => []], 200);
        }

        return new \WP_REST_Response($public[0] + ['jobs' => $public], 200);
    }

    public function cancel(\WP_REST_Request $request): \WP_REST_Response
    {
        $job = BatchJob::find((string) $request->get_param('job_id'));

        if ($job === null) {
            return new \WP_REST_Response(['error' => 'Job not found'], 404);
        }

        $job->markCancelled();
        $job->cleanup();
        $job->save();

        return new \WP_REST_Response($job->toPublicArray(), 200);
    }
}
