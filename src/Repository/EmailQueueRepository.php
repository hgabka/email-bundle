<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\EmailCampaign;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use SortDirection;

/**
 * @extends EntityRepository<EmailQueue>
 */
class EmailQueueRepository extends EntityRepository
{
    /**
     * @return list<EmailQueue>
     */
    public function getQueuesByStatus(string $status, ?int $limit = null): array
    {
        $q = $this
            ->createQueryBuilder('q')
            ->leftJoin('q.campaign', 'c')
            ->where('q.status = :status')
            ->andWhere('c.id IS NULL OR c.isActive = 1')
            ->andWhere('q.sendAt IS NULL OR q.sendAt <= :now')
            ->orderBy('q.createdAt', SortDirection::Descending)
            ->setParameter('now', new DateTimeImmutable())
            ->setParameter('status', $status)
        ;

        if (!empty($limit)) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getResult();
    }

    /**
     * @return list<EmailQueue>
     */
    public function getErrorQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_HIBA);
    }

    /**
     * @return list<EmailQueue>
     */
    public function getNotSentQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_INIT);
    }

    /**
     * @return list<EmailQueue>
     */
    public function getQueues(?EmailCampaign $campaign = null): array
    {
        $qb = $this
            ->createQueryBuilder('q')
        ;
        if ($campaign) {
            $qb
                ->where('q.campaign = :campaign')
                ->setParameter('campaign', $campaign)
            ;
        }

        return $qb->getQuery()->getResult();
    }
}
