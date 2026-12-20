<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MailReplyAddress;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MailReplyAddress>
 */
class MailReplyAddressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MailReplyAddress::class);
    }
}
