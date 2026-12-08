<?php

namespace Hgabka\EmailBundle\Model;

use Symfony\Component\PropertyAccess\PropertyAccess;

use function call_user_func;
use function is_callable;

abstract class AbstractMessageRecipientType extends AbstractRecipientType implements MessageRecipientTypeInterface
{
    public function getMessageVariables(): array
    {
        return [];
    }

    public function alterHtmlBody(string $html, array $params, ?string $locale): string
    {
        return $html;
    }

    public function getVariableValues(array $params): array
    {
        if (empty($this->getMessageVariables())) {
            return [];
        }
        $result = [];
        $accessor = PropertyAccess::createPropertyAccessor();

        foreach ($this->getMessageVariables() as $placeholder => $varData) {
            if (empty($varData['value'])) {
                continue;
            }

            $result[$placeholder] = is_callable($varData['value']) ? call_user_func($varData['value'], $params) : $accessor->getValue($params, '[' . $varData['value'] . ']');
        }

        return $result;
    }

    public function getFormTemplate(): ?string
    {
        return null;
    }
}
