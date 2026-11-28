<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

interface SyntaxChecker
{
    public function isValid(string $email): bool;
}
