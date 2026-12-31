<?php

namespace Pterodactyl\Http\Controllers\Admin\Extensions\fpmcp;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\QueryException;
use Prologue\Alerts\AlertsMessageBag;
use Illuminate\View\Factory as ViewFactory;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services\Settings;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary as BlueprintExtensionLibrary;

class fpmcpExtensionController extends Controller
{
    public function __construct(
        private BlueprintExtensionLibrary $blueprint,
        private ViewFactory $view,
        private Settings $settings,
        private AlertsMessageBag $alert,
    ) {
    }

    public function index(): View
    {
        $tools = [];
        foreach (array_keys(Settings::TOOL_DEFAULTS) as $tool) {
            $tools[$tool] = $this->settings->isToolEnabled($tool);
        }

        return $this->view->make('admin.extensions.fpmcp.index', [
            'blueprint' => $this->blueprint,
            'connectionUrl' => $this->settings->connectionUrl(),
            'tools' => $tools,
        ]);
    }

    public function post(Request $request): RedirectResponse
    {
        try {
            foreach (array_keys(Settings::TOOL_DEFAULTS) as $tool) {
                $this->settings->setToolEnabled($tool, $request->boolean('tools.' . $tool));
            }
        } catch (QueryException) {
            $this->alert->danger('The settings could not be saved.')->flash();
        }

        return redirect()->route('admin.extensions.fpmcp.index');
    }
}
