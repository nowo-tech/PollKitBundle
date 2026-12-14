<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\PollKitBundle\Bridge\AuditKit\AuditKitPollAuditSink;
use Nowo\PollKitBundle\Bridge\RelativeTime\RelativeTimeBridge;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Twig\PollComponent;
use Nowo\PollKitBundle\Infrastructure\Symfony\Twig\SubjectPollsComponent;
use Nowo\RelativeTimeBundle\Contract\RelativeTimeFormatterInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Switches the optional bridges on when their service really exists (package installed **and** bundle registered),
 * so a package present only as a dependency of something else changes nothing:
 *
 * - AuditKit (`audit.auditkit`, no `audit.sink`): the audit sink becomes {@see AuditKitPollAuditSink};
 * - RelativeTime (`bridges.relative_time`): close dates also as relative text;
 * - symfony/ux-twig-component: `<twig:NowoPollKit:Poll>` and `<twig:NowoPollKit:SubjectPolls>`.
 */
final class BridgesPass implements CompilerPassInterface
{
    /** Parameter: AuditKit bridge wanted. */
    public const AUDITKIT = 'nowo_poll_kit.bridge.auditkit';

    /** Parameter: RelativeTime bridge wanted. */
    public const RELATIVE_TIME = 'nowo_poll_kit.bridge.relative_time';

    /** Parameter: the Twig side is registered. */
    public const TWIG = 'nowo_poll_kit.twig';

    /**
     * {@inheritDoc}
     */
    public function process(ContainerBuilder $container): void
    {
        if ($this->flag($container, self::AUDITKIT) && $container->has(ActionLogRecorderInterface::class)) {
            $container->setDefinition(AuditKitPollAuditSink::class, new Definition(AuditKitPollAuditSink::class, [new Reference(ActionLogRecorderInterface::class)]));
            $container->setAlias(PollAuditSinkInterface::class, AuditKitPollAuditSink::class);
        }
        if ($this->flag($container, self::RELATIVE_TIME) && $container->has(RelativeTimeFormatterInterface::class)) {
            $container->setDefinition(RelativeTimeBridge::class, new Definition(RelativeTimeBridge::class, [new Reference(RelativeTimeFormatterInterface::class)]));
            $container->setAlias(RelativeTimeInterface::class, RelativeTimeBridge::class);
        }
        if ($this->flag($container, self::TWIG) && $container->hasDefinition('ux.twig_component.component_factory')) {
            $components = [
                PollComponent::class         => ['NowoPollKit:Poll', '@NowoPollKitBundle/components/Poll.html.twig'],
                SubjectPollsComponent::class => ['NowoPollKit:SubjectPolls', '@NowoPollKitBundle/components/SubjectPolls.html.twig'],
            ];
            foreach ($components as $class => [$key, $template]) {
                $container->setDefinition($class, (new Definition($class))->setShared(false)->addTag('twig.component', ['key' => $key, 'template' => $template]));
            }
        }
    }

    /**
     * A boolean parameter of the extension.
     */
    private function flag(ContainerBuilder $container, string $name): bool
    {
        return $container->hasParameter($name) && $container->getParameter($name) === true;
    }
}
