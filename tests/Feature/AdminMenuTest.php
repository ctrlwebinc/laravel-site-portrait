<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Tests\Feature;

use Ctrlweb\SitePortrait\Filament\SitePortraitPlugin;
use Ctrlweb\SitePortrait\Nova\SitePortraitTool;
use Ctrlweb\SitePortrait\Tests\TestCase;
use Filament\Panel;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Filament and Nova menus: no link to the administration page when it does
 * not exist (the missing route made the whole back office fail).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminMenuTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/../fixtures/back-offices.php';
        parent::setUp();

        // Without FilamentUser, the panel is open in the local environment.
        config(['app.env' => 'local']);
        $this->actingAs(new GenericUser(['id' => 1]));
    }

    protected function packageDisabled($app): void
    {
        $app['config']->set('site-portrait.enabled', false);
    }

    protected function pageDisabled($app): void
    {
        $app['config']->set('site-portrait.admin.enabled', false);
    }

    public function test_menus_link_to_the_page(): void
    {
        $panel = new Panel;
        SitePortraitPlugin::make()->register($panel);
        $this->assertTrue(($panel->items[0]->visible)());
        $this->assertStringEndsWith('/site-portrait', ($panel->items[0]->url)());

        $section = (new SitePortraitTool)->menu(Request::create('/nova'));
        $this->assertTrue(($section->canSee)());
        $this->assertStringEndsWith('/site-portrait', $section->items[0]->path);
    }

    #[DefineEnvironment('packageDisabled')]
    public function test_menus_are_hidden_when_the_package_is_disabled(): void
    {
        $this->assertMenusHidden();
    }

    #[DefineEnvironment('pageDisabled')]
    public function test_menus_are_hidden_when_the_page_is_disabled(): void
    {
        $this->assertMenusHidden();
    }

    private function assertMenusHidden(): void
    {
        $this->get('/site-portrait')->assertNotFound();

        $panel = new Panel;
        SitePortraitPlugin::make()->register($panel);
        $this->assertFalse(($panel->items[0]->visible)());

        $section = (new SitePortraitTool)->menu(Request::create('/nova'));
        $this->assertFalse(($section->canSee)());
        $this->assertSame([], $section->items);
    }
}
