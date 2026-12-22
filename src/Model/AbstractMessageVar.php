<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Entity\Message;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractMessageVar implements MessageVarInterface
{
    protected ?TranslatorInterface $translator = null;

    protected ?string $placeholder = null;

    protected ?string $label = null;

    protected ?int $priority = null;

    protected ?string $type = null;

    #[Required]
    public function setTranslator(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getLabel(): string
    {
        $label = $this->label;

        if (empty($label)) {
            $label = $this->translator->trans('message_var_label.' . $this->getKey());
        }

        return $label;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setPriority(?int $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function getPlaceholder(): string
    {
        $placeholder = $this->placeholder;
        if (empty($placeholder)) {
            $placeholder = $this->getKey();
        }

        return $placeholder;
    }

    public function getType(): string
    {
        if (empty($this->type)) {
            return 'inline';
        }

        return $this->type;
    }

    public function isEnabled(?Message $message): bool
    {
        return true;
    }

    protected function getKey(): string
    {
        $fcqn = explode('\\', static::class);
        $class = array_pop($fcqn);

        return Container::underscore(str_replace(['Message', 'Var'], '', $class));
    }
}
