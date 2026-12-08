<?php
namespace OwnerTrail\Model;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Commit
{
    /** @var int */
    public $revision;
    /** @var string UTC, Y-m-d H:i:s */
    public $date;
    /** @var string */
    public $author;
    /** @var string */
    public $message;

    public function __construct(int $revision, string $date, string $author, string $message)
    {
        $this->revision = $revision;
        $this->date = $date;
        $this->author = $author;
        $this->message = $message;
    }
}
