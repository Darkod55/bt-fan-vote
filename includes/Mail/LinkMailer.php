<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Mail;

defined('ABSPATH') || exit;

interface LinkMailer
{
    public function send(string $to, string $url): bool;
}
