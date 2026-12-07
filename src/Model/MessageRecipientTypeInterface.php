<?php

namespace Hgabka\EmailBundle\Model;

interface MessageRecipientTypeInterface extends RecipientTypeInterface
{
    public function getMessageVariables(): array;

    public function getVariableValues($params): array;

    public function alterHtmlBody($html, $params, $locale): string;
}
