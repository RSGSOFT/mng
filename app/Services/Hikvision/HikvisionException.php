<?php

namespace App\Services\Hikvision;

use RuntimeException;

/**
 * The attendance terminal did not do what was asked (message from hikvision.errors.<key>); the
 * message says what to do. Keys: unauthorized (401), forbidden (403), use_https (the device sent a
 * redirect: it answers over https only), certificate (its certificate was refused), not_hikvision
 * (something answers at the address, but not as a Hikvision device), unreachable (no answer),
 * failed (anything else, with the status), not_configured (no address, login or password yet).
 * Never carries the password or a response body.
 */
class HikvisionException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $params
     */
    public function __construct(
        public readonly string $key,
        public readonly ?int $status = null,
        public readonly array $params = [],
    ) {
        parent::__construct(__('hikvision.errors.'.$key, [
            'status' => (string) ($status ?? ''),
            'address' => '',
            ...$params,
        ]));
    }
}
