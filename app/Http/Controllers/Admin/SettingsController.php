<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Support\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Business $business): View
    {
        return view('admin.settings.edit', [
            // Current value of every setting (saved value, or the config default).
            'settings' => $business->values(),
        ]);
    }

    public function update(SettingsRequest $request, Business $business): RedirectResponse
    {
        $business->save($request->validated());

        return redirect()->route('admin.settings.edit')->with('success', __('Settings saved.'));
    }
}
