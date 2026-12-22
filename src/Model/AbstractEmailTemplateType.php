<?php

namespace Hgabka\EmailBundle\Model;

use Exception;
use Hgabka\EmailBundle\Annotation\TemplateVar;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Helper\MessageSender;
use ReflectionException;
use ReflectionMethod;
use ReflectionObject;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

use function call_user_func;
use function is_callable;

class AbstractEmailTemplateType implements EmailTemplateTypeInterface
{
    protected ?EmailTemplate $entity = null;

    protected string $comment = '';

    /**
     * @var array<string, array<string, mixed>>
     */
    protected array $variables = [];

    protected string $defaultSubject = '';

    protected string $defaultTextContent = '';

    protected string $defaultHtmlContent = '';

    protected ?string $htmlContent = null;

    protected ?string $defaultFromName = null;

    protected ?string $defaultFromEmail = null;

    protected ?TranslatorInterface $translator = null;

    protected ?ParameterBagInterface $parameterBag = null;

    protected ?MessageSender $messageSender = null;

    /**
     * @var null|array<string, array<string, mixed>>
     */
    protected ?array $variableCache = null;

    protected ?string $locale = null;

    protected ?int $priority = null;

    #[Required]
    public function setTranslator(TranslatorInterface $translator): self
    {
        $this->translator = $translator;

        return $this;
    }

    #[Required]
    public function setMessageSender(MessageSender $messageSender): self
    {
        $this->messageSender = $messageSender;

        return $this;
    }

    #[Required]
    public function setParameterBag(ParameterBagInterface $parameterBag): self
    {
        $this->parameterBag = $parameterBag;

        return $this;
    }

    public function getEntity(): ?EmailTemplate
    {
        return $this->entity;
    }

    public function setEntity(?EmailTemplate $entity): self
    {
        $this->entity = $entity;

        return $this;
    }

    public function getComment(): string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): self
    {
        $this->comment = $comment ?? '';

        return $this;
    }

    public function setHtmlContent(?string $htmlContent): self
    {
        $this->htmlContent = $htmlContent;

        return $this;
    }

    /**
     * @throws ReflectionException
     *
     * @return null|array<string, array<string, mixed>>
     */
    public function getVariables(): ?array
    {
        if (empty($this->variableCache)) {
            $variables = [];
            $refl = new ReflectionObject($this);

            foreach ($refl->getProperties() as $property) {
                $annotation = $this->getPropertyAnnotation($property, TemplateVar::class);
                if ($annotation) {
                    $usName = Container::underscore($property->getName());
                    $placeholder = $annotation->getPlaceholder() ?: $usName;
                    $label = $annotation->getLabel() ?: 'mail_template.' . $this->getKey() . '.variable.' . $usName;
                    $params = [
                        'label' => $label,
                        'value' => $property->getName(),
                    ];

                    if ('block' === $annotation->getType()) {
                        $params['type'] = 'block';
                    }

                    if (null !== $annotation->getSample()) {
                        $params['sample'] = $annotation->getSample();
                    }

                    $variables[$placeholder] = $params;
                }
            }

            foreach ($refl->getMethods() as $method) {
                $annotation = $this->getMethodAnnotation($method, TemplateVar::class);
                if ($annotation) {
                    $usName = Container::underscore(str_replace('get', '', $method->getName()));
                    $placeholder = $annotation->getPlaceholder() ?: $usName;
                    $label = $annotation->getLabel() ?: 'mail_template.' . $this->getKey() . '.variable.' . $usName;
                    $params = [
                        'label' => $label,
                        'value' => [$this, $method->getName()],
                    ];

                    if ('block' === $annotation->getType()) {
                        $params['type'] = 'block';
                    }

                    if (null !== $annotation->getSample()) {
                        $params['sample'] = $annotation->getSample();
                    }

                    $variables[$placeholder] = $params;
                }
            }

            $this->variableCache = empty($this->variables) ? $variables : array_merge($variables, $this->variables);
        }

        return $this->variableCache;
    }

    /**
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     * @throws ReflectionException
     *
     * @return null|array<string, array<string, mixed>>
     */
    public function getVariableValues(): ?array
    {
        $vars = [];
        $accessor = PropertyAccess::createPropertyAccessor();

        foreach ($this->getVariables() as $key => $varData) {
            $vars[$key] = $varData;
            if (isset($vars[$key]['value'])) {
                $v = $vars[$key]['value'];
                $vars[$key]['value'] = (string) (is_callable($v) ? call_user_func($v) : $accessor->getValue($this, $v));
            }
        }

        return $vars;
    }

    /**
     * @return null|array<string, array<string, mixed>|string>
     */
    public function getSampleValues(): ?array
    {
        return null;
    }

    public function getDefaultSubject(): string
    {
        return $this->defaultSubject;
    }

    public function getDefaultTextContent(): string
    {
        return $this->defaultTextContent;
    }

    public function getDefaultHtmlContent(): string
    {
        return $this->defaultHtmlContent;
    }

    public function getDefaultFromName(): ?string
    {
        return $this->defaultFromName;
    }

    public function setDefaultFromName(?string $fromName): self
    {
        $this->defaultFromName = $fromName;

        return $this;
    }

    public function getDefaultFromEmail(): ?string
    {
        return $this->defaultFromEmail;
    }

    public function setDefaultFromEmail(?string $fromEmail): self
    {
        $this->defaultFromEmail = $fromEmail;

        return $this;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultRecipients(): ?array
    {
        return [];
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function getTitle(): string
    {
        return $this->translator->trans('mail_template.' . $this->getKey() . '.title');
    }

    public function isPublic(): bool
    {
        return true;
    }

    public function isToEditable(): bool
    {
        return true;
    }

    public function isCcEditable(): bool
    {
        return true;
    }

    public function isBccEditable(): bool
    {
        return true;
    }

    public function isSenderEditable(): bool
    {
        return true;
    }

    public function getSenderText(): ?string
    {
        return null;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultCc(): ?array
    {
        return null;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getDefaultBcc(): ?array
    {
        return null;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setPriority(?int $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    /**
     * @param null|array<string, mixed> $paramArray
     *
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     */
    public function setParameters(?array $paramArray): self
    {
        if (!empty($paramArray)) {
            $accessor =
                PropertyAccess::createPropertyAccessorBuilder()
                              ->enableExceptionOnInvalidIndex()
                              ->getPropertyAccessor()
            ;
            foreach ($paramArray as $key => $value) {
                $accessor->setValue($this, $key, $value);
            }
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $paramArray
     * @param array<string, mixed> $sendParams
     *
     * @throws Exception
     */
    public function send(array $paramArray = [], array $sendParams = [], ?string $locale = null): int|false
    {
        $this->setParameters($paramArray);

        return $this->messageSender->sendTemplateMail($this, [], $sendParams, $locale);
    }

    public function alterEmail(Email $email): void
    {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $name
     *
     * @return null|T
     */
    protected function getPropertyAnnotation(ReflectionProperty $property, string $name): ?object
    {
        $attributes = $property->getAttributes($name);
        if (!empty($attributes)) {
            foreach ($attributes as $attribute) {
                if ($name === $attribute->getName()) {
                    return new $name(...$attribute->getArguments());
                }
            }
        }

        return null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $name
     *
     * @return null|T
     */
    protected function getMethodAnnotation(ReflectionMethod $method, string $name): ?object
    {
        $attributes = $method->getAttributes($name);

        if (!empty($attributes)) {
            foreach ($attributes as $attribute) {
                if ($name === $attribute->getName()) {
                    return new $name(...$attribute->getArguments());
                }
            }
        }

        return null;
    }

    protected function getKey(): string
    {
        $fcqn = explode('\\', static::class);
        $class = array_pop($fcqn);

        return Container::underscore(str_replace(['Email', 'Template', 'Type'], '', $class));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws \InvalidArgumentException
     */
    protected function trans(string $id, array $params = [], string $domain = 'messages'): string
    {
        return $this->translator->trans($id, $params, $domain, $this->locale);
    }
}
