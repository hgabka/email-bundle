<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Enum\MessageStatusEnum;

/**
 * @extends EntityRepository<Message>
 */
class MessageRepository extends EntityRepository
{
    /**
     * @return list<Message>
     */
    public function getMessagesToSend(): array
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
     * @return list<Message>
     */
    public function getMessagesToQueue(): array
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
     * @return list<Message>
     */
    public function getMessagesToUpdate(): array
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
