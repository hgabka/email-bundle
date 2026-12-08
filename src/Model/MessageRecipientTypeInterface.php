<?php

namespace Hgabka\EmailBundle\Model;

interface MessageRecipientTypeInterface extends RecipientTypeInterface
{
    public function getMessageVariables(): array;

    public function getVariableValues(array $params): array;

    public function alterHtmlBody(string $html, array $params, ?string $locale): string;
}
