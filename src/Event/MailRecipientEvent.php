<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Symfony\Contracts\EventDispatcher\Event;

class MailRecipientEvent extends Event
{
    /**
     * @var null|array<string, mixed>
     */
    protected ?array $recipientData = null;

    /**
     * MailRecipientEvent constructor.
     */
    public function __construct(protected MailBuilder $builder)
    {
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getRecipientData(): ?array
    {
        return $this->recipientData;
    }

    /**
     * @param null|array<string, mixed> $recipientData
     */
    public function setRecipientData(?array $recipientData): static
    {
        $this->recipientData = $recipientData;

        return $this;
    }
}
