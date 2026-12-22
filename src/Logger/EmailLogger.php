<?php

namespace Hgabka\EmailBundle\Logger;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailLog;
use Hgabka\EmailBundle\Event\MailerEvent;
use Hgabka\EmailBundle\Helper\MailHelper;
use InvalidArgumentException;
use RuntimeException;

readonly class EmailLogger
{
    /**
     * EmailLogger constructor.
     */
    public function __construct(
        protected Registry $doctrine,
        protected MailHelper $mailHelper,
        protected bool $useEmailLogging,
    ) {
    }

    /**
     * Log message to DB.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function logMessage(MailerEvent $event): void
    {
        if (!$this->useEmailLogging) {
            return;
        }

        $message = $event->getMessage();
        $model = new EmailLog();
        $model->fromMessage($message, $this->mailHelper);

        $em = $this->doctrine->getManager();
        $em->persist($model);
        $em->flush();
    }
}
