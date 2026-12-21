<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Helper\LayoutManager;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\MailHelper;
use Hgabka\EmailBundle\Helper\ParamSubstituter;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Helper\TemplateTypeManager;
use Hgabka\EmailBundle\Layout\ContentLayoutVar;
use Hgabka\EmailBundle\Layout\SubjectLayoutVar;
use Hgabka\EmailBundle\Model\AbstractLayoutVar;
use Hgabka\EmailBundle\Model\MessageVarInterface;
use Hgabka\EmailBundle\Repository\AttachmentRepository;
use Hgabka\EmailBundle\Tests\Fixtures\WelcomeEmailTemplateType;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * A MailBuilder over real parts (substituter, layouts, events) and stubs for the database and the recipients.
 */
trait BuildsMailBuilder
{
    private EventDispatcher $dispatcher;

    private TemplateTypeManager $typeManager;

    private LayoutManager $layouts;

    private ParamSubstituter $substituter;

    private HgabkaUtils $utils;

    private RecipientManager $recipients;

    private function template(?EmailLayout $layout = null): EmailTemplate
    {
        $template = new EmailTemplate();
        $template->setType(WelcomeEmailTemplateType::class)->setLayout($layout);
        $template->translate('hu')
            ->setSubject('Üdv %%name%%! (%%order_number%%)')
            ->setContentHtml('<p>Szia %%name%%</p><p>%%intro%%</p><p>Összeg: %%order_total%%</p><img src="/img/logo.png"><a href="/belep">Belép</a>')
            ->setContentText('Szia %%name%%, összeg: %%order_total%%')
        ;
        $template->translate('en')->setSubject('Hi %%name%%')->setContentHtml('<p>Hello %%name%%</p>')->setContentText('');

        return $template;
    }

    private function layout(): EmailLayout
    {
        $layout = new EmailLayout();
        $layout->translate('hu')->setContentHtml('<html><title>%%title%%</title><body>%%content%%</body></html>');
        $layout->translate('en')->setContentHtml('<html><body>EN %%content%%</body></html>');

        return $layout;
    }

    /**
     * @param iterable<MessageVarInterface> $messageVars
     */
    private function builder(EmailTemplate $template, bool $autoText = false, bool $withRecipients = true, iterable $messageVars = [], ?RecipientManager $recipientManager = null): MailBuilder
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getCurrentLocale')->willReturnCallback(static fn (?string $locale = null): string => $locale ?? 'hu');
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);
        $utils->method('getSchemeAndHttpHost')->willReturn('https://example.test');
        $utils->method('convertHtml')->willReturnCallback(static fn (string $html): string => 'TEXT:' . strip_tags($html));

        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')->willReturn(new RequestContext('', 'GET', 'example.test', 'https'));
        $mailHelper = new MailHelper();
        $substituter = new ParamSubstituter(new RequestStack(), $router, $mailHelper, sys_get_temp_dir(), sys_get_temp_dir(), '%%');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $typeManager = $this->createStub(TemplateTypeManager::class);
        $typeManager->method('getTemplateType')->willReturn(new WelcomeEmailTemplateType());
        $typeManager->method('getTemplateEntity')->willReturn($template);
        $this->typeManager = $typeManager;
        $this->substituter = $substituter;
        $this->utils = $utils;

        $recipients = $recipientManager ?? $this->createStub(RecipientManager::class);
        $this->recipients = $recipients;
        $recipients->method('translateEmailAddress')->willReturnCallback($mailHelper->translateEmailAddress(...));
        $recipients->method('getTemplateParamTos')->willReturn($withRecipients ? [
            ['to' => new Address('anna@example.test', 'Anna'), 'locale' => 'hu'],
            ['to' => new Address('john@example.test', 'John'), 'locale' => 'en'],
        ] : []);

        $repository = $this->createStub(AttachmentRepository::class);
        $repository->method('getByTemplate')->willReturn([]);
        $repository->method('getByMessage')->willReturn([]);
        $doctrine = $this->createStub(Registry::class);
        $doctrine->method('getRepository')->willReturn($repository);

        $this->dispatcher = new EventDispatcher();
        $layouts = new LayoutManager($utils, $substituter, $this->createStub(Environment::class), false, [$this->layoutVar(new ContentLayoutVar(), $translator), $this->layoutVar(new SubjectLayoutVar(), $translator)]);
        $this->layouts = $layouts;

        $builder = new MailBuilder($doctrine, new RequestStack(), $substituter, $translator, $utils, $router, $this->createStub(MediaManager::class), $recipients, $this->dispatcher, $typeManager, $layouts, $mailHelper, $messageVars);
        $builder->setConfig([
            'auto_create_text_parts' => $autoText,
            'default_sender' => ['email' => 'info@example.test', 'name' => 'Acme'],
            'default_recipient' => ['email' => 'default@example.test', 'name' => 'Default'],
        ]);

        return $builder;
    }

    private function layoutVar(AbstractLayoutVar $var, TranslatorInterface $translator): AbstractLayoutVar
    {
        $var->setTranslator($translator);

        return $var;
    }
}
