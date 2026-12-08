<?php

namespace Hgabka\EmailBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\EmailBundle\Helper\SubscriptionManager;

#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::preRemove)]
readonly class SubscriberListener
{
    /**
     * SubscriberSubscriber constructor.
     */
    public function __construct(protected SubscriptionManager $manager)
    {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $object = $args->getObject();

        if (!$object instanceof MessageSubscriber) {
            return;
        }

        $this->manager->generateSubscriberToken($object);
        $args->getObjectManager()->flush();
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $object = $args->getObject();

        if (!$object instanceof MessageSubscriber) {
            return;
        }

        $this->manager->generateSubscriberToken($object);
        $args->getObjectManager()->flush();
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $object = $args->getObject();

        if (!$object instanceof MessageSubscriber) {
            return;
        }

        $email = $object->getEmail();
        if (null === $email) {
            return;
        }

        $em = $args->getObjectManager();
        $em->getRepository(MessageQueue::class)->deleteEmailFromQueue($email);
        $queues = $em->getRepository(EmailQueue::class)->getQueues();
        foreach ($queues as $queue) {
            if ($queue->isForEmail($email)) {
                $em->remove($queue);
            }
        }
        $em->flush();
    }
}
