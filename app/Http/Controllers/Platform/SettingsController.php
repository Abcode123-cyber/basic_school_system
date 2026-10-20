<?php

namespace App\Http\Controllers\Platform;

use App\Services\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SettingsController extends PlatformController
{
    public function edit(PlatformSettings $settings)
    {
        return view('platform.settings', ['registry' => config('platform.settings'), 'values' => collect(config('platform.settings'))->map(fn ($d, $k) => $settings->get($k))->all(), 'phpLimitMb' => $this->phpUploadLimitMb()]);
    }

    public function update(Request $request, PlatformSettings $settings)
    {
        $rules = collect(config('platform.settings'))->map(fn ($d) => $d['rules'])->all();
        $data = $request->validate($rules);
        if ((int) $data['upload_limit_mb'] > $this->phpUploadLimitMb()) {
            throw ValidationException::withMessages(['upload_limit_mb' => "The server's PHP limit is {$this->phpUploadLimitMb()} MB, so uploads above that would fail regardless of this setting."]);
        }
        $changes = $settings->apply($data, $request->user());

        return back()->with('status', $changes ? 'Settings saved: '.implode(', ', array_map(fn ($k) => config("platform.settings.{$k}.label"), array_keys($changes))).'.' : 'No changes to save.');
    }

    private function phpUploadLimitMb(): int
    {
        $v = trim((string) ini_get('upload_max_filesize'));
        $n = (int) $v;

        return (int) max(1, match (strtoupper(substr($v, -1))) {
            'G' => $n * 1024, 'K' => intdiv($n, 1024), 'M' => $n, default => intdiv((int) $v, 1048576)
        });
    }
}
