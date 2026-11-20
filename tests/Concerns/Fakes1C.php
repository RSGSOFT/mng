<?php

namespace Tests\Concerns;

use App\Services\Dalion\DalionConnection;
use App\Services\Dalion\DalionSettings;
use App\Services\Dalion\ObjectNames;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Fake answers of 1C OData (DALION), shaped like the real ones: the root document
 * {"odata.metadata": …, "value": [{"name": …, "url": …}]}, lists as {"value": [...]}, errors as
 * {"odata.error": {"code": …, "message": {"lang": "ru", "value": …}}}. No test ever reaches a real
 * 1C: each helper replaces every earlier fake, and anything not faked fails the test.
 */
trait Fakes1C
{
    protected string $oneCUrl = 'http://1c.test/demo/odata/standard.odata';

    /** A Cyrillic login on purpose: 1C logins often are. */
    protected string $oneCLogin = 'Обмен';

    protected string $oneCPassword = 'S3cret-пароль';

    protected string $retailCategory = 'a1b2c3d4-0000-0000-0000-000000000001';

    protected string $purchaseCategory = 'a1b2c3d4-0000-0000-0000-000000000002';

    protected string $showroom = 'b1b2c3d4-0000-0000-0000-000000000001';

    protected string $mainFirm = 'c1b2c3d4-0000-0000-0000-000000000001';

    protected string $sum = 'd1b2c3d4-0000-0000-0000-000000000001';

    protected function oneCConnection(): DalionConnection
    {
        return DalionConnection::fromCredentials($this->oneCUrl, $this->oneCLogin, $this->oneCPassword);
    }

    /** Save the connection as the administrator would on Settings > 1C connection. */
    protected function configure1C(): void
    {
        app(DalionSettings::class)->saveConnection($this->oneCUrl, $this->oneCLogin, $this->oneCPassword);
    }

    /** Also choose the company-wide references, so the settings are complete. */
    protected function complete1C(): void
    {
        $this->configure1C();
        app(DalionSettings::class)->saveReferences([
            'price_category_sell' => ['id' => $this->retailCategory, 'name' => 'Розничная'],
            'warehouse_main' => ['id' => $this->showroom, 'name' => 'Торговый зал'],
            'firm' => ['id' => $this->mainFirm, 'name' => 'Основная фирма'],
            'currency' => ['id' => $this->sum, 'name' => 'SUM'],
        ]);
    }

    /**
     * A healthy 1C: the root lists the published objects, the setting catalogues answer with rows,
     * any other published object answers with an empty list, an unpublished one with 404, and a
     * create or Post() answers 201 with an empty body.
     *
     * @param  list<string>|null  $published  entity names; null = the 11 required objects
     * @param  array<string, list<array<string, mixed>>>  $catalogues  entity => rows, replacing the defaults
     */
    protected function fake1C(?array $published = null, array $catalogues = []): void
    {
        $published ??= ObjectNames::REQUIRED;
        $catalogues = [...$this->oneCCatalogues(), ...$catalogues];

        $this->fake1CWith(function (Request $request) use ($published, $catalogues): PromiseInterface {
            $path = $this->oneCPath($request);
            $entity = ObjectNames::entityOf($path);

            return match (true) {
                $request->method() !== 'GET' => Http::response('', 201),
                $path === '' => Http::response($this->oneCRoot($published)),
                ! in_array($entity, $published, true) => $this->oneCError(404, 'Объект не опубликован через стандартный интерфейс OData'),
                default => Http::response(['odata.metadata' => $this->oneCUrl.'/$metadata#'.$entity, 'value' => $catalogues[$entity] ?? []]),
            };
        });
    }

    /** 1C does not know this login or password. */
    protected function fake1CWrongPassword(): void
    {
        $this->fake1CWith(fn (): PromiseInterface => Http::response('', 401, ['WWW-Authenticate' => 'Basic realm="1C"']));
    }

    /** The 1C user has no rights to the object. */
    protected function fake1CNoRights(): void
    {
        $this->fake1CWith(fn (): PromiseInterface => $this->oneCError(403, 'Недостаточно прав доступа'));
    }

    /** The object is not in the OData composition. */
    protected function fake1CNotPublished(): void
    {
        $this->fake1CWith(fn (): PromiseInterface => $this->oneCError(404, 'Объект не опубликован через стандартный интерфейс OData'));
    }

    /** Some web server answers at the address, but it is not 1C OData. */
    protected function fake1CNotOData(): void
    {
        $this->fake1CWith(fn (): PromiseInterface => Http::response('<!DOCTYPE html><html><body><h1>IIS Windows Server</h1></body></html>', 200, ['Content-Type' => 'text/html']));
    }

    /** Connection refused, timeout or DNS failure. */
    protected function fake1CUnreachable(): void
    {
        $this->fake1CWith(fn (Request $request): PromiseInterface => Http::failedConnection('cURL error 7: Failed to connect to 1c.test port 80')($request));
    }

    /** 1C refuses this form of the query (the next fallback form should be tried). */
    protected function fake1CExtraSegments(): void
    {
        $this->fake1CWith(fn (): PromiseInterface => $this->oneCError(400, 'Неверный запрос: лишние сегменты'));
    }

    /** 1C fails in some other way. */
    protected function fake1CBroken(int $status = 500): void
    {
        $this->fake1CWith(fn (): PromiseInterface => $this->oneCError($status, 'Внутренняя ошибка'));
    }

    /** A create or Post() succeeds with an empty body, as 1C answers. */
    protected function fake1CCreated(int $status = 201): void
    {
        $this->fake1CWith(fn (): PromiseInterface => Http::response('', $status));
    }

    /**
     * Replace every earlier fake with one responder for all requests.
     *
     * @param  Closure(Request): mixed  $responder
     */
    protected function fake1CWith(Closure $responder): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responder);
    }

    /** The request path after the OData address, decoded: "Catalog_Склады", "" for the root. */
    protected function oneCPath(Request $request): string
    {
        $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

        return trim(substr($path, strlen((string) parse_url($this->oneCUrl, PHP_URL_PATH))), '/');
    }

    /**
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    protected function oneCRoot(array $names): array
    {
        return [
            'odata.metadata' => $this->oneCUrl.'/$metadata',
            'value' => array_map(fn (string $name): array => ['name' => $name, 'url' => $name], $names),
        ];
    }

    protected function oneCError(int $status, string $message): PromiseInterface
    {
        return Http::response(['odata.error' => ['code' => (string) $status, 'message' => ['lang' => 'ru', 'value' => $message]]], $status);
    }

    /**
     * Setting catalogues like the demo base, each with a folder or a deleted row that must be skipped.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected function oneCCatalogues(): array
    {
        return [
            'Catalog_КатегорииЦен' => [
                ['Ref_Key' => strtoupper($this->retailCategory), 'Description' => 'Розничная', 'IsFolder' => false, 'DeletionMark' => false],
                ['Ref_Key' => $this->purchaseCategory, 'Description' => 'Закупочная', 'IsFolder' => false, 'DeletionMark' => false],
                ['Ref_Key' => 'a1b2c3d4-0000-0000-0000-00000000000f', 'Description' => 'Архив цен', 'IsFolder' => true, 'DeletionMark' => false],
            ],
            'Catalog_Склады' => [
                ['Ref_Key' => $this->showroom, 'Description' => 'Торговый зал', 'IsFolder' => false, 'DeletionMark' => false],
                ['Ref_Key' => 'b1b2c3d4-0000-0000-0000-000000000002', 'Description' => 'ICETEC', 'IsFolder' => false, 'DeletionMark' => false],
                ['Ref_Key' => 'b1b2c3d4-0000-0000-0000-000000000003', 'Description' => 'Старый склад', 'IsFolder' => false, 'DeletionMark' => true],
            ],
            'Catalog_Фирмы' => [
                ['Ref_Key' => $this->mainFirm, 'Description' => 'Основная фирма', 'DeletionMark' => false],
                ['Ref_Key' => 'c1b2c3d4-0000-0000-0000-000000000002', 'Description' => 'ICETEC', 'DeletionMark' => false],
            ],
            'Catalog_Валюты' => [
                ['Ref_Key' => 'd1b2c3d4-0000-0000-0000-000000000002', 'Code' => '840', 'Description' => 'USD', 'DeletionMark' => false],
                ['Ref_Key' => $this->sum, 'Code' => '860', 'Description' => 'SUM', 'DeletionMark' => false],
                ['Ref_Key' => 'd1b2c3d4-0000-0000-0000-000000000003', 'Code' => '978', 'Description' => 'EUR', 'DeletionMark' => true],
            ],
        ];
    }
}
