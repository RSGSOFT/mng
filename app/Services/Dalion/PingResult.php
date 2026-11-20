<?php

namespace App\Services\Dalion;

/**
 * Answer of the connectivity check: how many objects 1C publishes over OData and which of the
 * objects the app needs (ObjectNames::REQUIRED) are not among them.
 */
final readonly class PingResult
{
    /**
     * @param  list<string>  $missing  OData entity names
     */
    public function __construct(public int $published, public array $missing) {}

    /**
     * The missing objects as a 1C administrator knows them.
     *
     * @return list<string>
     */
    public function missingNames(): array
    {
        return array_map(ObjectNames::for(...), $this->missing);
    }
}
