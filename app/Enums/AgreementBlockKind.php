<?php

namespace App\Enums;

/**
 * Kind of an agreement block (agreement constructor): a numbered section with a heading and
 * numbered points (1., 1.1., 1.2.), or a plain part that takes no number (preamble, requisites
 * and signatures).
 */
enum AgreementBlockKind: string
{
    case Numbered = 'numbered';
    case Plain = 'plain';

    public function isNumbered(): bool
    {
        return $this === self::Numbered;
    }

    public function label(): string
    {
        return __('agreements.block_kinds.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
