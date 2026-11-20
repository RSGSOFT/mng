<?php

namespace App\Services\Dalion;

use RuntimeException;

/**
 * 1C did not do what was asked (message from dalion.errors.<key>). The message names the 1C object
 * in plain words and says what to do. Keys: unauthorized (401), forbidden (403), not_published
 * (404 or "не опубликован"), unsupported_query ("лишние сегменты": try another form of the query),
 * not_odata (the address answers, but not as 1C OData), unreachable (no answer), failed (anything
 * else, with the status), not_configured (no address, login or password yet), write_not_allowed
 * (the app refused to send the request: working rule 8). Never carries passwords, tokens or bodies.
 */
class DalionException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $params
     */
    public function __construct(
        public readonly string $key,
        public readonly ?int $status = null,
        public readonly string $entity = '',
        public readonly array $params = [],
    ) {
        parent::__construct(__('dalion.errors.'.$key, [
            'object' => ObjectNames::for($entity),
            'status' => (string) ($status ?? ''),
            'url' => '',
            ...$params,
        ]));
    }
}
