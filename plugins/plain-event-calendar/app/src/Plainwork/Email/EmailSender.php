<?php

namespace Plainwork\Email;

abstract class EmailSender
{
    abstract public function send(string $to, string $subject, string $body, array $headers = []);
}
