<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\ImportExportBundle\Batch\ExportBatchProcessor;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class BatchExportEndpoint implements RestApiEndpointInterface, ConditionAwareInterface
{
    use ConditionAwareTrait;

    const NAMESPACE = 'builderius/v1';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private ExportBatchProcessor $processor
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/batch-export/start', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'start'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'release_id' => [
                        'required' => true,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'selections' => [
                        'required' => false,
                        'type' => 'object',
                        'default' => [],
                    ],
                    'keep_wp_data' => [
                        'required' => false,
                        'type' => 'boolean',
                        'default' => false,
                    ],
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/batch-export/process', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'process'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [
                    'job_id' => [
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'phase' => [
                        'required' => true,
                        'type' => 'string',
                        'enum' => ['data', 'finalize'],
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/batch-export/download', [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'download'],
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

    public function start(\WP_REST_Request $request): \WP_REST_Response
    {
        // One slot for the whole site. A job that has stopped advancing loses it
        // rather than keeping it forever - see BatchJob::claimSlot().
        $blocking = BatchJob::claimSlot('export');
        if ($blocking !== null) {
            return new \WP_REST_Response([
                'error' => BatchJob::describeBlocking($blocking),
                'blocking_job' => $blocking,
            ], 409);
        }

        $job = new BatchJob('export');
        $job->setDataValue('release_id', $request->get_param('release_id'));
        $job->setDataValue('selections', $request->get_param('selections'));
        $job->setDataValue('keep_wp_data', $request->get_param('keep_wp_data'));

        try {
            $this->processor->phaseInit($job);
            $job->save();

            return new \WP_REST_Response($job->toPublicArray(), 201);
        } catch (\Throwable $e) {
            $job->markFailed($e->getMessage());
            $job->save();

            return new \WP_REST_Response([
                'error' => $e->getMessage(),
                'job' => $job->toPublicArray(),
            ], 500);
        }
    }

    public function process(\WP_REST_Request $request): \WP_REST_Response
    {
        $job = BatchJob::find((string) $request->get_param('job_id'));
        if ($job === null) {
            return new \WP_REST_Response(['error' => 'Job not found'], 404);
        }

        if ($job->getStatus() === BatchJob::STATUS_CANCELLED) {
            return new \WP_REST_Response(['error' => 'Job was cancelled'], 400);
        }

        $phase = $request->get_param('phase');

        try {
            switch ($phase) {
                case 'data':
                    $done = $this->processor->phaseData($job);
                    if ($done) {
                        $job->setPhase('finalize');
                    }
                    break;

                case 'finalize':
                    $this->processor->phaseFinalize($job);
                    break;
            }

            $job->save();

            $response = $job->toPublicArray();
            if ($job->getStatus() === BatchJob::STATUS_COMPLETE) {
                $response['download_url'] = $job->getDataValue('download_url');
            }

            return new \WP_REST_Response($response, 200);
        } catch (\Throwable $e) {
            $job->markFailed($e->getMessage());
            $job->save();

            return new \WP_REST_Response([
                'error' => $e->getMessage(),
                'job' => $job->toPublicArray(),
            ], 500);
        }
    }

    public function download(\WP_REST_Request $request): \WP_REST_Response
    {
        $job = BatchJob::find((string) $request->get_param('job_id'));
        if ($job === null) {
            return new \WP_REST_Response(['error' => 'Job not found'], 404);
        }

        if ($job->getStatus() !== BatchJob::STATUS_COMPLETE) {
            return new \WP_REST_Response(['error' => 'Job not complete'], 400);
        }

        $zipPath = $job->getDataValue('zip_path');
        if (!$zipPath || !file_exists($zipPath)) {
            return new \WP_REST_Response(['error' => 'Export file not found'], 404);
        }

        // Stream the file
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename=' . basename($zipPath));
        header('Content-Length: ' . filesize($zipPath));
        header('Pragma: no-cache');
        header('Expires: 0');

        readfile($zipPath);

        // Cleanup
        @unlink($zipPath);
        $job->delete();

        exit();
    }
}
