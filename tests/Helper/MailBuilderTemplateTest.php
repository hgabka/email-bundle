<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Event\BuildTemplateMailEvent;
use Hgabka\EmailBundle\Event\MailBuilderEvents;
use Hgabka\EmailBundle\Helper\TemplateSampleValues;
use Hgabka\EmailBundle\Tests\Fixtures\WelcomeEmailTemplateType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mail of a template type: subject, body, text part and layout. These tests pin the output of
 * createTemplateMessage() (the real send path), so it can be built from reusable parts without a change.
 *
 * @coversNothing
 */
class MailBuilderTemplateTest extends TestCase
{
    use BuildsMailBuilder;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Registry::class)) {
            self::markTestSkipped('doctrine/doctrine-bundle is not installed in the bundle itself.');
        }
    }

    public function testSubjectBodyAndTextAreSubstitutedForEveryRecipient(): void
    {
        $messages = $this->builder($this->template())->createTemplateMessage(WelcomeEmailTemplateType::class, [], ['from' => 'noreply@example.test'], null, false);

        $this->assertCount(2, $messages);
        ['message' => $hu, 'locale' => $huLocale] = $messages[0];
        $this->assertSame('hu', $huLocale);
        $this->assertSame('Üdv Ann! (42)', $hu->getSubject());
        $this->assertSame('Szia Ann, összeg: 1 200 Ft', $hu->getTextBody());
        $this->assertSame(
            '<p>Szia Ann</p><div><p>Hi</p></div><p>Összeg: 1 200 Ft</p><img src="/img/logo.png"><a href="https://example.test/belep">Belép</a>',
            $hu->getHtmlBody()
        );
        $this->assertSame('anna@example.test', $hu->getTo()[0]->getAddress());
        $this->assertSame('noreply@example.test', $hu->getFrom()[0]->getAddress());
        $this->assertSame('noreply@example.test', $hu->getReturnPath()->getAddress());

        ['message' => $en, 'locale' => $enLocale] = $messages[1];
        $this->assertSame('en', $enLocale);
        $this->assertSame('Hi Ann', $en->getSubject());
        $this->assertSame('john@example.test', $en->getTo()[0]->getAddress());
    }

    public function testTheLayoutWrapsTheBodyAndGetsTheSubject(): void
    {
        $messages = $this->builder($this->template($this->layout()))->createTemplateMessage(WelcomeEmailTemplateType::class, [], ['from' => 'noreply@example.test'], null, false);

        $this->assertStringStartsWith('<html><title>Üdv Ann! (42)</title><body><p>Szia Ann</p>', $messages[0]['message']->getHtmlBody());
        $this->assertStringStartsWith('<html><body>EN <p>Hello Ann</p>', $messages[1]['message']->getHtmlBody());
    }

    public function testMissingTextPartIsMadeFromTheHtmlWhenConfigured(): void
    {
        $messages = $this->builder($this->template(), true)->createTemplateMessage(WelcomeEmailTemplateType::class, [], ['from' => 'noreply@example.test'], null, false);

        $this->assertSame('Szia Ann, összeg: 1 200 Ft', $messages[0]['message']->getTextBody(), 'the existing text part stays');
        $this->assertSame('TEXT:Hello Ann', $messages[1]['message']->getTextBody());
    }

    public function testTheEventCanReplaceTheBodyBeforeTheLayout(): void
    {
        $builder = $this->builder($this->template($this->layout()));
        $this->dispatcher->addListener(MailBuilderEvents::BUILD_TEMPLATE_MAIL, static function (BuildTemplateMailEvent $event): void {
            $event->setBody('<p>CUSTOM ' . $event->getLocale() . '</p>');
        });

        $messages = $builder->createTemplateMessage(WelcomeEmailTemplateType::class, [], ['from' => 'noreply@example.test'], null, false);

        $this->assertSame('<html><title>Üdv Ann! (42)</title><body><p>CUSTOM hu</p></body></html>', $messages[0]['message']->getHtmlBody());
    }

    public function testRenderTemplateFillsTheMailAndReturnsTheParts(): void
    {
        $builder = $this->builder($this->template($this->layout()));
        $mail = new Email();

        $parts = $builder->renderTemplate(
            $this->template($this->layout()),
            new WelcomeEmailTemplateType(),
            ['name' => 'Éva', 'order_number' => '7', 'intro' => 'x', 'order_total' => '1 Ft'],
            'hu',
            $mail,
            [],
            false,
        );

        $this->assertSame('Üdv Éva! (7)', $parts['subject']);
        $this->assertSame('Üdv Éva! (7)', $mail->getSubject());
        $this->assertSame('Szia Éva, összeg: 1 Ft', $parts['text']);
        $this->assertStringStartsWith('<html><title>Üdv Éva! (7)</title><body><p>Szia Éva</p>', $parts['html']);
        $this->assertSame($parts['html'], $mail->getHtmlBody());
        $this->assertSame($parts['text'], $mail->getTextBody());
    }

    public function testTheSampleValuesCanBeRenderedWithoutRealData(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $type = new WelcomeEmailTemplateType();
        $samples = new TemplateSampleValues($translator)->resolve($type, 'hu');

        $parts = $this->builder($this->template())->renderTemplate($this->template(), $type, $samples, 'hu', new Email(), [], false);

        $this->assertSame('Üdv «Recipient name»! («mail_template.welcome.variable.order_number»)', $parts['subject']);
        $this->assertStringContainsString('<p>Szia «Recipient name»</p>', $parts['html']);
        $this->assertStringContainsString('<div>«mail_template.welcome.variable.intro»</div>', $parts['html'], 'a block variable replaces its paragraph with a div, as in a real mail');
    }

    public function testWithoutRecipientThereIsNoMail(): void
    {
        $this->assertFalse($this->builder($this->template(), withRecipients: false)->createTemplateMessage(WelcomeEmailTemplateType::class, [], ['from' => 'noreply@example.test'], null, false));
    }

    public function testWithoutSenderTheDefaultSenderIsUsed(): void
    {
        $messages = $this->builder($this->template())->createTemplateMessage(WelcomeEmailTemplateType::class, [], [], null, false);

        $this->assertSame('info@example.test', $messages[0]['message']->getFrom()[0]->getAddress());
    }
}
