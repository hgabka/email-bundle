<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Helper\RecipientManager;
use Symfony\Component\Form\FormBuilderInterface;

interface RecipientTypeInterface
{
    public function getName(): string;

    public function addFormFields(FormBuilderInterface $formBuilder): void;

    /**
     * @return null|array<int|string, mixed>
     */
    public function getParams(): ?array;

    /**
     * @return array<int|string, mixed>
     */
    public function getStaticParams(): array;

    public function getStaticParam(string $name): mixed;

    /**
     * @param array<string, mixed> $staticParams
     */
    public function setStaticParams(array $staticParams): static;

    /**
     * @param array<int|string, mixed> $params
     */
    public function setParams(array $params): void;

    /**
     * @return array<int|string, mixed>
     */
    public function getRecipients(): array;

    public function getTitle(): string;

    public function getRecipientCount(): int;

    public function setManager(RecipientManager $manager): void;

    public function isPublic(): bool;

    public function getPriority(): ?int;

    /**
     * @return array<int|string, mixed>
     */
    public function getParamDefaults(): array;

    public function getFormTemplate(): ?string;

    public function setPriority(?int $priority): void;
}
