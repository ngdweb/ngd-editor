<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MobileApp;
use App\Support\ModuleRegistry;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $modules = [];
        foreach (ModuleRegistry::all() as $key => $cfg) {
            // Gallery modules count images across their one-per-category records.
            $items = !empty($cfg['gallery'])
                ? $cfg['item_model']::all(['images'])->sum(fn ($r) => count($r->images ?? []))
                : $cfg['item_model']::count();

            $flat = !empty($cfg['flat']);
            $modules[$key] = $cfg + [
                'key'        => $key,
                // Flat modules (Font, Doodle) have no categories — show how many apps use them instead.
                'categories' => $flat ? null : $cfg['category_model']::count(),
                'apps_using' => $flat
                    ? \Illuminate\Support\Facades\DB::table('app_category')
                        ->where('category_type', (new $cfg['item_model'])->getMorphClass())->distinct()->count('app_id')
                    : null,
                'items'      => $items,
                'active'     => $cfg['item_model']::where('status', true)->count(),
            ];
        }

        return view('dashboard', [
            'modules'    => $modules,
            'appCount'   => MobileApp::count(),
            'activeApps' => MobileApp::where('status', true)->count(),
            'recentApps' => MobileApp::latest('id')->take(5)->get(),
        ]);
    }
}
