<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Contract;

use Nowo\UiKitBundle\Test\PageContractTestCase;

use function dirname;

/**
 * REQ-UI-003 page contract: every page of the bundle (subject polls, create and edit forms, the poll page in each
 * state and viewer profile, the confirmation page of every POST action) extends a UiKit scaffold, fills the canonical
 * blocks of the stub host layout, emits no `<html>`, CDN, inline handler or `confirm()`, paints framework classes only
 * through theme slots, reflects the stub theme, prints no raw or missing translation (strict rule) and keeps the CSRF
 * and version fields of every action form. The contexts are the controller's own ({@see PageCapture}).
 */
final class PageContractTest extends PageContractTestCase
{
    public static function pageFixtures(): iterable
    {
        return PageCapture::fixtures();
    }

    protected static function templatePaths(): array
    {
        $root = dirname(__DIR__, 3);

        return [
            'NowoPollKitBundle' => $root . '/src/Resources/views',
            'NowoFormKitBundle' => $root . '/vendor/nowo-tech/form-kit-bundle/src/Resources/views',
        ];
    }

    protected static function translationDirs(): array
    {
        $root = dirname(__DIR__, 3);

        return [$root . '/src/Resources/translations', $root . '/vendor/nowo-tech/form-kit-bundle/src/Resources/translations'];
    }

    protected static function templatesDocument(): string
    {
        return dirname(__DIR__, 3) . '/docs/TEMPLATES.md';
    }

    protected static function strictMissingTranslations(): bool
    {
        return true;
    }

    protected static function formActionsOrderChecked(): bool
    {
        return true;
    }
}
