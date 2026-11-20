<?php

namespace Tests\Feature\Dalion;

use App\Services\Dalion\DalionException;
use App\Services\Dalion\ObjectNames;
use App\Services\Dalion\ODataClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Fakes1C;
use Tests\TestCase;

/**
 * The transport to 1C OData: what is sent (auth, address, $format=json), how every refusal of 1C
 * becomes a message that names the 1C object, the create/post allow-list (CLAUDE.md working rule 8)
 * and what the log may hold.
 */
class ODataClientTest extends TestCase
{
    use Fakes1C;

    private const GUID = '0f3e9a52-1111-4222-8333-444455556666';

    private ?string $logDirectory = null;

    protected function tearDown(): void
    {
        if ($this->logDirectory !== null) {
            Log::channel('dalion')->getLogger()->close();
            Log::forgetChannel('dalion');
            File::deleteDirectory($this->logDirectory);
        }

        parent::tearDown();
    }

    private function client(): ODataClient
    {
        return app(ODataClient::class);
    }

    private function sent(): Request
    {
        $this->assertCount(1, Http::recorded(), 'Exactly one request goes to 1C.');

        return Http::recorded()->first()[0];
    }

    public function test_a_cyrillic_login_is_sent_as_utf8_basic_auth_and_json_is_asked_for(): void
    {
        $this->fake1C();

        $this->client()->get('Catalog_Склады', [], $this->oneCConnection());

        $request = $this->sent();
        $this->assertSame('Basic '.base64_encode('Обмен:S3cret-пароль'), $request->header('Authorization')[0]);
        $this->assertSame("\u{41E}\u{431}\u{43C}\u{435}\u{43D}:S3cret-\u{43F}\u{430}\u{440}\u{43E}\u{43B}\u{44C}", base64_decode(substr($request->header('Authorization')[0], 6)));
        $this->assertSame('application/json', $request->header('Accept')[0]);
        $this->assertSame('GET', $request->method());
    }

    public function test_a_cyrillic_entity_and_a_filter_are_encoded_the_way_1c_reads_them(): void
    {
        $this->fake1C();

        $this->client()->get('Catalog_Склады', ['$select' => ['Ref_Key', 'Description'], '$filter' => 'IsFolder eq false'], $this->oneCConnection());

        $this->assertSame(
            $this->oneCUrl.'/Catalog_'.rawurlencode('Склады').'?$select=Ref_Key,Description&$filter=IsFolder%20eq%20false&$format=json',
            $this->sent()->url(),
        );
    }

    public function test_format_json_is_always_added_and_cannot_be_replaced(): void
    {
        $this->fake1C();

        $this->client()->get('', ['$format' => 'atom'], $this->oneCConnection());

        $this->assertSame($this->oneCUrl.'/?$format=json', $this->sent()->url());
    }

    public function test_the_inner_quotes_of_a_virtual_table_condition_are_not_doubled(): void
    {
        $this->fake1C();
        $path = "InformationRegister_ЦеныНоменклатуры_RecordType/SliceLast(Condition='КатегорияЦен_Key eq guid'".self::GUID."'')";

        $this->client()->get($path, [], $this->oneCConnection());

        $url = $this->sent()->url();
        $this->assertSame(
            $this->oneCUrl.'/InformationRegister_'.rawurlencode('ЦеныНоменклатуры')."_RecordType/SliceLast(Condition='".rawurlencode('КатегорияЦен_Key')."%20eq%20guid'".self::GUID."'')?\$format=json",
            $url,
        );
        $this->assertSame($path, $this->oneCPath($this->sent()), 'Decoded, 1C reads the path exactly as written.');
    }

    public function test_metadata_is_never_requested(): void
    {
        $this->fake1C();

        try {
            $this->client()->get('$metadata', [], $this->oneCConnection());
            $this->fail('The $metadata document must be refused.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, array{string, string, int|null}>
     */
    public static function refusals(): array
    {
        return [
            'wrong password (401)' => ['fake1CWrongPassword', 'unauthorized', 401],
            'no rights (403)' => ['fake1CNoRights', 'forbidden', 403],
            'not published (404)' => ['fake1CNotPublished', 'not_published', 404],
            'extra segments' => ['fake1CExtraSegments', 'unsupported_query', 400],
            'not OData (HTML)' => ['fake1CNotOData', 'not_odata', 200],
            'unreachable' => ['fake1CUnreachable', 'unreachable', null],
            'anything else' => ['fake1CBroken', 'failed', 500],
        ];
    }

    #[DataProvider('refusals')]
    public function test_each_answer_of_1c_becomes_its_own_error(string $fake, string $key, ?int $status): void
    {
        $this->{$fake}();

        try {
            $this->client()->get('Catalog_Склады', [], $this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame($key, $exception->key);
            $this->assertSame($status, $exception->status);
            $this->assertSame('Catalog_Склады', $exception->entity);
            $this->assertNotSame('dalion.errors.'.$key, $exception->getMessage(), 'The message is translated.');
            $this->assertStringNotContainsString($this->oneCPassword, $exception->getMessage());
        }
    }

    public function test_messages_name_the_1c_object_and_say_what_to_do(): void
    {
        app()->setLocale('ru');
        $messages = [];

        foreach (['fake1CNoRights', 'fake1CNotPublished', 'fake1CExtraSegments', 'fake1CBroken', 'fake1CNotOData', 'fake1CUnreachable'] as $fake) {
            $this->{$fake}();

            try {
                $this->client()->get('Catalog_Склады', [], $this->oneCConnection());
            } catch (DalionException $exception) {
                $messages[$exception->key] = $exception->getMessage();
            }
        }

        $this->assertSame('Нет прав на Справочник «Склады». Дайте пользователю права на него в 1С.', $messages['forbidden']);
        $this->assertSame('Объект не опубликован в OData: Справочник «Склады». Добавьте его в состав OData в 1С (НастройкаOData).', $messages['not_published']);
        $this->assertStringContainsString('Справочник «Склады»', $messages['unsupported_query']);
        $this->assertStringContainsString('500', $messages['failed']);
        $this->assertStringContainsString('Справочник «Склады»', $messages['failed']);
        $this->assertStringContainsString($this->oneCUrl, $messages['not_odata']);
        $this->assertStringContainsString($this->oneCUrl, $messages['unreachable']);
    }

    public function test_a_404_at_the_address_itself_means_there_is_no_odata_there(): void
    {
        $this->fake1CNotPublished();

        try {
            $this->client()->get('', [], $this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('not_odata', $exception->key);
            $this->assertStringContainsString($this->oneCUrl, $exception->getMessage());
        }
    }

    public function test_a_not_published_body_is_recognised_whatever_the_status(): void
    {
        $this->fake1CWith(fn () => $this->oneCError(400, 'Объект Catalog_Склады не опубликован'));

        try {
            $this->client()->get('Catalog_Склады', [], $this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('not_published', $exception->key);
        }
    }

    public function test_create_sends_a_post_and_accepts_an_empty_2xx_body(): void
    {
        $this->fake1CCreated();

        $result = $this->client()->create('Document_Счет', ['Ref_Key' => self::GUID, 'Комментарий' => 'RSG'], $this->oneCConnection());

        $this->assertSame([], $result);
        $request = $this->sent();
        $this->assertSame('POST', $request->method());
        $this->assertSame($this->oneCUrl.'/Document_'.rawurlencode('Счет').'?$format=json', $request->url());
        $this->assertSame(['Ref_Key' => self::GUID, 'Комментарий' => 'RSG'], $request->data());
        $this->assertStringContainsString('application/json', $request->header('Content-Type')[0]);
    }

    public function test_create_returns_the_object_when_1c_sends_it_back(): void
    {
        $this->fake1CWith(fn () => Http::response(['Ref_Key' => self::GUID, 'Description' => 'Иван'], 200));

        $this->assertSame(['Ref_Key' => self::GUID, 'Description' => 'Иван'], $this->client()->create('Catalog_Контрагенты', ['Description' => 'Иван'], $this->oneCConnection()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function entitiesTheAppMustNotCreate(): array
    {
        return [
            'an item' => ['Catalog_Номенклатура'],
            'a warehouse' => ['Catalog_Склады'],
            'a shipment document' => ['Document_РасходнаяНакладная'],
            'an existing invoice by key' => ["Document_Счет(guid'".self::GUID."')"],
            'a price record' => ['InformationRegister_ЦеныНоменклатуры'],
        ];
    }

    #[DataProvider('entitiesTheAppMustNotCreate')]
    public function test_create_outside_the_allow_list_throws_without_sending_anything(string $entity): void
    {
        $this->fake1CCreated();

        try {
            $this->client()->create($entity, ['Description' => 'x'], $this->oneCConnection());
            $this->fail('The create must be refused.');
        } catch (DalionException $exception) {
            $this->assertSame('write_not_allowed', $exception->key);
            Http::assertNothingSent();
        }
    }

    public function test_a_payload_that_sets_the_deletion_mark_is_refused_without_sending(): void
    {
        $this->fake1CCreated();

        try {
            $this->client()->create('Catalog_Контрагенты', ['Description' => 'x', 'DeletionMark' => true], $this->oneCConnection());
            $this->fail('The create must be refused.');
        } catch (DalionException $exception) {
            $this->assertSame('write_not_allowed', $exception->key);
            Http::assertNothingSent();
        }
    }

    public function test_post_calls_the_post_action_of_an_invoice(): void
    {
        $this->fake1CCreated(200);

        $this->assertSame([], $this->client()->post('Document_Счет', strtoupper(self::GUID), $this->oneCConnection()));

        $request = $this->sent();
        $this->assertSame('POST', $request->method());
        $this->assertSame($this->oneCUrl.'/Document_'.rawurlencode('Счет')."(guid'".self::GUID."')/Post()?\$format=json", $request->url());
        $this->assertSame('', $request->body());
    }

    public function test_post_outside_the_allow_list_throws_without_sending_anything(): void
    {
        $this->fake1CCreated();

        foreach (['Catalog_Контрагенты', 'Document_ПриходнаяНакладная', 'Document_РасходнаяНакладная'] as $entity) {
            try {
                $this->client()->post($entity, self::GUID, $this->oneCConnection());
                $this->fail('The post must be refused.');
            } catch (DalionException $exception) {
                $this->assertSame('write_not_allowed', $exception->key);
            }
        }

        Http::assertNothingSent();
    }

    public function test_post_refuses_anything_that_is_not_a_guid(): void
    {
        $this->fake1CCreated();

        try {
            $this->client()->post('Document_Счет', "x')/Unpost()?a=('", $this->oneCConnection());
            $this->fail('A GUID is required.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public function test_a_failed_create_reports_the_1c_object(): void
    {
        $this->fake1CNoRights();

        try {
            $this->client()->create('Document_Счет', ['Ref_Key' => self::GUID], $this->oneCConnection());
            $this->fail('A DalionException was expected.');
        } catch (DalionException $exception) {
            $this->assertSame('forbidden', $exception->key);
            $this->assertStringContainsString(ObjectNames::for('Document_Счет'), $exception->getMessage());
        }
    }

    public function test_the_log_holds_method_entity_status_and_time_but_no_secret(): void
    {
        $this->logDirectory = storage_path('framework/testing/dalion-log-'.uniqid());
        config(['logging.channels.dalion.path' => $this->logDirectory.'/dalion.log']);
        Log::forgetChannel('dalion');

        $this->fake1C();
        $this->client()->get('Catalog_Склады', ['$filter' => 'IsFolder eq false'], $this->oneCConnection());
        $this->fake1CCreated();
        $this->client()->create('Document_Счет', ['Комментарий' => 'body-must-not-be-logged'], $this->oneCConnection());
        $this->fake1CWrongPassword();

        try {
            $this->client()->get('', [], $this->oneCConnection());
        } catch (DalionException) {
            // Only the log line matters here.
        }

        $files = File::glob($this->logDirectory.'/dalion-*.log');
        $this->assertCount(1, $files, 'One daily file of the dalion channel.');
        $log = File::get($files[0]);
        $lines = array_values(array_filter(explode("\n", trim($log))));

        $this->assertCount(3, $lines);
        $this->assertStringContainsString('"method":"GET","entity":"Catalog_Склады","status":200,"ms":', $lines[0]);
        $this->assertStringContainsString('"method":"POST","entity":"Document_Счет","status":201,"ms":', $lines[1]);
        $this->assertStringContainsString('"method":"GET","entity":"(root)","status":401,"ms":', $lines[2]);

        foreach ([$this->oneCPassword, base64_encode($this->oneCLogin.':'.$this->oneCPassword), 'Basic ', 'Authorization', 'body-must-not-be-logged', $this->oneCLogin] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_the_dalion_log_is_a_daily_file_kept_for_14_days(): void
    {
        $this->assertSame('daily', config('logging.channels.dalion.driver'));
        $this->assertSame(14, config('logging.channels.dalion.max_files'));
    }
}
