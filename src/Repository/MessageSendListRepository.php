<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Entity\MessageSendList;

/**
 * @extends EntityRepository<MessageSendList>
 */
class MessageSendListRepository extends EntityRepository
{
    public function deleteMessageFromAllLists(Message $message): void
    {
        $this
            ->createQueryBuilder('s')
            ->delete()
            ->where('s.message = :message')
            ->setParameter('message', $message)
            ->getQuery()
            ->execute()
        ;
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findForMessageAndList(Message $message, MessageList $list): ?MessageSendList
    {
        return $this
            ->createQueryBuilder('l')
            ->where('l.list = :list')
            ->andWhere('l.message = :message')
            ->setParameter('list', $list)
            ->setParameter('message', $message)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
}
