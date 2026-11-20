<?php

namespace Tests\Feature\Architecture;

use App\Services\Dalion\ODataClient;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Hard owner rule (CLAUDE.md, working rule 8): towards 1C the app only reads and creates. The OData
 * client therefore has three operations and no way to send DELETE, PATCH or PUT, and it is the only
 * class that builds a request to 1C.
 */
class DalionClientRulesTest extends TestCase
{
    public function test_the_client_exposes_only_read_create_and_post(): void
    {
        $methods = array_map(
            fn (ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(ODataClient::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($methods);

        $this->assertSame(['__construct', 'create', 'get', 'post'], $methods);
    }

    public function test_the_client_cannot_be_extended_into_a_wider_one_by_protected_methods(): void
    {
        $this->assertSame([], (new ReflectionClass(ODataClient::class))->getMethods(ReflectionMethod::IS_PROTECTED), 'Helpers are private, so a subclass cannot reuse the transport for other HTTP methods.');
    }

    public function test_the_client_source_has_no_call_that_changes_or_deletes(): void
    {
        $source = File::get((new ReflectionClass(ODataClient::class))->getFileName());

        foreach (['->delete(', '->patch(', '->put(', '->send(', '->request(', '->head(', '->pool(', '->async(', 'withMethod', 'CURLOPT', 'GuzzleHttp'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $source, "ODataClient must not contain [{$forbidden}].");
        }

        preg_match_all('/\$request->(?:\w+\([^)]*\)->)*(\w+)\(\$url/', $source, $calls);
        $verbs = array_values(array_unique($calls[1]));
        sort($verbs);
        $this->assertSame(['get', 'post'], $verbs, 'Only GET and POST requests are sent to 1C.');
    }

    public function test_only_an_invoice_and_a_customer_may_be_created_and_only_an_invoice_posted(): void
    {
        $this->assertSame(['Document_Счет', 'Catalog_Контрагенты'], ODataClient::CREATABLE);
        $this->assertSame(['Document_Счет'], ODataClient::POSTABLE);
    }

    public function test_nothing_in_the_application_sets_a_deletion_mark_in_1c(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            // Reading the mark (to skip deleted rows) is fine; writing it into a payload never is.
            if (preg_match('/[\'"]DeletionMark[\'"]\s*=>\s*(true|1)\b/i', $file->getContents()) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_odata_addresses_are_built_only_in_the_dalion_service(): void
    {
        $offenders = [];
        $dalion = 'Services'.DIRECTORY_SEPARATOR.'Dalion'.DIRECTORY_SEPARATOR;

        foreach (File::allFiles(app_path()) as $file) {
            if (str_starts_with($file->getRelativePathname(), $dalion)) {
                continue;
            }

            if (preg_match('/\$format=json|\$filter=|\$select=|standard\.odata\//', $file->getContents()) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'Queries to 1C are written in App\Services\Dalion\DalionGateway only.');
    }
}
