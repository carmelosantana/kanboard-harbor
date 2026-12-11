<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Controller\Runner;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Core\Session\SessionManager;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class AppearanceControllerTest extends Base
{
    public function testAdminCanOpenAppearanceAndSeeTheConfiguredPreset(): void
    {
        $response = $this->prepareRequest('GET');
        $this->assertTrue($this->container['configModel']->save(['harbor_preset' => 'retro']));
        $url = $this->appearanceUrl();
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html) use ($url): bool {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);

            $links = $xpath->query('//div[@data-slot="settings-nav"]/ul/li/a[normalize-space(.) = "Harbor · Appearance"]');
            $this->assertSame(1, $links->length);
            $this->assertSame($url, $links->item(0)->getAttribute('href'));

            $forms = $xpath->query('//form[@method="post"][.//select[@name="preset"]]');
            $this->assertSame(1, $forms->length);
            $form = $forms->item(0);
            $this->assertSame($url, $form->getAttribute('action'));
            $this->assertNotSame('', $xpath->evaluate('string(input[@name="csrf_token"]/@value)', $form));

            $options = $xpath->query('.//select[@name="preset"]/option', $form);
            $labels = [];
            $selected = [];
            foreach ($options as $option) {
                $id = $option->getAttribute('value');
                $labels[$id] = $option->textContent;
                if ($option->hasAttribute('selected')) {
                    $selected[] = $id;
                }
            }
            $this->assertEquals(['newburgh' => 'Newburgh', 'shadcn' => 'Shadcn', 'retro' => 'Retro <Classic>'], $labels);
            $this->assertSame(['retro'], $selected);

            return true;
        }));

        (new Runner($this->container))->execute();
    }

    public function testAdminAppearancePageUsesTheSplitSettingsLayout(): void
    {
        $response = $this->prepareRequest('GET');
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html): bool {
            $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $pages = $document->querySelectorAll('[data-slot="settings-page"][data-layout="split"]');
            $this->assertCount(1, $pages, 'Expected one split settings page.');
            $page = $pages->item(0);

            $forms = $document->querySelectorAll('form[data-settings-form]');
            $this->assertCount(1, $forms);
            $form = $forms->item(0);
            $this->assertTrue($page->contains($form));
            $bars = $form->querySelectorAll('[data-slot="save-bar"].form-actions');
            $this->assertCount(1, $bars);
            $submit = $bars->item(0)->querySelector('button[type="submit"]');
            $this->assertNotNull($submit);
            $this->assertSame('Save', trim($submit->textContent));

            $settings = $page->querySelectorAll('[data-slot="setting"]');
            $this->assertGreaterThan(0, $settings->length);
            foreach ($settings as $setting) {
                $description = $setting->querySelector('[data-part="desc"].form-help');
                $this->assertNotNull($description);
                $this->assertNotSame('', trim($description->textContent));
                $this->assertContains($setting->getAttribute('data-width'), ['xs', 'sm', 'md', 'lg', 'full']);
            }

            foreach ($document->querySelectorAll('label[for]') as $label) {
                $id = $label->getAttribute('for');
                $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
            }
            $content = $page->closest('#config-section .sidebar-content');
            $this->assertNotNull($content);
            $this->assertCount(0, $content->querySelectorAll('[style]'));

            return true;
        }));

        (new Runner($this->container))->execute();
    }

    public function testAdminPostSavesARegisteredPreset(): void
    {
        $response = $this->prepareRequest('POST');
        $response->expects($this->once())->method('redirect')->with($this->appearanceUrl());

        (new Runner($this->container))->execute();

        $this->assertSame('retro', $this->container['configModel']->getOption('harbor_preset'));
    }

    public function testUnregisteredPresetReturnsBadRequestWithoutWriting(): void
    {
        $response = $this->prepareRequest('POST', preset: 'unregistered');
        $response->expects($this->once())->method('html')->with($this->anything(), 400);
        $response->expects($this->never())->method('redirect');

        (new Runner($this->container))->execute();

        $this->assertSame('newburgh', $this->container['configModel']->getOption('harbor_preset'));
    }

    /** @dataProvider requestMethods */
    public function testNonAdminIsForbidden(string $method): void
    {
        $response = $this->prepareRequest($method, role: Role::APP_USER);
        $response->expects($this->once())->method('html')->with($this->stringContains('Access Forbidden'), 403);
        $response->expects($this->never())->method('redirect');

        (new Runner($this->container))->execute();

        $this->assertSame('newburgh', $this->container['configModel']->getOption('harbor_preset'));
    }

    public static function requestMethods(): array
    {
        return [['GET'], ['POST']];
    }

    public function testMissingCsrfTokenIsForbiddenWithoutWriting(): void
    {
        $response = $this->prepareRequest('POST', csrf: false);
        $response->expects($this->once())->method('html')->with($this->stringContains('Access Forbidden'), 403);
        $response->expects($this->never())->method('redirect');

        (new Runner($this->container))->execute();

        $this->assertSame('newburgh', $this->container['configModel']->getOption('harbor_preset'));
    }

    public function testCleanRouteDispatchesToAppearance(): void
    {
        $route = $this->container['route']->enable();
        (new Plugin($this->container))->initialize();

        $this->assertSame(
            ['controller' => 'HarborAppearanceController', 'action' => 'show', 'plugin' => 'Harbor'],
            $route->findRoute('harbor/appearance')
        );
    }

    private function appearanceUrl(): string
    {
        return $this->container['helper']->url->to('HarborAppearanceController', 'show', ['plugin' => 'Harbor']);
    }

    private function prepareRequest(
        string $method,
        string $preset = 'retro',
        string $role = Role::APP_ADMIN,
        bool $csrf = true,
    ): Response {
        (new Plugin($this->container))->initialize();
        $this->container['hook']->on('harbor:presets', static fn (): array => [
            'id' => 'retro',
            'label' => 'Retro <Classic>',
            'background' => ['light' => '#fff', 'dark' => '#111'],
            'stylesheet' => 'plugins/Retro/Assets/css/retro.css',
        ]);
        $this->assertTrue($this->container['configModel']->save(['harbor_preset' => 'newburgh']));

        $users = $this->container['userModel'];
        $userId = $role === Role::APP_ADMIN ? 1 : $users->create(['username' => 'appearance-member', 'role' => $role]);
        $this->container['userSession']->initialize($users->getById($userId));
        $this->container['sessionManager'] = $this->createMock(SessionManager::class);

        $post = $method === 'POST' ? ['preset' => $preset] : [];
        if ($method === 'POST' && $csrf) {
            $post['csrf_token'] = $this->container['token']->getCSRFToken();
        }
        unset($this->container['request']);
        $this->container['request'] = new Request(
            $this->container,
            ['REQUEST_METHOD' => $method, 'PHP_SELF' => '/index.php'],
            ['controller' => 'HarborAppearanceController', 'action' => 'show', 'plugin' => 'Harbor'],
            $post
        );
        $this->container['router']->dispatch();

        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;

        return $response;
    }
}
