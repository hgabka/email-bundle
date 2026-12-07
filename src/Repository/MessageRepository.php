<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Enum\MessageStatusEnum;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\Message>
 */
class MessageRepository extends EntityRepository
{
    /**
     * @return array
     */
    public function getMessagesToSend(): mixed
    {
        return $this
            ->createQueryBuilder('m')
            ->where('m.sendAt IS NULL OR m.sendAt <= :date')
            ->andWhere('m.sentAt IS NULL')
            ->setParameter('date', new DateTimeImmutable())
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * @return array
     */
    public function getMessagesToQueue(): mixed
    {
        return $this
            ->createQueryBuilder('n')
            ->where('n.status = :status')
            ->andWhere('n.sendAt IS NULL OR n.sendAt <= :date')
            ->setParameter('date', new DateTimeImmutable())
            ->setParameter('status', MessageStatusEnum::STATUS_KULDENDO)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * @return array
     */
    public function getMessagesToUpdate(): mixed
    {
        return $this
            ->createQueryBuilder('n')
            ->where('n.status = :status')
            ->setParameter('status', MessageStatusEnum::STATUS_FOLYAMATBAN)
            ->getQuery()
            ->getResult()
        ;
    }
}
