<?php

declare(strict_types=1);

namespace Atrium\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Fixture whose primary key is its relation to a {@see Writer}.
 */
#[ORM\Entity]
#[ORM\Table(name: 'profiles')]
class Profile
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Writer $writer,
        #[ORM\Column(nullable: true)]
        public ?\DateTimeImmutable $verifiedAt = null,
    ) {
    }
}
