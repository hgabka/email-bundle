<?php

namespace Hgabka\EmailBundle\Helper;

use InvalidArgumentException;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\Headers;

use function is_array;
use function is_resource;
use function is_string;

readonly class MailHelper
{
    /**
     * @param null|Address|array<int|string, null|Address|string>|string $addresses
     */
    public function displayAddresses(Address|array|string|null $addresses, string $glue = ','): string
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
     *
     * Elfogadott alakok: Address, "Név <email>" string, ['email' => ..., 'name' => ...],
     * ['email' => 'név'] és [Address].
     *
     * @param Address|array<int|string, null|Address|string>|string $address
     */
    public function translateEmailAddress(Address|array|string $address): Address
    {
        if ($address instanceof Address) {
            return $address;
        }

        if (is_string($address)) {
            return Address::create($address);
        }

        $email = $address['email'] ?? null;
        $name = $address['name'] ?? null;

        if (is_string($email) && '' !== $email) {
            return is_string($name) && '' !== $name ? new Address($email, $name) : new Address($email);
        }

        // ['email' => 'név'] vagy [Address] alak
        $first = reset($address);

        if ($first instanceof Address) {
            return $first;
        }

        $email = (string) key($address);

        return is_string($first) && '' !== $first ? new Address($email, $first) : new Address($email);
    }

    /**
     * A Symfony Email a szöveges és a HTML törzset stringként vagy stream resource-ként adja vissza.
     *
     * @param null|resource|string $body
     *
     * @throws RuntimeException
     */
    public static function bodyToString($body): ?string
    {
        if (is_resource($body)) {
            $content = stream_get_contents($body, -1, 0);

            if (false === $content) {
                throw new RuntimeException('The body stream of the mail cannot be read.');
            }

            return $content;
        }

        return is_string($body) ? $body : null;
    }

    /**
     * @param null|array<string, mixed> $headers
     */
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
