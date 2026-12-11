<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/register', [
            'centralDomain' => (string) config('tenancy.central_domain'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'store_slug' => Str::slug(
                (string) ($request->input('store_slug') ?: $request->input('store_name'))
            ),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'store_name' => ['required', 'string', 'max:255'],
            'store_slug' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(Tenant::class, 'slug'),
                Rule::notIn(config('tenancy.reserved_slugs', [])),
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'store_name.required' => 'El nombre de la tienda es obligatorio.',
            'store_name.max' => 'El nombre de la tienda no puede superar los 255 caracteres.',
            'store_slug.required' => 'El subdominio es obligatorio.',
            'store_slug.min' => 'El subdominio debe tener al menos 3 caracteres.',
            'store_slug.max' => 'El subdominio no puede superar los 40 caracteres.',
            'store_slug.regex' => 'Usa solo minúsculas, números y guiones, sin empezar ni terminar con guion.',
            'store_slug.unique' => 'Ese subdominio ya está en uso.',
            'store_slug.not_in' => 'Ese subdominio está reservado. Elige otro.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $tenant = Tenant::create([
                'name' => $validated['store_name'],
                'slug' => $validated['store_slug'],
                'status' => 'active',
                'timezone' => (string) config('app.timezone', 'UTC'),
                'currency' => 'USD',
                'trial_ends_at' => now()->addDays(14),
            ]);

            $tenant->memberships()->create([
                'user_id' => $user->id,
                'role' => 'owner',
            ]);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        return to_route('dashboard')->with(
            'success',
            'Tu tienda "'.$validated['store_name'].'" está lista. Tienes 14 días de prueba.'
        );
    }
}
