<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Symfony\Contracts\EventDispatcher\Event;

class MailSenderEvent extends Event
{
    protected ?array $senderData = null;

    /**
     * MailSenderEvent constructor.
     */
    public function __construct(protected MailBuilder $builder)
    {
    }

    public function getSenderData(): ?array
    {
        return $this->senderData;
    }

    /**
     * @param mixed $senderData
     *
     * @return MailSenderEvent
     */
    public function setSenderData(?array $senderData): static
    {
        $this->senderData = $senderData;

        return $this;
    }
}
