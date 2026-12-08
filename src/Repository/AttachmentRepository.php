<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Hgabka\EmailBundle\Entity\AbstractQueue;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\Message;

/**
 * @extends EntityRepository<\Hgabka\EmailBundle\Entity\Attachment>
 */
class AttachmentRepository extends EntityRepository
{
    public function getByQueue(AbstractQueue $queue): mixed
    {
        return $this
            ->createQueryBuilder('a')
            ->where('a.type = :type')
            ->andWhere('a.ownerId = :queueId')
            ->setParameter('type', $queue::class)
            ->setParameter('queueId', $queue->getId())
            ->getQuery()
            ->getResult()
        ;
    }

    public function getByTypeAndId(string $type, ?int $id, $locale = null)
    {
        return
            $this
                ->createQueryBuilderByTypeAndId($type, $id, $locale)
                ->getQuery()
                ->getResult()
        ;
    }

    public function deleteByTypeAndId($type, $id, $locale = null): void
    {
        $this
            ->createQueryBuilderByTypeAndId($type, $id, $locale)
            ->delete()
            ->getQuery()
            ->execute()
        ;
    }

    public function getByTemplate(EmailTemplate $template, $locale = null)
    {
        return $this->getByTypeAndId(EmailTemplate::class, $template->getId(), $locale);
    }

    public function getByMessage(Message $message, ?string $locale = null)
    {
        return $this->getByTypeAndId(Message::class, $message->getId(), $locale);
    }

    protected function createQueryBuilderByTypeAndId($type, $id, $locale): QueryBuilder
    {
        $qb = $this
            ->createQueryBuilder('a')
            ->where('a.type = :type')
            ->andWhere('a.ownerId = :typeid')
            ->setParameter('type', $type)
            ->setParameter('typeid', $id)
        ;

        if (!empty($locale)) {
            $qb
                ->andWhere('a.locale = :locale')
                ->setParameter('locale', $locale);
        }

        return $qb;
    }
}
