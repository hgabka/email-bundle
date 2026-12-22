<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Entity\MessageListSubscription;
use Hgabka\EmailBundle\Entity\MessageSubscriber;

/**
 * @extends EntityRepository<MessageListSubscription>
 */
class MessageListSubscriptionRepository extends EntityRepository
{
    /**
     * @throws NonUniqueResultException
     */
    public function findForSubscriberAndList(MessageSubscriber $subscriber, MessageList $list): ?MessageListSubscription
    {
        if (empty($subscriber->getId()) || empty($list->getId())) {
            return null;
        }

        return $this
            ->createQueryBuilder('l')
            ->where('l.subscriber = :subscr')
            ->andWhere('l.list = :list')
            ->setParameter('subscr', $subscriber)
            ->setParameter('list', $list)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
}
