<?php

namespace App\Services\Dalion;

/**
 * The queries the app sends to 1C. Every OData address is built here and sent through ODataClient;
 * no controller, component or job writes one by hand (CLAUDE.md, working rule 3). Field and object
 * names are only those verified in docs/1c-data-map.md.
 */
class DalionGateway
{
    public function __construct(private readonly ODataClient $client, private readonly DalionSettings $settings) {}

    /**
     * Connectivity check: asks the root document with the short timeout. Success is HTTP 200 with
     * JSON holding a `value` list.
     *
     * @throws DalionException
     */
    public function ping(?DalionConnection $connection = null): PingResult
    {
        $published = $this->root($connection, (int) config('dalion.check_timeout', 8));

        return new PingResult(count($published), array_values(array_diff(ObjectNames::REQUIRED, $published)));
    }

    /**
     * Names of every object in the OData composition of the base.
     *
     * @return list<string>
     *
     * @throws DalionException
     */
    public function publishedObjects(?DalionConnection $connection = null): array
    {
        return $this->root($connection);
    }

    /**
     * Which of the objects the app needs are not published.
     *
     * @return list<string> OData entity names
     *
     * @throws DalionException
     */
    public function missingObjects(?DalionConnection $connection = null): array
    {
        return array_values(array_diff(ObjectNames::REQUIRED, $this->root($connection)));
    }

    /**
     * @return list<array{id: string, name: string}>
     *
     * @throws DalionException
     */
    public function priceCategories(?DalionConnection $connection = null): array
    {
        return $this->settingList('Catalog_КатегорииЦен', ['Ref_Key', 'Description', 'IsFolder', 'DeletionMark'], $connection);
    }

    /**
     * @return list<array{id: string, name: string}>
     *
     * @throws DalionException
     */
    public function warehouses(?DalionConnection $connection = null): array
    {
        return $this->settingList('Catalog_Склады', ['Ref_Key', 'Description', 'IsFolder', 'DeletionMark'], $connection);
    }

    /**
     * Firms are a flat list in 1C (no folders).
     *
     * @return list<array{id: string, name: string}>
     *
     * @throws DalionException
     */
    public function firms(?DalionConnection $connection = null): array
    {
        return $this->settingList('Catalog_Фирмы', ['Ref_Key', 'Description', 'DeletionMark'], $connection);
    }

    /**
     * Currencies are a flat list in 1C (no folders) and carry the numeric code (860 for SUM).
     *
     * @return list<array{id: string, name: string, code: string}>
     *
     * @throws DalionException
     */
    public function currencies(?DalionConnection $connection = null): array
    {
        return $this->settingList('Catalog_Валюты', ['Ref_Key', 'Code', 'Description', 'DeletionMark'], $connection);
    }

    /**
     * @return list<string>
     */
    private function root(?DalionConnection $connection, ?int $timeout = null): array
    {
        $connection ??= $this->settings->connection();
        $document = $this->client->get('', [], $connection, $timeout);

        if (! is_array($document['value'] ?? null)) {
            throw new DalionException('not_odata', 200, '', ['url' => (string) $connection?->url]);
        }

        $names = [];

        foreach ($document['value'] as $object) {
            if (is_array($object) && is_string($object['name'] ?? null)) {
                $names[] = $object['name'];
            }
        }

        return $names;
    }

    /**
     * A whole small catalogue as a pick list: folders and rows marked for deletion are skipped,
     * the rest is sorted by name.
     *
     * @param  list<string>  $select
     * @return list<array{id: string, name: string, code?: string}>
     */
    private function settingList(string $entity, array $select, ?DalionConnection $connection): array
    {
        $document = $this->client->get($entity, ['$select' => $select], $connection);
        $rows = [];

        foreach ((array) ($document['value'] ?? []) as $row) {
            if (! is_array($row) || ! is_string($row['Ref_Key'] ?? null) || ($row['IsFolder'] ?? false) === true || ($row['DeletionMark'] ?? false) === true) {
                continue;
            }

            $item = ['id' => mb_strtolower($row['Ref_Key']), 'name' => trim((string) ($row['Description'] ?? ''))];

            if (in_array('Code', $select, true)) {
                $item['code'] = trim((string) ($row['Code'] ?? ''));
            }

            $rows[] = $item;
        }

        usort($rows, fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['id']] <=> [mb_strtolower($b['name']), $b['id']]);

        return $rows;
    }
}
