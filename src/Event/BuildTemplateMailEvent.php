<?php

namespace Hgabka\EmailBundle\Event;

use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\ParamSubstituter;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Symfony\Contracts\EventDispatcher\Event;

class BuildTemplateMailEvent extends Event
{
    /** @var MailBuilder */
    protected $builder;

    /** @var ParamSubstituter */
    protected $paramSubstituter;

    /** @var Message */
    protected $message;

    /** @var EmailTemplateTypeInterface */
    protected $templateType;

    /** @var string */
    protected $body;

    /** @var string */
    protected $locale;

    /** @var array */
    protected $params;

    /**
     * @return MailBuilder|null
     */
    public function getBuilder(): ?MailBuilder
    {
        return $this->builder;
    }

    /**
     * @param MailBuilder $builder
     *
     * @return BuildTemplateMailEvent
     */
    public function setBuilder(?MailBuilder $builder): static
    {
        $this->builder = $builder;

        return $this;
    }

    /**
     * @return Message|null
     */
    public function getMessage(): ?Message
    {
        return $this->message;
    }

    /**
     * @param Message $message
     *
     * @return BuildTemplateMailEvent
     */
    public function setMessage(?Message $message): static
    {
        $this->message = $message;

        return $this;
    }

    /**
     * @return EmailTemplateTypeInterface|null
     */
    public function getTemplateType(): ?EmailTemplateTypeInterface
    {
        return $this->templateType;
    }

    /**
     * @param EmailTemplateTypeInterface $templateType
     *
     * @return BuildTemplateMailEvent
     */
    public function setTemplateType(?EmailTemplateTypeInterface $templateType): static
    {
        $this->templateType = $templateType;

        return $this;
    }

    /**
     * @return string|null
     */
    public function getBody(): ?string
    {
        return $this->body;
    }

    /**
     * @param string $body
     *
     * @return BuildTemplateMailEvent
     */
    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    /**
     * @return string|null
     */
    public function getLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * @param string $locale
     *
     * @return BuildTemplateMailEvent
     */
    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getParams(): ?array
    {
        return $this->params;
    }

    /**
     * @param array $params
     *
     * @return BuildTemplateMailEvent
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

    /**
     * @param ParamSubstituter $paramSubstituter
     *
     * @return BuildTemplateMailEvent
     */
    public function setParamSubstituter(?ParamSubstituter $paramSubstituter): static
    {
        $this->paramSubstituter = $paramSubstituter;

        return $this;
    }
}
