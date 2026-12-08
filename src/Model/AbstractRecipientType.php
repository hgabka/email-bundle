<?php

namespace Hgabka\EmailBundle\Model;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_key_exists;
use function count;
use function is_array;
use function is_int;

abstract class AbstractRecipientType implements RecipientTypeInterface
{
    protected ?MailBuilder $builder = null;

    protected ?array $params = null;

    protected ?array $staticParams = null;

    protected string|array|null $recipients = null;

    protected ?RecipientManager $manager = null;

    protected ?TranslatorInterface $translator = null;

    protected ?int $priority = null;

    #[Required]
    public function setTranslator(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
    }

    public function getParams(): ?array
    {
        return $this->params;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
        $this->recipients = null;
    }

    public function getBuilder(): ?MailBuilder
    {
        return $this->builder;
    }

    #[Required]
    public function setBuilder(MailBuilder $builder): static
    {
        $this->builder = $builder;

        return $this;
    }

    #[Required]
    public function setManager(RecipientManager $manager): void
    {
        $this->manager = $manager;
    }

    public function createRecipients(): string|array
    {
        $recipients = $this->computeRecipients();
        if (!empty($recipients)) {
            if (!is_array($recipients) || !is_int(key($recipients))) {
                if (isset($recipients['to'])) {
                    return [$recipients];
                }

                $recipients = [['to' => $recipients, 'locale' => null]];
            }

            foreach ($recipients as &$recipient) {
                if (!array_key_exists('to', $recipient)) {
                    $recipient = ['to' => $recipient, 'locale' => null];
                }
            }
        }

        return $recipients;
    }

    public function getRecipients(): array
    {
        if (null === $this->recipients) {
            $this->recipients = $this->createRecipients();
        }

        return $this->recipients;
    }

    public function getRecipientCount(): int
    {
        $recipients = $this->getRecipients();

        return !is_array($recipients) ? 0 : count($recipients);
    }

    public function addFormFields(FormBuilderInterface $formBuilder): void
    {
    }

    public function isPublic(): bool
    {
        return false;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setPriority(?int $priority): void
    {
        $this->priority = $priority;
    }

    public function getStaticParams(): array
    {
        return [];
    }

    public function setStaticParams(array $staticParams): static
    {
        $this->staticParams = $staticParams;
        $this->recipients = null;

        return $this;
    }

    public function getStaticParam(string $name): mixed
    {
        return $this->getStaticParams()[$name] ?? null;
    }

    public function getParamDefaults(): array
    {
        return [];
    }

    public function alterHtmlBody(string $html, array $params, ?string $locale): string
    {
        return $html;
    }

    public function getVariableValues(array $params): array
    {
        return [];
    }

    public function getMessageVariables(): array
    {
        return [];
    }

    public function getFormTemplate(): ?string
    {
        return null;
    }

    abstract protected function computeRecipients(): array|string;

    protected function getRecipientDisplay(mixed $recipient): mixed
    {
        if (!is_array($recipient)) {
            return $recipient;
        }

        if (array_key_exists('to', $recipient)) {
            $recipient = $recipient['to'];
            if (!is_array($recipient)) {
                return $recipient;
            }
        }

        return current($recipient) . ' (' . key($recipient) . ')';
    }

    protected function getRecipientText(?string $email, ?string $name): string
    {
        if (empty($email)) {
            return '';
        }

        if (empty($name)) {
            return $email;
        }

        return $name . ' (' . $email . ')';
    }
}
