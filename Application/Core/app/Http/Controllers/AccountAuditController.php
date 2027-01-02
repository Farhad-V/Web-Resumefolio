<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\AccountAudit;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AccountAuditController extends Controller
{
    public function index(Request $request, AccountAudit $audit)
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:10000']]);
        abort_unless(array_diff(array_keys($request->query()), ['page']) === [], 422);

        return Inertia::render('AccountAudit', $audit->history($request->user(), SessionContext::fromRequest($request), (int) ($input['page'] ?? 1)));
    }
}
