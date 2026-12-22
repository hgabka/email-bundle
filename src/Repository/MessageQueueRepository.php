<?php

namespace Hgabka\EmailBundle\Repository;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use SortDirection;

/**
 * @extends EntityRepository<MessageQueue>
 */
class MessageQueueRepository extends EntityRepository
{
    public function deleteMessageFromQueue(Message $message): int
    {
        return $this
            ->createQueryBuilder('q')
            ->delete()
            ->where('q.message = :message')
            ->setParameter('message', $message)
            ->getQuery()
            ->execute()
        ;
    }

    public function deleteEmailFromQueue(string $email): int
    {
        return $this
            ->createQueryBuilder('q')
            ->delete()
            ->where('q.toEmail = :email')
            ->setParameter('email', $email)
            ->getQuery()
            ->execute()
        ;
    }

    /**
     * @throws DateMalformedStringException
     */
    public function clearQueue(int $days): int
    {
        $q = $this
            ->createQueryBuilder('q')
            ->delete()
            ->where('q.status = :st')
            ->setParameter('st', QueueStatusEnum::STATUS_ELKULDVE)
        ;

        if (!empty($days)) {
            $q
                ->andWhere('q.updatedAt <= :date')
                ->setParameter('date', new DateTimeImmutable('-' . $days . 'days'))
            ;
        }

        return $q->getQuery()->execute();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getSendDataForMessage(Message $message): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->createQueryBuilder('q')
            ->select('q.status AS status', 'COUNT(q.id) AS num')
            ->where('q.message = :message')
            ->groupBy('q.status')
            ->setParameter('message', $message)
            ->getQuery()
            ->getArrayResult()
        ;

        return $rows;
    }

    /**
     * @return list<MessageQueue>
     */
    public function getErrorQueuesForSend(?int $limit): array
    {
        $q = $this
            ->createQueryBuilder('q')
            ->where('q.status = :status')
            ->setParameter('status', QueueStatusEnum::STATUS_HIBA)
            ->orderBy('q.createdAt', SortDirection::Descending)
        ;

        if (!empty($limit)) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getResult();
    }

    /**
     * @return list<MessageQueue>
     */
    public function getNotSentQueuesForSend(?int $limit): array
    {
        $q = $this->createQueryBuilder('q')
                  ->where('q.status = :status')
                  ->setParameter('status', QueueStatusEnum::STATUS_INIT)
                  ->orderBy('q.createdAt', SortDirection::Descending)
        ;

        if (!empty($limit)) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getResult();
    }

    /**
     * @throws NonUniqueResultException
     */
    public function getForMessageAndEmail(Message $message, string $email): ?MessageQueue
    {
        return
            $this
                ->createQueryBuilder('q')
                ->where('q.message = :msg')
                ->andWhere('q.toEmail = :email')
                ->setParameter('msg', $message)
                ->setParameter('email', $email)
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult()
        ;
    }
}
