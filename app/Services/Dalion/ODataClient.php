<?php

namespace App\Services\Dalion;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The only door to 1C (DALION: Управление магазином.ПРО, standard OData, JSON, HTTP Basic auth).
 * No other class in the application may call 1C; queries are written in DalionGateway.
 *
 * HARD OWNER RULE (CLAUDE.md, working rule 8): towards 1C the app may only READ and CREATE. It never
 * deletes and never changes existing 1C data. That is why this class has exactly three public
 * operations and nothing else:
 *   - get():    read (HTTP GET);
 *   - create(): create a new object (HTTP POST), only a `Document_Счет` or a `Catalog_Контрагенты`;
 *   - post():   the Post() action, only on a `Document_Счет` the app has just created.
 * There is deliberately no way to issue an HTTP DELETE, PATCH or PUT and no generic "any method"
 * call, and a payload that sets `DeletionMark` is refused. Do not add one: if a task seems to need
 * it, stop and ask the owner. An architecture test guards this.
 *
 * Every request adds $format=json; $metadata is never used. Each request is logged to the "dalion"
 * channel with the method, entity, HTTP status and milliseconds only: never the password, the
 * Authorization header or a request/response body.
 */
class ODataClient
{
    /** The only entities the app may create in 1C. */
    public const CREATABLE = ['Document_Счет', 'Catalog_Контрагенты'];

    /** The only entity the app may post (provesti) in 1C. */
    public const POSTABLE = ['Document_Счет'];

    public function __construct(private readonly DalionSettings $settings) {}

    /**
     * Read from 1C.
     *
     * @param  string  $entityPath  e.g. "Catalog_Склады", "Document_Счет(guid'…')" or
     *                              "AccumulationRegister_ОстаткиНоменклатуры/Balance()"; "" is the root document
     * @param  array<string, string|int|list<string>>  $options  OData options such as '$select', '$filter', '$top'
     * @param  DalionConnection|null  $connection  whose login to use; null = the service connection from settings
     * @param  int|null  $timeout  seconds; null = config('dalion.timeout')
     * @return array<string, mixed> the decoded JSON document
     *
     * @throws DalionException
     */
    public function get(string $entityPath, array $options = [], ?DalionConnection $connection = null, ?int $timeout = null): array
    {
        $connection = $this->connectionOrFail($connection);
        $url = $this->url($connection, $entityPath, $options);
        $entity = ObjectNames::entityOf($entityPath);

        $response = $this->exchange('GET', $entity, $connection, fn (PendingRequest $request): Response => $request->get($url), $timeout);
        $document = $response->json();

        if (! is_array($document)) {
            throw new DalionException('not_odata', $response->status(), $entity, ['url' => $connection->url]);
        }

        return $document;
    }

    /**
     * Create a new object in 1C. Any 2xx answer is success; 1C may answer with an empty body.
     *
     * @param  string  $entity  exactly one of CREATABLE
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> the created object as 1C returned it, or [] for an empty body
     *
     * @throws DalionException
     */
    public function create(string $entity, array $payload, ?DalionConnection $connection = null): array
    {
        if (! in_array($entity, self::CREATABLE, true) || array_key_exists('DeletionMark', $payload)) {
            throw new DalionException('write_not_allowed', null, $entity);
        }

        $connection = $this->connectionOrFail($connection);
        $url = $this->url($connection, $entity, []);

        $response = $this->exchange('POST', $entity, $connection, fn (PendingRequest $request): Response => $request->asJson()->post($url, $payload));

        return $this->writeResult($response, $entity, $connection);
    }

    /**
     * Post (провести) a document the app has just created: the Post() action of 1C OData.
     *
     * @param  string  $entity  exactly one of POSTABLE
     * @return array<string, mixed>
     *
     * @throws DalionException
     */
    public function post(string $entity, string $guid, ?DalionConnection $connection = null): array
    {
        if (! in_array($entity, self::POSTABLE, true)) {
            throw new DalionException('write_not_allowed', null, $entity);
        }

        if (preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $guid) !== 1) {
            throw new InvalidArgumentException('A 1C document is posted by its GUID.');
        }

        $connection = $this->connectionOrFail($connection);
        $url = $this->url($connection, $entity."(guid'".strtolower($guid)."')/Post()", []);

        $response = $this->exchange('POST', $entity, $connection, fn (PendingRequest $request): Response => $request->withBody('', 'application/json')->post($url));

        return $this->writeResult($response, $entity, $connection);
    }

    private function connectionOrFail(?DalionConnection $connection): DalionConnection
    {
        return $connection ?? $this->settings->connection() ?? throw new DalionException('not_configured');
    }

    /**
     * Send one request, log it and turn every refusal of 1C into a DalionException.
     *
     * @param  Closure(PendingRequest): Response  $call
     */
    private function exchange(string $method, string $entity, DalionConnection $connection, Closure $call, ?int $timeout = null): Response
    {
        $started = microtime(true);
        $request = Http::withHeaders(['Authorization' => $connection->authorizationHeader(), 'Accept' => 'application/json'])
            ->withoutRedirecting()
            ->connectTimeout((int) config('dalion.connect_timeout', 5))
            ->timeout($timeout ?? (int) config('dalion.timeout', 15));

        try {
            $response = $call($request);
        } catch (ConnectionException) {
            $this->log('warning', $method, $entity, 'no_answer', $started);

            throw new DalionException('unreachable', null, $entity, ['url' => $connection->url]);
        }

        $this->log($response->successful() ? 'info' : 'warning', $method, $entity, $response->status(), $started);

        if (! $response->successful()) {
            throw $this->refusal($response, $entity, $connection);
        }

        return $response;
    }

    /**
     * The brief's error table: what 1C answered => what the person is told.
     */
    private function refusal(Response $response, string $entity, DalionConnection $connection): DalionException
    {
        $status = $response->status();
        $document = $response->json();
        $text = mb_strtolower(is_array($document) ? (string) json_encode($document, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : $response->body());

        $key = match (true) {
            $status === 401 => 'unauthorized',
            $status === 403 => 'forbidden',
            str_contains($text, 'лишние сегменты') => 'unsupported_query',
            // Nothing at the address itself: not a 1C OData interface at all.
            $status === 404 && $entity === '' => 'not_odata',
            $status === 404, str_contains($text, 'не опубликован') => 'not_published',
            default => 'failed',
        };

        return new DalionException($key, $status, $entity, ['url' => $connection->url]);
    }

    /**
     * @return array<string, mixed>
     */
    private function writeResult(Response $response, string $entity, DalionConnection $connection): array
    {
        if (trim($response->body()) === '') {
            return [];
        }

        $document = $response->json();

        if (! is_array($document)) {
            throw new DalionException('not_odata', $response->status(), $entity, ['url' => $connection->url]);
        }

        return $document;
    }

    /**
     * Build the request address. Cyrillic names and spaces are percent-encoded as UTF-8; the
     * characters OData itself uses ($ ' ( ) , = :) stay as they are, so the inner quotes of
     * SliceLast(Condition='… eq guid'<KEY>'') reach 1C exactly as written (not doubled).
     *
     * @param  array<string, string|int|list<string>>  $options
     */
    private function url(DalionConnection $connection, string $entityPath, array $options): string
    {
        if (str_contains(mb_strtolower($entityPath), '$metadata')) {
            throw new InvalidArgumentException('$metadata is never requested from 1C.');
        }

        $path = implode('/', array_map($this->encode(...), explode('/', trim($entityPath, '/'))));
        $query = [];

        foreach ([...$options, '$format' => 'json'] as $name => $value) {
            $query[] = $this->encode((string) $name).'='.$this->encode(is_array($value) ? implode(',', $value) : (string) $value);
        }

        return $connection->url.'/'.$path.'?'.implode('&', $query);
    }

    private function encode(string $value): string
    {
        return strtr(rawurlencode($value), ['%24' => '$', '%27' => "'", '%28' => '(', '%29' => ')', '%2C' => ',', '%3D' => '=', '%3A' => ':']);
    }

    private function log(string $level, string $method, string $entity, int|string $status, float $started): void
    {
        Log::channel('dalion')->{$level}('dalion.request', [
            'method' => $method,
            'entity' => $entity === '' ? '(root)' : $entity,
            'status' => $status,
            'ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
