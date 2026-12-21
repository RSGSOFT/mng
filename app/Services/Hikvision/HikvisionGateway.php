<?php

namespace App\Services\Hikvision;

use Carbon\CarbonImmutable;
use SimpleXMLElement;
use Throwable;

/**
 * The requests the app sends to the attendance terminal. Every ISAPI path is written here and sent
 * through HikvisionClient. Paths and field names are only those read from the real device; nothing
 * is guessed (CLAUDE.md: get the real answer first).
 */
class HikvisionGateway
{
    public function __construct(private readonly HikvisionClient $client, private readonly HikvisionSettings $settings) {}

    /**
     * Connectivity check: who the device is and what its clock shows. The clock is a second
     * request; if only that one fails, the device details are still returned.
     *
     * @throws HikvisionException
     */
    public function status(?HikvisionConnection $connection = null): DeviceStatus
    {
        $connection ??= $this->settings->connection() ?? throw new HikvisionException('not_configured');
        $info = $this->xml($this->client->get('/ISAPI/System/deviceInfo', $connection), 'DeviceInfo', $connection);

        $deviceTime = null;
        $timeMode = null;

        try {
            $time = $this->xml($this->client->get('/ISAPI/System/time', $connection), 'Time', $connection);
            $deviceTime = CarbonImmutable::parse(trim((string) $time->localTime));
            $timeMode = trim((string) $time->timeMode) ?: null;
        } catch (Throwable) {
            // The clock is extra information; the check itself has already succeeded.
        }

        return new DeviceStatus(
            name: trim((string) $info->deviceName),
            model: trim((string) $info->model),
            serialNumber: trim((string) $info->serialNumber),
            firmware: trim(trim((string) $info->firmwareVersion).' '.trim((string) $info->firmwareReleasedDate)),
            deviceType: trim((string) $info->deviceType),
            deviceTime: $deviceTime,
            timeMode: $timeMode,
            clockDriftSeconds: $deviceTime === null ? null : (int) abs(CarbonImmutable::now()->diffInSeconds($deviceTime)),
        );
    }

    /**
     * Parse an ISAPI XML answer and make sure it is the expected document.
     *
     * @throws HikvisionException
     */
    private function xml(string $body, string $root, HikvisionConnection $connection): SimpleXMLElement
    {
        $body = trim(preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? '');
        $document = $body === '' ? false : @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($document === false || $document->getName() !== $root) {
            throw new HikvisionException('not_hikvision', null, ['address' => $connection->address]);
        }

        return $document;
    }
}
