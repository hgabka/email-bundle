<?php

namespace Hgabka\EmailBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;

class AbstractQueue
{
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    #[ORM\Column(name: 'retries')]
    protected ?int $retries = 0;

    #[ORM\Column(name: 'status', type: 'string', length: 20)]
    protected ?string $status = QueueStatusEnum::STATUS_INIT;

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @param mixed $id
     */
    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getRetries(): ?int
    {
        return $this->retries;
    }

    public function setRetries(?int $retries): self
    {
        $this->retries = $retries;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;

        return $this;
    }
}
