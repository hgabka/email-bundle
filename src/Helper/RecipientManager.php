<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Form\Type\MessageRecipientFormType;
use Hgabka\EmailBundle\Form\Type\TemplateRecipientFormType;
use Hgabka\EmailBundle\Model\EmailTemplateRecipientTypeInterface;
use Hgabka\EmailBundle\Model\MessageRecipientTypeInterface;
use Hgabka\EmailBundle\Model\RecipientTypeInterface;
use InvalidArgumentException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_key_exists;
use function in_array;
use function is_string;

class RecipientManager
{
    public const string RECIPIENT_TYPE_TO = 'to';
    public const string RECIPIENT_TYPE_CC = 'cc';
    public const string RECIPIENT_TYPE_BCC = 'bcc';

    /** @var array<class-string, EmailTemplateRecipientTypeInterface> */
    protected array $templateRecipientTypes = [];

    /** @var array<class-string, MessageRecipientTypeInterface> */
    protected array $messageRecipientTypes = [];

    /**
     * @var null|array{email_template: list<class-string>, message: list<class-string>}
     */
    protected ?array $excludedRecipientClasses = null;

    /**
     * @var null|iterable<EmailTemplateRecipientTypeInterface>
     */
    private ?iterable $pendingTemplateRecipientTypes;

    /**
     * @var null|iterable<MessageRecipientTypeInterface>
     */
    private ?iterable $pendingMessageRecipientTypes;

    /**
     * RecipientManager constructor.
     *
     * @param null|array{email_template: list<class-string>, message: list<class-string>} $excludedRecipientClasses
     * @param iterable<MessageRecipientTypeInterface>                                     $messageRecipientTypes
     * @param iterable<EmailTemplateRecipientTypeInterface>                               $templateRecipientTypes
     */
    public function __construct(
        protected Registry $doctrine,
        protected TranslatorInterface $translator,
        protected FormFactoryInterface $formFactory,
        protected TemplateTypeManager $templateTypeManager,
        protected MailHelper $mailHelper,
        ?array $excludedRecipientClasses,
        iterable $templateRecipientTypes = [],
        iterable $messageRecipientTypes = [],
    ) {
        $this->pendingTemplateRecipientTypes = $templateRecipientTypes;
        $this->pendingMessageRecipientTypes = $messageRecipientTypes;

        $this->excludedRecipientClasses = $excludedRecipientClasses;
    }

    public function addTemplateRecipientType(EmailTemplateRecipientTypeInterface $type, ?int $priority = null): void
    {
        $this->loadTypes();
        $this->registerType($this->templateRecipientTypes, $type, $priority);
    }

    public function addMessageRecipientType(MessageRecipientTypeInterface $type, ?int $priority = null): void
    {
        $this->loadTypes();
        $this->registerType($this->messageRecipientTypes, $type, $priority);
    }

    public function getTemplateRecipientType(?string $type = null): ?EmailTemplateRecipientTypeInterface
    {
        $this->loadTypes();

        return !empty($type) ? ($this->templateRecipientTypes[$type] ?? null) : null;
    }

    public function getMessageRecipientType(?string $type = null): ?MessageRecipientTypeInterface
    {
        $this->loadTypes();

        return !empty($type) ? ($this->messageRecipientTypes[$type] ?? null) : null;
    }

    /**
     * @throws InvalidOptionsException
     */
    public function createTemplateRecipientTypeFormBuilder(string $name, string $type, bool $removable = true, ?string $label = null): ?FormBuilderInterface
    {
        $recipientType = $this->getTemplateRecipientType($type);
        if (null === $recipientType) {
            return null;
        }
        $type = clone $recipientType;

        $params = array_merge($type->getParamDefaults(), (array) $type->getParams());
        $params['type'] = $type::class;

        $builder = $this->formFactory->createNamedBuilder($name, TemplateRecipientFormType::class, $params, [
            'block_title' => $label,
            'removable' => $removable,
            'recipient_type' => $type,
            'data_class' => null,
        ]);
        $type->addFormFields($builder);

        return $builder;
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidOptionsException
     */
    public function createMessageRecipientTypeFormBuilder(string $name, string $type): FormBuilderInterface
    {
        $recipientType = $this->getMessageRecipientType($type);
        if (null === $recipientType) {
            throw new InvalidArgumentException(sprintf('Unknown message recipient type "%s"', $type));
        }
        $type = clone $recipientType;

        $params = array_merge($type->getParamDefaults(), (array) $type->getParams());
        $params['type'] = $type::class;

        $builder = $this->formFactory->createNamedBuilder($name, MessageRecipientFormType::class, $params, [
            'recipient_type' => $type,
            'data_class' => null,
        ]);
        $type->addFormFields($builder);

        return $builder;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<string, string>
     */
    public function getTemplateRecipientTypeChoices(): array
    {
        $this->loadTypes();

        $choices = [];
        foreach ($this->templateRecipientTypes as $class => $type) {
            if ($type->isPublic()) {
                if (in_array($class, $this->excludedRecipientClasses['email_template'], true)) {
                    continue;
                }
                $choices[$this->translator->trans($type->getName())] = $class;
            }
        }

        return $choices;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<string, string>
     */
    public function getMessageRecipientTypeChoices(): array
    {
        $this->loadTypes();

        $choices = [];
        foreach ($this->messageRecipientTypes as $class => $type) {
            if ($type->isPublic()) {
                if (in_array($class, $this->excludedRecipientClasses['message'], true)) {
                    continue;
                }
                $choices[$this->translator->trans($type->getName())] = $class;
            }
        }

        return $choices;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getToDataByTemplate(EmailTemplate $template): ?array
    {
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        $defRec = $templateType->getDefaultRecipients();

        if (empty($defRec)) {
            return $template->getToData();
        }

        if (isset($defRec['type'])) {
            $defRec = [$defRec];
        }

        $storedData = $template->getToData();

        // Nothing stored for the template: the recipients are the type's defaults.
        if (empty($storedData)) {
            $toData = [];
            foreach ($defRec as $defRecData) {
                $defRecType = clone $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }

            return $toData;
        }

        // The stored recipients win. The type's default params are the base of the stored entry of
        // the same type, so params known only at send time (e.g. the sender of a form) are kept.
        $defaultParams = [];
        foreach ($defRec as $defRecData) {
            $defaultParams[$defRecData['type']] = array_merge($defaultParams[$defRecData['type']] ?? [], $defRecData['params'] ?? []);
        }

        $toData = [];
        foreach ($storedData as $td) {
            $storedType = $td['type'] ?? null;
            $recipientType = $this->getTemplateRecipientType($storedType);
            if (!$recipientType) {
                continue;
            }

            $params = array_merge($defaultParams[$storedType] ?? [], $td);
            unset($params['type']);
            $recipientType = clone $recipientType;
            $recipientType->setParams($params);
            $toData[] = $recipientType;
        }

        return $toData;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getCcDataByTemplate(EmailTemplate $template): array
    {
        $toData = [];
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        if (!empty($templateType->getDefaultCc())) {
            $defRec = $templateType->getDefaultCc();
            if (isset($defRec['type'])) {
                $defRec = [$defRec];
            }
            foreach ($defRec as $defRecData) {
                $defRecType = $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }
        }

        return $toData;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getBccDataByTemplate(EmailTemplate $template): array
    {
        $toData = [];
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        if (!empty($templateType->getDefaultBcc())) {
            $defRec = $templateType->getDefaultBcc();
            if (isset($defRec['type'])) {
                $defRec = [$defRec];
            }
            foreach ($defRec as $defRecData) {
                $defRecType = $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }
        }

        return $toData;
    }

    /**
     * @param array<string, mixed> $defaultTo
     * @param array<string, mixed> $sendParams
     *
     * @throws InvalidArgumentException
     *
     * @return array<int|string, mixed>
     */
    public function getTemplateParamTos(array $sendParams, EmailTemplate $template, ?string $locale, array $defaultTo): array
    {
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        if (!empty($sendParams['to'])) {
            $toData = $sendParams['to'];
        } else {
            if (!$templateType->isToEditable()) {
                throw new InvalidArgumentException('The template type ' . $templateType::class . ' has no recipient set. Provide recipient for the email.');
            }

            $toData = $this->getToDataByTemplate($template);
        }

        return $this->getTosByData($toData, $locale, $defaultTo);
    }

    /**
     * @param null|array<int|string, array<string, mixed>>|RecipientTypeInterface|string $ccData
     * @param array<string, mixed>                                                       $defaultTo
     *
     * @return array<int|string, mixed>
     */
    public function composeCc(array|string|RecipientTypeInterface|null $ccData, ?string $locale, array $defaultTo): array
    {
        $paramCc = [];
        if (empty($ccData)) {
            return $paramCc;
        }

        $ccData = $this->getTosByData($ccData, $locale, $defaultTo);
        foreach ($ccData as $ccRow) {
            $paramTo = $ccRow['to'];
            $to = $this->translateEmailAddress($paramTo);

            $paramCc[] = $to;
        }

        return $paramCc;
    }

    /**
     * email cím formázás.
     *
     * @param Address|array<int|string, null|Address|string>|string $address
     */
    public function translateEmailAddress(Address|array|string $address): Address
    {
        return $this->mailHelper->translateEmailAddress($address);
    }

    /**
     * @param null|array<int|string, mixed>|RecipientTypeInterface|string $toData
     *
     * @return null|array<int|string, mixed>|false
     */
    public function getToArray(array|string|RecipientTypeInterface|null $toData, ?string $locale): array|false|null
    {
        if (empty($toData)) {
            return false;
        }

        if (is_string($toData)) {
            return [
                ['to' => $toData, 'locale' => $locale],
            ];
        }

        if ($toData instanceof RecipientTypeInterface) {
            return $toData->getRecipients();
        }

        reset($toData);

        if (isset($toData['to'])) {
            return [
                $toData,
            ];
        }

        if (isset($toData['type'])) {
            $type = $this->hasTemplateRecipientType($toData['type']) ? $this->getTemplateRecipientType($toData['type']) : $this->getMessageRecipientType($toData['type']);
            if (!$type) {
                return null;
            }
            unset($toData['type']);

            $type->setParams($toData);

            return $type->getRecipients();
        }

        if (is_string(current($toData))) {
            return [
                ['to' => $toData, 'locale' => $locale],
            ];
        }

        return null;
    }

    protected function hasTemplateRecipientType(string $type): bool
    {
        $this->loadTypes();

        return array_key_exists($type, $this->templateRecipientTypes);
    }

    protected function hasMessageRecipientType(string $type): bool
    {
        $this->loadTypes();

        return array_key_exists($type, $this->messageRecipientTypes);
    }

    /**
     * @param array<string, mixed>                                        $defaultTo
     * @param null|array<int|string, mixed>|RecipientTypeInterface|string $toData
     *
     * @return array<int|string, mixed>
     */
    protected function getTosByData(array|string|RecipientTypeInterface|null $toData, ?string $locale, array $defaultTo): array
    {
        $toArray = $this->getToArray($toData, $locale);

        if (false === $toArray) {
            return $defaultTo;
        }

        if (null !== $toArray) {
            return $toArray;
        }

        if (!is_array($toData)) {
            return [];
        }

        $result = [];
        foreach ($toData as $data) {
            $toArray = $this->getToArray($data, $locale);

            if ($toArray) {
                foreach ($toArray as $to) {
                    $result[] = $to;
                }
            }
        }

        return $result;
    }

    private function loadTypes(): void
    {
        if (null !== $this->pendingTemplateRecipientTypes) {
            $pending = $this->pendingTemplateRecipientTypes;
            $this->pendingTemplateRecipientTypes = null;
            foreach ($pending as $type) {
                $this->registerType($this->templateRecipientTypes, $type);
            }
        }

        if (null !== $this->pendingMessageRecipientTypes) {
            $pending = $this->pendingMessageRecipientTypes;
            $this->pendingMessageRecipientTypes = null;
            foreach ($pending as $type) {
                $this->registerType($this->messageRecipientTypes, $type);
            }
        }
    }

    /**
     * @param array<class-string, EmailTemplateRecipientTypeInterface|MessageRecipientTypeInterface> $types
     */
    /**
     * @template T of EmailTemplateRecipientTypeInterface|MessageRecipientTypeInterface
     *
     * @param array<class-string, T> $types
     * @param T                      $type
     */
    private function registerType(array &$types, EmailTemplateRecipientTypeInterface|MessageRecipientTypeInterface $type, ?int $priority = null): void
    {
        if (null === $type->getPriority() && null !== $priority) {
            $type->setPriority($priority);
        }

        $types[$type::class] = $type;

        // uasort is stable (PHP 8), so equal priorities keep the tag priority order
        uasort($types, static function ($type1, $type2) {
            return ($type2->getPriority() ?? 0) <=> ($type1->getPriority() ?? 0);
        });
    }
}
