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

    protected ?array $params = null;

    protected ?string $locale = null;

    public function getBuilder(): ?MailBuilder
    {
        return $this->builder;
    }

    /**
     * @return BuildMessageMailEvent
     */
    public function setBuilder(?MailBuilder $builder): static
    {
        $this->builder = $builder;

        return $this;
    }

    public function getMessage(): ?Message
    {
        return $this->message;
    }

    /**
     * @return BuildMessageMailEvent
     */
    public function setMessage(?Message $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    /**
     * @param mixed $body
     *
     * @return BuildMessageMailEvent
     */
    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    public function getParams(): ?array
    {
        return $this->params;
    }

    /**
     * @param mixed $params
     *
     * @return BuildMessageMailEvent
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

    /**
     * @return BuildMessageMailEvent
     */
    public function setRecipientType(?MessageRecipientTypeInterface $recipientType): static
    {
        $this->recipientType = $recipientType;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * @return BuildMessageMailEvent
     */
    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }
}
