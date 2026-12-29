<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Hgabka\EmailBundle\Annotation\TemplateVar;
use Hgabka\EmailBundle\Helper\TemplateSampleValues;
use Hgabka\EmailBundle\Tests\Fixtures\OrderEmailTemplateType;
use Hgabka\EmailBundle\Tests\Fixtures\WelcomeEmailTemplateType;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @coversNothing
 */
class TemplateSampleValuesTest extends TestCase
{
    public function testTheSampleOfTheAttributeIsPartOfTheVariable(): void
    {
        $var = new TemplateVar('Label', 'placeholder', 'block', 'ABC');
        $this->assertSame('ABC', $var->getSample());
        $this->assertSame('X', $var->setSample('X')->getSample());
        $this->assertNull(new TemplateVar('Label')->getSample());

        $variables = new OrderEmailTemplateType()->getVariables();
        $this->assertSame('ABC-1234', $variables['order_number']['sample']);
        $this->assertArrayNotHasKey('sample', $variables['customer']);
        // the variables of a type without samples are unchanged
        $this->assertSame(['label' => 'Recipient name', 'value' => 'userName'], new WelcomeEmailTemplateType()->getVariables()['name']);
    }

    public function testValueOfTheTypeThenSampleThenTheLabel(): void
    {
        $values = $this->resolver()->resolve(new OrderEmailTemplateType(), 'hu');

        $this->assertSame('99 Ft', $values['total']['value'], 'getSampleValues() beats the attribute');
        $this->assertSame('ABC-1234', $values['order_number']['value'], 'the attribute');
        $this->assertSame('«hu:Customer name»', $values['customer']['value'], 'the label, translated into the locale');
        $this->assertSame('<ul><li>Cipő</li></ul>', $values['items']['value'], 'the [value => ...] form');
    }

    public function testTheTypeOfAVariableIsKeptAndUnknownPlaceholdersAreIgnored(): void
    {
        $values = $this->resolver()->resolve(new OrderEmailTemplateType());

        $this->assertSame('block', $values['items']['type']);
        $this->assertArrayNotHasKey('type', $values['customer']);
        $this->assertArrayNotHasKey('unknown', $values);
        $this->assertEqualsCanonicalizing(['order_number', 'customer', 'items', 'total'], array_keys($values));
    }

    public function testNoGetterIsCalled(): void
    {
        // the getters of OrderEmailTemplateType throw: resolving would fail if one was called
        $this->assertCount(4, $this->resolver()->resolve(new OrderEmailTemplateType()));
    }

    public function testAnOrdinaryTypeGetsItsLabels(): void
    {
        $values = $this->resolver()->resolve(new WelcomeEmailTemplateType(), 'en');

        $this->assertSame('«en:Recipient name»', $values['name']['value']);
        $this->assertSame('«en:mail_template.welcome.variable.order_number»', $values['order_number']['value']);
        $this->assertNull(new WelcomeEmailTemplateType()->getSampleValues());
    }

    private function resolver(): TemplateSampleValues
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string => ($locale ?? '-') . ':' . $id);

        return new TemplateSampleValues($translator);
    }
}
