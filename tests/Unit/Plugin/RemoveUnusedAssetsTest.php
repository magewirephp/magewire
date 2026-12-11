<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Plugin;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Layout as LayoutResult;
use Magewirephp\Magewire\Mechanisms\ResolveComponents\ResolveComponentsViewModel;
use Magewirephp\Magewire\Plugin\Magento\Framework\View\Result\RemoveUnusedAssets;
use PHPUnit\Framework\TestCase;

/**
 * The finished page, as the afterRenderResult plugin on Magento\Framework\View\Result\Layout sees it before the full
 * page cache stores it.
 */
class RemoveUnusedAssetsTest extends TestCase
{
    private const PRIORITY_START = '<script type="text/x-magewire" data-magewire-priority="start"></script>';
    private const PRIORITY_END = '<script type="text/x-magewire" data-magewire-priority="end"></script>';
    private const STYLES = '<link  rel="stylesheet" type="text/css"  media="all" href="https://shop.test/static/version1/frontend/Hyva/default/en_US/Magewirephp_Magewire/css/magewire.css" />';
    private const MINIFIED_STYLES = '<link rel="stylesheet" href="/static/frontend/Hyva/default/en_US/Magewirephp_Magewire/css/magewire.min.css?v=2">';
    private const THEME_STYLES = '<link  rel="stylesheet" type="text/css"  media="all" href="https://shop.test/static/version1/frontend/Hyva/default/en_US/css/styles.css" />';
    private const PROXY = '<script>window.Magewire = new Proxy({}, {});</script>';
    private const CONTENT = '<p>content</p>';

    private ?string $backtrackLimit = null;

    protected function tearDown(): void
    {
        if ($this->backtrackLimit !== null) {
            ini_set('pcre.backtrack_limit', $this->backtrackLimit);
        }
    }

    public function test_a_page_without_components_loses_the_styles_and_the_marked_early_output(): void
    {
        $content = $this->render($this->page(), components: false);

        self::assertSame(
            '<html><head>' . self::THEME_STYLES . "\n" . '</head><body>' . self::CONTENT . '</body></html>',
            $content
        );
    }

    public function test_a_page_with_components_keeps_the_styles_and_the_early_output_without_the_markers(): void
    {
        $content = $this->render($this->page(), components: true);

        self::assertStringContainsString(self::STYLES, $content);
        self::assertStringContainsString(self::PROXY, $content);
        self::assertStringContainsString(self::THEME_STYLES, $content);
        self::assertStringContainsString(self::CONTENT, $content);
        self::assertStringNotContainsString('data-magewire-priority', $content);
        self::assertStringNotContainsString('text/x-magewire', $content);
        self::assertLessThan(strpos($content, self::CONTENT), strpos($content, self::PROXY));
    }

    public function test_render_without_components_on_the_magewire_block_keeps_everything_without_the_markers(): void
    {
        $content = $this->render($this->page(), components: false, renderWithoutComponents: true);

        self::assertStringContainsString(self::STYLES, $content);
        self::assertStringContainsString(self::PROXY, $content);
        self::assertStringContainsString(self::CONTENT, $content);
        self::assertStringNotContainsString('data-magewire-priority', $content);
    }

    public function test_a_page_without_the_markers_stays_as_it_is(): void
    {
        $page = '<html><head>' . self::STYLES . '</head><body>' . self::PROXY . self::CONTENT . '</body></html>';

        self::assertSame($page, $this->render($page, components: false));
        self::assertSame($page, $this->render($page, components: true));
    }

    public function test_minified_styles_with_a_query_are_removed_from_a_page_without_components(): void
    {
        $page = '<html><head>' . self::MINIFIED_STYLES . self::THEME_STYLES . '</head><body>'
            . self::PRIORITY_START . self::PROXY . self::PRIORITY_END . self::CONTENT . '</body></html>';

        self::assertSame(
            '<html><head>' . self::THEME_STYLES . '</head><body>' . self::CONTENT . '</body></html>',
            $this->render($page, components: false)
        );
    }

    public function test_a_response_that_is_not_an_http_response_is_left_alone(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->expects(self::never())->method(self::anything());
        $result = $this->layoutResult(false);

        self::assertSame(
            $result,
            $this->plugin(components: false)->afterRenderResult($result, $result, $response)
        );
    }

    public function test_a_failed_replacement_keeps_the_page_as_it_is(): void
    {
        $page = $this->page(str_repeat('<div>' . str_repeat('x', 100) . '</div>', 2000));
        $this->backtrackLimit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', '1');

        self::assertSame($page, $this->render($page, components: false));
    }

    private function page(string $priorityOutput = self::PROXY): string
    {
        return '<html><head>' . self::THEME_STYLES . "\n" . self::STYLES . "\n" . '</head><body>'
            . self::PRIORITY_START . "\n" . $priorityOutput . "\n" . self::PRIORITY_END . "\n"
            . self::CONTENT . '</body></html>';
    }

    private function render(string $page, bool $components, bool $renderWithoutComponents = false): string
    {
        $response = $this->httpResponse();
        $response->setContent($page);
        $result = $this->layoutResult($renderWithoutComponents);

        $returned = $this->plugin($components)->afterRenderResult($result, $result, $response);

        self::assertSame($result, $returned);

        return (string) $response->getContent();
    }

    private function plugin(bool $components): RemoveUnusedAssets
    {
        $resolveComponents = $this->createStub(ResolveComponentsViewModel::class);
        $resolveComponents->method('doesPageHaveComponents')->willReturn($components);

        return new RemoveUnusedAssets($resolveComponents);
    }

    /**
     * A layout result whose "magewire" root block carries the render_without_components argument, as set in layout XML.
     */
    private function layoutResult(bool $renderWithoutComponents): LayoutResult
    {
        $root = new class () extends Template {
            public function __construct()
            {
            }
        };

        if ($renderWithoutComponents) {
            $root->setData('render_without_components', true);
        }

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnCallback(static fn ($name) => $name === 'magewire' ? $root : false);

        $result = $this->createStub(LayoutResult::class);
        $result->method('getLayout')->willReturn($layout);

        return $result;
    }

    private function httpResponse(): HttpResponse
    {
        return new class () extends HttpResponse {
            public function __construct()
            {
            }
        };
    }
}
