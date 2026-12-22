<?php

namespace Hgabka\EmailBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\EmailBundle\Repository\EmailTemplateRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use RuntimeException;

/**
 * @implements TranslatableInterface<EmailTemplateTranslation>
 */
#[ORM\Table(name: 'hg_email_email_template')]
#[ORM\Entity(repositoryClass: EmailTemplateRepository::class)]
class EmailTemplate implements TranslatableInterface
{
    use TimestampableEntity;

    /**
     * @use TranslatableTrait<EmailTemplateTranslation>
     */
    use TranslatableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    /**
     * @Hgabka\Translations(targetEntity="Hgabka\EmailBundle\Entity\EmailTemplateTranslation")
     *
     * @var Collection<int|string, EmailTemplateTranslation>
     */
    #[Hgabka\Translations(targetEntity: EmailTemplateTranslation::class)]
    protected Collection $translations;

    #[ORM\Column(name: 'type', type: 'text', nullable: true)]
    protected ?string $type = null;

    #[ORM\ManyToOne(targetEntity: EmailLayout::class, cascade: ['persist'], inversedBy: 'templates')]
    #[ORM\JoinColumn(name: 'email_layout_id', referencedColumnName: 'id', onDelete: 'SET NULL')]
    protected ?EmailLayout $layout = null;

    /**
     * @var null|array<int|string, array<string, mixed>>
     */
    #[ORM\Column(name: 'to_data', type: 'json', nullable: true)]
    protected ?array $toData = null;

    /**
     * @var null|array<int|string, array<string, mixed>>
     */
    #[ORM\Column(name: 'cc_data', type: 'json', nullable: true)]
    protected ?array $ccData = null;

    /**
     * @var null|array<int|string, array<string, mixed>>
     */
    #[ORM\Column(name: 'bcc_data', type: 'json', nullable: true)]
    protected ?array $bccData = null;

    /**
     * constructor.
     */
    public function __construct()
    {
        $this->translations = new ArrayCollection();
    }

    public function __toString(): string
    {
        return 'Email sablon';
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
    public function getComment(?string $locale = null): ?string
    {
        return $this->translate($locale)->getComment();
    }

    /**
     * @throws RuntimeException
     */
    public function setComment(?string $comment, ?string $locale = null): self
    {
        $this->translate($locale)->setComment($comment);

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getLayout(): ?EmailLayout
    {
        return $this->layout;
    }

    public function setLayout(?EmailLayout $layout): self
    {
        $this->layout = $layout;

        return $this;
    }

    public function isSystem(): bool
    {
        return !empty($this->type);
    }

    public static function getTranslationEntityClass(): string
    {
        return EmailTemplateTranslation::class;
    }

    /**
     * @throws RuntimeException
     */
    public function getFromName(?string $lang = null): ?string
    {
        return $this->translate($lang)->getFromName();
    }

    /**
     * @throws RuntimeException
     */
    public function getFromEmail(?string $lang = null): ?string
    {
        return $this->translate($lang)->getFromEmail();
    }

    /**
     * @return null|array<int|string, array<string, mixed>>
     */
    public function getToData(): ?array
    {
        return $this->toData;
    }

    /**
     * @param null|array<int|string, array<string, mixed>> $toData
     */
    public function setToData(?array $toData): static
    {
        $this->toData = $toData;

        return $this;
    }

    /**
     * @return null|array<int|string, array<string, mixed>>
     */
    public function getCcData(): ?array
    {
        return $this->ccData;
    }

    /**
     * @param null|array<int|string, array<string, mixed>> $ccData
     */
    public function setCcData(?array $ccData): static
    {
        $this->ccData = $ccData;

        return $this;
    }

    /**
     * @return null|array<int|string, array<string, mixed>>
     */
    public function getBccData(): ?array
    {
        return $this->bccData;
    }

    /**
     * @param null|array<int|string, array<string, mixed>> $bccData
     */
    public function setBccData(?array $bccData): static
    {
        $this->bccData = $bccData;

        return $this;
    }
}
