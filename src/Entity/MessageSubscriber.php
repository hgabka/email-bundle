<?php

namespace Hgabka\EmailBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\EmailBundle\Repository\MessageSubscriberRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'hg_email_message_subscriber')]
#[ORM\Entity(repositoryClass: MessageSubscriberRepository::class)]
#[UniqueEntity('email')]
class MessageSubscriber
{
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    /**
     * @var Collection<int, MessageListSubscription>
     */
    #[ORM\OneToMany(targetEntity: MessageListSubscription::class, mappedBy: 'subscriber', cascade: ['all'])]
    #[Assert\Valid]
    protected Collection $listSubscriptions;

    #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: true)]
    protected ?string $name = null;

    #[ORM\Column(name: 'email', type: 'string', length: 255, unique: true)]
    #[Assert\Email]
    protected ?string $email = null;

    #[ORM\Column(name: 'locale', type: 'string', length: 2, nullable: true)]
    protected ?string $locale = null;

    #[ORM\Column(name: 'token', type: 'string', length: 255, nullable: true)]
    protected ?string $token = null;

    /**
     * @var null|Collection<int, MessageList>
     */
    protected ?Collection $lists = null;

    public function __construct()
    {
        $this->listSubscriptions = new ArrayCollection();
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;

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

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(?string $token): self
    {
        $this->token = $token;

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

    public function addListSubscription(MessageListSubscription $listSubscription): self
    {
        if (!$this->listSubscriptions->contains($listSubscription)) {
            $this->listSubscriptions[] = $listSubscription;

            $listSubscription->setSubscriber($this);
        }

        return $this;
    }

    public function removeListSubscription(MessageListSubscription $listSubscription): self
    {
        $this->listSubscriptions->removeElement($listSubscription);

        return $this;
    }

    /**
     * @return null|Collection<int, MessageList>
     */
    public function getLists(): ?Collection
    {
        return $this->lists;
    }

    /**
     * @param null|Collection<int, MessageList> $lists
     */
    public function setLists(?Collection $lists): self
    {
        $this->lists = $lists;

        return $this;
    }
}
