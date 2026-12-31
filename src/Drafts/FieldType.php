<?php

namespace EyeBeam\Drafts;

/**
 * The types a drafted field can have. Each value is also the name of the method
 * that creates such a column in a Laravel migration.
 */
enum FieldType: string
{
    case ShortText = 'string';
    case LongText = 'text';
    case WholeNumber = 'integer';
    case LargeWholeNumber = 'bigInteger';
    case DecimalNumber = 'decimal';
    case YesOrNo = 'boolean';
    case Date = 'date';
    case DateAndTime = 'dateTime';
    case Json = 'json';

    public function canHaveDefault(): bool
    {
        return ! in_array($this, [self::LongText, self::Json], true);
    }

    public function canBeUnique(): bool
    {
        return ! in_array($this, [self::LongText, self::Json], true);
    }

    public function acceptsDefault(string $defaultValue): bool
    {
        return match ($this) {
            self::WholeNumber, self::LargeWholeNumber => preg_match('/\A-?\d{1,18}\z/', $defaultValue) === 1,
            self::DecimalNumber => preg_match('/\A-?\d{1,6}(\.\d{1,2})?\z/', $defaultValue) === 1,
            self::YesOrNo => in_array($defaultValue, ['true', 'false'], true),
            self::Date => date_create_immutable_from_format('!Y-m-d', $defaultValue)?->format('Y-m-d') === $defaultValue,
            self::DateAndTime => date_create_immutable_from_format('!Y-m-d H:i:s', $defaultValue)?->format('Y-m-d H:i:s') === $defaultValue,
            default => $this->canHaveDefault(),
        };
    }

    public function describeDefault(): string
    {
        return match ($this) {
            self::WholeNumber, self::LargeWholeNumber => 'a whole number, such as 10',
            self::DecimalNumber => 'a number with at most 2 decimals, such as 9.95',
            self::YesOrNo => 'true or false',
            self::Date => 'a date, such as 2026-12-31',
            self::DateAndTime => 'a date and time, such as 2026-12-31 18:00:00',
            default => 'a text',
        };
    }

    public function convertDefault(?string $defaultValue): string|int|float|bool|null
    {
        return $defaultValue === null ? null : match ($this) {
            self::WholeNumber, self::LargeWholeNumber => (int) $defaultValue,
            self::DecimalNumber => (float) $defaultValue,
            self::YesOrNo => $defaultValue === 'true',
            default => $defaultValue,
        };
    }

    /**
     * How a model converts the field, or null when it needs no conversion.
     */
    public function cast(): ?string
    {
        return match ($this) {
            self::DecimalNumber => 'decimal:2',
            self::YesOrNo => 'boolean',
            self::Date => 'date',
            self::DateAndTime => 'datetime',
            self::Json => 'array',
            default => null,
        };
    }
}
