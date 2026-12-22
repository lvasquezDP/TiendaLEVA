<?php

namespace App\Services\Tenancy;

use App\Enums\MembershipRole;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Tenancy\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamManager
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly PlanAccess $planAccess,
    ) {}

    /**
     * @param  array{name: string, email: string, password?: string|null, role: string}  $data
     */
    public function addMember(Tenant $tenant, User $actor, array $data): Membership
    {
        $role = MembershipRole::from($data['role']);

        if ($role === MembershipRole::Owner && ! $this->actorIsOwner($tenant, $actor)) {
            throw ValidationException::withMessages([
                'role' => 'Solo un dueño puede asignar el rol de dueño.',
            ]);
        }

        $email = Str::lower(trim($data['email']));

        return DB::transaction(function () use ($tenant, $data, $email, $role): Membership {
            if ($role !== MembershipRole::Owner) {
                $this->planAccess->ensureWithinLimit(
                    $tenant,
                    'max_employees',
                    $tenant->memberships()->where('role', '!=', MembershipRole::Owner->value)->count(),
                );
            }

            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($user === null) {
                $password = (string) ($data['password'] ?? '');

                if ($password === '') {
                    throw ValidationException::withMessages([
                        'password' => 'La contraseña es obligatoria para crear un usuario nuevo.',
                    ]);
                }

                $user = User::query()->create([
                    'name' => trim($data['name']),
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ]);
            }

            if ($tenant->memberships()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Este usuario ya pertenece al equipo de la tienda.',
                ]);
            }

            return $tenant->memberships()->create([
                'user_id' => $user->id,
                'role' => $role->value,
            ]);
        });
    }

    public function updateRole(Tenant $tenant, User $actor, Membership $membership, MembershipRole $newRole): Membership
    {
        $this->assertMembershipBelongsToTenant($tenant, $membership);

        if ((int) $membership->user_id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'member' => 'No puedes cambiar tu propio rol.',
            ]);
        }

        $currentRole = $membership->roleEnum();

        if (! $this->actorIsOwner($tenant, $actor)
            && ($currentRole === MembershipRole::Owner || $newRole === MembershipRole::Owner)) {
            throw ValidationException::withMessages([
                'role' => 'Solo un dueño puede administrar el rol de dueño.',
            ]);
        }

        if ($currentRole === MembershipRole::Owner
            && $newRole !== MembershipRole::Owner
            && $this->ownerCount($tenant) <= 1) {
            throw ValidationException::withMessages([
                'role' => 'La tienda debe conservar al menos un dueño.',
            ]);
        }

        $membership->update(['role' => $newRole->value]);

        return $membership->fresh(['user']);
    }

    public function setPosPin(Tenant $tenant, User $actor, Membership $membership, string $pin): Membership
    {
        $this->assertMembershipBelongsToTenant($tenant, $membership);

        if ($membership->isOwner() && ! $this->actorIsOwner($tenant, $actor)) {
            throw ValidationException::withMessages([
                'pin' => 'Solo un dueño puede configurar el PIN POS de un dueño.',
            ]);
        }

        if (! $membership->canOperatePos()) {
            throw ValidationException::withMessages([
                'pin' => 'Este rol no puede operar el POS.',
            ]);
        }

        $salt = Str::random(32);

        $membership->update([
            'pos_pin_salt' => $salt,
            'pos_pin_hash' => hash('sha256', $salt.':'.$pin),
            'pos_pin_set_at' => now(),
        ]);

        return $membership->fresh(['user']);
    }

    public function removeMember(Tenant $tenant, User $actor, Membership $membership): void
    {
        $this->assertMembershipBelongsToTenant($tenant, $membership);

        if ((int) $membership->user_id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'member' => 'No puedes eliminarte a ti mismo del equipo.',
            ]);
        }

        if ($membership->isOwner() && ! $this->actorIsOwner($tenant, $actor)) {
            throw ValidationException::withMessages([
                'member' => 'Solo un dueño puede eliminar a otro dueño.',
            ]);
        }

        if ($membership->isOwner() && $this->ownerCount($tenant) <= 1) {
            throw ValidationException::withMessages([
                'member' => 'La tienda debe conservar al menos un dueño.',
            ]);
        }

        $membership->delete();
    }

    private function actorIsOwner(Tenant $tenant, User $actor): bool
    {
        return $actor->is_platform_admin
            || $this->access->role($actor, $tenant) === MembershipRole::Owner;
    }

    private function ownerCount(Tenant $tenant): int
    {
        return $tenant->memberships()
            ->where('role', MembershipRole::Owner->value)
            ->count();
    }

    private function assertMembershipBelongsToTenant(Tenant $tenant, Membership $membership): void
    {
        abort_if((int) $membership->tenant_id !== (int) $tenant->id, 404);
    }
}
