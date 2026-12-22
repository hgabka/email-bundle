<?php

namespace Hgabka\EmailBundle\Event;

readonly class MailBuilderEvents
{
    public const string SET_DEFAULT_SENDER = 'hg_email.builder.set_default_sender';
    public const string SET_DEFAULT_RECIPIENT = 'hg_email.builder.set_default_recipient';
    public const string BUILD_MESSAGE_MAIL = 'hg_email.builder.build_message_mail';
    public const string BUILD_TEMPLATE_MAIL = 'hg_email.builder.build_template_mail';
}
