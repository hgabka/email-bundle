<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\EmailCampaign;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use SortDirection;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\EmailQueue>
 */
class EmailQueueRepository extends EntityRepository
{
    /**
     * @return array
     */
    public function getQueuesByStatus(string $status, ?int $limit = null): mixed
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

    public function getErrorQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_HIBA);
    }

    public function getNotSentQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_INIT);
    }

    public function getQueues(?EmailCampaign $campaign = null): mixed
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
