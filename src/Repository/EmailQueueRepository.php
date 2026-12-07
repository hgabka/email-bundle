<?php

namespace Hgabka\EmailBundle\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\EmailCampaign;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\EmailQueue>
 */
class EmailQueueRepository extends EntityRepository
{
    /**
     * @param string   $status
     * @param null|int $limit
     *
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
            ->orderBy('q.createdAt', 'DESC')
            ->setParameter('now', new DateTimeImmutable())
            ->setParameter('status', $status)
        ;

        if (!empty($limit)) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getResult();
    }

    /**
     * @param null|int $limit
     *
     * @return array
     */
    public function getErrorQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_HIBA);
    }

    /**
     * @param null|int $limit
     *
     * @return array
     */
    public function getNotSentQueuesForSend(?int $limit = null): array
    {
        return $this->getQueuesByStatus(QueueStatusEnum::STATUS_INIT);
    }

    /**
     * @return mixed
     */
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
