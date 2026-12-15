<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    // Status badges for the table cells. One quiet gray pill for every status; the
    // state is told by the small coloured dot in front of the label, which
    // resources/css/app.css draws from the data-status attribute. So a new status
    // needs one line of CSS, not a new set of colour classes here.
    // (The class names below are only kept by Tailwind because tailwind.config.js
    // scans app/Http/Controllers/**.)
    protected function statusBadge(bool $active): string
    {
        return $this->badge($active ? 'active' : 'inactive', $active ? __('Active') : __('Inactive'));
    }

    // One badge renderer for every status column. Escapes both values: the label may be user text.
    protected function badge(string $status, ?string $label = null): string
    {
        return '<span data-status="' . e($status) . '" class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold leading-5 text-gray-700 dark:bg-gray-700 dark:text-gray-200">'
            . e($label ?? __(ucfirst($status)))
            . '</span>';
    }

    // Success response for the AJAX forms: {status, message}.
    protected function successResponse(string $message): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
        ]);
    }

    // The button of a toast that leads on from what was just done: flash it as `toast_link` beside
    // the message (components/ui/notification). Null = this person may not open that page.
    protected function toastLink(Request $request, array $permissions, string $label, string $url): ?array
    {
        return $request->user()->canAny($permissions) ? ['label' => $label, 'url' => $url] : null;
    }

    // Failure response for the AJAX forms: {status, message}, with the HTTP code.
    protected function errorResponse(string $message, int $status = 422): JsonResponse
    {
        return response()->json([
            'status' => 'failed',
            'message' => $message,
        ], $status);
    }

    /* -------- A list's filters, read from the address. Anything odd is simply not a filter. -------- */

    protected function queryText(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? (mb_substr(trim($value), 0, 60) ?: null) : null;
    }

    // A real calendar date as Y-m-d, or null.
    protected function queryDate(Request $request, string $key): ?string
    {
        $value = (string) $this->queryText($request, $key);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $value : null;
    }

    protected function queryId(Request $request, string $key): ?int
    {
        $value = (string) $this->queryText($request, $key);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
