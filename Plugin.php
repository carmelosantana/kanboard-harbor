<?php

namespace Kanboard\Plugin\Harbor;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\Harbor\Action\ActionRegistry;
use Kanboard\Plugin\Harbor\Assets\ModuleLoader;
use Kanboard\Plugin\Harbor\Controller\SubtaskStatusController;
use Kanboard\Plugin\Harbor\Helper\DashHelper;
use Kanboard\Plugin\Harbor\Helper\HarborHelper;
use Kanboard\Plugin\Harbor\Helper\KitHelper;
use Kanboard\Plugin\Harbor\Phone\LastProject;
use Kanboard\Plugin\Harbor\Phone\PhoneTabs;
use Kanboard\Plugin\Harbor\Shell\AppRegistry;
use Kanboard\Plugin\Harbor\Shell\Shell;
use Kanboard\Plugin\Harbor\Theme\PresetRegistry;
use Kanboard\Plugin\Harbor\Theme\TemplateChain;
use Kanboard\Plugin\Harbor\Theme\ThemeColors;
use WeakMap;

/**
 * Harbor Plugin (successor to ShadcnTheme)
 *
 * The suite's flagship theme and UI kit: Newburgh and Shadcn presets in light and
 * dark, a server-rendered theme with no flash, the kit components and the
 * kit:actions registry.
 *
 * @package  Kanboard\Plugin\Harbor
 * @author   Carmelo Santana <carmelo@carmelosantana.com>
 * @license  MIT License
 * @link     https://github.com/carmelosantana/kanboard-harbor
 */
class Plugin extends Base
{
    /** Listeners add segmented rows to the user menu; see docs/shell.md#user-menu-rows. */
    public const USER_MENU_ROWS_HOOK = 'harbor:user-menu:rows';
    public const TOKENS_STYLESHEET = 'plugins/Harbor/Assets/css/tokens.css';

    private const LEGACY_THEME_KEY = 'shadcn_theme_mode';

    /** @var WeakMap<\PicoDb\Database, bool>|null */
    private static ?WeakMap $shadcnHistory = null;

    /**
     * Initialize the plugin
     *
     * @access public
     */
    public function initialize()
    {
        $this->container['harborActionRegistry'] = static fn ($container) => new ActionRegistry($container);
        $this->container['harborPresetRegistry'] = static fn ($container) =>
            PresetRegistry::fromHook($container['hook'], $container['logger']);
        $this->container['harborTheme'] = static fn ($container) =>
            new ThemeColors($container['harborPresetRegistry'], $container['configModel']);
        $this->container['harborAppRegistry'] = static fn ($container) => new AppRegistry($container);
        $this->container['harborShell'] = static fn ($container) => new Shell($container);
        $this->helper->register('harbor', HarborHelper::class);
        $this->helper->register('kit', KitHelper::class);
        $this->helper->register('dash', DashHelper::class);
        $this->hook->on('kit:actions', $this->subtaskActions(...));
        $this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
            $controller === 'BoardViewController' && $plugin === null ? ['board'] : []
        );
        $this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array => match ([$controller, $plugin]) {
            ['ConfigController', null], ['HarborAppearanceController', 'Harbor'] => ['settings'],
            ['HarborInboxController', 'Harbor'] => ['panes'],
            ['HarborStyleGuideController', 'Harbor'] => ['board', 'activity', 'float', 'chat', 'charts', 'dash', 'ops', 'nav', 'media', 'panes', 'settings'],
            default => [],
        });
        $this->hook->on('kit:modules', fn (string $controller): array =>
            $this->userSession->isLogged() || in_array($controller, ['AuthController', 'TwoFactorController'], true) ? ['phone'] : []
        );
        $this->hook->on('kit:modules', fn (string $controller): array =>
            $this->dockActions($controller) === [] ? [] : ['dock']
        );
        $this->hook->on('kit:modules', fn (): array => $this->userSession->isLogged() ? ['shell'] : []);
        $this->hook->on(AppRegistry::HOOK, static fn (): array => [[
            'id' => 'harbor.inbox',
            'label' => t('Inbox'),
            'icon' => 'inbox',
            'route' => ['HarborInboxController', 'show', 'plugin' => 'Harbor'],
            'order' => 30,
            'keywords' => ['activity', 'notifications'],
        ]]);
        $this->hook->on('harbor:phone:tabs', fn (): array => [
            'id' => 'inbox',
            'label' => t('Inbox'),
            'icon' => 'inbox',
            'url' => $this->helper->url->to('HarborInboxController', 'show', ['plugin' => 'Harbor']),
            'order' => 10,
        ]);

        $this->migrateThemePreference();
        // At normal plugin load the session has yet to open.
        $this->on('app.bootstrap', $this->migrateThemePreference(...));
        $this->on(AuthenticationManager::EVENT_SUCCESS, $this->migrateThemePreference(...));
        
        // Hook into CSS and JS assets
        $this->hookAssets();
        
        // Hook into template overrides
        $this->hookTemplates();
        $this->hook->on('template:config:sidebar', ['template' => 'Harbor:config/sidebar']);
        $this->template->hook->attach('template:dashboard:sidebar', 'Harbor:dashboard/sidebar');
        $this->template->hook->attachCallable('template:layout:bottom', 'Harbor:kit/tab_bar', $this->phoneTabContext(...));
        $this->template->hook->attachCallable('template:layout:bottom', 'Harbor:kit/dock', $this->dockContext(...));
        $this->template->hook->attach('template:subtask:table:header:before-timetracking', 'Harbor:subtask/row_actions', ['header' => true]);
        $this->template->hook->attachCallable(
            'template:subtask:table:rows',
            'Harbor:subtask/row_actions',
            fn (array $subtask): array => [
                'projectId' => $this->memoryCache->proxy($this->taskFinderModel, 'getProjectId', $subtask['task_id']),
                'startAllowed' => !$this->memoryCache->proxy(
                    $this->subtaskStatusModel,
                    'hasSubtaskInProgress',
                    $this->userSession->getId()
                ),
            ]
        );
        
        // Add custom routes
        $this->addRoutes();
    }

    private function dockActions(string $controller): array
    {
        if (!$this->userSession->isLogged()) {
            return [];
        }

        $hidden = match ($controller) {
            'AuthController', 'TwoFactorController', 'ExportController' => true,
            'BoardViewController', 'TaskViewController' => $this->router->getAction() === 'readonly',
            default => false,
        };

        return $hidden ? [] : $this->container['harborActionRegistry']->forDock($this->userSession->getAll());
    }

    private function dockContext(): array
    {
        $actions = [];
        foreach ($this->dockActions($this->router->getController()) as $action) {
            $href = $this->dockHref($action['route']);
            if ($href === null) {
                continue;
            }

            $action['route'] = $href;
            $action['panel'] = isset($action['panel']) ? $this->dockHref($action['panel']) : null;
            $actions[] = $action;
        }

        return ['actions' => $actions];
    }

    private function dockHref(array|string $route): ?string
    {
        if (is_string($route)) {
            return $route;
        }

        $controller = $route['controller'] ?? $route[0] ?? null;
        $action = $route['action'] ?? $route[1] ?? null;
        if (!is_string($controller) || !is_string($action)) {
            return null;
        }

        $params = array_diff_key($route, [0 => true, 1 => true, 'controller' => true, 'action' => true]);
        // Accept core's href($controller, $action, $params) shape as well as flat named params.
        if (is_array($params[2] ?? null)) {
            $params = $params[2] + array_diff_key($params, [2 => true]);
        }
        // Core's href() escapes query separators. The template escapes the complete attribute.
        return str_replace('&amp;', '&', $this->helper->url->href($controller, $action, $params));
    }

    private function phoneTabContext(): array
    {
        if (!$this->userSession->isLogged()) {
            return ['signedIn' => false];
        }

        $controller = $this->router->getController();
        $active = match ($controller) {
            'DashboardController' => 'dashboard',
            'ProjectListController', 'BoardViewController', 'ProjectOverviewController',
            'TaskListController', 'TaskViewController' => 'boards',
            'SearchController' => 'search',
            'TaskCreationController' => 'new',
            'UserViewController' => 'me',
            default => null,
        };
        $userId = $this->userSession->getId();
        $projectId = $this->request->getIntegerParam('project_id');
        $taskId = $this->request->getIntegerParam('task_id');
        if ($projectId === 0 && $taskId > 0) {
            $projectId = $this->taskFinderModel->getProjectId($taskId);
        }

        $lastProject = new LastProject($this->container);
        $newProjectId = 0;
        if ($projectId > 0
            && $this->helper->user->hasProjectAccess($controller, $this->router->getAction(), $projectId)
            && $this->projectModel->exists($projectId)
            && $this->helper->user->hasProjectAccess('TaskCreationController', 'show', $projectId)) {
            if (in_array($controller, ['BoardViewController', 'TaskViewController', 'ProjectOverviewController'], true)) {
                $lastProject->remember($userId, $projectId);
            }
            $newProjectId = $projectId;
        }

        $lastProjectId = $newProjectId === 0 ? $lastProject->usable($userId) : 0;
        return [
            'signedIn' => true,
            'active' => $active,
            'projectId' => $newProjectId,
            'lastProjectId' => $lastProjectId,
            'projects' => $newProjectId === 0 && $lastProjectId === 0
                ? $lastProject->taskCreationProjects($userId)
                : [],
            'apps' => PhoneTabs::fromHook($this->hook, $this->logger)->all(),
            'dockActions' => array_filter($this->dockContext()['actions'], static fn (array $action): bool => $action['phone']),
        ];
    }

    private function subtaskActions(): array
    {
        $actions = [];
        $can = fn (array $entity, array $user): bool => SubtaskStatusController::canSet(
            $this->container,
            (int) ($entity['project_id'] ?? 0),
            (int) ($user['id'] ?? 0)
        );

        foreach ([
            ['done', 'Mark done', 'd', 'status != done', 'done'],
            ['start', 'Start working', 's', 'status == todo and start_allowed == 1', 'doing'],
            ['todo', 'Back to todo', 't', 'status != todo', 'todo'],
        ] as [$id, $label, $key, $when, $status]) {
            $actions[] = [
                'id' => 'subtask.' . $id,
                'label' => t($label),
                'slot' => 'subtask-row',
                'key' => $key,
                'when' => $when,
                'states_from' => SubtaskStatusController::STATUSES,
                'route' => ['SubtaskStatusController', 'set', 'plugin' => 'Harbor', 'status' => $status],
                'risk' => 'reversible',
                'stepUp' => false,
                'can' => $can,
            ];
        }

        return $actions;
    }

    private function migrateThemePreference(): void
    {
        $userId = $this->userSession->getId();
        $marker = 'harbor_migrated_theme';
        if ($userId <= 0 || ($_SESSION[$marker] ?? null) === $userId) {
            return;
        }
        if ($this->userMetadataModel->exists($userId, $marker)) {
            $_SESSION[$marker] = $userId;
            return;
        }

        $legacyTheme = $this->userMetadataModel->get($userId, self::LEGACY_THEME_KEY, null);
        if ($legacyTheme === null && $this->hasShadcnHistory()
            && !$this->userMetadataModel->exists($userId, self::LEGACY_THEME_KEY)) {
            $legacyTheme = 'dark';
        }
        $theme = $legacyTheme === 'system' ? 'auto' : $legacyTheme;
        if (in_array($theme, ['dark', 'auto'], true)) {
            // Check the stored theme in the write itself in case another session changed it.
            $this->db->table(UserModel::TABLE)
                ->eq('id', $userId)
                ->eq('theme', 'light')
                ->update(['theme' => $theme]);

            $postAuthValidated = $this->userSession->isPostAuthenticationValidated();
            $this->userSession->refresh($userId);
            if ($postAuthValidated) {
                $this->userSession->setPostAuthenticationAsValidated();
            }
        }

        if ($this->userMetadataModel->save($userId, [$marker => '1'])) {
            $_SESSION[$marker] = $userId;
        }
    }

    private function hasShadcnHistory(): bool
    {
        self::$shadcnHistory ??= new WeakMap();
        return self::$shadcnHistory[$this->db] ??= $this->detectShadcnHistory();
    }

    private function detectShadcnHistory(): bool
    {
        foreach (array_keys($this->configModel->getAll()) as $option) {
            if (str_starts_with($option, 'shadcn_')) {
                return true;
            }
        }

        return $this->db->table('user_has_metadata')->eq('name', self::LEGACY_THEME_KEY)->exists();
    }

    /**
     * Hook CSS and JavaScript assets
     *
     * @return void
     */
    private function hookAssets()
    {
        // Load palette tokens before component styles.
        $this->hook->on('template:layout:css', [
            'template' => self::TOKENS_STYLESHEET
        ]);
        
        $this->hook->on('template:layout:css', [
            'template' => 'plugins/Harbor/Assets/css/kit.css'
        ]);

        $this->hook->on('template:layout:js', [
            'template' => 'plugins/Harbor/Assets/js/kit.js',
        ]);

        // Core's asset hook takes static paths. Register them after the router dispatches.
        $this->on('app.bootstrap', function (): void {
            $controller = $this->router->getController();
            $plugin = $this->router->getPlugin() ?: null;
            $loader = new ModuleLoader($this->hook, $this->logger);
            $loader->register($controller, $plugin);

            // Proxy and remember-me logins can establish the session after bootstrap
            // and render the signed-in layout in this same request.
            if (!$this->userSession->isLogged()) {
                $this->on(AuthenticationManager::EVENT_SUCCESS, static fn () => $loader->register($controller, $plugin));
            }

            if (in_array($controller, ['AuthController', 'TwoFactorController'], true)) {
                $this->hook->on('template:layout:css', [
                    'template' => 'plugins/Harbor/Assets/css/login.css',
                ]);
            }
            if ($controller === 'TwoFactorController' && $this->router->getAction() === 'code') {
                $this->hook->on('template:layout:js', [
                    'template' => 'plugins/Harbor/Assets/js/login-code.js',
                ]);
            }
        });
    }

    /**
     * Hook template overrides
     *
     * @return void
     */
    private function hookTemplates()
    {
        $template = $this->template;
        TemplateChain::register($template, 'layout', 'Harbor:layout');

        // The shell owns the header, the project tab strip and the dashboard sidebar's plugin links.
        TemplateChain::register($template, 'header', 'Harbor:header/app_header');
        TemplateChain::register($template, 'project_header/views', 'Harbor:project_header/views');
        TemplateChain::register($template, 'dashboard/sidebar', 'Harbor:dashboard/sidebar_shell');
        TemplateChain::register($template, 'config/sidebar', 'Harbor:config/sidebar_shell');

        $template->setTemplateOverride('auth/index', 'Harbor:auth/index');
        $template->setTemplateOverride('twofactor/check', 'Harbor:twofactor/check');
    }

    /**
     * Add custom routes
     *
     * @return void
     */
    private function addRoutes()
    {
        $this->route->addRoute('harbor/inbox', 'HarborInboxController', 'show', 'Harbor');
        $this->route->addRoute('harbor/inbox/read', 'HarborInboxController', 'read', 'Harbor');
        $this->route->addRoute('harbor/appearance', 'HarborAppearanceController', 'show', 'Harbor');
        $this->route->addRoute('harbor/theme/:mode', 'ThemeController', 'set', 'Harbor');
        $this->route->addRoute('harbor/density/:mode', 'DensityController', 'set', 'Harbor');
        $this->route->addRoute('harbor/keys/:mode', 'KeysController', 'set', 'Harbor');
        $this->route->addRoute('harbor/panes/:view', 'PanesController', 'save', 'Harbor');
        $this->route->addRoute('harbor/panes/:view/reset', 'PanesController', 'reset', 'Harbor');
        $this->route->addRoute('harbor/subtask/:subtask_id/status/:status', 'SubtaskStatusController', 'set', 'Harbor');
    }

    /**
     * Get plugin name
     *
     * @return string
     */
    public function getPluginName(): string
    {
        return 'Harbor';
    }

    /**
     * Get plugin description
     *
     * @return string
     */
    public function getPluginDescription(): string
    {
        return 'The suite\'s flagship theme and UI kit: Newburgh and Shadcn presets, light and dark, no-flicker loading.';
    }

    /**
     * Get plugin author
     *
     * @return string
     */
    public function getPluginAuthor(): string
    {
        return 'Carmelo Santana';
    }

    /**
     * Get plugin version
     *
     * @return string
     */
    public function getPluginVersion(): string
    {
        return '2.11.0';
    }

    /**
     * Get compatible Kanboard version
     *
     * @return string
     */
    public function getCompatibleVersion(): string
    {
        return '>=1.2.47';
    }

    /**
     * Get plugin homepage
     *
     * @return string
     */
    public function getPluginHomepage(): string
    {
        return 'https://github.com/carmelosantana/kanboard-harbor';
    }

    /**
     * Get plugin license
     *
     * @return string
     */
    public function getPluginLicense(): string
    {
        return 'MIT';
    }
}
