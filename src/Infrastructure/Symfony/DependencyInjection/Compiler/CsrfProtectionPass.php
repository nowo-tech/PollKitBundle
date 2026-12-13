<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Fails closed when form CSRF protection is unavailable while the pages are on (REQ-SEC-005): every vote, create, edit
 * and action is a FormKit form relying on Symfony's form CSRF extension, so a host that disables
 * `framework.form.csrf_protection` (or has no CSRF token manager) cannot compile instead of silently losing the check.
 */
final class CsrfProtectionPass implements CompilerPassInterface
{
    /** Parameter set by the extension: whether `ui.enabled` is on. */
    public const UI_PARAMETER = 'nowo_poll_kit.ui_enabled';

    /**
     * Throws when the UI is enabled and form CSRF protection or the CSRF token manager is unavailable.
     *
     * @throws LogicException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::UI_PARAMETER) || $container->getParameter(self::UI_PARAMETER) !== true) {
            return;
        }
        $formCsrfDisabled = $container->hasParameter('form.type_extension.csrf.enabled')
            && $container->getParameter('form.type_extension.csrf.enabled') === false;
        if (!$container->has('security.csrf.token_manager') || !$container->hasDefinition('form.type_extension.csrf') || $formCsrfDisabled) {
            throw new LogicException('NowoPollKitBundle: the pages (nowo_poll_kit.ui.enabled) require CSRF protection. Enable framework.csrf_protection and framework.form.csrf_protection (composer require symfony/security-csrf).');
        }
    }
}
