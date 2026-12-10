<?php

namespace Hgabka\EmailBundle\Model;

interface MessageRecipientTypeInterface extends RecipientTypeInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getMessageVariables(): array;

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getVariableValues(array $params): array;

    /**
     * @param array<string, mixed> $params
     */
    public function alterHtmlBody(string $html, array $params, ?string $locale): string;
}
