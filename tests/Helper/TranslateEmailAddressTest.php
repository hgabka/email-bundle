<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\MailHelper;
use Hgabka\EmailBundle\Helper\RecipientManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Mime\Address;

/**
 * addDefaultParams() hands the sender (an Address) and the recipient (an array) to translateEmailAddress(): both
 * the builder and the recipient manager delegate to the mail helper, which takes an Address, an array or a string.
 */
class TranslateEmailAddressTest extends TestCase
{
    private function recipientManager(): RecipientManager
    {
        $manager = (new ReflectionClass(RecipientManager::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($manager, 'mailHelper'))->setValue($manager, (new ReflectionClass(MailHelper::class))->newInstanceWithoutConstructor());

        return $manager;
    }

    private function builder(): MailBuilder
    {
        $builder = (new ReflectionClass(MailBuilder::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($builder, 'recipientManager'))->setValue($builder, $this->recipientManager());

        return $builder;
    }

    /**
     * @return iterable<string, array{Address|array<string, string>|string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'an Address (the sender of a template or a message)' => [new Address('from@example.test', 'From'), 'from@example.test'];
        yield 'an array of email => name' => [['to@example.test' => 'To'], 'to@example.test'];
        yield 'a plain string' => ['plain@example.test', 'plain@example.test'];
    }

    /**
     * @param Address|array<string, string>|string $address
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('addresses')]
    public function testTheBuilderTranslatesEveryAddressForm(Address|array|string $address, string $email): void
    {
        $this->assertSame($email, $this->builder()->translateEmailAddress($address)->getAddress());
    }

    /**
     * @param Address|array<string, string>|string $address
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('addresses')]
    public function testTheRecipientManagerTranslatesEveryAddressForm(Address|array|string $address, string $email): void
    {
        $this->assertSame($email, $this->recipientManager()->translateEmailAddress($address)->getAddress());
    }
}
