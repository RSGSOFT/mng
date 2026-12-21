<?php

namespace App\Services\Hikvision;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The only door to the attendance terminal (Hikvision ISAPI over HTTPS, HTTP Digest login). No
 * other class in the application may call the device; requests are written in HikvisionGateway.
 *
 * The app only READS from the device. That is why this class has one public operation, get(), and
 * no way to change anything on the terminal (people, faces, the door, the clock). Do not add one
 * without the owner's decision; an architecture test guards this.
 *
 * Each request is logged to the "hikvision" channel with the path, HTTP status and milliseconds
 * only: never the password, the Authorization header or a response body.
 */
class HikvisionClient
{
    public function __construct(private readonly HikvisionSettings $settings) {}

    /**
     * Read from the device.
     *
     * @param  string  $path  an ISAPI path such as "/ISAPI/System/deviceInfo"
     * @param  HikvisionConnection|null  $connection  null = the saved connection
     * @return string the response body as the device sent it
     *
     * @throws HikvisionException
     */
    public function get(string $path, ?HikvisionConnection $connection = null): string
    {
        if (preg_match('/^\/ISAPI\/[A-Za-z0-9\/]+(\?format=json)?$/', $path) !== 1) {
            throw new InvalidArgumentException('The attendance terminal is read by an ISAPI path.');
        }

        $connection ??= $this->settings->connection() ?? throw new HikvisionException('not_configured');
        $started = microtime(true);

        $request = $connection->authorize(Http::withoutRedirecting())
            ->connectTimeout((int) config('hikvision.connect_timeout', 4))
            ->timeout((int) config('hikvision.timeout', 10));

        try {
            $response = $request->get($connection->address.$path);
        } catch (ConnectionException $exception) {
            $this->log('warning', $path, 'no_answer', $started);

            throw new HikvisionException($this->isCertificateProblem($exception) ? 'certificate' : 'unreachable', null, ['address' => $connection->address]);
        }

        $this->log($response->successful() ? 'info' : 'warning', $path, $response->status(), $started);

        if (! $response->successful()) {
            throw $this->refusal($response, $connection);
        }

        return $response->body();
    }

    private function refusal(Response $response, HikvisionConnection $connection): HikvisionException
    {
        $status = $response->status();

        $key = match (true) {
            $status === 401 => 'unauthorized',
            $status === 403 => 'forbidden',
            $response->redirect() => 'use_https',
            $status === 404 => 'not_hikvision',
            default => 'failed',
        };

        return new HikvisionException($key, $status, ['address' => $connection->address]);
    }

    private function isCertificateProblem(ConnectionException $exception): bool
    {
        return preg_match('/cURL error (60|35|51|58|59|77|83)\b|SSL|certificate/i', $exception->getMessage()) === 1;
    }

    private function log(string $level, string $path, int|string $status, float $started): void
    {
        Log::channel('hikvision')->{$level}('hikvision.request', [
            'method' => 'GET',
            'path' => $path,
            'status' => $status,
            'ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
