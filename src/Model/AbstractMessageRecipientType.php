<?php

namespace Hgabka\EmailBundle\Model;

use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccess;

use function call_user_func;
use function is_callable;

abstract class AbstractMessageRecipientType extends AbstractRecipientType implements MessageRecipientTypeInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getMessageVariables(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $params
     */
    public function alterHtmlBody(string $html, array $params, ?string $locale): string
    {
        return $html;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     *
     * @return array<string, mixed>
     */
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
