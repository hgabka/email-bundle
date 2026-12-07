<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Symfony\Contracts\EventDispatcher\Event;

class MailRecipientEvent extends Event
{
    /** @var MailBuilder */
    protected $builder;

    /** @var array */
    protected $recipientData;

    /**
     * MailRecipientEvent constructor.
     */
    public function __construct(MailBuilder $builder)
    {
        $this->builder = $builder;
    }

    /**
     * @return array|null
     */
    public function getRecipientData(): ?array
    {
        return $this->recipientData;
    }

    /**
     * @param array $recipientData
     *
     * @return MailRecipientEvent
     */
    public function setRecipientData(?array $recipientData): static
    {
        $this->recipientData = $recipientData;

        return $this;
    }
}
