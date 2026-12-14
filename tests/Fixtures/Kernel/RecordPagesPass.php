<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Kernel;

use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Test-only (feature `record_pages`): the controller renders through {@see RecordingTwig}.
 */
final class RecordPagesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $container->setDefinition('test.recording_twig', (new Definition(RecordingTwig::class, [new Reference('twig')]))->setPublic(true));
        $container->getDefinition(PollKitController::class)->replaceArgument(6, new Reference('test.recording_twig'));
    }
}
