<?php

namespace Hgabka\EmailBundle\Event;

use Symfony\Component\Mime\Email;
use Symfony\Contracts\EventDispatcher\Event;

class MailerEvent extends Event
{
    public const string EVENT_SEND_CALLED = 'email.log.mail_send_called';
    public const string EVENT_MAIL_SENT = 'email.log.mail_sent';
    public const string EVENT_ADD_HEADERS = 'email.add_headers';

    private ?Email $message = null;

    private ?array $parameters = null;

    private $returnValue;

    public function getMessage(): ?Email
    {
        return $this->message;
    }

    public function setMessage(Email $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function getParameters(): ?array
    {
        return $this->parameters;
    }

    public function getParameter($key)
    {
        $params = $this->getParameters();

        return $params[$key] ?? null;
    }

    /**
     * @return MailerEvent
     */
    public function setParameters(?array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    public function getReturnValue()
    {
        return $this->returnValue;
    }

    /**
     * @param mixed $returnValue
     *
     * @return MailerEvent
     */
    public function setReturnValue($returnValue): static
    {
        $this->returnValue = $returnValue;

        return $this;
    }
}
