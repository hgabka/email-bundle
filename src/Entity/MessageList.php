<?php

namespace Hgabka\EmailBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\EmailBundle\Repository\MessageListRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use RuntimeException;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * MessageList.
 *
 * @ORM\Table(name="hg_email_message_list")
 *
 * @ORM\Entity(repositoryClass="Hgabka\EmailBundle\Repository\MessageListRepository")
 *
 * @implements TranslatableInterface<MessageListTranslation>
 */
#[ORM\Table(name: 'hg_email_message_list')]
#[ORM\Entity(repositoryClass: MessageListRepository::class)]
class MessageList implements TranslatableInterface
{
    use TimestampableEntity;

    /**
     * @use TranslatableTrait<MessageListTranslation>
     */
    use TranslatableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    /**
     * @var Collection<int|string, MessageListTranslation>
     */
    #[Hgabka\Translations(targetEntity: MessageListTranslation::class)]
    protected Collection $translations;

    /**
     * @var Collection<int, MessageListSubscription>
     */
    #[ORM\OneToMany(targetEntity: MessageListSubscription::class, mappedBy: 'list', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $listSubscriptions;

    /**
     * @var Collection<int, MessageSendList>
     */
    #[ORM\OneToMany(targetEntity: MessageSendList::class, mappedBy: 'list', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $sendLists;

    /**
     * @var Collection<int, EmailCampaign>
     */
    #[ORM\OneToMany(targetEntity: EmailCampaign::class, mappedBy: 'list', cascade: ['all'], orphanRemoval: true)]
    #[Assert\Valid]
    protected Collection $campaigns;

    #[ORM\Column(name: 'is_default', type: 'boolean')]
    protected ?bool $isDefault = false;

    #[ORM\Column(name: 'is_public', type: 'boolean')]
    protected ?bool $isPublic = true;

    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->listSubscriptions = new ArrayCollection();
        $this->sendLists = new ArrayCollection();
        $this->campaigns = new ArrayCollection();
    }

    /**
     * @throws RuntimeException
     */
    public function __toString(): string
    {
        return $this->getName() ?: '';
    }

    /**
     * constructor.
     */
    public static function getTranslationEntityClass(): string
    {
        return MessageListTranslation::class;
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

    public function getisDefault(): ?bool
    {
        return $this->isDefault;
    }

    public function setIsDefault(?bool $isDefault): self
    {
        $this->isDefault = $isDefault;

        return $this;
    }

    public function getIsPublic(): ?bool
    {
        return $this->isPublic;
    }

    public function setIsPublic(?bool $isPublic): self
    {
        $this->isPublic = $isPublic;

        return $this;
    }

    /**
     * @return Collection<int, MessageSendList>
     */
    public function getMessageSendLists(): Collection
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

    /**
     * Add send list.
     */
    public function addSendList(MessageSendList $sendList): self
    {
        if (!$this->sendLists->contains($sendList)) {
            $this->sendLists[] = $sendList;

            $sendList->setList($this);
        }

        return $this;
    }

    /**
     * Remove send list.
     */
    public function removeSendList(MessageSendList $sendList): self
    {
        $this->sendLists->removeElement($sendList);

        return $this;
    }

    /**
     * @return Collection<int, MessageListSubscription>
     */
    public function getListSubscriptions(): Collection
    {
        return $this->listSubscriptions;
    }

    /**
     * @param Collection<int, MessageListSubscription> $listSubscriptions
     */
    public function setListSubscriptions(Collection $listSubscriptions): self
    {
        $this->listSubscriptions = $listSubscriptions;

        return $this;
    }

    /**
     * Add send list.
     */
    public function addListSubscription(MessageListSubscription $listSubscription): self
    {
        if (!$this->listSubscriptions->contains($listSubscription)) {
            $this->listSubscriptions[] = $listSubscription;

            $listSubscription->setList($this);
        }

        return $this;
    }

    /**
     * Remove send list.
     */
    public function removeListSubscription(MessageListSubscription $listSubscription): self
    {
        $this->listSubscriptions->removeElement($listSubscription);

        return $this;
    }
}
