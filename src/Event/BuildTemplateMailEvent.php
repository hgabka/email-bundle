<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\ParamSubstituter;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Symfony\Contracts\EventDispatcher\Event;

class BuildTemplateMailEvent extends Event
{
    protected ?MailBuilder $builder = null;

    protected ?ParamSubstituter $paramSubstituter = null;

    protected ?Message $message = null;

    protected ?EmailTemplateTypeInterface $templateType = null;

    protected ?string $body = null;

    protected ?string $locale = null;

    protected bool $preview = false;

    /**
     * @var null|array<string, mixed>
     */
    protected ?array $params = null;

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

    public function getTemplateType(): ?EmailTemplateTypeInterface
    {
        return $this->templateType;
    }

    public function setTemplateType(?EmailTemplateTypeInterface $templateType): static
    {
        $this->templateType = $templateType;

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

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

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

    public function getParamSubstituter(): ?ParamSubstituter
    {
        return $this->paramSubstituter;
    }

    public function setParamSubstituter(?ParamSubstituter $paramSubstituter): static
    {
        $this->paramSubstituter = $paramSubstituter;

        return $this;
    }

    /**
     * True when the mail is rendered for a preview in the admin (with sample data, and it is never sent): a listener
     * that needs the real data of the template type, or has side effects, should skip it.
     */
    public function isPreview(): bool
    {
        return $this->preview;
    }

    public function setPreview(bool $preview): static
    {
        $this->preview = $preview;

        return $this;
    }
}
