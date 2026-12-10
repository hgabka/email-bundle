<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Symfony\Contracts\EventDispatcher\Event;

class MailSenderEvent extends Event
{
    /**
     * @var null|array<string, mixed>
     */
    protected ?array $senderData = null;

    /**
     * MailSenderEvent constructor.
     */
    public function __construct(protected MailBuilder $builder)
    {
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getSenderData(): ?array
    {
        return $this->senderData;
    }

    /**
     * @param null|array<string, mixed> $senderData
     */
    public function setSenderData(?array $senderData): static
    {
        $this->senderData = $senderData;

        return $this;
    }
}
