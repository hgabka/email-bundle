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

    /**
     * @var null|array<int|string, mixed>
     */
    protected ?array $params = null;

    /**
     * @var null|array<string, mixed>
     */
    protected ?array $staticParams = null;

    /**
     * @var null|array<int|string, mixed>
     */
    protected ?array $recipients = null;

    protected ?RecipientManager $manager = null;

    protected ?TranslatorInterface $translator = null;

    protected ?int $priority = null;

    #[Required]
    public function setTranslator(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getParams(): ?array
    {
        return $this->params;
    }

    /**
     * @param array<int|string, mixed> $params
     */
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

    /**
     * @return array<int|string, mixed>
     */
    public function createRecipients(): array
    {
        $recipients = $this->computeRecipients();
        if (empty($recipients)) {
            return [];
        }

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

        return $recipients;
    }

    /**
     * @return array<int|string, mixed>
     */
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

        return count($recipients);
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

    /**
     * @return array<int|string, mixed>
     */
    public function getStaticParams(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $staticParams
     */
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

    /**
     * @return array<int|string, mixed>
     */
    public function getParamDefaults(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $params
     */
    public function alterHtmlBody(string $html, array $params, ?string $locale): string
    {
        return $html;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getVariableValues(array $params): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMessageVariables(): array
    {
        return [];
    }

    public function getFormTemplate(): ?string
    {
        return null;
    }

    /**
     * @return array<int|string, mixed>|string
     */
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
