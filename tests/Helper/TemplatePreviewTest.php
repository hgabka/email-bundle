<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Event\BuildTemplateMailEvent;
use Hgabka\EmailBundle\Event\MailBuilderEvents;
use Hgabka\EmailBundle\Helper\LayoutManager;
use Hgabka\EmailBundle\Helper\TemplatePreview;
use Hgabka\EmailBundle\Helper\TemplateSampleValues;
use Hgabka\EmailBundle\Helper\TemplateTypeManager;
use Hgabka\EmailBundle\Model\AbstractLayoutVar;
use Hgabka\EmailBundle\Tests\Fixtures\WelcomeEmailTemplateType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * @coversNothing
 */
class TemplatePreviewTest extends TestCase
{
    use BuildsMailBuilder;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Registry::class)) {
            self::markTestSkipped('doctrine/doctrine-bundle is not installed in the bundle itself.');
        }
    }

    public function testTheTemplateIsBuiltFromThePostedValuesOnly(): void
    {
        $template = $this->preview()->createTemplate(WelcomeEmailTemplateType::class, $this->layout(), [
            'hu' => ['subject' => 'Tárgy', 'contentHtml' => '<p>X</p>', 'fromName' => 'Cég', 'secret' => 'ignored', 'contentText' => ['not a string']],
            'xx' => ['subject' => 'a locale that is not enabled'],
            3 => ['subject' => 'not a locale'],
            'en' => 'not an array',
        ]);

        $this->assertSame(WelcomeEmailTemplateType::class, $template->getType());
        $this->assertNotNull($template->getLayout());
        $this->assertNull($template->getId(), 'never persisted');
        $this->assertSame('Tárgy', $template->translate('hu')->getSubject());
        $this->assertSame('<p>X</p>', $template->translate('hu')->getContentHtml());
        $this->assertSame('Cég', $template->translate('hu')->getFromName());
        $this->assertCount(1, $template->getTranslations(), 'only the enabled locale with an array');
    }

    public function testTheMailIsRenderedWithSampleDataAndTheLayout(): void
    {
        $preview = $this->preview();
        $template = $preview->createTemplate(WelcomeEmailTemplateType::class, $this->layout(), [
            'hu' => ['subject' => 'Üdv %%name%%! (%%order_number%%)', 'contentHtml' => '<p>Szia %%name%%</p><p>%%intro%%</p>', 'contentText' => 'Szia %%name%%'],
        ]);

        $result = $preview->previewTemplate($template, 'hu');

        $this->assertSame('hu', $result['locale']);
        $this->assertSame('Üdv «Recipient name»! («mail_template.welcome.variable.order_number»)', $result['subject']);
        $this->assertSame('Szia «Recipient name»', $result['text']);
        $this->assertStringStartsWith('<html><title>Üdv «Recipient name»! («mail_template.welcome.variable.order_number»)</title><body><p>Szia «Recipient name»</p><div>«mail_template.welcome.variable.intro»</div>', $result['html']);
        $this->assertSame('"Sample Recipient" <sample@example.com>', $result['to']);
        $this->assertSame('info@example.test', $this->extractAddress($result['from']));
    }

    public function testTheListenersKnowItIsAPreview(): void
    {
        $preview = $this->preview();
        $previews = [];
        $this->dispatcher->addListener(MailBuilderEvents::BUILD_TEMPLATE_MAIL, static function (BuildTemplateMailEvent $event) use (&$previews): void {
            $previews[] = $event->isPreview();
        });

        $preview->previewTemplate($preview->createTemplate(WelcomeEmailTemplateType::class, null, ['hu' => ['subject' => 'x', 'contentHtml' => '<p>x</p>']]), 'hu');

        $this->assertSame([true], $previews);
    }

    public function testTheTestMailIsTheRealMailWithSampleData(): void
    {
        $preview = $this->preview();
        $previews = [];
        $this->dispatcher->addListener(MailBuilderEvents::BUILD_TEMPLATE_MAIL, static function (BuildTemplateMailEvent $event) use (&$previews): void {
            $previews[] = $event->isPreview();
        });
        $template = $preview->createTemplate(WelcomeEmailTemplateType::class, $this->layout(), [
            'hu' => ['subject' => 'Üdv %%name%%!', 'contentHtml' => '<p>Szia %%name%%</p>', 'contentText' => 'Szia %%name%%'],
        ]);

        $mail = $preview->createTestMail($template, 'hu', new Address('editor@example.test', 'Szerkesztő'), '[TESZT]');

        $this->assertSame('[TESZT] Üdv «Recipient name»!', $mail->getSubject());
        $this->assertSame('editor@example.test', $mail->getTo()[0]->getAddress(), 'to the given address only');
        $this->assertCount(1, $mail->getTo());
        $this->assertSame([], $mail->getCc() + $mail->getBcc());
        $this->assertSame('info@example.test', $mail->getFrom()[0]->getAddress());
        $this->assertSame('info@example.test', $mail->getReturnPath()->getAddress());
        $this->assertSame('Szia «Recipient name»', $mail->getTextBody());
        $this->assertStringStartsWith('<html><title>Üdv «Recipient name»!</title><body><p>Szia «Recipient name»</p>', $mail->getHtmlBody());
        $this->assertTrue($mail->getHeaders()->has('X-Hgabka-Test-Mail'), 'a marked mail');
        $this->assertSame([true], $previews);
    }

    public function testTheVariablesOfTheRecipientAreTheRealRecipientOfTheTestMail(): void
    {
        $preview = $this->preview();
        // the variable of the recipient's email address (the first of the sender and recipient variables)
        $toEmail = array_key_first($this->builder($this->template())->createFromToParams('from@example.test', 'to@example.test'));
        $template = $preview->createTemplate(WelcomeEmailTemplateType::class, null, ['hu' => ['subject' => 's', 'contentHtml' => '<p>%%' . $toEmail . '%%</p>']]);

        $mail = $preview->createTestMail($template, 'hu', new Address('editor@example.test', 'Szerkesztő'), '[TESZT]');

        $this->assertSame('<p>editor@example.test</p>', $mail->getHtmlBody());
    }

    public function testATemplateWithoutContentCannotBeSentAsATestMail(): void
    {
        $preview = $this->preview();
        $template = $preview->createTemplate(WelcomeEmailTemplateType::class, null, ['hu' => ['subject' => 'Only a subject']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('hg_email.preview.empty_template');
        $preview->createTestMail($template, 'hu', new Address('editor@example.test'), '[TESZT]');
    }

    public function testTheMessageLocalesAreTheOnesWithContentAndNothingIsAdded(): void
    {
        $message = new Message();
        $message->translate('hu')->setSubject('Hírlevél')->setContentHtml('<p>Szia</p>');
        $message->translate('en')->setSubject('');
        $before = count($message->getTranslations());

        $locales = $this->preview()->getMessageLocales($message);

        $this->assertSame(['hu'], $locales);
        $this->assertCount($before, $message->getTranslations(), 'a translation that was not there is not created');
    }

    public function testTheWebVersionOfAMessageIsRenderedWithASampleRecipient(): void
    {
        $message = new Message();
        $message->translate('hu')->setSubject('Hírlevél')->setContentHtml('<p>Szia</p>')->setContentText('Szia');

        $result = $this->preview()->previewMessage($message, 'hu');

        $this->assertSame('hu', $result['locale']);
        $this->assertSame('Hírlevél', $result['subject']);
        $this->assertSame('<p>Szia</p>', $result['html']);
        $this->assertSame('Szia', $result['text']);
        $this->assertSame('"Sample Recipient" <sample@example.com>', $result['to']);
        $this->assertStringContainsString('info@example.test', $result['from']);
    }

    public function testTheLanguagesOfTheSwitchHaveTheirNamesInTheLanguageOfTheAdmin(): void
    {
        $preview = $this->preview();

        $this->assertSame(['hu' => 'Magyar', 'en' => 'Angol', 'de' => 'Német'], $preview->localeNames(['hu', 'en', 'de'], 'hu'));
        $this->assertSame(['hu' => 'Hungarian', 'en' => 'English'], $preview->localeNames(['hu', 'en'], 'en'));
        $this->assertSame(['pt_BR' => 'Portugál (Brazília)'], $preview->localeNames(['pt_BR'], 'hu'), 'a locale with a region');
    }

    public function testALanguageWithoutANameIsShownByItsCode(): void
    {
        $this->assertSame(['xx' => 'XX', 'hu' => 'Magyar'], $this->preview()->localeNames(['xx', 'hu'], 'hu'));
    }

    public function testAnUnknownTypeIsAnError(): void
    {
        $typeManager = $this->createStub(TemplateTypeManager::class);
        $typeManager->method('getTemplateType')->willReturn(null);
        $preview = new TemplatePreview($this->builder($this->template()), $typeManager, new TemplateSampleValues($this->createStub(TranslatorInterface::class)), $this->substituter, $this->layouts, $this->utils, $this->createStub(TranslatorInterface::class));

        $this->expectException(InvalidArgumentException::class);
        $preview->previewTemplate($preview->createTemplate('No\\Such\\Type', null, []), 'hu');
    }

    public function testAnEmptyTemplateGivesAnEmptyMailNotAnError(): void
    {
        $preview = $this->preview();

        $result = $preview->previewTemplate($preview->createTemplate(WelcomeEmailTemplateType::class, null, []), 'hu');

        $this->assertSame(['', '', ''], [$result['subject'], $result['html'], $result['text']]);
    }

    public function testTheLayoutIsShownAroundASampleText(): void
    {
        $preview = $this->preview();
        $layout = $preview->createLayout([
            'hu' => ['contentHtml' => '<html><title>%%title%%</title><body>%%content%%</body></html>'],
            'xx' => ['contentHtml' => 'ignored'],
        ]);

        $result = $preview->previewLayout($layout, 'hu');

        $this->assertSame('<html><title>hg_email.preview.layout_subject</title><body><p>SAMPLE BODY</p></body></html>', $result['html']);
    }

    public function testTheImagesEmbeddedByALayoutVarAreShownInline(): void
    {
        $builder = $this->builder($this->template());
        // a layout variable like a project's header image: embeds a part into the mail and returns its cid
        $var = new class extends AbstractLayoutVar {
            public function getKey(): string
            {
                return 'logo';
            }

            public function getValue(?string $layoutHtml, ?string $bodyHtml, ?Email $mail, ?array $params, ?string $locale, bool $webversion = false): ?string
            {
                $part = new DataPart('PNGDATA', 'logo.png', 'image/png');
                $mail->addPart($part->asInline());

                return '<img src="cid:' . $part->getContentId() . '">';
            }

            public function isEnabled(?string $layoutHtml, ?string $bodyHtml, ?Email $mail, ?array $params, ?string $locale, bool $webversion = false): bool
            {
                return true;
            }
        };
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $var->setTranslator($translator);
        $layouts = new LayoutManager($this->utils, $this->substituter, $this->createStub(Environment::class), false, [$var]);
        $withLogo = new TemplatePreview($builder, $this->typeManager, new TemplateSampleValues($translator), $this->substituter, $layouts, $this->utils, $translator);
        $layout = $withLogo->createLayout(['hu' => ['contentHtml' => '<html><body>%%logo%% X</body></html>']]);

        $html = $withLogo->previewLayout($layout, 'hu')['html'];

        $this->assertStringContainsString('<img src="data:image/png;base64,' . base64_encode('PNGDATA') . '"> X', $html);
        $this->assertStringNotContainsString('cid:', $html);
    }

    private function preview(): TemplatePreview
    {
        $builder = $this->builder($this->template());
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string => match ($id) {
            'hg_email.preview.layout_body' => '<p>SAMPLE BODY</p>',
            'hg_email.preview.recipient_name' => 'Sample Recipient',
            default => $id,
        });

        return new TemplatePreview($builder, $this->typeManager, new TemplateSampleValues($translator), $this->substituter, $this->layouts, $this->utils, $translator);
    }

    private function extractAddress(string $address): string
    {
        return preg_match('/<([^>]+)>/', $address, $m) ? $m[1] : $address;
    }
}
