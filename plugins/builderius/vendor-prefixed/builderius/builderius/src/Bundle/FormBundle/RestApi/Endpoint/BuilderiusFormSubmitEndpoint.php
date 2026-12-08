<?php

namespace Builderius\Bundle\FormBundle\RestApi\Endpoint;

use Builderius\Bundle\FormBundle\Model\BuilderiusFormInterface;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;

class BuilderiusFormSubmitEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';

    /**
     * How many messages one address may send through ONE form per window.
     *
     * Per form, not per site - the key carries the form name - so asking a
     * sales question does not spend the support form's budget.
     */
    const RATE_LIMIT = 5;

    /**
     * The window, in seconds. Fixed, not sliding: see rateLimitRemaining().
     */
    const RATE_WINDOW = MINUTE_IN_SECONDS;

    /**
     * The nonce is per form and per 12-hour tick, so a page left open long
     * enough stops being able to submit. That is not the visitor lacking
     * permission, which is what a bare `false` from a permission callback
     * makes WordPress say; it is a page that needs reloading, and the answer
     * now says so.
     */
    const ERROR_EXPIRED = 'builderius_form_expired';

    /**
     * Also not a permission problem: the same visitor, too fast.
     */
    const ERROR_TOO_MANY = 'builderius_form_too_many';

    public function __construct(private BuilderiusFormInterface $form)
    {
    }

    /**
     * @inheritDoc
     */
    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/builderius-' . $this->form->getName() . '-form', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'process'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            'schema' => [],
        ]);
    }

    /**
     * WordPress returns a WP_Error from a permission callback as it stands, so
     * each refusal can say which one it is.
     *
     * It used to return `false` for a missing nonce, a wrong nonce and the rate
     * limit alike, and core turned all three into `rest_forbidden` - "Sorry,
     * you are not allowed to do that." A customer who pressed Send twice was
     * told they lacked permission, and the page had nothing to tell them to do.
     */
    public function permissionCheck(\WP_REST_Request $request): \WP_Error|bool
    {
        $data = $request->get_params();
        $nonce = isset($data['_nonce']) ? (string) $data['_nonce'] : '';

        $tick = wp_nonce_tick();
        $expected_nonce1 = substr(wp_hash($tick . '|' . $this->form->getName() .'_builderius_form_nonce' . NONCE_SALT), -12, 10);
        $expected_nonce2 = substr(wp_hash(($tick - 1) . '|' . $this->form->getName() .'_builderius_form_nonce' . NONCE_SALT), -12, 10);

        // A missing nonce and a stale one are the same thing to the person
        // looking at the page, and the same thing fixes both.
        if ($nonce === ''
            || (!hash_equals($expected_nonce1, $nonce) && !hash_equals($expected_nonce2, $nonce))) {
            return new \WP_Error(
                self::ERROR_EXPIRED,
                __('This form has expired. Reload the page and try again.', 'builderius'),
                ['status' => 403]
            );
        }

        $retryAfter = $this->rateLimitRemaining();
        if ($retryAfter > 0) {
            return new \WP_Error(
                self::ERROR_TOO_MANY,
                __('Too many messages from this address. Wait a moment and try again.', 'builderius'),
                ['status' => 429, 'retry_after' => $retryAfter]
            );
        }

        return true;
    }

    /**
     * Seconds until this address may submit this form again, 0 when it may now.
     *
     * Two things changed here, both of which refused submissions nobody meant
     * to refuse:
     *
     * - The count is of messages ACCEPTED, not of buttons pressed.
     *   recordSubmission() is called from process() once the form has taken the
     *   data, so five submissions rejected for an empty subject no longer spend
     *   the same budget as five real messages.
     * - The window is fixed, not sliding. The count used to be rewritten with a
     *   fresh 60-second life on every increment, so one message every 50 seconds
     *   for four minutes still tripped a limit meant for five at once. The start
     *   of the window is now kept with the count.
     */
    private function rateLimitRemaining(): int
    {
        $record = get_transient($this->rateLimitKey());
        if (!is_array($record) || !isset($record['count'], $record['started'])) {
            return 0;
        }

        if ((int) $record['count'] < self::RATE_LIMIT) {
            return 0;
        }

        $left = self::RATE_WINDOW - (time() - (int) $record['started']);

        return $left > 0 ? $left : 0;
    }

    /**
     * One more message from this address, through this form.
     */
    private function recordSubmission(): void
    {
        $key = $this->rateLimitKey();
        $record = get_transient($key);

        if (!is_array($record)
            || !isset($record['count'], $record['started'])
            || time() - (int) $record['started'] >= self::RATE_WINDOW) {
            $record = ['count' => 0, 'started' => time()];
        }

        $record['count'] = (int) $record['count'] + 1;

        // Kept a little past the window, so an expired record is still there to
        // be replaced rather than silently becoming a fresh one mid-request.
        set_transient($key, $record, self::RATE_WINDOW + 10);
    }

    private function rateLimitKey(): string
    {
        $ip = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');

        return 'bldr_form_rl_' . md5($ip . $this->form->getName());
    }

    public function process(\WP_REST_Request $request): \WP_Error|\WP_REST_Response
    {
        $data = $request->get_params();
        if (!$this->form->handleSubmit($data)) {
            $errors = $this->form->getErrors();
            $errorMessages = [];
            $byField = [];
            foreach ($errors as $field => $messages) {
                if (is_array($messages)) {
                    $messages = implode(', ', $messages);
                }
                $errorMessages[] = $messages;
                $byField[$field] = $messages;
            }

            $errorMessage = implode(PHP_EOL, $errorMessages);

            return new \WP_Error('form_validation_failed', $errorMessage, [
                'status' => 400,
                /*
                 * Which input each message belongs to. The joined `message` is
                 * unchanged, so a page written against the old answer keeps
                 * working; one that reads `errors` can put each message under
                 * its own field instead of re-implementing the checks in JS.
                 */
                'errors' => $byField,
            ]);
        }

        // Counted here rather than in the permission check: a submission the
        // form refused reached nobody, and must not use up the sender's budget.
        $this->recordSubmission();

        return rest_ensure_response([
            'success' => true,
            'message' => method_exists($this->form, 'getSuccessMessage') ? $this->form->getSuccessMessage() : 'Form submitted successfully.',
        ]);
    }
}
