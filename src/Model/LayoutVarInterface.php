<?php

namespace Hgabka\EmailBundle\Model;

use Symfony\Component\Mime\Email;

interface LayoutVarInterface
{
    public function getPlaceholder(): string;

    public function getLabel(): ?string;

    /**
     * @param null|array<string, mixed> $params
     */
    public function getValue(
        ?string $layoutHtml,
        ?string $bodyHtml,
        ?Email $mail,
        ?array $params,
        ?string $locale,
        bool $webversion = false,
    ): ?string;

    public function setPriority(?int $priority): self;

    public function getPriority(): ?int;

    /**
     * @param null|array<string, mixed> $params
     */
    public function isEnabled(
        ?string $layoutHtml,
        ?string $bodyHtml,
        ?Email $mail,
        ?array $params,
        ?string $locale,
        bool $webversion = false,
    ): bool;
}
