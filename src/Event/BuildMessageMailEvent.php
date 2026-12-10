<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Model\MessageRecipientTypeInterface;
use Symfony\Contracts\EventDispatcher\Event;

class BuildMessageMailEvent extends Event
{
    protected ?MailBuilder $builder = null;

    protected ?Message $message = null;

    protected ?MessageRecipientTypeInterface $recipientType = null;

    protected ?string $body = null;

    /**
     * @var null|array<string, mixed>
     */
    protected ?array $params = null;

    protected ?string $locale = null;

    public function getBuilder(): ?MailBuilder
    {
        return $this->builder;
    }

    public function setBuilder(?MailBuilder $builder): static
    {
        $this->builder = $builder;

        return $this;
    }

    public function getMessage(): ?Message
    {
        return $this->message;
    }

    public function setMessage(?Message $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getParams(): ?array
    {
        return $this->params;
    }

    /**
     * @param null|array<string, mixed> $params
     */
    public function setParams(?array $params): static
    {
        $this->params = $params;

        return $this;
    }

    public function getRecipientType(): ?MessageRecipientTypeInterface
    {
        return $this->recipientType;
    }

    public function setRecipientType(?MessageRecipientTypeInterface $recipientType): static
    {
        $this->recipientType = $recipientType;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }
}
