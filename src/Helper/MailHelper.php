<?php

namespace Hgabka\EmailBundle\Helper;

use InvalidArgumentException;
use Random\RandomException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\Headers;

use function is_array;
use function is_string;
use function strlen;

class MailHelper
{
    public function displayAddresses($addresses, string $glue = ','): string
    {
        if (empty($addresses)) {
            return '';
        }

        if ($addresses instanceof Address) {
            return $addresses->toString();
        }

        if (is_string($addresses)) {
            $addresses = Address::create($addresses);

            return $addresses->toString();
        }

        if (!is_array($addresses)) {
            return '';
        }

        $addressStrings = [];

        foreach ($addresses as $address) {
            try {
                $address = Address::create($address);
            } catch (InvalidArgumentException) {
                continue;
            }

            $addressStrings[] = $address->toString();
        }

        return implode($glue, $addressStrings);
    }

    /**
     * @throws RandomException
     */
    public function generateEmbedId(): string
    {
        return bin2hex(random_bytes(16)) . '@hg_email';
    }

    /**
     * email cím formázás.
     */
    public function translateEmailAddress(Address|array|string $address): Address
    {
        if ($address instanceof Address) {
            return $address;
        }

        if (is_string($address)) {
            return Address::create($address);
        }

        if ((!isset($address['name']) || '' === $address['name']) && (!isset($address['email']) || '' === $address['email'])) {
            if (is_array($address)) {
                $origAddress = $address;
                $address = reset($address);

                if ($address instanceof Address) {
                    return $address;
                }

                $address = $origAddress;
            }
            $name = reset($address);
            $email = key($address);

            return empty($name) ? new Address($email) : new Address($email, $name);
        }

        if (isset($address['name']) && strlen($address['name'])) {
            return new Address($address['email'], $address['name']);
        }

        return new Address($address['email']);
    }

    public function addHeadersFromArray(Email $message, ?array $headers): void
    {
        if (empty($headers)) {
            return;
        }

        foreach ($headers as $name => $data) {
            if (is_string($data)) {
                $data = ['type' => 'text', 'value' => $data];
            }

            if (!isset($data['type']) || empty($data['value'])) {
                continue;
            }

            if ('mailBoxList' === $data['type'] && !is_array($data['value'])) {
                $value = [$data['value']];
            } else {
                $value = $data['value'];
            }

            if (!Headers::isUniqueHeader($name) || !$message->getHeaders()->has($name)) {
                $message->getHeaders()->{'add' . $data['type'] . 'Header'}($name, $value);
            }
        }
    }
}
