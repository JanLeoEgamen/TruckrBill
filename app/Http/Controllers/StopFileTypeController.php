<?php

namespace App\Http\Controllers;

use App\Models\StopFileType;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Stop files: which files the depot attaches to a stop, by the sale type of its store (Consignment, Outright), optionally
// only for stores of one counter type (Forecounter, Autocounter) and / or that are (not) a mother account:
// a name, an example and how many. A page of its own under the System Configuration permissions, linked from
// System Configuration → Billing. The trip page reads the types through StopFileType; this is only where they are kept.
class StopFileTypeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view settings', only: ['index']),
            new Middleware('permission:edit settings', only: ['store', 'update', 'destroy']),
            // Whoever can attach a file to a stop, or read the trip it is on, may open its example.
            new Middleware('permission:view trips|confirm trips|manage trips|dispatch trips|view settings', only: ['example']),
        ];
    }

    public function index()
    {
        return view('stop-file-types.index', [
            'saleTypes' => StopFileType::SALE_TYPES,            'types' => StopFileType::grouped(),
            'maxFiles' => StopFileType::MAX_FILES,
        ]);
    }

    public function store(Request $request)
    {
        $values = $this->validated($request);
        $example = $request->file('example');

        $values['example_path'] = $example?->store(StopFileType::EXAMPLE_FOLDER, 'local');
        $values['example_name'] = $example ? mb_substr($example->getClientOriginalName(), 0, 150) : null;

        StopFileType::create($values, (int) $request->user()->id);

        return redirect()->route('stop-file-types.index')->with('success', 'File type added.');
    }

    public function update(Request $request, $id)
    {
        $type = StopFileType::find((int) $id) ?? abort(404);
        $values = $this->validated($request, (int) $type->id);
        $example = $request->file('example');

        if ($example) {
            $values['example_path'] = $example->store(StopFileType::EXAMPLE_FOLDER, 'local');
            $values['example_name'] = mb_substr($example->getClientOriginalName(), 0, 150);
        } elseif ($request->boolean('remove_example')) {
            $values['example_path'] = null;
            $values['example_name'] = null;
        }

        StopFileType::update((int) $type->id, $values);

        // The old example goes once the row points at the new one (or at none).
        if ($type->example_path && array_key_exists('example_path', $values)) {
            Storage::disk('local')->delete($type->example_path);
        }

        return redirect()->route('stop-file-types.index')->with('success', 'File type saved.');
    }

    // Soft deleted: the files already tagged with it keep its name on the bill. Its example picture goes.
    public function destroy($id)
    {
        $type = StopFileType::find((int) $id) ?? abort(404);

        StopFileType::delete((int) $type->id);

        if ($type->example_path) {
            Storage::disk('local')->delete($type->example_path);
        }

        return redirect()->route('stop-file-types.index')->with('success', 'File type removed.');
    }

    // ?download=1 saves it instead of opening it.
    public function example(Request $request, $id)
    {
        $type = StopFileType::find((int) $id);
        abort_unless($type && $type->example_path && Storage::disk('local')->exists($type->example_path), 404);

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($type->example_path, $type->example_name);
        }

        return Storage::disk('local')->response($type->example_path, $type->example_name);
    }

    private function validated(Request $request, ?int $except = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $values = $request->validate([
            'sale_type' => ['required', Rule::in(StopFileType::SALE_TYPES)],
            // Empty = every store of the sale type, whatever its counter type / mother account.
            'counter_type' => ['nullable', Rule::in(StopFileType::COUNTER_TYPES)],
            'is_mother_account' => ['nullable', Rule::in(StopFileType::YES_NO)],
            'name' => ['required', 'string', 'max:80'],
            'files' => ['required', 'integer', 'between:1,' . StopFileType::MAX_FILES],
            'example' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:4096'],
            'remove_example' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Give the file a name.',
            'files.between' => 'A stop takes 1 to ' . StopFileType::MAX_FILES . ' files of one kind.',
            'example.mimes' => 'The example must be a JPG, PNG or WebP picture, or a PDF.',
            'example.max' => 'The example can be at most 4 MB.',
        ], ['files' => 'number of files']);

        $counter = $values['counter_type'] ?? null;
        $mother = $values['is_mother_account'] ?? null;

        if (StopFileType::nameTaken($values['sale_type'], $values['name'], $except, $counter, $mother)) {
            throw ValidationException::withMessages(['name' => 'There is a file called ' . $values['name'] . ' for these stores already.']);
        }

        return [
            'sale_type' => $values['sale_type'], 'counter_type' => $counter, 'is_mother_account' => $mother,
            'name' => $values['name'], 'files' => (int) $values['files'],
        ];
    }
}
