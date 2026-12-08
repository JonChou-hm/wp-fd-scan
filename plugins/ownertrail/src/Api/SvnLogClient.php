<?php
namespace OwnerTrail\Api;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Http\HttpClientInterface;

final class SvnLogClient
{
    const HOST = 'https://plugins.svn.wordpress.org';
    const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{0,119}$/';

    /** @var HttpClientInterface */
    private $http;
    /** @var SvnLogParser */
    private $parser;

    public function __construct(HttpClientInterface $http, SvnLogParser $parser)
    {
        $this->http = $http;
        $this->parser = $parser;
    }

    public static function isValidSlug(string $slug): bool
    {
        // Rejects traversal, absolute URLs, uppercase, underscores, unicode,
        // null bytes and over-long input before any URL is constructed.
        return (bool) preg_match(self::SLUG_PATTERN, $slug);
    }

    public static function buildReportBody(int $startRevision, int $endRevision, int $limit): string
    {
        // The empty <S:path></S:path> element scopes the query to this
        // plugin's path. Omitting it returns commits from the whole
        // repository.
        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<S:log-report xmlns:S="svn:">'
            . '<S:start-revision>' . $startRevision . '</S:start-revision>'
            . '<S:end-revision>' . $endRevision . '</S:end-revision>'
            . '<S:limit>' . $limit . '</S:limit>'
            . '<S:revprop>svn:author</S:revprop>'
            . '<S:revprop>svn:date</S:revprop>'
            . '<S:revprop>svn:log</S:revprop>'
            . '<S:path></S:path>'
            . '</S:log-report>';
    }

    public function headRevision(string $slug): ?int
    {
        if (!self::isValidSlug($slug)) {
            return null;
        }

        $response = $this->http->get($this->urlFor($slug));
        if (!$response->isOk()) {
            return null;
        }

        if (preg_match('/Revision (\d+)/', $response->body, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return \OwnerTrail\Model\Commit[]|null Null signals a transport failure;
     *                                  an empty array means no commits in range.
     */
    public function fetchLog(string $slug, int $startRevision, int $endRevision, int $limit): ?array
    {
        if (!self::isValidSlug($slug)) {
            return null;
        }

        $response = $this->http->request(
            'REPORT',
            $this->urlFor($slug),
            array('Content-Type' => 'text/xml'),
            self::buildReportBody($startRevision, $endRevision, $limit)
        );

        if (!$response->isOk()) {
            return null;
        }

        return $this->parser->parse($response->body);
    }

    private function urlFor(string $slug): string
    {
        return self::HOST . '/' . $slug . '/';
    }
}
