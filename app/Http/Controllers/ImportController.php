<?php

namespace App\Http\Controllers;

use App\Services\StudentImporter;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function index()
    {
        return view('imports.index', ['batches' => $this->school()->importBatches()->with('user')->latest('id')->paginate(15)]);
    }

    public function create()
    {
        return view('imports.create', ['headers' => StudentImporter::HEADERS]);
    }

    public function template()
    {
        $example = ['', 'Amina', '', 'Bello', 'Female', '2015-04-12', '', '', '', '12 Example Street', 'Kano', 'Islam', '', 'Primary 3', 'A', 'Musa', 'Bello', '08031234567', '', 'Father', '', '', '', '', ''];

        return response()->streamDownload(function () use ($example) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, StudentImporter::HEADERS);
            fputcsv($out, $example);
            fclose($out);
        }, 'student-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request, StudentImporter $importer)
    {
        $school = $this->school();
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt']], ['file.mimes' => 'Upload a CSV file. In Excel use File → Save As → “CSV UTF-8”.']);
        $file = $request->file('file');
        $path = $file->storeAs("schools/{$school->id}/imports", bin2hex(random_bytes(12)).'.csv', 'local');

        $batch = $school->importBatches()->create([
            'type' => 'students', 'original_name' => mb_substr(preg_replace('/[^\w\s.\-()]/u', '_', $file->getClientOriginalName()), 0, 190), 'stored_path' => $path,
        ]);
        $batch->forceFill(['user_id' => $request->user()->id])->save();
        try {
            $importer->preview($batch, $school, $request->user());
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            $batch->delete();
            throw $e;
        }
        Audit::log('import.previewed', $batch, "Import file {$batch->original_name} previewed", ['rows' => $batch->total_rows, 'valid' => $batch->valid_rows, 'invalid' => $batch->invalid_rows]);

        return redirect()->route('imports.show', $batch->id);
    }

    public function show(int $id)
    {
        $batch = $this->school()->importBatches()->findOrFail($id);

        return view('imports.show', ['batch' => $batch, 'rowErrors' => $batch->errors()->orderBy('row_number')->limit(200)->get(), 'errorCount' => $batch->errors()->count()]);
    }

    public function confirm(Request $request, int $id, StudentImporter $importer)
    {
        $school = $this->school();
        $batch = $school->importBatches()->findOrFail($id);
        abort_unless($batch->status === 'previewed', 422, 'This import has already been processed.');
        abort_if($batch->valid_rows === 0, 422, 'There are no valid rows to import.');
        $importer->commit($batch, $school, $request->user());

        return redirect()->route('imports.show', $batch->id)->with('status', $batch->imported_rows.' '.Str::plural('student', $batch->imported_rows).' imported.');
    }

    public function cancel(int $id)
    {
        $batch = $this->school()->importBatches()->findOrFail($id);
        abort_unless($batch->status === 'previewed', 422);
        Storage::disk('local')->delete($batch->stored_path);
        $batch->forceFill(['status' => 'cancelled'])->save();
        Audit::log('import.cancelled', $batch, "Import {$batch->original_name} cancelled");

        return redirect()->route('imports.index')->with('status', 'Import cancelled. Nothing was added.');
    }

    public function errors(int $id)
    {
        $batch = $this->school()->importBatches()->findOrFail($id);
        $errors = $batch->errors()->orderBy('row_number')->get();
        abort_if($errors->isEmpty(), 404);
        $cols = collect($errors)->flatMap(fn ($e) => array_keys($e->raw))->unique()->values()->all();
        Audit::log('import.errors_downloaded', $batch, 'Import error report downloaded');

        return response()->streamDownload(function () use ($errors, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['row_number', 'problems'], $cols));
            foreach ($errors as $e) {
                fputcsv($out, array_merge([$e->row_number, implode(' | ', $e->errors)], array_map(fn ($c) => self::safe($e->raw[$c] ?? ''), $cols)));
            }
            fclose($out);
        }, 'import-errors-'.$batch->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Neutralise spreadsheet formula injection in exported/echoed cell values. */
    public static function safe(?string $v): string
    {
        $v = (string) $v;

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
