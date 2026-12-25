<?php

declare(strict_types=1);

namespace Atrium\DataProvider;

use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Reads a record's identifier as the string used in URLs and Live Component
 * state. Object keys such as a UUID or ULID are accepted as long as they are
 * `\Stringable`.
 *
 * @internal
 */
final class RecordIdentifier
{
    public static function read(object $record, string $field, PropertyAccessorInterface $accessor): ?string
    {
        if (!$accessor->isReadable($record, $field)) {
            return null;
        }

        $id = $accessor->getValue($record, $field);

        return \is_scalar($id) || $id instanceof \Stringable ? (string) $id : null;
    }
}
