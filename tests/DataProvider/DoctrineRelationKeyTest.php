<?php

declare(strict_types=1);

namespace Atrium\Tests\DataProvider;

use Atrium\DataProvider\Condition;
use Atrium\DataProvider\DataQuery;
use Atrium\DataProvider\DoctrineDataProvider;
use Atrium\Tests\Fixtures\Doctrine\EntityManagerFactory;
use Atrium\Tests\Fixtures\Entity\Profile;
use Atrium\Tests\Fixtures\Entity\Writer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

/**
 * Records whose primary key is a relation, and the IS NOT NULL condition.
 */
final class DoctrineRelationKeyTest extends TestCase
{
    private EntityManagerInterface $entityManager;

    private DoctrineDataProvider $provider;

    protected function setUp(): void
    {
        $this->entityManager = EntityManagerFactory::create();
        (new SchemaTool($this->entityManager))->createSchema([
            $this->entityManager->getClassMetadata(Writer::class),
            $this->entityManager->getClassMetadata(Profile::class),
        ]);

        foreach (['Ada' => new \DateTimeImmutable('2026-01-01'), 'Grace' => null] as $name => $verifiedAt) {
            $writer = new Writer($name);
            $this->entityManager->persist($writer);
            $this->entityManager->flush();
            $this->entityManager->persist(new Profile($writer, $verifiedAt));
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->provider = new DoctrineDataProvider($this->entityManager);
    }

    public function testItCountsRecordsKeyedByARelation(): void
    {
        self::assertSame(2, $this->provider->count(Profile::class, new DataQuery()));
        self::assertSame(1, $this->provider->count(Profile::class, new DataQuery(search: 'ada', searchableFields: ['writer.name'])));
    }

    public function testItFindsARecordByADottedIdentifier(): void
    {
        $ada = $this->entityManager->getRepository(Writer::class)->findOneBy(['name' => 'Ada']);
        self::assertNotNull($ada);

        $profile = $this->provider->find(Profile::class, (string) $ada->id, [], 'writer.id');

        self::assertInstanceOf(Profile::class, $profile);
        self::assertSame('Ada', $profile->writer->name);
        self::assertNull($this->provider->find(Profile::class, '999', [], 'writer.id'));
        self::assertNull($this->provider->find(Profile::class, (string) $ada->id, ['verifiedAt' => null], 'writer.id'));
    }

    public function testNotNullConditionIsTheOppositeOfNull(): void
    {
        self::assertSame(['Ada'], $this->names(['verifiedAt' => Condition::NotNull]));
        self::assertSame(['Grace'], $this->names(['verifiedAt' => null]));
    }

    /**
     * @param array<string, scalar|bool|Condition|null> $filters
     *
     * @return list<string>
     */
    private function names(array $filters): array
    {
        $names = [];
        foreach ($this->provider->fetch(Profile::class, new DataQuery(filters: $filters)) as $profile) {
            self::assertInstanceOf(Profile::class, $profile);
            $names[] = $profile->writer->name;
        }

        return $names;
    }
}
