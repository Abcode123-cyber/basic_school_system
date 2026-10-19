<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function edit()
    {
        $school = $this->school();

        return view('settings.edit', ['school' => $school, 'limit' => $school->guardianLimit()]);
    }

    public function update(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'motto' => ['nullable', 'string', 'max:190'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'address' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'url', 'max:190'],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'guardian_limit_mode' => ['required', Rule::in(['limited', 'unlimited'])],
            'guardian_limit' => ['required_if:guardian_limit_mode,limited', 'nullable', 'integer', 'between:1,20'],
        ]);

        $before = $school->guardianLimit();
        $school->fill(collect($data)->only($school->getFillable())->all());

        if ($request->hasFile('logo')) {
            if ($school->logo_path) {
                Storage::disk('local')->delete($school->logo_path);
            }
            $file = $request->file('logo');
            $school->logo_path = $file->storeAs("schools/{$school->id}", 'logo-'.bin2hex(random_bytes(6)).'.'.$file->extension(), 'local');
        }
        $school->save();

        $after = $data['guardian_limit_mode'] === 'unlimited' ? null : (int) $data['guardian_limit'];
        if ($before !== $after) {
            $school->setGuardianLimit($after);
            Audit::log('settings.guardian_limit_changed', $school, 'Guardian limit changed', ['from' => $before ?? 'unlimited', 'to' => $after ?? 'unlimited']);
        }
        Audit::log('settings.updated', $school, 'School profile updated');

        return redirect()->route('settings.edit')->with('status', 'School settings saved.');
    }

    public function logo()
    {
        $school = $this->school();
        abort_unless($school->logo_path && Storage::disk('local')->exists($school->logo_path), 404);

        return Storage::disk('local')->response($school->logo_path, null, ['Cache-Control' => 'private, max-age=300']);
    }
}
