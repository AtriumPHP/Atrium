<?php

declare(strict_types=1);

namespace Atrium\DataProvider;

use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

/**
 * Default {@see DataProviderInterface} adapter, backed by Doctrine ORM.
 *
 * Builds a {@see QueryBuilder} from a {@see DataQuery}: the search term is
 * applied as a parameter-bound, case-insensitive LIKE across the trusted searchable fields, and
 * sorting/pagination map straight onto the query. This is the only place in the
 * foundation that references Doctrine types — the core abstractions must not.
 *
 * Dotted field names (`author.name`, `author.company.name`) are resolved to
 * LEFT JOINs on the way through, so a relation column can be displayed, searched,
 * sorted and filtered like any other (the to-one relation is assumed — that is
 * what a single-value column represents).
 */
final readonly class DoctrineDataProvider implements DataProviderInterface
{
    private const string ALIAS = 'e';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function fetch(string $entityClass, DataQuery $query): iterable
    {
        $qb = $this->createBaseQuery($entityClass, $query)
            ->setFirstResult(max(0, $query->offset))
            ->setMaxResults(max(1, $query->limit));

        if (null !== $query->sortField) {
            $qb->orderBy($this->resolveField($qb, $query->sortField), $query->normalizedSortDirection());
        }

        return array_values(array_filter(
            (array) $qb->getQuery()->getResult(),
            static fn (mixed $row): bool => \is_object($row),
        ));
    }

    public function count(string $entityClass, DataQuery $query): int
    {
        // Rows, not `COUNT(e)`: DQL cannot count an entity whose key is a relation,
        // and the only joins added here are to-one, so rows never multiply.
        $qb = $this->createBaseQuery($entityClass, $query)
            ->select('COUNT(1)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function find(string $entityClass, int|string $id, array $filters = [], string $idField = 'id'): ?object
    {
        // No scope and lookup by the primary key: the identity map makes em->find
        // the fast, cache-friendly path. It resolves the id through the key's
        // Doctrine type, so an int, a UUID or a ULID key all just work.
        $primaryKey = $this->entityManager->getClassMetadata($entityClass)->getSingleIdentifierFieldName();
        if ([] === $filters && $idField === $primaryKey) {
            try {
                return $this->entityManager->find($entityClass, $id);
            } catch (ConversionException) {
                return null; // e.g. a malformed UUID typed into the URL
            }
        }

        // A custom identifier field (a natural key such as a slug) and/or a scoped
        // lookup: the record must match the field *and* every scope condition, so
        // an unknown or out-of-scope id resolves to null. A dotted field
        // (`account.id`) identifies a record whose key is a relation.
        $qb = $this->entityManager->getRepository($entityClass)->createQueryBuilder(self::ALIAS);
        $qb->where($qb->expr()->eq($this->resolveField($qb, $idField), ':atrium_id'))
            ->setParameter('atrium_id', $id, $this->fieldType($entityClass, $idField));
        $this->applyFilters($qb, $filters);

        try {
            $result = $qb->getQuery()->getOneOrNullResult();
        } catch (ConversionException) {
            return null;
        }

        return \is_object($result) ? $result : null;
    }

    /**
     * The Doctrine type of a (possibly dotted) field, so an id is converted the
     * way its column stores it (a UUID may be binary); null lets Doctrine infer it.
     *
     * @param class-string $entityClass
     */
    private function fieldType(string $entityClass, string $field): ?string
    {
        $metadata = $this->entityManager->getClassMetadata($entityClass);
        $segments = explode('.', $field);
        $property = array_pop($segments);
        foreach ($segments as $association) {
            $metadata = $this->entityManager->getClassMetadata($metadata->getAssociationTargetClass($association));
        }

        return $metadata->getTypeOfField($property);
    }

    /**
     * @param class-string $entityClass
     */
    private function createBaseQuery(string $entityClass, DataQuery $query): QueryBuilder
    {
        $qb = $this->entityManager->getRepository($entityClass)->createQueryBuilder(self::ALIAS);

        $term = $query->searchTerm();
        if (null !== $term) {
            $orX = $qb->expr()->orX();
            foreach (array_values($query->searchableFields) as $index => $field) {
                $parameter = 'atrium_search_'.$index;
                $column = $qb->expr()->lower($this->resolveField($qb, $field));
                $orX->add($qb->expr()->like((string) $column, 'LOWER(:'.$parameter.')'));
                $qb->setParameter($parameter, '%'.$term.'%');
            }
            $qb->andWhere($orX);
        }

        $this->applyFilters($qb, $query->filters);

        return $qb;
    }

    /**
     * Apply equality (and IS NULL / IS NOT NULL) scope/filter conditions, binding every value
     * as a parameter — field names come from trusted developer configuration.
     *
     * @param array<string, scalar|bool|Condition|null> $filters
     */
    private function applyFilters(QueryBuilder $qb, array $filters): void
    {
        $index = 0;
        foreach ($filters as $field => $value) {
            $column = $this->resolveField($qb, $field);
            if (null === $value) {
                $qb->andWhere($qb->expr()->isNull($column));

                continue;
            }
            if (Condition::NotNull === $value) {
                $qb->andWhere($qb->expr()->isNotNull($column));

                continue;
            }

            $parameter = 'atrium_filter_'.$index++;
            $qb->andWhere($qb->expr()->eq($column, ':'.$parameter));
            $qb->setParameter($parameter, $value);
        }
    }

    /**
     * Resolve a (possibly dotted) field name to a DQL column reference, adding a
     * LEFT JOIN for each relation segment. `name` stays `e.name`; `author.name`
     * becomes a join `e.author atrium_author` plus `atrium_author.name`;
     * `author.company.name` chains the joins. Joins are idempotent (the same
     * relation referenced by search, sort and a filter is joined once) and use
     * deterministic, prefixed aliases that cannot collide with the root alias.
     */
    private function resolveField(QueryBuilder $qb, string $field): string
    {
        if (!str_contains($field, '.')) {
            return self::ALIAS.'.'.$field;
        }

        $segments = explode('.', $field);
        $property = array_pop($segments);

        $parentAlias = self::ALIAS;
        $path = '';
        foreach ($segments as $segment) {
            $path = '' === $path ? $segment : $path.'_'.$segment;
            $alias = 'atrium_'.$path;
            if (!$this->hasJoin($qb, $alias)) {
                $qb->leftJoin($parentAlias.'.'.$segment, $alias);
            }
            $parentAlias = $alias;
        }

        return $parentAlias.'.'.$property;
    }

    private function hasJoin(QueryBuilder $qb, string $alias): bool
    {
        $part = $qb->getDQLPart('join');
        $joins = \is_array($part) && \is_array($part[self::ALIAS] ?? null) ? $part[self::ALIAS] : [];

        foreach ($joins as $join) {
            if ($join instanceof Join && $join->getAlias() === $alias) {
                return true;
            }
        }

        return false;
    }
}
