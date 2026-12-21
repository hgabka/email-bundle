<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Entity\EmailTemplate;
use Symfony\Component\Mime\Email;

interface EmailTemplateTypeInterface
{
    public function getEntity(): ?EmailTemplate;

    public function setEntity(?EmailTemplate $entity): self;

    public function getComment(): ?string;

    public function getDefaultSubject(): ?string;

    public function getDefaultTextContent(): ?string;

    public function getDefaultHtmlContent(): ?string;

    /**
     * @return null|array<string, array<string, mixed>>
     */
    public function getVariables(): ?array;

    /**
     * @return null|array<string, array<string, mixed>>
     */
    public function getVariableValues(): ?array;

    /**
     * The values of the variables in a preview, where there is no real data: placeholder => value (or
     * ['value' => ...]). Only the variables to change are needed, the rest comes from the "sample" of the
     * TemplateVar and, without that, is the label of the variable. Null: no custom values.
     *
     * @return null|array<string, array<string, mixed>|string>
     */
    public function getSampleValues(): ?array;

    public function getDefaultFromName(): ?string;

    public function getDefaultFromEmail(): ?string;

    public function getTitle(): ?string;

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultRecipients(): ?array;

    public function isPublic(): bool;

    public function isToEditable(): bool;

    public function isCcEditable(): bool;

    public function isBccEditable(): bool;

    public function isSenderEditable(): bool;

    public function getSenderText(): ?string;

    public function setLocale(?string $locale): self;

    public function getPriority(): ?int;

    public function setPriority(?int $priority): self;

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultCc(): ?array;

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultBcc(): ?array;

    /**
     * @param null|array<string, mixed> $paramArray
     */
    public function setParameters(?array $paramArray): self;

    public function alterEmail(Email $email): void;
}
