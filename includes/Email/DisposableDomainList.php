<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Email;

defined('ABSPATH') || exit;

/**
 * Domain blocklist. A listed domain also blocks its subdomains.
 */
final class DisposableDomainList
{
    /** @var array<string,true> */
    private array $domains = [];

    public function __construct(private string $path)
    {
        if (!is_file($this->path)) {
            throw new \InvalidArgumentException('Disposable domain list was not found.');
        }

        $lines = file($this->path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new \RuntimeException('Disposable domain list could not be read.');
        }

        foreach ($lines as $line) {
            $line = strtolower(trim($line));
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $this->domains[$line] = true;
        }
    }

    public static function bundled(): self
    {
        $base = defined('BT_FAN_VOTE_DIR') ? BT_FAN_VOTE_DIR : dirname(__DIR__, 2) . '/';

        return new self($base . 'data/disposable-domains.txt');
    }

    public function contains(string $domain): bool
    {
        $domain = strtolower(trim($domain));
        $domain = rtrim($domain, '.');

        while ($domain !== '') {
            if (isset($this->domains[$domain])) {
                return true;
            }
            $dot = strpos($domain, '.');
            if ($dot === false) {
                return false;
            }
            $domain = substr($domain, $dot + 1);
        }

        return false;
    }
}
