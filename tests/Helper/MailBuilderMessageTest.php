<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Message\UnsubscribeLinkMessageVar;
use Hgabka\EmailBundle\Message\UnsubscribeUrlMessageVar;
use Hgabka\EmailBundle\Model\AbstractMessageRecipientType;
use Hgabka\EmailBundle\Recipient\SubscriberRecipientTypeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mail of a message (a newsletter): subject, body, the variables of the message and of the sender and recipient.
 *
 * @coversNothing
 */
class MailBuilderMessageTest extends TestCase
{
    use BuildsMailBuilder;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Registry::class)) {
            self::markTestSkipped('doctrine/doctrine-bundle is not installed in the bundle itself.');
        }
    }

    public function testWithoutAQueueTheUnsubscribeVariablesAreEmptyEvenWhenTheCallerGivesThem(): void
    {
        $builder = $this->builder($this->template(), messageVars: $this->unsubscribeVars($this->createStub(RecipientManager::class)));

        ['bodyHtml' => $html] = $builder->createMessageMail($this->message(), new Address('to@example.test'), 'hu', false, ['vars' => ['unsubscribe_url' => '#', 'unsubscribe_link' => '<a href="#">x</a>']], null, false, true);

        $this->assertSame('<p>Szia</p><p><a href="">link</a> </p>', $html);
    }

    public function testTheFinalVariablesWinOverTheOnesOfTheMessage(): void
    {
        $builder = $this->builder($this->template(), messageVars: $this->unsubscribeVars($this->createStub(RecipientManager::class)));

        ['bodyHtml' => $html] = $builder->createMessageMail($this->message(), new Address('to@example.test'), 'hu', false, ['final_vars' => ['unsubscribe_url' => '#', 'unsubscribe_link' => '<a href="#">x</a>']], null, false, true);

        // the caller's values stand where the variables made of a queue would be empty
        $this->assertStringNotContainsString('href=""', $html);
        $this->assertStringContainsString('<a href="#">x</a>', $html);
    }

    public function testListUnsubscribeIsAddedForAnAddressOnly(): void
    {
        $builder = $this->builder($this->template(), messageVars: $this->unsubscribeVars($this->createStub(RecipientManager::class)));

        ['mail' => $sample] = $builder->createMessageMail($this->message(), new Address('to@example.test'), 'hu', false, ['final_vars' => ['unsubscribe_url' => '#']], null, false, true);
        ['mail' => $real] = $builder->createMessageMail($this->message(), new Address('to@example.test'), 'hu', false, ['final_vars' => ['unsubscribe_url' => 'https://example.test/unsubscribe/abc']], null, false, true);

        $this->assertFalse($sample->getHeaders()->has('List-Unsubscribe'), 'a "#" is no address');
        $this->assertSame('<https://example.test/unsubscribe/abc>', $real->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
    }

    public function testThePreviewVariablesHaveSamplesAndLabels(): void
    {
        [$builder, $message] = $this->subscriberMessage();

        $vars = $builder->getMessagePreviewVars($message, 'hu');

        $this->assertSame('«Subscriber name»', $vars['subscriber_name'], 'a variable of the recipient type');
        $this->assertSame('#', $vars['unsubscribe_url']['value']);
        $this->assertSame('<a href="#">hg_email.title.unsubscribe</a>', $vars['unsubscribe_link']['value']);
    }

    public function testThePreviewVariablesLeaveOutWhatTheMessageDoesNotUse(): void
    {
        // no subscriber recipient type: the unsubscribe variables are not enabled, as in the real mail
        $vars = $this->builder($this->template(), messageVars: $this->unsubscribeVars($this->createStub(RecipientManager::class)))->getMessagePreviewVars($this->message(), 'hu');

        $this->assertSame([], $vars);
    }

    public function testTheTextPartOfAMessageIsNotTheHtml(): void
    {
        $translation = new Message()->translate('hu');
        $translation->setContentHtml('<p>H</p>')->setContentText('T');

        $this->assertSame('<p>H</p>', $translation->getContentHtml());
        $this->assertSame('T', $translation->getContentText());
    }

    private function message(): Message
    {
        $message = new Message();
        $message->translate('hu')
            ->setSubject('Hírlevél')
            ->setContentHtml('<p>Szia</p><p><a href="%%unsubscribe_url%%">link</a> %%unsubscribe_link%%</p>')
            ->setContentText('Szia %%unsubscribe_url%%')
        ;

        return $message;
    }

    /**
     * @return list<UnsubscribeLinkMessageVar|UnsubscribeUrlMessageVar>
     */
    private function unsubscribeVars(RecipientManager $recipients): array
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $router = $this->createStub(UrlGeneratorInterface::class);

        $vars = [new UnsubscribeUrlMessageVar($router, $recipients), new UnsubscribeLinkMessageVar($router, $recipients)];
        foreach ($vars as $var) {
            $var->setTranslator($translator);
        }

        return $vars;
    }

    /**
     * @return array{MailBuilder, Message} a builder with the unsubscribe variables, and a message for subscribers
     */
    private function subscriberMessage(): array
    {
        $subscribers = new class extends AbstractMessageRecipientType implements SubscriberRecipientTypeInterface {
            public function getMessageVariables(): array
            {
                return ['subscriber_name' => ['label' => 'Subscriber name']];
            }

            public function getName(): string
            {
                return 'subscribers';
            }

            public function getTitle(): string
            {
                return 'Subscribers';
            }

            protected function computeRecipients(): array|string
            {
                return [];
            }
        };
        $recipients = $this->createStub(RecipientManager::class);
        $recipients->method('getMessageRecipientType')->willReturn($subscribers);

        return [$this->builder($this->template(), messageVars: $this->unsubscribeVars($recipients), recipientManager: $recipients), $this->message()->setToData([['type' => 'subscribers']])];
    }
}
