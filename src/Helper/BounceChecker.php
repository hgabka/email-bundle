<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use Hgabka\EmailBundle\Exception\MailboxException;
use InvalidArgumentException;

class BounceChecker
{
    /**
     * @var null|array<string, mixed>
     */
    protected ?array $config = null;

    /**
     * BounceChecker constructor.
     */
    public function __construct(protected Registry $doctrine, protected MailboxReader $mailReader)
    {
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getConfig(): ?array
    {
        return $this->config;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setConfig(array $config): static
    {
        $this->config = $config;

        return $this;
    }

    /**
     * @throws MailboxException
     * @throws InvalidArgumentException
     */
    public function checkBounces(): int
    {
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
