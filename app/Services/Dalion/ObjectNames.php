<?php

namespace App\Services\Dalion;

/**
 * OData entity name => the name the object has in 1C, as a 1C administrator sees it. Used in error
 * messages ("publish it", "give rights to it"). The names are 1C's own (Russian) in every UI
 * language. Entities come from the brief's table and docs/1c-data-map.md.
 */
final class ObjectNames
{
    /** The objects that must be in the OData composition (НастройкаOData) for the app to work. */
    public const REQUIRED = [
        'Catalog_Номенклатура',
        'Catalog_ЕдиницыИзмерения',
        'InformationRegister_Штрихкоды',
        'InformationRegister_ЦеныНоменклатуры',
        'AccumulationRegister_ОстаткиНоменклатуры',
        'Catalog_Контрагенты',
        'Catalog_Склады',
        'Catalog_Фирмы',
        'Catalog_КатегорииЦен',
        'Catalog_Валюты',
        'Document_Счет',
    ];

    private const NAMES = [
        'Catalog_Номенклатура' => 'Справочник «Номенклатура»',
        'Catalog_ЕдиницыИзмерения' => 'Справочник «Единицы измерения»',
        'InformationRegister_Штрихкоды' => 'Регистр сведений «Штрихкоды»',
        'InformationRegister_ЦеныНоменклатуры' => 'Регистр сведений «Цены номенклатуры»',
        'AccumulationRegister_ОстаткиНоменклатуры' => 'Регистр накопления «Остатки номенклатуры»',
        'Catalog_Контрагенты' => 'Справочник «Контрагенты»',
        'Catalog_Склады' => 'Справочник «Склады»',
        'Catalog_Фирмы' => 'Справочник «Фирмы»',
        'Catalog_КатегорииЦен' => 'Справочник «Категории цен»',
        'Catalog_Валюты' => 'Справочник «Валюты»',
        'Document_Счет' => 'Документ «Счёт»',
        'Catalog_ДоговорыКонтрагентов' => 'Справочник «Договоры контрагентов»',
        'Document_ПриходнаяНакладная' => 'Документ «Приходная накладная»',
        'Document_РасходнаяНакладная' => 'Документ «Расходная накладная»',
        'Document_ПриходныйКассовыйОрдер' => 'Документ «Приходный кассовый ордер»',
        'Document_ПлатежноеПоручение' => 'Документ «Платёжное поручение»',
        'Catalog_Тасниф' => 'Справочник «Тасниф»',
        'Catalog_ТаснифУБ' => 'Справочник «ТаснифУБ»',
        'AccumulationRegister_РезервыНоменклатуры' => 'Регистр накопления «Резервы номенклатуры»',
    ];

    private const KINDS = [
        'Catalog' => 'Справочник',
        'Document' => 'Документ',
        'InformationRegister' => 'Регистр сведений',
        'AccumulationRegister' => 'Регистр накопления',
    ];

    private const ROOT = 'стандартный интерфейс OData';

    /**
     * Human 1C name of an entity or of a whole request path. Unknown entities are named from their
     * prefix (Catalog_X => Справочник «X»); anything else is returned as it is.
     */
    public static function for(string $entityOrPath): string
    {
        $entity = self::entityOf($entityOrPath);

        if ($entity === '') {
            return self::ROOT;
        }

        if (isset(self::NAMES[$entity])) {
            return self::NAMES[$entity];
        }

        [$kind, $name] = array_pad(explode('_', $entity, 2), 2, '');

        return isset(self::KINDS[$kind]) && $name !== '' ? self::KINDS[$kind].' «'.$name.'»' : $entity;
    }

    /**
     * The entity of a request path: "Document_Счет(guid'…')/Post()" => "Document_Счет",
     * "InformationRegister_ЦеныНоменклатуры_RecordType/SliceLast(…)" => "InformationRegister_ЦеныНоменклатуры".
     */
    public static function entityOf(string $path): string
    {
        $entity = (string) preg_replace('/[\/(?].*$/su', '', trim($path, " \t\n\r/"));

        return str_ends_with($entity, '_RecordType') ? substr($entity, 0, -strlen('_RecordType')) : $entity;
    }
}
