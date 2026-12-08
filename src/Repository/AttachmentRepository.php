<?php

namespace Hgabka\EmailBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Hgabka\EmailBundle\Entity\AbstractQueue;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\Message;

/**
 * @extends EntityRepository<Attachment>
 */
class AttachmentRepository extends EntityRepository
{
    /**
     * @return Attachment[]
     */
    public function getByQueue(AbstractQueue $queue): array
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

    /**
     * @return Attachment[]
     */
    public function getByTypeAndId(string $type, ?int $id, ?string $locale = null): array
    {
        return
            $this
                ->createQueryBuilderByTypeAndId($type, $id, $locale)
                ->getQuery()
                ->getResult()
        ;
    }

    public function deleteByTypeAndId(string $type, ?int $id, ?string $locale = null): void
    {
        $this
            ->createQueryBuilderByTypeAndId($type, $id, $locale)
            ->delete()
            ->getQuery()
            ->execute()
        ;
    }

    /**
     * @return Attachment[]
     */
    public function getByTemplate(EmailTemplate $template, ?string $locale = null): array
    {
        return $this->getByTypeAndId(EmailTemplate::class, $template->getId(), $locale);
    }

    /**
     * @return Attachment[]
     */
    public function getByMessage(Message $message, ?string $locale = null): array
    {
        return $this->getByTypeAndId(Message::class, $message->getId(), $locale);
    }

    protected function createQueryBuilderByTypeAndId(string $type, ?int $id, ?string $locale): QueryBuilder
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
