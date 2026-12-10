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

    /**
     * @var null|array<string, mixed>
     */
    private ?array $parameters = null;

    private mixed $returnValue = null;

    public function getMessage(): ?Email
    {
        return $this->message;
    }

    public function setMessage(Email $message): self
    {
        $this->message = $message;

        return $this;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getParameters(): ?array
    {
        return $this->parameters;
    }

    public function getParameter(int|string $key): mixed
    {
        $params = $this->getParameters();

        return $params[$key] ?? null;
    }

    /**
     * @param null|array<string, mixed> $parameters
     */
    public function setParameters(?array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    public function getReturnValue(): mixed
    {
        return $this->returnValue;
    }

    public function setReturnValue(mixed $returnValue): static
    {
        $this->returnValue = $returnValue;

        return $this;
    }
}
