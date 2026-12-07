<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Symfony\Contracts\EventDispatcher\Event;

class MailSenderEvent extends Event
{
    /** @var MailBuilder */
    protected $builder;

    /** @var array */
    protected $senderData;

    /**
     * MailSenderEvent constructor.
     */
    public function __construct(MailBuilder $builder)
    {
        $this->builder = $builder;
    }

    public function getSenderData()
    {
        return $this->senderData;
    }

    /**
     * @return MailSenderEvent
     */
    public function setSenderData($senderData): static
    {
        $this->senderData = $senderData;

        return $this;
    }
}
