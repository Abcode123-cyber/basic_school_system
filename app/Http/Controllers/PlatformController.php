<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\User;
use App\Services\SchoolProvisioner;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PlatformController extends Controller
{
    public function index()
    {
        $schools = School::withCount(['memberships', 'students'])->orderBy('name')->get();

        return view('platform.index', compact('schools'));
    }

    public function create()
    {
        return view('platform.create');
    }

    public function store(Request $request, SchoolProvisioner $provisioner)
    {
        $existing = User::where('email', (string) $request->input('admin_email'))->first();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:schools,slug', Rule::notIn(['platform', 'new'])],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email', 'max:190'],
            'admin_password' => [$existing ? 'nullable' : 'required', Password::min(10)->letters()->numbers()],
        ]);

        $school = DB::transaction(function () use ($data, $existing, $provisioner, $request) {
            $admin = $existing ?? tap(new User(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password']]))->save();

            return $provisioner->create($data, $admin, $request->user());
        });

        return redirect()->route('platform.schools.index')->with('status', "{$school->name} was created. Its address is /schools/{$school->slug}.");
    }

    public function status(School $school)
    {
        $school->forceFill(['status' => $school->status === 'active' ? 'suspended' : 'active'])->save();
        Audit::log('school.status_changed', $school, "School set to {$school->status}", ['status' => $school->status], $school);

        return back()->with('status', "{$school->name} is now {$school->status}.");
    }
}
