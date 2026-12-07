<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Helper\RecipientManager;
use Symfony\Component\Form\FormBuilderInterface;

interface RecipientTypeInterface
{
    /**
     * @return mixed
     */
    public function getName(): string;

    /**
     * @return mixed
     */
    public function addFormFields(FormBuilderInterface $formBuilder): void;

    /**
     * @return mixed
     */
    public function getParams(): ?array;

    /**
     * @return mixed
     */
    public function getStaticParams(): array;

    /**
     * @param mixed $name
     *
     * @return mixed
     */
    public function getStaticParam($name): mixed;

    /**
     * @param mixed $staticParams
     *
     * @return mixed
     */
    public function setStaticParams($staticParams): static;

    /**
     * @return mixed
     */
    public function setParams(array $params): void;

    /**
     * @return mixed
     */
    public function getRecipients(): array;

    /**
     * @return mixed
     */
    public function getTitle(): string;

    /**
     * @return mixed
     */
    public function getRecipientCount(): int;

    /**
     * @return mixed
     */
    public function setManager(RecipientManager $manager): void;

    /**
     * @return mixed
     */
    public function isPublic(): bool;

    /**
     * @return mixed
     */
    public function getPriority(): ?int;

    public function getParamDefaults(): array;

    public function getFormTemplate(): ?string;

    public function setPriority($priority): void;
}
