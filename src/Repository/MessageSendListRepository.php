<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageList;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\MessageSendList>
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

    public function findForMessageAndList(Message $message, MessageList $list): mixed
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
