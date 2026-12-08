<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use SortDirection;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\MessageQueue>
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

    public function getSendDataForMessage(Message $message): array
    {
        return $this->createQueryBuilder('q')
                    ->select('q.status AS status', 'COUNT(q.id) AS num')
                    ->where('q.message = :message')
                    ->groupBy('q.status')
                    ->setParameter('message', $message)
                    ->getQuery()
                    ->getArrayResult()
        ;
    }

    /**
     * @param mixed $limit
     *
     * @return array
     */
    public function getErrorQueuesForSend($limit): mixed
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
     * @param mixed $limit
     *
     * @return array
     */
    public function getNotSentQueuesForSend($limit): mixed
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

    public function getForMessageAndEmail(Message $message, $email): mixed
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
