<?php

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Spec 02 rev. 3 AC-I.47c: 1C is on a private network and is never called by the CRM, so no HTTP
 * client may exist in app/ (no Http facade, Guzzle, cURL or URL stream reads). The single allowed
 * exception is the Telegram Bot API client (Spec 03 4.6), which may only target api.telegram.org.
 * The Claude API client of the Telegram assistant is the second exception: only it may use the
 * Anthropic SDK, and it may only target api.anthropic.com.
 * Third exception (rsg-mng, task 15): App\Services\Dalion\ODataClient is the only door to 1C over
 * OData. It holds no address of its own (the address comes from settings) and nothing else in app/
 * may use an HTTP client to reach 1C. What that client may send is guarded by DalionClientRulesTest.
 * Fourth exception (rsg-mng, task 24): App\Services\Hikvision\HikvisionClient is the only door to
 * the attendance terminal on the local network; its address also comes from settings, and it only reads.
 */
class NoOutboundHttpTest extends TestCase
{
    public function test_application_code_contains_no_http_client(): void
    {
        $patterns = [
            '/\bIlluminate\\\\Support\\\\Facades\\\\Http\b/',
            '/\bHttp::/',
            '/\bGuzzleHttp\\\\/',
            '/\bcurl_(init|exec)\s*\(/',
            '/\b(file_get_contents|fopen)\s*\(\s*[\'"]https?:/',
            '/\bOneCClient\b/',
        ];
        $offenders = [];
        $telegram = 'Services'.DIRECTORY_SEPARATOR.'Telegram'.DIRECTORY_SEPARATOR.'TelegramClient.php';
        $claude = 'Services'.DIRECTORY_SEPARATOR.'Assistant'.DIRECTORY_SEPARATOR.'ClaudeClient.php';
        $dalion = 'Services'.DIRECTORY_SEPARATOR.'Dalion'.DIRECTORY_SEPARATOR.'ODataClient.php';
        $hikvision = 'Services'.DIRECTORY_SEPARATOR.'Hikvision'.DIRECTORY_SEPARATOR.'HikvisionClient.php';

        foreach (File::allFiles(app_path()) as $file) {
            $contents = $file->getContents();

            if ($file->getRelativePathname() === $telegram) {
                preg_match_all('#https?://[a-z0-9.-]+#i', $contents, $hosts);
                $this->assertSame(['https://api.telegram.org'], array_values(array_unique($hosts[0])), 'The Telegram client may only call api.telegram.org.');
                $this->assertDoesNotMatchRegularExpression('/OneC|1c/i', $contents);

                continue;
            }

            // Second exception (approved 2026-11-15): the Claude API client of the Telegram assistant, through the Anthropic SDK.
            if ($file->getRelativePathname() === $claude) {
                preg_match_all('#https?://[a-z0-9.-]+#i', $contents, $hosts);
                $this->assertSame([], array_values(array_diff(array_unique($hosts[0]), ['https://api.anthropic.com'])), 'The Claude client may only call api.anthropic.com.');
                $this->assertDoesNotMatchRegularExpression('/OneC|1c/i', $contents);

                continue;
            }

            // Third exception: the 1C OData client. Its address is a setting, never a literal in the class.
            if ($file->getRelativePathname() === $dalion) {
                $this->assertDoesNotMatchRegularExpression('#https?://#i', $contents, 'The 1C client takes its address from settings only.');
                $this->assertDoesNotMatchRegularExpression('/\bGuzzleHttp\\\\|\bcurl_(init|exec)\s*\(|\bOneCClient\b/', $contents);

                continue;
            }

            // Fourth exception: the attendance terminal client. Its address is a setting, never a
            // literal in the class, and it only reads (HikvisionGatewayTest guards the read-only rule).
            if ($file->getRelativePathname() === $hikvision) {
                $this->assertDoesNotMatchRegularExpression('#https?://#i', $contents, 'The terminal client takes its address from settings only.');
                $this->assertDoesNotMatchRegularExpression('/\bGuzzleHttp\\\\|\bcurl_(init|exec)\s*\(|\bOneCClient\b/', $contents);

                continue;
            }

            if (preg_match('/\bAnthropic\\\\/', $contents) === 1) {
                $offenders[] = $file->getRelativePathname().' uses the Anthropic SDK outside ClaudeClient';
            }

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $contents) === 1) {
                    $offenders[] = $file->getRelativePathname().' matches '.$pattern;
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
