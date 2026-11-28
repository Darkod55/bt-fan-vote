<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Rejects role accounts and keyboard-mash local parts.
 *
 * Comparison ignores dots, hyphens, underscores, and a trailing number, so
 * no.reply123 and noreply are the same junk address. Real local parts such
 * as "contest" are left alone.
 */
final class JunkLocalPartCheck implements EmailCheck
{
    public const DEFAULTS = [
        'test',
        'testing',
        'asdf',
        'asdfgh',
        'qwerty',
        'qwertyuiop',
        'noreply',
        'no-reply',
        'no_reply',
        'donotreply',
        'do-not-reply',
        'do_not_reply',
        'admin',
        'administrator',
        'root',
        'postmaster',
        'webmaster',
        'hostmaster',
        'abuse',
        'spam',
        'null',
        'none',
        'nobody',
        'void',
        'fake',
        'example',
        'user',
        'username',
        'foo',
        'bar',
        'baz',
        'xxx',
        'aaaa',
        'abc',
        'abc123',
        'mailer-daemon',
        'mailerdaemon',
        'bounce',
        'contact',
        'info',
        'support',
    ];

    /** @var array<string,true> */
    private array $blocked;

    /**
     * @param list<string> $blocked
     */
    public function __construct(array $blocked = self::DEFAULTS)
    {
        $this->blocked = [];
        foreach ($blocked as $local) {
            $local = strtolower(trim((string) $local));
            if ($local !== '') {
                $this->blocked[$local] = true;
            }
        }
    }

    public function inspect(string $normalizedEmail, ValidationContext $context): ?ValidationFailure
    {
        $local = strstr($normalizedEmail, '@', true);
        if (!is_string($local) || $local === '') {
            return new ValidationFailure('invalid_email', 'Enter a valid email address.');
        }

        if ($this->isJunk(strtolower($local))) {
            return new ValidationFailure('junk_email', 'That email address cannot be used to vote.');
        }

        return null;
    }

    private function isJunk(string $local): bool
    {
        if (isset($this->blocked[$local])) {
            return true;
        }

        $compact = str_replace(['.', '-', '_'], '', $local);
        $compact = preg_replace('/\d+$/', '', $compact) ?? $compact;
        if ($compact !== '' && isset($this->blocked[$compact])) {
            return true;
        }

        return strlen($local) >= 4 && preg_match('/^(.)\1+$/', $local) === 1;
    }
}
