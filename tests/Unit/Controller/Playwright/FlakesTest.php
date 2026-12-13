<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Controller\Playwright;

use Magento\Framework\App\Router\Base;
use Magento\Framework\App\State as ApplicationState;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\View\Result\Page;
use Magewirephp\Magewire\Controller\MagewireDeveloperAction;
use Magewirephp\Magewire\Controller\Playwright\Flakes;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The Flakes test page (/magewire/playwright/flakes, and its uncached twin when it is served by the same action)
 * is a developer page: production answers no-route instead of rendering it.
 */
class FlakesTest extends TestCase
{
    public function test_the_flakes_test_page_is_no_route_in_production_mode(): void
    {
        $controller = $this->controller(ApplicationState::MODE_PRODUCTION);
        $forward = $this->createMock(Forward::class);

        $controller->expects(self::once())->method('forward')->with(Base::NO_ROUTE)->willReturn($forward);
        $controller->expects(self::never())->method('page');

        self::assertSame($forward, $controller->execute());
    }

    public function test_the_flakes_test_page_renders_in_developer_mode(): void
    {
        $controller = $this->controller(ApplicationState::MODE_DEVELOPER);
        $page = $this->createMock(Page::class);

        $controller->expects(self::never())->method('forward');
        $controller->expects(self::once())->method('page')->willReturn($page);

        self::assertSame($page, $controller->execute());
    }

    private function controller(string $mode): Flakes
    {
        self::assertTrue(is_subclass_of(Flakes::class, MagewireDeveloperAction::class), 'Flakes is a MagewireDeveloperAction.');

        $state = $this->createMock(ApplicationState::class);
        $state->method('getMode')->willReturn($mode);

        // The plain unit suite has no generated ForwardFactory or PageFactory. Keep the mode guard real and mock
        // only the result creation, which belongs to Magento's rendering infrastructure.
        $controller = $this->getMockBuilder(Flakes::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['forward', 'page'])
            ->getMock();

        ( new ReflectionProperty(MagewireDeveloperAction::class, 'applicationState') )->setValue($controller, $state);

        return $controller;
    }
}
