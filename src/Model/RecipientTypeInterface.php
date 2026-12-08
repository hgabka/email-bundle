<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Helper\RecipientManager;
use Symfony\Component\Form\FormBuilderInterface;

interface RecipientTypeInterface
{
    public function getName(): string;

    public function addFormFields(FormBuilderInterface $formBuilder): void;

    public function getParams(): ?array;

    public function getStaticParams(): array;

    public function getStaticParam(string $name): mixed;

    public function setStaticParams(array $staticParams): static;

    public function setParams(array $params): void;

    public function getRecipients(): array;

    public function getTitle(): string;

    public function getRecipientCount(): int;

    public function setManager(RecipientManager $manager): void;

    public function isPublic(): bool;

    public function getPriority(): ?int;

    public function getParamDefaults(): array;

    public function getFormTemplate(): ?string;

    public function setPriority(?int $priority): void;
}
