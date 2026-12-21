<?php

namespace Tests\Feature\Hikvision;

use App\Services\Hikvision\HikvisionClient;
use App\Services\Hikvision\HikvisionConnection;
use App\Services\Hikvision\HikvisionException;
use App\Services\Hikvision\HikvisionGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesHikvision;
use Tests\TestCase;

/**
 * The attendance terminal client and its connectivity check: what is asked, how the answer is
 * read, and how each refusal of the device is told to the person.
 */
class HikvisionGatewayTest extends TestCase
{
    use FakesHikvision, RefreshDatabase;

    private function gateway(): HikvisionGateway
    {
        return app(HikvisionGateway::class);
    }

    public function test_status_reads_the_device_details_and_its_clock(): void
    {
        $this->travelTo('2026-11-25 16:00:00');
        $this->configureDevice();
        $this->fakeDevice('2026-11-25T16:00:30+00:00');

        $status = $this->gateway()->status();

        $this->assertSame('DS-K1T343EWX', $status->model);
        $this->assertSame('Access Controller', $status->name);
        $this->assertSame('DS-K1T343EWX20260212V044800ENGT0000001', $status->serialNumber);
        $this->assertSame('V4.48.0 build 260212', $status->firmware);
        $this->assertTrue($status->isAttendanceTerminal());
        $this->assertSame(30, $status->clockDriftSeconds);
        $this->assertFalse($status->clockIsOff());
        $this->assertFalse($status->clockIsManual());

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $this->deviceAddress.'/ISAPI/System/deviceInfo');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $this->deviceAddress.'/ISAPI/System/time');
    }

    public function test_a_clock_that_differs_from_the_server_or_is_set_by_hand_is_reported(): void
    {
        $this->travelTo('2026-11-25 16:00:00');
        $this->configureDevice();
        $this->fakeDevice('2026-11-25T16:10:00+00:00', 'manual');

        $status = $this->gateway()->status();

        $this->assertSame(600, $status->clockDriftSeconds);
        $this->assertTrue($status->clockIsOff());
        $this->assertTrue($status->clockIsManual());
    }

    public function test_the_device_clock_is_compared_in_its_own_time_zone(): void
    {
        $this->travelTo('2026-11-25 11:00:00');
        $this->configureDevice();
        $this->fakeDevice('2026-11-25T16:00:00+05:00');

        $this->assertSame(0, $this->gateway()->status()->clockDriftSeconds);
    }

    public function test_another_hikvision_device_is_not_an_attendance_terminal(): void
    {
        $this->configureDevice();
        $this->fakeDevice(deviceType: 'IPCamera', model: 'DS-2CD2143G2');

        $status = $this->gateway()->status();

        $this->assertFalse($status->isAttendanceTerminal());
        $this->assertSame('DS-2CD2143G2', $status->model);
    }

    public function test_the_check_succeeds_when_only_the_clock_cannot_be_read(): void
    {
        $this->configureDevice();
        Http::fake([
            '*/ISAPI/System/deviceInfo' => Http::response($this->deviceInfoXml(), 200),
            '*' => Http::response('', 500),
        ]);

        $status = $this->gateway()->status();

        $this->assertSame('DS-K1T343EWX', $status->model);
        $this->assertNull($status->deviceTime);
        $this->assertNull($status->clockDriftSeconds);
        $this->assertFalse($status->clockIsOff());
    }

    public function test_a_given_connection_wins_over_the_saved_one(): void
    {
        $this->configureDevice();
        $this->fakeDevice();

        $this->gateway()->status(new HikvisionConnection('https://10.0.0.7', 'admin', 'other'));

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://10.0.0.7/ISAPI/'));
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), $this->deviceAddress));
    }

    public function test_nothing_is_sent_before_the_connection_is_saved(): void
    {
        Http::fake();

        try {
            $this->gateway()->status();
            $this->fail('An unconfigured connection must be refused.');
        } catch (HikvisionException $exception) {
            $this->assertSame('not_configured', $exception->key);
            $this->assertSame(__('hikvision.errors.not_configured'), $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{int, string, array<string, string>, string}>
     */
    public static function refusals(): array
    {
        return [
            'wrong password' => [401, '', [], 'unauthorized'],
            'no rights' => [403, '', [], 'forbidden'],
            'plain http is redirected to https' => [301, '', ['Location' => 'https://192.168.50.9:443'], 'use_https'],
            'no such path' => [404, '', [], 'not_hikvision'],
            'device error' => [503, '', [], 'failed'],
            'a web page, not a device' => [200, '<!doctype html><html><body>router</body></html>', [], 'not_hikvision'],
            'an empty answer' => [200, '', [], 'not_hikvision'],
            'another xml document' => [200, '<?xml version="1.0"?><ResponseStatus><statusCode>4</statusCode></ResponseStatus>', [], 'not_hikvision'],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('refusals')]
    public function test_each_refusal_says_what_to_do(int $status, string $body, array $headers, string $key): void
    {
        $this->configureDevice();
        $this->fakeDeviceAnswer($body, $status, $headers);

        try {
            $this->gateway()->status();
            $this->fail('The refusal must be reported.');
        } catch (HikvisionException $exception) {
            $this->assertSame($key, $exception->key);
            $this->assertSame(__('hikvision.errors.'.$key, ['address' => $this->deviceAddress, 'status' => (string) $status]), $exception->getMessage());
            $this->assertStringNotContainsString($this->devicePassword, $exception->getMessage());
        }
    }

    public function test_a_device_that_does_not_answer_is_unreachable(): void
    {
        $this->configureDevice();
        $this->fakeDeviceConnectionFailure();

        try {
            $this->gateway()->status();
            $this->fail('No answer must be reported.');
        } catch (HikvisionException $exception) {
            $this->assertSame('unreachable', $exception->key);
            $this->assertStringContainsString($this->deviceAddress, $exception->getMessage());
        }
    }

    public function test_a_refused_certificate_is_told_apart_from_no_answer(): void
    {
        $this->configureDevice();
        $this->fakeDeviceConnectionFailure('cURL error 60: SSL certificate problem: self-signed certificate');

        try {
            $this->gateway()->status();
            $this->fail('A refused certificate must be reported.');
        } catch (HikvisionException $exception) {
            $this->assertSame('certificate', $exception->key);
        }
    }

    public function test_the_device_own_certificate_is_accepted_only_when_allowed(): void
    {
        $allowed = (new HikvisionConnection('https://a.test', 'admin', 'secret', acceptOwnCertificate: true))->authorize(Http::withoutRedirecting())->getOptions();
        $strict = (new HikvisionConnection('https://a.test', 'admin', 'secret', acceptOwnCertificate: false))->authorize(Http::withoutRedirecting())->getOptions();

        $this->assertFalse($allowed['verify']);
        $this->assertNotFalse($strict['verify'] ?? true);
    }

    public function test_the_login_is_sent_as_http_digest(): void
    {
        $options = (new HikvisionConnection('https://a.test', 'admin', 'secret'))->authorize(Http::withoutRedirecting())->getOptions();

        $this->assertSame(['admin', 'secret', 'digest'], $options['auth']);
    }

    public function test_an_address_typed_without_a_scheme_is_https(): void
    {
        $this->assertSame('https://192.168.1.135', HikvisionConnection::normalizeAddress(' 192.168.1.135/ '));
        $this->assertSame('https://192.168.1.135:8443', HikvisionConnection::normalizeAddress('192.168.1.135:8443'));
        $this->assertSame('http://192.168.1.135', HikvisionConnection::normalizeAddress('http://192.168.1.135'));
        $this->assertSame('', HikvisionConnection::normalizeAddress('  '));
    }

    public function test_the_client_only_reads_isapi_paths(): void
    {
        $this->configureDevice();
        Http::fake();

        foreach (['/doc/index.html', 'ISAPI/System/deviceInfo', '/ISAPI/../etc', '/ISAPI/System/time?x=1', 'https://evil.test/ISAPI/System/time'] as $path) {
            try {
                app(HikvisionClient::class)->get($path);
                $this->fail('The path '.$path.' must be refused.');
            } catch (InvalidArgumentException) {
                // refused before anything is sent
            }
        }

        Http::assertNothingSent();
    }

    public function test_the_client_has_no_way_to_change_the_device(): void
    {
        $source = (string) file_get_contents(app_path('Services/Hikvision/HikvisionClient.php'));
        $methods = array_map(fn (\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass(HikvisionClient::class))->getMethods(\ReflectionMethod::IS_PUBLIC));

        $this->assertSame(['__construct', 'get'], $methods);
        $this->assertDoesNotMatchRegularExpression('/->\s*(post|put|patch|delete|send)\s*\(/i', $source);
    }

    public function test_requests_are_logged_without_the_password(): void
    {
        $this->configureDevice();
        $this->fakeDevice();
        Log::shouldReceive('channel')->with('hikvision')->andReturnSelf();
        Log::shouldReceive('info')->twice()->withArgs(function (string $message, array $context): bool {
            return $message === 'hikvision.request'
                && array_keys($context) === ['method', 'path', 'status', 'ms']
                && ! str_contains(json_encode($context), $this->devicePassword);
        });

        $this->gateway()->status();
    }

    public function test_the_connection_hides_its_password_from_dumps(): void
    {
        $dump = print_r((new HikvisionConnection('https://a.test', 'admin', 'top-secret'))->__debugInfo(), true);

        $this->assertStringNotContainsString('top-secret', $dump);
        $this->assertStringContainsString('https://a.test', $dump);
    }
}
