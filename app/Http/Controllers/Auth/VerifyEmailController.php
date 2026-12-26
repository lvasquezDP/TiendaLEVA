<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\UserLanding;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class VerifyEmailController extends Controller
{
    public function __invoke(EmailVerificationRequest $request, UserLanding $landing): SymfonyResponse
    {
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            if ($user->markEmailAsVerified()) {
                /** @var MustVerifyEmail $user */
                event(new Verified($user));
            }
        }

        return $landing->redirectResponse($landing->loginUrl($user, ['verified' => '1']));
    }
}
