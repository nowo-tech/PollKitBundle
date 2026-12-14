<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Unit;

use Nowo\PollKitBundle\NowoPollKitBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\TwigBundle\DependencyInjection\TwigExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

use function array_keys;
use function dirname;

/**
 * The bundle's prepend without DoctrineBundle (no mapping) and with a host override directory for the templates.
 */
final class BundlePrependTest extends TestCase
{
    public function testHostTemplatesFirstAndNoMappingWithoutDoctrine(): void
    {
        $project = __DIR__ . '/../Fixtures/Project';
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.project_dir', $project);
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', $project);
        $builder->registerExtension(new TwigExtension());
        $extension = (new NowoPollKitBundle())->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $extension->prepend($builder);

        $twig = $builder->getExtensionConfig('twig')[0] ?? [];
        self::assertIsArray($twig);
        $paths = $twig['paths'] ?? [];
        self::assertIsArray($paths);
        self::assertSame([$project . '/templates/bundles/NowoPollKitBundle', dirname(__DIR__, 2) . '/src/Resources/views'], array_keys($paths));
        self::assertSame([], $builder->getExtensionConfig('doctrine'));
    }
}
