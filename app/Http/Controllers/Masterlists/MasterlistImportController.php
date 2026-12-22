<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Models\Masterlist;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// The Import button of the lists that have `import` in config/masterlists.php (rates, salary matrix).
// `preview` = only say what the file would do.
class MasterlistImportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware(Masterlist::guardPriced()),
            new Middleware('permission:edit masterlists'),
            new Middleware('throttle:20,1', only: ['import']),
        ];
    }

    // The blank template, or (?current=1) the same file filled with the records of now.
    public function template(Request $request)
    {
        $type = $request->route('type');
        $current = $request->boolean('current');
        $book = Masterlist::definition($type)['import']::template($current);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $type . ($current ? '' : '-template') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // All or nothing: a problem in any row stores nothing and answers 422 with one message per row.
    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:2048'],
            'preview' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Choose the Excel file to import.',
            'file.extensions' => 'The file must be an Excel workbook (.xlsx). Download the template to start.',
            'file.max' => 'The file may not be larger than 2 MB.',
        ]);

        $import = Masterlist::definition($request->route('type'))['import'];
        [$grid, $problem] = $import::read($request->file('file')->getRealPath());
        $preview = $request->boolean('preview');

        $result = $problem !== null ? ['errors' => [$problem]] : ($preview ? $import::judge($grid) : $import::store($grid));

        if ($result['errors']) {
            throw ValidationException::withMessages(['file' => $result['errors']]);
        }

        return response()->json([
            'status' => 'success',
            'message' => $import::summary($result, ! $preview),
            'details' => $preview ? $result['details'] : [],
        ]);
    }
}
