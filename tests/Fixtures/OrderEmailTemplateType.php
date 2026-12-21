<?php

namespace Hgabka\EmailBundle\Tests\Fixtures;

use Hgabka\EmailBundle\Annotation\TemplateVar;
use Hgabka\EmailBundle\Model\AbstractEmailTemplateType;
use LogicException;

/**
 * Every getter needs an order, like a real type: calling one without data is an error.
 */
class OrderEmailTemplateType extends AbstractEmailTemplateType
{
    #[TemplateVar(label: 'Order number', placeholder: 'order_number', sample: 'ABC-1234')]
    public function getOrderNumber(): string
    {
        throw new LogicException('No order');
    }

    #[TemplateVar(label: 'Customer name', placeholder: 'customer')]
    public function getCustomer(): string
    {
        throw new LogicException('No order');
    }

    #[TemplateVar(label: 'Items', placeholder: 'items', type: 'block')]
    public function getItems(): string
    {
        throw new LogicException('No order');
    }

    #[TemplateVar(label: 'Total', placeholder: 'total', sample: '1 Ft')]
    public function getTotal(): string
    {
        throw new LogicException('No order');
    }

    public function getSampleValues(): ?array
    {
        return [
            'total' => '99 Ft',
            'items' => ['value' => '<ul><li>Cipő</li></ul>'],
            'unknown' => 'is ignored',
        ];
    }
}
