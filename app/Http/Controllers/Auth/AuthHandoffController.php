<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class AuthHandoffController extends Controller
{
    public function __invoke(Request $request, int $user): RedirectResponse
    {
        abort_unless(URL::hasValidSignature($request, false), 403);

        $redirect = (string) $request->query('redirect', '/app');

        if (! str_starts_with($redirect, '/app') || str_starts_with($redirect, '//') || str_contains($redirect, '\\')) {
            abort(403);
        }

        $targetUser = User::query()->findOrFail($user);

        Auth::login($targetUser);
        $request->session()->regenerate();

        return redirect()->to($redirect);
    }
}
