<?php

namespace Hgabka\EmailBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\EmailBundle\Repository\EmailLayoutRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use RuntimeException;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @implements TranslatableInterface<EmailLayoutTranslation>
 */
#[ORM\Table(name: 'hg_email_email_layout')]
#[ORM\Entity(repositoryClass: EmailLayoutRepository::class)]
class EmailLayout implements TranslatableInterface
{
    use TimestampableEntity;

    /**
     * @use TranslatableTrait<EmailLayoutTranslation>
     */
    use TranslatableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    /**
     * @var Collection<int, EmailTemplate>
     */
    #[ORM\OneToMany(targetEntity: EmailTemplate::class, mappedBy: 'layout', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $templates;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'layout', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $messages;

    /**
     * @Hgabka\Translations(targetEntity="Hgabka\EmailBundle\Entity\EmailLayoutTranslation")
     *
     * @var Collection<int|string, EmailLayoutTranslation>
     */
    #[Hgabka\Translations(targetEntity: EmailLayoutTranslation::class)]
    protected Collection $translations;

    #[ORM\Column(name: 'styles', type: 'text')]
    protected ?string $styles = null;

    /**
     * constructor.
     */
    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->templates = new ArrayCollection();
        $this->messages = new ArrayCollection();
    }

    /**
     * @throws RuntimeException
     */
    public function __toString(): string
    {
        return (string) $this->getName();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function getName(?string $locale = null): ?string
    {
        return $this->translate($locale)->getName();
    }

    /**
     * @throws RuntimeException
     */
    public function setName(?string $name, ?string $locale = null): self
    {
        $this->translate($locale)->setName($name);

        return $this;
    }

    public function getStyles(): ?string
    {
        return $this->styles;
    }

    public function setStyles(?string $styles): self
    {
        $this->styles = $styles;

        return $this;
    }

    /**
     * @return Collection<int, EmailTemplate>
     */
    public function getTemplates(): Collection
    {
        return $this->templates;
    }

    /**
     * @param Collection<int, EmailTemplate> $templates
     */
    public function setTemplates(Collection $templates): self
    {
        $this->templates = $templates;

        return $this;
    }

    /**
     * Add template.
     */
    public function addTemplate(EmailTemplate $template): self
    {
        if (!$this->templates->contains($template)) {
            $this->templates[] = $template;

            $template->setLayout($this);
        }

        return $this;
    }

    /**
     * Remove template.
     */
    public function removeTemplate(EmailTemplate $template): self
    {
        $this->templates->removeElement($template);

        return $this;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    /**
     * @param Collection<int, Message> $messages
     */
    public function setMessages(Collection $messages): self
    {
        $this->messages = $messages;

        return $this;
    }

    /**
     * Add message.
     */
    public function addMessage(Message $message): self
    {
        if (!$this->messages->contains($message)) {
            $this->messages[] = $message;

            $message->setLayout($this);
        }

        return $this;
    }

    /**
     * Remove message.
     */
    public function removeMessage(Message $message): self
    {
        $this->messages->removeElement($message);

        return $this;
    }

    public static function getTranslationEntityClass(): string
    {
        return EmailLayoutTranslation::class;
    }
}
