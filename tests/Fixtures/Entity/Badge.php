<?php

declare(strict_types=1);

namespace Atrium\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Fixture whose primary key uses a type that rejects malformed values.
 */
#[ORM\Entity]
#[ORM\Table(name: 'badges')]
class Badge
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public \DateTimeImmutable $id,
    ) {
    }
}
