<?php
namespace OwnerTrail\Api;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Commit;

final class SvnLogParser
{
    /** Hard ceiling on a single stored commit message, in bytes. */
    const MAX_MESSAGE_BYTES = 1000;

    /**
     * @return Commit[] newest revision first; empty on any failure.
     */
    public function parse(string $xml): array
    {
        if ($xml === '' || strpos($xml, 'log-item') === false) {
            return array();
        }

        $previousErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        // LIBXML_NONET forbids network fetches. Leaving the "NOENT" flag
        // unset is what blocks XXE: an external SYSTEM entity is never
        // fetched and resolves to nothing. Recursive/exponential internal
        // entities (billion laughs) are stopped by a separate, unrelated
        // libxml2 safeguard that only applies while the "huge documents"
        // flag also stays unset. Do not add either flag here.
        $document = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        if ($document === false) {
            return array();
        }

        $document->registerXPathNamespace('S', 'svn:');
        $document->registerXPathNamespace('D', 'DAV:');

        $items = $document->xpath('//S:log-item');
        if (!is_array($items)) {
            return array();
        }

        $commits = array();
        foreach ($items as $item) {
            $commit = $this->toCommit($item);
            if ($commit !== null) {
                $commits[] = $commit;
            }
        }

        usort($commits, static function (Commit $a, Commit $b) {
            return $b->revision <=> $a->revision;
        });

        return $commits;
    }

    private function toCommit(\SimpleXMLElement $item): ?Commit
    {
        $revision = $this->firstValue($item, 'D', 'version-name');
        $date = $this->firstValue($item, 'S', 'date');
        $author = $this->firstValue($item, 'D', 'creator-displayname');
        $message = $this->firstValue($item, 'D', 'comment');

        if ($revision === null || !ctype_digit($revision)) {
            return null;
        }

        return new Commit(
            (int) $revision,
            $this->toUtc($date),
            $author === null ? '' : $author,
            $this->truncate($message === null ? '' : $message)
        );
    }

    private function firstValue(\SimpleXMLElement $item, string $prefix, string $name): ?string
    {
        $nodes = $item->children($prefix === 'S' ? 'svn:' : 'DAV:');
        if (!isset($nodes->{$name})) {
            return null;
        }

        return (string) $nodes->{$name};
    }

    private function toUtc(?string $raw): string
    {
        if ($raw === null || $raw === '') {
            return '1970-01-01 00:00:00';
        }

        $timestamp = strtotime($raw);
        if ($timestamp === false) {
            return '1970-01-01 00:00:00';
        }

        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    private function truncate(string $message): string
    {
        if (strlen($message) <= self::MAX_MESSAGE_BYTES) {
            return $message;
        }

        return mb_strcut($message, 0, self::MAX_MESSAGE_BYTES, 'UTF-8');
    }
}
