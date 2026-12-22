<?php

namespace Hgabka\EmailBundle\Message;

use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageQueue;
use InvalidArgumentException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function json_decode;

class UnsubscribeUrlMessageVar extends AbstractUnsubscribeMessageVar
{
    /**
     * @throws InvalidArgumentException
     */
    public function getLabel(): string
    {
        return $this->translator->trans('hg_email.default_param_labels.unsubscribe_url');
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function getValue(?Message $message, ?Address $from = null, ?Address $to = null, ?string $locale = null, ?MessageQueue $queue = null): ?string
    {
        if (!$queue) {
            return '';
        }

        $params = json_decode($queue->getParameters(), true);

        if (!isset($params['params']['token'])) {
            return '';
        }

        return $this->router->generate('hgabka_email_message_unsubscribe', ['token' => $params['params']['token']], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
