<?php

namespace Tests\Feature\Dalion;

use App\Services\Dalion\DalionException;
use App\Services\Dalion\DalionGateway;
use App\Services\Dalion\ObjectNames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Fakes1C;
use Tests\TestCase;

/**
 * The queries of task 15: the connectivity check, the published objects and the four setting lists.
 */
class DalionGatewayTest extends TestCase
{
    use Fakes1C, RefreshDatabase;

    private function gateway(): DalionGateway
    {
        return app(DalionGateway::class);
    }

    public function test_ping_asks_the_root_document_and_counts_the_published_objects(): void
    {
        $this->fake1C([...ObjectNames::REQUIRED, 'Catalog_Банки']);

        $result = $this->gateway()->ping($this->oneCConnection());

        $this->assertSame(12, $result->published);
        $this->assertSame([], $result->missing);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === $this->oneCUrl.'/?$format=json' && $request->method() === 'GET');
    }

    public function test_ping_uses_the_short_check_timeout(): void
    {
        config(['dalion.check_timeout' => 8, 'dalion.timeout' => 15, 'dalion.connect_timeout' => 5]);
        $timeouts = [];
        $this->fake1CWith(function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = [$options['timeout'] ?? null, $options['connect_timeout'] ?? null];

            return Http::response($this->oneCRoot(ObjectNames::REQUIRED));
        });

        $this->gateway()->ping($this->oneCConnection());
        $this->gateway()->publishedObjects($this->oneCConnection());

        $this->assertSame([[8, 5], [15, 5]], $timeouts);
    }

    public function test_ping_reports_the_required_objects_that_are_not_published(): void
    {
        $this->fake1C(array_values(array_diff(ObjectNames::REQUIRED, ['Document_Счет', 'Catalog_Валюты'])));

        $result = $this->gateway()->ping($this->oneCConnection());

        $this->assertSame(9, $result->published);
        $this->assertSame(['Catalog_Валюты', 'Document_Счет'], $result->missing);
        $this->assertSame(['Справочник «Валюты»', 'Документ «Счёт»'], $result->missingNames());
    }

    public function test_published_and_missing_objects_come_from_the_root_document(): void
    {
        $this->fake1C(['Catalog_Номенклатура', 'Catalog_Склады']);

        $this->assertSame(['Catalog_Номенклатура', 'Catalog_Склады'], $this->gateway()->publishedObjects($this->oneCConnection()));
        $this->assertSame(
            array_values(array_diff(ObjectNames::REQUIRED, ['Catalog_Номенклатура', 'Catalog_Склады'])),
            $this->gateway()->missingObjects($this->oneCConnection()),
        );
        $this->assertCount(11, ObjectNames::REQUIRED);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pingFailures(): array
    {
        return [
            'wrong password' => ['fake1CWrongPassword', 'unauthorized'],
            'no rights' => ['fake1CNoRights', 'forbidden'],
            'nothing at the address (404)' => ['fake1CNotPublished', 'not_odata'],
            'a web page instead of OData' => ['fake1CNotOData', 'not_odata'],
            'no answer' => ['fake1CUnreachable', 'unreachable'],
            'server error' => ['fake1CBroken', 'failed'],
        ];
    }

    #[DataProvider('pingFailures')]
    public function test_ping_fails_with_the_matching_error(string $fake, string $key): void
    {
        $this->{$fake}();

        try {
            $this->gateway()->ping($this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame($key, $exception->key);
        }
    }

    public function test_ping_refuses_json_that_is_not_an_odata_root(): void
    {
        $this->fake1CWith(fn () => Http::response(['status' => 'ok']));

        try {
            $this->gateway()->ping($this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('not_odata', $exception->key);
            $this->assertStringContainsString($this->oneCUrl, $exception->getMessage());
        }
    }

    public function test_without_a_saved_connection_the_gateway_says_it_is_not_set_up(): void
    {
        $this->fake1C();

        try {
            $this->gateway()->ping();
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('not_configured', $exception->key);
            Http::assertNothingSent();
        }
    }

    public function test_lists_use_the_saved_service_connection_by_default(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->gateway()->warehouses();

        Http::assertSent(fn (Request $request): bool => $request->header('Authorization')[0] === 'Basic '.base64_encode($this->oneCLogin.':'.$this->oneCPassword)
            && str_starts_with($request->url(), $this->oneCUrl.'/'));
    }

    public function test_price_categories_and_warehouses_skip_folders_and_deleted_rows_and_are_sorted(): void
    {
        $this->fake1C();

        $this->assertSame([
            ['id' => $this->purchaseCategory, 'name' => 'Закупочная'],
            ['id' => $this->retailCategory, 'name' => 'Розничная'],
        ], $this->gateway()->priceCategories($this->oneCConnection()), 'The folder is skipped, the GUID is lowercase, the order is by name.');

        $this->assertSame([
            ['id' => 'b1b2c3d4-0000-0000-0000-000000000002', 'name' => 'ICETEC'],
            ['id' => $this->showroom, 'name' => 'Торговый зал'],
        ], $this->gateway()->warehouses($this->oneCConnection()), 'The row marked for deletion is skipped.');
    }

    public function test_firms_and_currencies_are_flat_lists_and_currencies_carry_the_code(): void
    {
        $this->fake1C();

        $this->assertSame([
            ['id' => 'c1b2c3d4-0000-0000-0000-000000000002', 'name' => 'ICETEC'],
            ['id' => $this->mainFirm, 'name' => 'Основная фирма'],
        ], $this->gateway()->firms($this->oneCConnection()));

        $this->assertSame([
            ['id' => $this->sum, 'name' => 'SUM', 'code' => '860'],
            ['id' => 'd1b2c3d4-0000-0000-0000-000000000002', 'name' => 'USD', 'code' => '840'],
        ], $this->gateway()->currencies($this->oneCConnection()));
    }

    /**
     * Only fields verified for each object (docs/1c-data-map.md): firms and currencies have no IsFolder.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function listQueries(): array
    {
        return [
            'price categories' => ['priceCategories', 'Catalog_КатегорииЦен', 'Ref_Key,Description,IsFolder,DeletionMark'],
            'warehouses' => ['warehouses', 'Catalog_Склады', 'Ref_Key,Description,IsFolder,DeletionMark'],
            'firms' => ['firms', 'Catalog_Фирмы', 'Ref_Key,Description,DeletionMark'],
            'currencies' => ['currencies', 'Catalog_Валюты', 'Ref_Key,Code,Description,DeletionMark'],
        ];
    }

    #[DataProvider('listQueries')]
    public function test_each_list_selects_only_the_fields_that_object_has(string $method, string $entity, string $select): void
    {
        $this->fake1C();

        $this->gateway()->{$method}($this->oneCConnection());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === $this->oneCUrl.'/'.str_replace('%5F', '_', rawurlencode($entity)).'?$select='.$select.'&$format=json');
    }

    public function test_a_list_of_an_unpublished_object_names_it(): void
    {
        $this->fake1C(['Catalog_Склады']);

        try {
            $this->gateway()->firms($this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('not_published', $exception->key);
            $this->assertStringContainsString('Справочник «Фирмы»', $exception->getMessage());
        }
    }
}
