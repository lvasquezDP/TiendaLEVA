<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\MembershipRole;
use App\Http\Requests\Tenant\StoreTeamMemberRequest;
use App\Http\Requests\Tenant\UpdateTeamMemberPosPinRequest;
use App\Http\Requests\Tenant\UpdateTeamMemberRoleRequest;
use App\Models\Membership;
use App\Services\Tenancy\TeamManager;
use App\Tenancy\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends TenantController
{
    public function index(Request $request, TenantAccess $access): Response
    {
        $tenant = $this->tenant();
        $actor = $request->user();
        $currentMembership = $access->membershipFor($actor, $tenant);

        $members = $tenant->memberships()
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->map(fn (Membership $membership): array => [
                'id' => $membership->id,
                'user_id' => $membership->user_id,
                'name' => $membership->user?->name,
                'email' => $membership->user?->email,
                'role' => $membership->role,
                'role_label' => $membership->roleEnum()?->label() ?? $membership->role,
                'is_owner' => $membership->isOwner(),
                'is_self' => $currentMembership !== null && (int) $currentMembership->id === (int) $membership->id,
                'can_operate_pos' => $membership->canOperatePos(),
                'has_pos_pin' => $membership->hasPosPin(),
                'pos_pin_set_at' => $membership->pos_pin_set_at?->toIso8601String(),
                'joined_at' => $membership->created_at?->toIso8601String(),
            ]);

        return Inertia::render('tenant/team/index', [
            'members' => $members,
            'roles' => MembershipRole::definitions(),
            'canManageOwners' => $actor !== null && $access->role($actor, $tenant) === MembershipRole::Owner,
            'currentMembershipId' => $currentMembership?->id,
        ]);
    }

    public function store(StoreTeamMemberRequest $request, TeamManager $manager): RedirectResponse
    {
        $validated = $request->validated();

        $manager->addMember($this->tenant(), $request->user(), $validated);

        return to_route('tenant.team.index')->with('success', 'Miembro agregado al equipo.');
    }

    public function update(UpdateTeamMemberRoleRequest $request, int $membership, TeamManager $manager): RedirectResponse
    {
        $member = $this->tenant()
            ->memberships()
            ->whereKey($membership)
            ->firstOrFail();

        $manager->updateRole(
            $this->tenant(),
            $request->user(),
            $member,
            MembershipRole::from($request->validated('role')),
        );

        return to_route('tenant.team.index')->with('success', 'Rol actualizado.');
    }

    public function updatePosPin(UpdateTeamMemberPosPinRequest $request, int $membership, TeamManager $manager): RedirectResponse
    {
        $member = $this->tenant()
            ->memberships()
            ->whereKey($membership)
            ->firstOrFail();

        $manager->setPosPin(
            $this->tenant(),
            $request->user(),
            $member,
            (string) $request->validated('pin'),
        );

        return to_route('tenant.team.index')->with('success', 'PIN POS actualizado. Se sincronizará con las terminales.');
    }

    public function destroy(Request $request, int $membership, TeamManager $manager): RedirectResponse
    {
        $member = $this->tenant()
            ->memberships()
            ->whereKey($membership)
            ->firstOrFail();

        $manager->removeMember($this->tenant(), $request->user(), $member);

        return to_route('tenant.team.index')->with('success', 'Miembro eliminado del equipo.');
    }
}
