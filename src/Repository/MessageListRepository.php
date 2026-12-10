<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\MessageList;

/**
 * @extends EntityRepository<MessageList>
 */
class MessageListRepository extends EntityRepository
{
    public function getDefaultList(): ?MessageList
    {
        return $this
            ->createQueryBuilder('l')
            ->where('l.isPublic = 1')
            ->andWhere('l.isDefault = 1')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
}
