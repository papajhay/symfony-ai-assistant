<?php

declare(strict_types=1);

namespace App\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/** Maps PHP float lists to pgvector's text representation. */
final class VectorType extends Type
{
    public const NAME = 'vector';
    public const DIMENSIONS = 768;

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return 'vector('.self::DIMENSIONS.')';
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!is_array($value) || count($value) !== self::DIMENSIONS) {
            throw new \InvalidArgumentException(sprintf('An embedding must contain exactly %d values.', self::DIMENSIONS));
        }

        foreach ($value as $component) {
            if (!is_int($component) && !is_float($component) || !is_finite((float) $component)) {
                throw new \InvalidArgumentException('Embedding values must be finite numbers.');
            }
        }

        return '['.implode(',', array_map(static fn (int|float $component): string => (string) $component, $value)).']';
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        if (null === $value || is_array($value)) {
            return $value;
        }

        if (!is_string($value) || !str_starts_with($value, '[') || !str_ends_with($value, ']')) {
            throw new \UnexpectedValueException('PostgreSQL returned an invalid pgvector value.');
        }

        $components = substr($value, 1, -1);
        if ('' === $components) {
            return [];
        }

        return array_map(static fn (string $component): float => (float) $component, explode(',', $components));
    }

    public function getName(): string
    {
        return self::NAME;
    }
}
