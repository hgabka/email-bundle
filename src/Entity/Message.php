<?php

namespace Hgabka\EmailBundle\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\EmailBundle\Enum\MessageStatusEnum;
use Hgabka\EmailBundle\Repository\MessageRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Validator\Constraints as Assert;

use function in_array;

/**
 * @implements TranslatableInterface<MessageTranslation>
 */
#[ORM\Table(name: 'hg_email_message')]
#[ORM\Entity(repositoryClass: MessageRepository::class)]
class Message implements TranslatableInterface
{
    use TimestampableEntity;

    /**
     * @use TranslatableTrait<MessageTranslation>
     */
    use TranslatableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    /**
     * @Hgabka\Translations(targetEntity="Hgabka\EmailBundle\Entity\MessageTranslation")
     *
     * @var Collection<int|string, MessageTranslation>
     */
    #[Hgabka\Translations(targetEntity: MessageTranslation::class)]
    protected Collection $translations;

    /**
     * @var Collection<int, MessageSendList>
     */
    #[ORM\OneToMany(targetEntity: MessageSendList::class, mappedBy: 'message', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $sendLists;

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

    #[ORM\Column(name: 'send_at', type: 'datetime_immutable', nullable: true)]
    protected ?DateTimeImmutable $sendAt = null;

    #[ORM\Column(name: 'sent_at', type: 'datetime_immutable', nullable: true)]
    protected ?DateTimeImmutable $sentAt = null;

    #[ORM\Column(name: 'status', type: 'string', length: 20)]
    protected ?string $status = MessageStatusEnum::STATUS_INIT;

    #[ORM\ManyToOne(targetEntity: EmailLayout::class, cascade: ['persist'], inversedBy: 'messages')]
    #[ORM\JoinColumn(name: 'email_layout_id', referencedColumnName: 'id', onDelete: 'SET NULL')]
    protected ?EmailLayout $layout = null;

    #[ORM\Column(name: 'sent_mail', type: 'integer')]
    protected ?int $sentMail = 0;

    #[ORM\Column(name: 'sent_success', type: 'integer')]
    protected ?int $sentSuccess = 0;

    #[ORM\Column(name: 'sent_fail', type: 'integer')]
    protected ?int $sentFail = 0;

    #[ORM\Column(name: 'is_simple', type: 'boolean')]
    protected ?bool $isSimple = false;

    #[ORM\Column(name: 'locale', type: 'string', length: 2, nullable: true)]
    protected ?string $locale = null;

    /**
     * constructor.
     */
    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->sendLists = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): static
    {
        $this->id = $id;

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

    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function setType(?string $status): static
    {
        if (!in_array($status, MessageStatusEnum::getAvailableStatuses(), true)) {
            throw new InvalidArgumentException('Invalid type');
        }

        $this->status = $status;

        return $this;
    }

    public function getSendAt(): ?DateTimeImmutable
    {
        return $this->sendAt;
    }

    public function setSendAt(?DateTimeImmutable $sendAt = null): self
    {
        $this->sendAt = $sendAt;

        return $this;
    }

    public function getSentMail(): ?int
    {
        return $this->sentMail;
    }

    public function setSentMail(?int $sentMail): self
    {
        $this->sentMail = $sentMail;

        return $this;
    }

    public function getSentSuccess(): ?int
    {
        return $this->sentSuccess;
    }

    public function setSentSuccess(?int $sentSuccess): self
    {
        $this->sentSuccess = $sentSuccess;

        return $this;
    }

    public function getSentFail(): ?int
    {
        return $this->sentFail;
    }

    public function setSentFail(?int $sentFail): self
    {
        $this->sentFail = $sentFail;

        return $this;
    }

    public function getisSimple(): ?bool
    {
        return $this->isSimple;
    }

    public function setIsSimple(?bool $isSimple): self
    {
        $this->isSimple = $isSimple;

        return $this;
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

    /**
     * @return Collection<int, MessageSendList>
     */
    public function getSendLists(): Collection
    {
        return $this->sendLists;
    }

    /**
     * @param Collection<int, MessageSendList> $sendLists
     */
    public function setSendLists(Collection $sendLists): self
    {
        $this->sendLists = $sendLists;

        return $this;
    }

    public function addSendList(MessageSendList $sendList): self
    {
        if (!$this->sendLists->contains($sendList)) {
            $this->sendLists[] = $sendList;

            $sendList->setMessage($this);
        }

        return $this;
    }

    public function removeSendList(MessageSendList $sendList): self
    {
        $this->sendLists->removeElement($sendList);

        return $this;
    }

    public static function getTranslationEntityClass(): string
    {
        return MessageTranslation::class;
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
    public function setToData(?array $toData): self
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
    public function setCcData(?array $ccData): self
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

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(?DateTimeImmutable $sentAt): self
    {
        $this->sentAt = $sentAt;

        return $this;
    }

    public function isPrepareable(): bool
    {
        return MessageStatusEnum::STATUS_INIT === $this->getStatus() || null === $this->getId();
    }

    public function isUnprepareable(): bool
    {
        return in_array($this->getStatus(), [MessageStatusEnum::STATUS_KULDENDO, MessageStatusEnum::STATUS_FOLYAMATBAN], true);
    }

    public function isBeingSent(): bool
    {
        return in_array($this->getStatus(), [MessageStatusEnum::STATUS_ELKULDVE, MessageStatusEnum::STATUS_FOLYAMATBAN], true);
    }

    public function isPrepared(): bool
    {
        return MessageStatusEnum::STATUS_KULDENDO === $this->getStatus();
    }

    /**
     * @return array<string, mixed>
     */
    public function getSendTime(): array
    {
        if (null === $this->sendAt) {
            return [
                'type' => 'now',
                'time' => null,
            ];
        }

        return [
            'type' => 'later',
            'time' => $this->sendAt,
        ];
    }

    /**
     * @param null|array<string, mixed> $data
     */
    public function setSendTime(?array $data): self
    {
        if (!isset($data['type']) || 'now' === $data['type']) {
            $this->setSendAt();
        } else {
            $this->setSendAt($data['time']);
        }

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function getSubject(?string $locale = null): ?string
    {
        return $this->translate($locale)->getSubject();
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStatusDisplay(): string
    {
        $choices = MessageStatusEnum::getStatusTextChoices();

        return $choices[$this->getStatus()] ?? '';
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
    public function getFromName(?string $locale = null): ?string
    {
        return $this->translate($locale)->getFromName();
    }

    /**
     * @throws RuntimeException
     */
    public function getFromEmail(?string $locale = null): ?string
    {
        return $this->translate($locale)->getFromEmail();
    }
}
