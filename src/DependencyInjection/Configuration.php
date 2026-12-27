<?php

namespace Hgabka\EmailBundle\DependencyInjection;

use LogicException;
use RuntimeException;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;

use function is_string;

readonly class Configuration implements ConfigurationInterface
{
    public function __construct(private ContainerBuilder $container)
    {
    }

    /**
     * {@inheritdoc}
     *
     * @throws RuntimeException
     * @throws LogicException
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('hgabka_email');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->addDefaultsIfNotSet()
            ->children()
                ->arrayNode('api')
                    ->info('The headless JSON API of the newsletters (the routes are opt-in: Resources/config/routing_api.yaml)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('rate_limit')
                            ->info('The subscribe and unsubscribe requests of an IP address (needs symfony/rate-limiter)')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('limit')->min(1)->defaultValue(5)->end()
                                ->scalarNode('interval')->cannotBeEmpty()->defaultValue('1 hour')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->booleanNode('auto_create_text_parts')->defaultTrue()->end()
                ->booleanNode('email_templates_enabled')->defaultTrue()->end()
                ->booleanNode('messages_enabled')->defaultTrue()->end()
                ->booleanNode('subscribers_enabled')->defaultTrue()->end()
                ->arrayNode('excluded_recipient_classes')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('message')
                            ->defaultValue([])
                            ->prototype('scalar')->end()
                        ->end()
                        ->arrayNode('email_template')
                            ->defaultValue([])
                            ->prototype('scalar')->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('editor_role')->defaultValue('ROLE_EMAIL_ADMIN')->end()

                ->arrayNode('subscriptions')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('use_names')->defaultTrue()->end()
                    ->end()
                ->end()
                ->arrayNode('default_sender')
                    ->addDefaultsIfNotSet()
                    ->canBeUnset()
                    ->children()
                        ->scalarNode('email')->cannotBeEmpty()->defaultValue('info@example.com')->end()
                        ->scalarNode('name')->cannotBeEmpty()->defaultValue('Acme Company')->end()
                    ->end()
                ->end()

                ->arrayNode('default_recipient')
                    ->addDefaultsIfNotSet()
                    ->canBeUnset()
                    ->children()
                        ->scalarNode('email')->cannotBeEmpty()->defaultValue('info@acme.com')->end()
                        ->scalarNode('name')->cannotBeEmpty()->defaultValue('Acme Subcompany')->end()
                    ->end()
                ->end()
                ->scalarNode('default_name')->defaultValue('email_default_name')->end()
                ->booleanNode('force_queueing')->defaultFalse()->end()
                ->arrayNode('template_var_chars')
                      ->addDefaultsIfNotSet()
                      ->beforeNormalization()
                          ->ifString()
                          ->then(static function ($v) { return ['prefix' => $v, 'postfix' => $v]; })
                      ->end()
                      ->children()
                          ->scalarNode('prefix')->defaultValue('%%')->cannotBeEmpty()->end()
                          ->scalarNode('postfix')->defaultValue('%%')->cannotBeEmpty()->end()
                      ->end()
                ->end()
                ->enumNode('template_var_reader_type')->values(['annotation', 'attribute'])->defaultValue('attribute')->end()
                ->scalarNode('layout_file')->defaultValue($this->getStringParameter('kernel.project_dir') . '/var/layout/%locale%/email_layout.html')->end()
                ->arrayNode('message_extra_parameters')
                    ->useAttributeAsKey('name')
                    ->prototype('scalar')->end()
                ->end()
                ->variableNode('pre_defined_message_recipients')->end()
                ->booleanNode('message_with_cc')->defaultFalse()->end()
                ->booleanNode('message_with_bcc')->defaultFalse()->end()
                ->scalarNode('message_return_path')->defaultNull()->end()
                ->scalarNode('email_return_path')->defaultNull()->end()
                ->booleanNode('editable_lists')->defaultFalse()->end()
                ->booleanNode('editable_layouts')->defaultFalse()->end()
                ->booleanNode('subscription_enabled')->defaultTrue()->end()
                ->booleanNode('auto_append_unsubscribe_link')->defaultFalse()->end()
                ->scalarNode('return_path')->defaultValue('sfhungary@gmail.com')->end()
                ->arrayNode('add_headers')
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->prototype('array')
                        ->children()
                            ->scalarNode('type')->defaultValue('text')->end()
                            ->scalarNode('value')->isRequired()->cannotBeEmpty()->end()
                        ->end()
                    ->end()
                ->end()
                ->integerNode('send_limit')->defaultValue(50)->end()
                ->integerNode('max_retries')->defaultValue(20)->end()
                ->booleanNode('message_logging')->defaultTrue()->end()
                ->scalarNode('log_path')->defaultValue($this->getStringParameter('kernel.logs_dir') . '/message')->end()
                ->booleanNode('use_email_logging')->defaultTrue()->end()
                ->integerNode('delete_sent_messages_after')->defaultValue(2)->end()
                ->arrayNode('redirect')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enable')->defaultTrue()->end()
                        ->arrayNode('recipients')
                            ->prototype('scalar')->end()
                        ->end()
                        ->arrayNode('hosts')
                            ->prototype('scalar')->end()
                        ->end()
                        ->booleanNode('subject_append')->defaultTrue()->end()
                    ->end()
                ->end()

                ->arrayNode('add_recipients')
                  ->addDefaultsIfNotSet()
                  ->children()
                      ->arrayNode('cc')
                        ->prototype('scalar')->end()
                      ->end()
                      ->arrayNode('bcc')
                        ->prototype('scalar')->end()
                      ->end()
                  ->end()
                ->end()

                ->arrayNode('bounce_checking')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('after_process')->values(['delete', 'leave_as_is', 'mark_as_read'])->defaultValue('delete')->end()
                        ->arrayNode('account')
                        ->children()
                            ->scalarNode('host')->end()
                            ->scalarNode('port')->end()
                            ->scalarNode('type')->end()
                            ->scalarNode('address')->end()
                            ->scalarNode('user')->end()
                            ->scalarNode('pass')->end()
                        ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }

    /**
     * @throws LogicException
     * @throws ParameterNotFoundException
     */
    private function getStringParameter(string $name): string
    {
        $value = $this->container->getParameter($name);

        if (!is_string($value)) {
            throw new LogicException(sprintf('The "%s" container parameter must be a string.', $name));
        }

        return $value;
    }
}
