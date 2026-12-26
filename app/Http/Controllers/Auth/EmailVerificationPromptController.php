<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\UserLanding;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class EmailVerificationPromptController extends Controller
{
    /**
     * Show the email verification prompt page.
     */
    public function __invoke(Request $request, UserLanding $landing): Response|SymfonyResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            return Inertia::render('auth/verify-email', ['status' => $request->session()->get('status')]);
        }

        return $landing->redirectResponse($landing->loginUrl($request->user()));
    }
}
