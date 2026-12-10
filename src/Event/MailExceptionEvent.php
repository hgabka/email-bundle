<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\EventDispatcher\Event;
use Throwable;

class MailExceptionEvent extends Event
{
    private ?Throwable $exception = null;

    private EmailTemplateTypeInterface|string|null $class = null;

    /**
     * @var null|array<string, mixed>
     */
    private ?array $params = [];

    /**
     * @var null|array<string, mixed>
     */
    private ?array $sendParams = [];

    private ?Email $email = null;

    public function getException(): ?Throwable
    {
        return $this->exception;
    }

    public function setException(?Throwable $exception): self
    {
        $this->exception = $exception;

        return $this;
    }

    public function getClass(): EmailTemplateTypeInterface|string|null
    {
        return $this->class;
    }

    public function setClass(EmailTemplateTypeInterface|string|null $class): self
    {
        $this->class = $class;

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
    public function setParams(?array $params): self
    {
        $this->params = $params;

        return $this;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getSendParams(): ?array
    {
        return $this->sendParams;
    }

    /**
     * @param null|array<string, mixed> $sendParams
     */
    public function setSendParams(?array $sendParams): self
    {
        $this->sendParams = $sendParams;

        return $this;
    }

    public function getEmail(): ?Email
    {
        return $this->email;
    }

    public function setEmail(?Email $email): self
    {
        $this->email = $email;

        return $this;
    }
}
