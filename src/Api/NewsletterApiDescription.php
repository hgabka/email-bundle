<?php

namespace Hgabka\EmailBundle\Api;

use Hgabka\NodeBundle\Api\OpenApi\OpenApiProviderInterface;

/**
 * The newsletter endpoints of the email bundle in the OpenAPI description of the node bundle.
 */
final readonly class NewsletterApiDescription implements OpenApiProviderInterface
{
    private const array STRING = ['type' => 'string'];

    private const array INTEGER = ['type' => 'integer'];

    public function getOperations(): array
    {
        return [
            'hgabka_email_api_lists' => [
                'summary' => 'The public newsletter lists',
                'tags' => ['newsletter'],
                'parameters' => [['name' => 'locale', 'schema' => self::STRING]],
                'responses' => ['200' => $this->response('OK', 'NewsletterLists')],
            ],
            'hgabka_email_api_subscribe' => $this->write('Subscribe to the newsletter', [
                'email' => ['type' => 'string', 'format' => 'email'],
                'name' => self::STRING,
                'locale' => self::STRING,
                'lists' => ['type' => 'array', 'items' => self::INTEGER],
                'website' => ['type' => 'string', 'description' => 'honeypot, keep it empty'],
            ], 'email'),
            'hgabka_email_api_unsubscribe' => $this->write('Unsubscribe by the token of the unsubscribe link', [
                'token' => self::STRING,
                'list' => self::INTEGER,
            ], 'token'),
        ];
    }

    public function getSchemas(): array
    {
        return [
            'NewsletterAccepted' => ['type' => 'object', 'required' => ['status'], 'properties' => ['status' => self::STRING]],
            'NewsletterLists' => ['type' => 'object', 'required' => ['locale', 'lists'], 'properties' => [
                'locale' => self::STRING,
                'lists' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'name', 'default'], 'properties' => [
                    'id' => self::INTEGER,
                    'name' => ['type' => ['string', 'null']],
                    'default' => ['type' => 'boolean'],
                ]]],
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function write(string $summary, array $properties, string $required): array
    {
        return [
            'summary' => $summary,
            'tags' => ['newsletter'],
            'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => [$required], 'properties' => $properties]]]],
            'responses' => [
                '202' => $this->response('Accepted', 'NewsletterAccepted'),
                '400' => ['description' => 'Invalid data'],
                '429' => ['description' => 'Too many requests'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function response(string $description, string $schema): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $schema]]]];
    }
}
