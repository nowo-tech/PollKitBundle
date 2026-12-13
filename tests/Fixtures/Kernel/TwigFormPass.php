<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Kernel;

use ReflectionClass;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

use function dirname;

/**
 * Test-only: loads TwigBundle's form services when `symfony/form` is a dev requirement of this package.
 *
 * `twig/extra-bundle` (REQ-TWIG-004) makes `symfony/twig-bundle` a runtime dependency, so TwigBundle's
 * `willBeAvailable('symfony/form', ..., ['symfony/twig-bundle'])` is false for the dev-only `symfony/form` of this
 * repository and the Twig form extension is not loaded. A host requires `symfony/form` itself and never needs this.
 */
final class TwigFormPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has('form.extension') || $container->has('twig.extension.form')) {
            return;
        }
        $dir = dirname((string) (new ReflectionClass(TwigBundle::class))->getFileName()) . '/Resources/config';
        (new PhpFileLoader($container, new FileLocator($dir)))->load('form.php');
        $container->getDefinition('twig.form.engine')->addTag('kernel.reset', ['method' => 'reset']);
    }
}
