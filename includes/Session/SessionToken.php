<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Session;

defined('ABSPATH') || exit;

/**
 * HMAC token: base64url(json payload) . base64url(signature).
 * The payload is the voter id and an expiry. It does not carry the email.
 */
final class SessionToken
{
    public function __construct(private string $key)
    {
        if ($this->key === '') {
            throw new \InvalidArgumentException('Session key cannot be empty.');
        }
    }

    public function issue(int $voterId, int $expiresAt): string
    {
        $payload = $this->encode($this->json(['v' => $voterId, 'exp' => $expiresAt]));

        return $payload . '.' . $this->sign($payload);
    }

    public function parse(string $token, int $now): ?TokenClaims
    {
        $parts = explode('.', $token, 3);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$payload, $signature] = $parts;
        if (!hash_equals($this->sign($payload), $signature)) {
            return null;
        }

        $decoded = $this->decodeJson($payload);
        if (!is_array($decoded) || !isset($decoded['v'], $decoded['exp'])) {
            return null;
        }
        if (!is_int($decoded['v']) || !is_int($decoded['exp']) || $decoded['v'] < 1) {
            return null;
        }
        if ($now >= $decoded['exp']) {
            return null;
        }

        return new TokenClaims($decoded['v'], $decoded['exp']);
    }

    private function sign(string $payload): string
    {
        return $this->encode(hash_hmac('sha256', $payload, $this->key, true));
    }

    /**
     * @param array<string,int> $data
     */
    private function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    private function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * @return array<string,mixed>|null
     */
    private function decodeJson(string $encoded): ?array
    {
        $b64 = strtr($encoded, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            return null;
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}
