<?php

namespace Tests\Concerns;

use App\Services\Hikvision\HikvisionSettings;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A fake attendance terminal. The two XML answers are shaped exactly like the real DS-K1T343EWX
 * (firmware V4.48.0) answers read on 2026-11-25, with the serial number changed.
 */
trait FakesHikvision
{
    protected string $deviceAddress = 'https://192.168.50.9';

    protected string $deviceLogin = 'admin';

    protected string $devicePassword = 'device-secret-9';

    protected function configureDevice(): void
    {
        app(HikvisionSettings::class)->save($this->deviceAddress, $this->deviceLogin, $this->devicePassword, true);
    }

    protected function deviceInfoXml(string $deviceType = 'ACS', string $model = 'DS-K1T343EWX'): string
    {
        return "\xEF\xBB\xBF".<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <DeviceInfo version="2.0" xmlns="http://www.isapi.org/ver20/XMLSchema">
            <deviceName>Access Controller</deviceName>
            <deviceID>255</deviceID>
            <model>{$model}</model>
            <serialNumber>DS-K1T343EWX20260212V044800ENGT0000001</serialNumber>
            <macAddress>00:11:22:33:44:55</macAddress>
            <firmwareVersion>V4.48.0</firmwareVersion>
            <firmwareReleasedDate>build 260212</firmwareReleasedDate>
            <deviceType>{$deviceType}</deviceType>
            <subDeviceType>accessControlTerminal</subDeviceType>
            </DeviceInfo>
            XML;
    }

    protected function deviceTimeXml(string $localTime, string $timeMode = 'NTP'): string
    {
        return "\xEF\xBB\xBF".<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <Time version="2.0" xmlns="http://www.isapi.org/ver20/XMLSchema">
            <timeMode>{$timeMode}</timeMode>
            <localTime>{$localTime}</localTime>
            <timeZone>CST-5:00:00</timeZone>
            </Time>
            XML;
    }

    /** The terminal answers; its clock shows the given time (default: the server's time now). */
    protected function fakeDevice(?string $localTime = null, string $timeMode = 'NTP', string $deviceType = 'ACS', string $model = 'DS-K1T343EWX'): void
    {
        $localTime ??= now()->toIso8601String();

        Http::fake(fn (Request $request): PromiseInterface => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/ISAPI/System/deviceInfo' => Http::response($this->deviceInfoXml($deviceType, $model), 200, ['Content-Type' => 'application/xml']),
            '/ISAPI/System/time' => Http::response($this->deviceTimeXml($localTime, $timeMode), 200, ['Content-Type' => 'application/xml']),
            default => Http::response('', 404),
        });
    }

    /** Every request gets the same answer. */
    protected function fakeDeviceAnswer(string $body, int $status, array $headers = []): void
    {
        Http::fake(fn (): PromiseInterface => Http::response($body, $status, $headers));
    }

    /** Connection refused, timeout, or a refused certificate, by the cURL message. */
    protected function fakeDeviceConnectionFailure(string $message = 'cURL error 7: Failed to connect to 192.168.50.9 port 443'): void
    {
        Http::fake(fn (Request $request): PromiseInterface => Http::failedConnection($message)($request));
    }
}
