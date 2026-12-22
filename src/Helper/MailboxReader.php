<?php

namespace Hgabka\EmailBundle\Helper;

use Hgabka\EmailBundle\Exception\MailboxException;
use IMAP\Connection;
use stdClass;

use function count;
use function is_int;

use const FT_PREFETCHTEXT;
use const PATHINFO_BASENAME;

readonly class MailboxReader
{
    protected Connection $handle;

    /**
     * @throws MailboxException
     */
    public function __construct(
        protected EmailParser $parser,
        string $host,
        int|string $port,
        string $user,
        string $pass,
        string $folder = 'INBOX',
        string $type = 'imap',
        bool $ssl = false,
    ) {
        $ssl = false === $ssl ? '/novalidate-cert' : '/ssl';

        $connStr = '{' . "$host:$port/$type$ssl" . "}$folder";
        $handle = @imap_open($connStr, $user, $pass);

        if (false === $handle) {
            throw new MailboxException('Failed to connect ' . $type . ' server at ' . $connStr);
        }

        $this->handle = $handle;
    }

    /**
     * @throws MailboxException
     *
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        return (array) $this->ensure(imap_mailboxmsginfo($this->handle), 'mailboxmsginfo');
    }

    /**
     * @throws MailboxException
     */
    public function getBody(int $message): string
    {
        return $this->ensure(imap_body($this->handle, $message), 'body');
    }

    /**
     * @throws MailboxException
     */
    public function getPart(int $message, string $part): string
    {
        return $this->ensure(imap_fetchbody($this->handle, $message, $part), 'fetchbody');
    }

    /**
     * @throws MailboxException
     */
    public function getStructure(int $message): stdClass
    {
        return $this->ensure(imap_fetchstructure($this->handle, $message), 'fetchstructure');
    }

    /**
     * @throws MailboxException
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMessageInfo(string $message = ''): array
    {
        if ($message) {
            $range = $message;
        } else {
            $range = '1:' . $this->ensure(imap_check($this->handle), 'check')->Nmsgs;
        }
        $response = $this->ensure(imap_fetch_overview($this->handle, $range), 'fetch_overview');

        $result = [];
        foreach ($response as $msg) {
            $result[$msg->msgno] = (array) $msg;
        }

        return $result;
    }

    /**
     * @throws MailboxException
     */
    public function fetchHeader(int $message): string
    {
        return $this->ensure(imap_fetchheader($this->handle, $message, FT_PREFETCHTEXT), 'fetchheader');
    }

    public function deleteMessage(int|string $message): bool
    {
        return imap_delete($this->handle, (string) $message);
    }

    /**
     * @return list<int>
     */
    public function getMessages(string $criteria = 'ALL'): array
    {
        // imap_search() returns false when nothing matches the criteria
        $found = imap_search($this->handle, $criteria);

        return false === $found ? [] : array_map(intval(...), array_values($found));
    }

    public function setFlags(int|string $message, string $flags): void
    {
        imap_setflag_full($this->handle, (string) $message, $flags);
    }

    public function markMessageAsRead(int|string $message): void
    {
        $this->setFlags($message, '\\Seen \\Flagged');
    }

    public function expunge(): void
    {
        imap_expunge($this->handle);
    }

    /**
     * @param int|string $message a message number, or the raw header text
     *
     * @throws MailboxException
     */
    public function getHeaderInfo(int|string $message): stdClass
    {
        $header = is_int($message) ? $this->fetchHeader($message) : $message;

        return imap_rfc822_parse_headers($header);
    }

    /**
     * @param int|string $message a message number, or the raw header text
     *
     * @throws MailboxException
     *
     * @return array<int|string, array<string, string>|string>|string
     */
    public function getMessageFrom(int|string $message): string|array
    {
        $headerInfo = $this->getHeaderInfo($message);

        $res = [];
        foreach ($headerInfo->from as $from) {
            $address = $from->mailbox . '@' . $from->host;
            if (empty($from->personal)) {
                $thisFrom = $address;
            } else {
                $thisFrom = [$address => imap_utf8($from->personal)];
            }

            if (1 === count($headerInfo->from)) {
                return $thisFrom;
            }

            $res[] = $thisFrom;
        }

        return $res;
    }

    /**
     * @param int|string $message a message number, or the raw header text
     *
     * @throws MailboxException
     *
     * @return array<int|string, array<string, string>|string>|string
     */
    public function getMessageTo(int|string $message): string|array
    {
        $headerInfo = $this->getHeaderInfo($message);

        $res = [];
        foreach ($headerInfo->to as $to) {
            $address = $to->mailbox . '@' . $to->host;
            if (empty($to->personal)) {
                $thisTo = $address;
            } else {
                $thisTo = [$address => imap_utf8($to->personal)];
            }

            if (1 === count($headerInfo->to)) {
                return $thisTo;
            }

            $res[] = $thisTo;
        }

        return $res;
    }

    /**
     * @return list<int>
     */
    public function getUnreadMessages(): array
    {
        return $this->getMessages('UNSEEN');
    }

    /**
     * @throws MailboxException
     */
    public function isBouncing(int $message): bool
    {
        $headers = $this->parseHeaders($this->fetchHeader($message));

        return isset($headers['X-Failed-Recipients']) || (isset($headers['Content-Type']) && str_contains($headers['Content-Type'], 'report'));
    }

    /**
     * @throws MailboxException
     */
    public function getBouncingHeaderInfo(int $message): ?stdClass
    {
        if (!$this->isBouncing($message)) {
            return null;
        }

        return $this->getHeaderInfo($this->getBody($message));
    }

    /**
     * @throws MailboxException
     *
     * @return null|list<array<string, string>|string>
     */
    public function getBouncingFailedTo(int $message): ?array
    {
        if (!$this->isBouncing($message)) {
            return null;
        }
        $headers = $this->parseHeaders($this->fetchHeader($message));

        $struct = imap_rfc822_parse_adrlist($headers['X-Failed-Recipients'] ?? '', '');

        $res = [];
        foreach ($struct as $data) {
            $address = $data->mailbox . '@' . $data->host;
            if (empty($data->personal)) {
                $thisTo = $address;
            } else {
                $thisTo = [$address => imap_utf8($data->personal)];
            }

            $res[] = $thisTo;
        }

        return $res;
    }

    /**
     * @throws MailboxException
     *
     * @return null|array<string, string>
     */
    public function parseBouncingHeaders(int $message): ?array
    {
        if (!$this->isBouncing($message)) {
            return null;
        }
        $body = $this->getBody($message);

        $boundary = preg_match_all('/boundary="(.+)"/', $body, $matches);

        if ($boundary) {
            $parts = explode("\n" . '--' . $matches[1][0], $body);
            $body = $parts[0] . "\n";

            return $this->parseHeaders($body, false);
        }

        return $this->parseHeaders($body);
    }

    /**
     * @throws MailboxException
     */
    public function getBouncingBody(int $message): ?string
    {
        if (!$this->isBouncing($message)) {
            return null;
        }
        $body = $this->getBody($message);
        $parser = new EmailParser($body);

        $origBody = $parser->getBody();
        $boundary = preg_match_all('/boundary="(.+)"/', $body, $matches);

        if ($boundary) {
            $parts = explode("\n" . '--' . $matches[1][0], $origBody);

            return preg_replace('/\r\n\s+/m', '', $parts[0]) ?? $parts[0];
        }

        return $origBody;
    }

    /**
     * @throws MailboxException
     *
     * @return null|array<int|string, array<string, string>|string>|string
     */
    public function getBouncingTo(int $message): string|array|null
    {
        if (!$this->isBouncing($message)) {
            return null;
        }

        return $this->getMessageTo($this->getBody($message));
    }

    /**
     * @throws MailboxException
     *
     * @return null|array<int|string, array<string, string>|string>|string
     */
    public function getBouncingFrom(int $message): string|array|null
    {
        if (!$this->isBouncing($message)) {
            return null;
        }

        return $this->getMessageFrom($this->getBody($message));
    }

    /**
     * @throws MailboxException
     */
    public function getBouncingSubject(int $message): ?string
    {
        if (!$this->isBouncing($message)) {
            return null;
        }

        $headers = $this->getHeaderInfo($this->getBody($message));

        return isset($headers->Subject) ? imap_utf8($headers->Subject) : '';
    }

    /**
     * @throws MailboxException
     *
     * @return array<int|string, mixed>
     */
    public function getAttachmentsData(int $message): array
    {
        $structure = $this->getStructure($message);

        $attachments = [];
        if (isset($structure->parts) && count($structure->parts)) {
            for ($i = 0; $i < count($structure->parts); ++$i) {
                $attachments[$i] = [
                    'is_attachment' => false,
                    'filename' => '',
                    'name' => '',
                    'attachment' => '', ];

                if ($structure->parts[$i]->ifdparameters) {
                    foreach ($structure->parts[$i]->dparameters as $object) {
                        if ('filename' === strtolower($object->attribute)) {
                            $attachments[$i]['is_attachment'] = true;
                            $attachments[$i]['filename'] = $object->value;
                        }
                    }
                }

                if ($structure->parts[$i]->ifparameters) {
                    foreach ($structure->parts[$i]->parameters as $object) {
                        if ('name' === strtolower($object->attribute)) {
                            $attachments[$i]['is_attachment'] = true;
                            $attachments[$i]['name'] = imap_utf8($object->value);
                        }
                    }
                }

                if ($attachments[$i]['is_attachment']) {
                    $attachments[$i]['content'] = $this->getPart($message, (string) ($i + 1));
                    if (3 === $structure->parts[$i]->encoding) { // 3 = BASE64
                        $attachments[$i]['content'] = base64_decode($attachments[$i]['content'], true);
                    } elseif (4 === $structure->parts[$i]->encoding) { // 4 = QUOTED-PRINTABLE
                        $attachments[$i]['content'] = quoted_printable_decode($attachments[$i]['content']);
                    }

                    unset($attachments[$i]['is_attachment']);
                } else {
                    unset($attachments[$i]);
                }
            }
        }

        return $attachments;
    }

    /**
     * @throws MailboxException
     */
    public function saveAttachments(int $message, string $dir, int $chmod = 0o664): void
    {
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }

        foreach ($this->getAttachmentsData($message) as $attachment) {
            $content = $attachment['content'] ?? @file_get_contents($attachment['filename']);

            if (empty($content)) {
                continue;
            }

            $name = $attachment['name'] ?? '';

            if (isset($attachment['filename']) && empty($name)) {
                $name = pathinfo($attachment['filename'], PATHINFO_BASENAME);
            }

            if (!empty($name)) {
                file_put_contents($dir . '/' . $name, $content);
                chmod($dir . '/' . $name, $chmod);
            }
        }
    }

    public function parsePart(int $message, string $part): stdClass|false
    {
        return imap_bodystruct($this->handle, $message, $part);
    }

    /**
     * @return array<string, string>
     */
    protected function parseHeaders(string $headers, bool $deleteWhitespace = true): array
    {
        if ($deleteWhitespace) {
            $headers = preg_replace('/\r\n\s+/m', '', $headers) ?? $headers;
        }

        $result = [];
        preg_match_all('/([^: ]+): (.+?(?:\r\n\s(?:.+?))*)?\r\n/m', $headers, $matches);
        foreach ($matches[1] as $key => $value) {
            $result[$value] = $matches[2][$key];
        }

        return $result;
    }

    /**
     * Returns the result of an imap_* call, or throws if the call failed (returned false).
     *
     * @template T
     *
     * @param false|T $result
     *
     * @throws MailboxException
     *
     * @return T
     */
    private function ensure(mixed $result, string $operation): mixed
    {
        if (false === $result) {
            throw new MailboxException(sprintf('IMAP %s failed: %s', $operation, imap_last_error() ?: 'unknown error'));
        }

        return $result;
    }
}
