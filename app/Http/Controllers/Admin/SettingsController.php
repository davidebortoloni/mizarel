<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings of the installation, for admins: the one language the team's memory is written in. */
class SettingsController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'memory_language' => ['required', Rule::in(array_keys(Locales::SUPPORTED))],
        ]);

        Setting::put('memory_language', $data['memory_language']);

        return back()->with('status', __('Settings saved.'));
    }
}
