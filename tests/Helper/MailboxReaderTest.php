<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Hgabka\EmailBundle\Helper\MailboxReader;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 */
class MailboxReaderTest extends TestCase
{
    public function testHeadersAreParsedIntoAnArray(): void
    {
        $headers = $this->parseHeaders("X-Failed-Recipients: a@example.test\r\nContent-Type: multipart/report;\r\n boundary=\"b\"\r\nSubject: Hello\r\n");

        $this->assertSame('a@example.test', $headers['X-Failed-Recipients']);
        $this->assertSame('Hello', $headers['Subject']);
        $this->assertStringContainsString('report', $headers['Content-Type']);
    }

    public function testATextWithoutHeadersGivesAnEmptyArray(): void
    {
        $this->assertSame([], $this->parseHeaders('no headers in here'));
        $this->assertSame([], $this->parseHeaders(''));
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(string $headers, bool $deleteWhitespace = true): array
    {
        $reader = new ReflectionClass(MailboxReader::class)->newInstanceWithoutConstructor();

        return new ReflectionMethod(MailboxReader::class, 'parseHeaders')->invoke($reader, $headers, $deleteWhitespace);
    }
}
