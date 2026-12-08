<?php

namespace Builderius\Bundle\ImportExportBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\ImportExportBundle\Batch\ImportBatchProcessor;
use Builderius\Bundle\ImportExportBundle\Model\BatchJob;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class BatchImportEndpoint implements RestApiEndpointInterface, ConditionAwareInterface
{
    use ConditionAwareTrait;

    const NAMESPACE = 'builderius/v1';

    public function __construct(
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition,
        private ImportBatchProcessor $processor
    ) {
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/batch-import/start', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'start'],
                'permission_callback' => [$this, 'permissionCheck'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/batch-import/process', [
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
                        'enum' => ['config', 'release', 'extract', 'wp_data', 'finalize'],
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
        $blocking = BatchJob::claimSlot($request->get_param('starter_name') ? 'starter' : 'import');
        if ($blocking !== null) {
            return new \WP_REST_Response([
                'error' => BatchJob::describeBlocking($blocking),
                'blocking_job' => $blocking,
            ], 409);
        }

        $starterName = $request->get_param('starter_name');
        $releaseId = $request->get_param('release_id');
        $isStarter = !empty($starterName);
        $isExistingRelease = !empty($releaseId);

        if ($isStarter) {
            $job = new BatchJob('starter');
            $job->setDataValue('starter_name', sanitize_text_field($starterName));
            $job->setDataValue('publish', (bool) $request->get_param('publish'));
        } elseif ($isExistingRelease) {
            // Existing release — skip upload/config/release, go to extract
            $job = new BatchJob('import');
            $job->setDataValue('release_id', (int) $releaseId);
            $job->setDataValue('action', sanitize_text_field($request->get_param('action') ?: 'extract'));
        } else {
            // File upload
            $job = new BatchJob('import');
            $files = $request->get_file_params();
            $uploadedFile = $files['file'] ?? null;

            if (!$uploadedFile) {
                return new \WP_REST_Response(['error' => $this->describeMissingUpload()], 400);
            }

            if (!empty($uploadedFile['error'])) {
                return new \WP_REST_Response(
                    ['error' => $this->describeUploadError((int) $uploadedFile['error'])],
                    400
                );
            }

            $job->setDataValue('uploaded_zip_path', $uploadedFile['tmp_name']);
            $job->setDataValue('action', sanitize_text_field($request->get_param('action') ?: 'extract'));
        }

        try {
            if ($isExistingRelease) {
                $this->processor->phaseExistingRelease($job);
            } else {
                $this->processor->phaseUpload($job);
            }

            if ($job->getStatus() === BatchJob::STATUS_FAILED) {
                return new \WP_REST_Response([
                    'error' => $job->getErrors()[0] ?? 'Start failed',
                    'job' => $job->toPublicArray(),
                ], 400);
            }

            $job->save();

            return new \WP_REST_Response($job->toPublicArray(), 201);
        } catch (\Throwable $e) {
            $job->markFailed($e->getMessage());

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
                case 'config':
                    $done = $this->processor->phaseConfig($job);
                    if ($done) {
                        $job->setPhase('release');
                    }
                    break;

                case 'release':
                    $this->processor->phaseRelease($job);
                    break;

                case 'extract':
                    $this->processor->phaseExtract($job);
                    break;

                case 'wp_data':
                    $this->processor->phaseWpData($job);
                    break;

                case 'finalize':
                    $this->processor->phaseFinalize($job);
                    break;
            }

            $job->save();

            $response = $job->toPublicArray();
            if ($job->getStatus() === BatchJob::STATUS_COMPLETE) {
                $response['release_id'] = $job->getDataValue('release_id');
            }

            return new \WP_REST_Response($response, 200);
        } catch (\Throwable $e) {
            $detail = self::sanitiseDetail($e->getMessage());
            $job->markFailed(self::describeFailure((string)$phase, $job->getType()));
            $job->setDataValue('failure_detail', $detail);
            $job->save();

            return new \WP_REST_Response([
                'error' => $detail,
                'job' => $job->toPublicArray(),
            ], 500);
        }
    }

    /**
     * Plain-language description of a phase failure.
     *
     * The raw exception is a PHP type/class error that means nothing to a site
     * owner, so it is kept as a separate technical detail. What matters here is
     * what the site looks like now — extraction in particular deletes every
     * template before rebuilding, so a failure there leaves the site short of
     * templates and the user has to be told that explicitly.
     */
    private static function describeFailure(string $phase, string $jobType): string
    {
        switch ($phase) {
            case 'config':
                return __(
                    'The release file could not be read. It may be incomplete, or created by a newer version of Builderius.',
                    'builderius'
                );
            case 'release':
                return __(
                    'The release could not be created from this file. Nothing on your site has been changed.',
                    'builderius'
                );
            case 'wp_data':
                return __(
                    'The WordPress content included in this release could not be imported. Your templates have not been changed.',
                    'builderius'
                );
            case 'extract':
                return __(
                    'Some templates could not be recreated from this release. Existing templates are removed before a release is applied, so your site is currently missing templates. Do not retry until the cause is resolved — restore a backup, or contact support with the technical details below.',
                    'builderius'
                );
            case 'finalize':
                return __(
                    'The release was applied, but the final clean-up step failed. Your templates should be intact — reload this page to check.',
                    'builderius'
                );
            default:
                return __('The operation failed before it could finish.', 'builderius');
        }
    }

    /**
     * Strips absolute server paths so the detail can be shown in the browser
     * and pasted into a support ticket without disclosing the filesystem layout.
     */
    private static function sanitiseDetail(string $message): string
    {
        if (defined('ABSPATH')) {
            $message = str_replace(rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR, '', $message);
            $message = str_replace(rtrim(ABSPATH, '/\\'), '', $message);
        }

        return $message;
    }

    /**
     * Turn a PHP upload failure into something the person reading it can act on.
     *
     * Deliberately a method here rather than a shared class: both plugins autoload their own
     * code from a classmap generated at build time, so a new class file does not exist until
     * the next build. Adding methods to an already-mapped class always works.
     */
    private function describeUploadError(int $code): string
    {
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return $this->describeTooLarge();
        }

        switch ($code) {
            case UPLOAD_ERR_PARTIAL:
                return __('The release file was only partially uploaded — usually a timeout. Try again, and raise max_execution_time if it persists.', 'builderius');
            case UPLOAD_ERR_NO_FILE:
                return __('No release file was received. Choose a file and try again.', 'builderius');
            case UPLOAD_ERR_NO_TMP_DIR:
                return __('The server has no writable temporary directory for uploads. Set upload_tmp_dir in php.ini.', 'builderius');
            case UPLOAD_ERR_CANT_WRITE:
                return __('The server could not write the uploaded file to disk. Check disk space and permissions on the temporary directory.', 'builderius');
            default:
                return sprintf(
                    /* translators: %d: PHP upload error code */
                    __('The release file could not be uploaded (PHP upload error %d).', 'builderius'),
                    $code
                );
        }
    }

    /**
     * No file arrived at all.
     *
     * Exceeding post_max_size is the trap: PHP discards the whole request body, so $_FILES is
     * empty and the failure looks identical to "nothing was sent" unless the incoming
     * Content-Length is compared against the limit.
     */
    private function describeMissingUpload(): string
    {
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMax = $this->iniBytes((string) ini_get('post_max_size'));

        if ($contentLength > 0 && $postMax > 0 && $contentLength > $postMax) {
            return $this->describeTooLarge();
        }

        return __('No release file was received. Choose a file and try again.', 'builderius');
    }

    private function describeTooLarge(): string
    {
        return sprintf(
            /* translators: 1: upload_max_filesize value, 2: post_max_size value */
            __('The release file is larger than this server accepts. Raise upload_max_filesize (currently %1$s) and post_max_size (currently %2$s) in php.ini — post_max_size must be the larger of the two — then try again.', 'builderius'),
            ini_get('upload_max_filesize') ?: '?',
            ini_get('post_max_size') ?: '?'
        );
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g': return $number * 1024 * 1024 * 1024;
            case 'm': return $number * 1024 * 1024;
            case 'k': return $number * 1024;
            default:  return $number;
        }
    }
}
