<?php

namespace Hgabka\EmailBundle\EventListener;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\EmailTemplateTranslation;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageTranslation;
use ReflectionException;

readonly class EntityLoadListener
{
    /**
     * @throws ReflectionException
     */
    public function postLoad(PostLoadEventArgs $eventArgs): void
    {
        $obj = $eventArgs->getObject();
        $em = $eventArgs->getObjectManager();

        if ($obj instanceof EmailTemplateTranslation) {
            $productReflProp = $em->getClassMetadata($obj::class)->reflClass->getProperty('attachments');

            $collection = new ArrayCollection();
            /** @var EmailTemplate $template */
            $template = $obj->getTranslatable();
            $attachments = $em->getRepository(Attachment::class)->getByTemplate($template, $obj->getLocale());
            foreach ($attachments as $att) {
                $collection->add($att);
            }

            $productReflProp->setValue($obj, $collection);
        }

        if ($obj instanceof MessageTranslation) {
            $productReflProp = $em->getClassMetadata($obj::class)->reflClass->getProperty('attachments');

            $collection = new ArrayCollection();
            /** @var Message $message */
            $message = $obj->getTranslatable();
            $attachments = $em->getRepository(Attachment::class)->getByMessage($message, $obj->getLocale());
            foreach ($attachments as $att) {
                $collection->add($att);
            }

            $productReflProp->setValue($obj, $collection);
        }
    }
}
