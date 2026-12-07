<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\MessageQueue>
 */
class MessageQueueRepository extends EntityRepository
{
    /**
     * @return mixed
     */
    public function deleteMessageFromQueue(Message $message): mixed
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

    /**
     * @param $email
     *
     * @return mixed
     */
    public function deleteEmailFromQueue($email): mixed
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
     * @param $days
     *
     * @return mixed
     */
    public function clearQueue($days): mixed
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
     * @return array
     */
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
     * @param $limit
     *
     * @return array
     */
    public function getErrorQueuesForSend($limit): mixed
    {
        $q = $this
            ->createQueryBuilder('q')
            ->where('q.status = :status')
            ->setParameter('status', QueueStatusEnum::STATUS_HIBA)
            ->orderBy('q.createdAt', 'DESC')
        ;

        if (!empty($limit)) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getResult();
    }

    /**
     * @param $limit
     *
     * @return array
     */
    public function getNotSentQueuesForSend($limit): mixed
    {
        $q = $this->createQueryBuilder('q')
                  ->where('q.status = :status')
                  ->setParameter('status', QueueStatusEnum::STATUS_INIT)
                  ->orderBy('q.createdAt', 'DESC')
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
