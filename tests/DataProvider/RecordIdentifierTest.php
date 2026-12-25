<?php

declare(strict_types=1);

namespace Atrium\Tests\DataProvider;

use Atrium\DataProvider\RecordIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;

final class RecordIdentifierTest extends TestCase
{
    #[DataProvider('identifiers')]
    public function testItReadsTheIdentifierAsAString(mixed $id, ?string $expected): void
    {
        $record = new class($id) {
            public function __construct(public mixed $id)
            {
            }
        };

        self::assertSame($expected, RecordIdentifier::read($record, 'id', PropertyAccess::createPropertyAccessor()));
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function identifiers(): iterable
    {
        $uuid = new class implements \Stringable {
            public function __toString(): string
            {
                return '019e68f5-dae0-7767-8bb3-39052c9bb2e3';
            }
        };

        yield 'integer' => [7, '7'];
        yield 'string' => ['slug', 'slug'];
        yield 'UUID object' => [$uuid, '019e68f5-dae0-7767-8bb3-39052c9bb2e3'];
        yield 'not saved yet' => [null, null];
        yield 'plain object' => [new \stdClass(), null];
    }

    public function testItReadsADottedPathAndToleratesAMissingField(): void
    {
        $accessor = PropertyAccess::createPropertyAccessor();
        $record = (object) ['account' => (object) ['id' => 5]];

        self::assertSame('5', RecordIdentifier::read($record, 'account.id', $accessor));
        self::assertNull(RecordIdentifier::read($record, 'missing', $accessor));
    }
}
