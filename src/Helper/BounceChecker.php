<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;

class BounceChecker
{
    protected ?array $config = null;

    /**
     * BounceChecker constructor.
     */
    public function __construct(protected Registry $doctrine, protected MailboxReader $mailReader)
    {
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    /**
     * @return BounceChecker
     */
    public function setConfig(array $config): static
    {
        $this->config = $config;

        return $this;
    }

    public function checkBounces(): ?int
    {
        if (!$this->mailReader) {
            return null;
        }
        $count = 0;
        $messages = $this->mailReader->getMessages();

        foreach ($messages as $message) {
            $headers = $this->mailReader->parseBouncingHeaders($message);

            if (!isset($headers['Hg-Email-Id']) && !isset($headers['Hg-Message-Id'])) {
                continue;
            }
            $config = $this->config;
            $action = $config['after_process'] ?? 'leave_as_is';
            if (isset($headers['Hg-Message-Id'])) {
                $queue = $this->doctrine->getRepository(MessageQueue::class)->find($headers['Hg-Message-Id']);

                if ($queue) {
                    $queue->setStatus(QueueStatusEnum::STATUS_VISSZAPATTANT);

                    ++$count;
                }
            }

            if (isset($headers['Hg-Email-Id'])) {
                $queue = $this->doctrine->getRepository(EmailQueue::class)->find($headers['Hg-Email-Id']);

                if ($queue) {
                    $queue->setStatus(QueueStatusEnum::STATUS_VISSZAPATTANT);
                    ++$count;
                }
            }

            if ('delete' === $action) {
                $this->mailReader->deleteMessage($message);
            } elseif ('mark_as_read' === $action) {
                $this->mailReader->markMessageAsRead($message);
            }
        }

        $em = $this->doctrine->getManager();
        $em->flush();

        $this->mailReader->expunge();

        return $count;
    }
}
