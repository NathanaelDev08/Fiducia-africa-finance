<?php

namespace App\Services;

use App\Mail\SupportAccessApprovalMail;
use App\Mail\SupportAccessDecisionMail;
use App\Models\Company;
use App\Models\SupportAccessRequest;
use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

class SupportAccessService
{
    public function requestAccess(User $supportUser, Company $company, string $reason): array
    {
        $existing = SupportAccessRequest::query()
            ->where('company_id', $company->id)
            ->where('support_user_id', $supportUser->id)
            ->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(fn ($query) => $query
                        ->where('status', 'approved')
                        ->where('approval_expires_at', '>', now()))
                    ->orWhere(fn ($query) => $query
                        ->where('status', 'active')
                        ->where('expires_at', '>', now()));
            })
            ->first();

        if ($existing) {
            throw new \RuntimeException('Une demande ou une session d’assistance est déjà en cours pour cette entreprise.');
        }

        $supportRequest = SupportAccessRequest::create([
            'company_id' => $company->id,
            'support_user_id' => $supportUser->id,
            'status' => 'pending',
            'reason' => $reason,
            'requested_at' => now(),
        ]);
        $this->audit($supportRequest, $supportUser, 'requested');

        $admins = $company->users()
            ->where('users.is_active', true)
            ->wherePivot('is_active', true)
            ->wherePivotIn('role', ['admin', 'admin-company'])
            ->get();

        if ($admins->isEmpty()) {
            return ['request' => $supportRequest, 'email_sent' => false];
        }

        $reviewUrl = route('settings.index', [
            'tab' => 'support',
            'support_request' => $supportRequest->id,
        ]);

        try {
            Mail::to($admins->pluck('email')->all())
                ->send(new SupportAccessApprovalMail($supportRequest->load(['company', 'supportUser']), $reviewUrl));

            return ['request' => $supportRequest, 'email_sent' => true];
        } catch (\Throwable $exception) {
            Log::error('Échec de l’envoi de la demande d’assistance.', [
                'support_access_request_id' => $supportRequest->id,
                'exception' => $exception->getMessage(),
            ]);

            return ['request' => $supportRequest, 'email_sent' => false];
        }
    }

    public function approve(SupportAccessRequest $supportRequest, User $approvedBy): SupportAccessRequest
    {
        DB::transaction(function () use ($supportRequest, $approvedBy) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            abort_unless($locked->status === 'pending', 409, 'Cette demande n’est plus en attente.');

            $locked->update([
                'status' => 'approved',
                'approved_by' => $approvedBy->id,
                'approved_at' => now(),
                'approval_expires_at' => now()->addHours(24),
            ]);
            $this->audit($locked, $approvedBy, 'approved');
        });

        $supportRequest->refresh()->load(['company', 'supportUser']);
        $this->sendDecision($supportRequest, true);

        return $supportRequest;
    }

    public function deny(SupportAccessRequest $supportRequest, User $deniedBy): SupportAccessRequest
    {
        DB::transaction(function () use ($supportRequest, $deniedBy) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            abort_unless($locked->status === 'pending', 409, 'Cette demande n’est plus en attente.');

            $locked->update([
                'status' => 'denied',
                'approved_by' => $deniedBy->id,
                'ended_at' => now(),
            ]);
            $this->audit($locked, $deniedBy, 'denied');
        });

        $supportRequest->refresh();
        $supportRequest->load(['company', 'supportUser']);
        $this->sendDecision($supportRequest, false);

        return $supportRequest;
    }

    public function startSession(SupportAccessRequest $supportRequest, User $supportUser): SupportAccessRequest
    {
        return DB::transaction(function () use ($supportRequest, $supportUser) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            $lockedSupportUser = User::query()->lockForUpdate()->findOrFail($supportUser->id);
            abort_unless(
                $locked->support_user_id === $lockedSupportUser->id
                    && $lockedSupportUser->is_support_account
                    && $lockedSupportUser->is_active
                    && $locked->status === 'approved'
                    && $locked->approval_expires_at?->isFuture()
                    && $locked->company()->where('is_active', true)->where('is_blocked', false)->exists(),
                403,
                'La demande n’est pas approuvée ou n’est plus valide.',
            );
            abort_if(
                $lockedSupportUser->companies()->exists() || $lockedSupportUser->modules()->exists(),
                409,
                'Le compte support possède déjà des accès tenant et ne peut pas ouvrir une session.',
            );

            $modules = SystemModule::query()->where('is_active', true)->get();
            $modulePermissions = [];
            foreach ($modules as $module) {
                $modulePermissions[$module->id] = [
                    'can_view' => true,
                    'can_create' => true,
                    'can_edit' => true,
                    'can_delete' => true,
                ];
            }

            $lockedSupportUser->companies()->attach($locked->company_id, [
                'role' => 'admin',
                'is_active' => true,
            ]);
            $adminRole = Role::firstOrCreate(['name' => 'admin-company', 'guard_name' => 'web']);
            Role::firstOrCreate(['name' => 'support', 'guard_name' => 'web']);
            $lockedSupportUser->syncRoles([$adminRole]);
            $lockedSupportUser->modules()->sync($modulePermissions);

            $locked->update([
                'status' => 'active',
                'started_at' => now(),
                'expires_at' => now()->addHours(4),
            ]);
            $this->audit($locked, $supportUser, 'session_started');

            return $locked->fresh(['company', 'supportUser']);
        });
    }

    public function endSession(SupportAccessRequest $supportRequest, User $supportUser): void
    {
        abort_unless($supportRequest->support_user_id === $supportUser->id, 403);
        $this->finish($supportRequest, $supportUser, 'ended');
    }

    public function resumeSession(SupportAccessRequest $supportRequest, User $supportUser): SupportAccessRequest
    {
        abort_unless(
            $supportRequest->support_user_id === $supportUser->id
                && $supportUser->is_support_account
                && $supportUser->is_active
                && $supportRequest->status === 'active'
                && $supportRequest->expires_at?->isFuture()
                && $supportRequest->company()->where('is_active', true)->where('is_blocked', false)->exists(),
            403,
            'La session d’assistance n’est plus valide.',
        );

        $this->audit($supportRequest, $supportUser, 'session_resumed');

        return $supportRequest;
    }

    public function revoke(SupportAccessRequest $supportRequest, User $revokedBy): void
    {
        abort_unless(in_array($supportRequest->status, ['pending', 'approved', 'active'], true), 409);

        DB::transaction(function () use ($supportRequest, $revokedBy) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            abort_unless(in_array($locked->status, ['pending', 'approved', 'active'], true), 409);

            if ($locked->status === 'active') {
                $this->restoreSupportAccount($locked);
            }

            $locked->update([
                'status' => 'revoked',
                'revoked_by' => $revokedBy->id,
                'ended_at' => now(),
            ]);
            $this->audit($locked, $revokedBy, 'revoked');
        });
    }

    public function expire(SupportAccessRequest $supportRequest): void
    {
        DB::transaction(function () use ($supportRequest) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            if ($locked->status !== 'active') {
                return;
            }

            $this->restoreSupportAccount($locked);
            $locked->update(['status' => 'expired', 'ended_at' => now()]);
            $this->audit($locked, null, 'session_expired');
        });
    }

    public function expireApproval(SupportAccessRequest $supportRequest): void
    {
        DB::transaction(function () use ($supportRequest) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            if ($locked->status !== 'approved' || $locked->approval_expires_at?->isFuture()) {
                return;
            }

            $locked->update(['status' => 'expired', 'ended_at' => now()]);
            $this->audit($locked, null, 'approval_expired');
        });
    }

    private function finish(SupportAccessRequest $supportRequest, User $actor, string $status): void
    {
        DB::transaction(function () use ($supportRequest, $actor, $status) {
            $locked = SupportAccessRequest::query()->lockForUpdate()->findOrFail($supportRequest->id);
            abort_unless($locked->status === 'active', 409, 'La session d’assistance n’est plus active.');

            $this->restoreSupportAccount($locked);
            $locked->update(['status' => $status, 'ended_at' => now()]);
            $this->audit($locked, $actor, $status === 'ended' ? 'session_ended' : $status);
        });
    }

    private function restoreSupportAccount(SupportAccessRequest $supportRequest): void
    {
        $supportUser = $supportRequest->supportUser;
        if (! $supportUser) {
            return;
        }

        $supportUser->companies()->detach($supportRequest->company_id);
        $supportUser->modules()->detach();
        $supportRole = Role::firstOrCreate(['name' => 'support', 'guard_name' => 'web']);
        $supportUser->syncRoles([$supportRole]);
    }

    private function sendDecision(SupportAccessRequest $supportRequest, bool $approved): void
    {
        try {
            Mail::to($supportRequest->supportUser->email)
                ->send(new SupportAccessDecisionMail($supportRequest, $approved));
        } catch (\Throwable $exception) {
            Log::error('Échec de l’envoi du résultat de la demande d’assistance.', [
                'support_access_request_id' => $supportRequest->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function audit(SupportAccessRequest $supportRequest, ?User $actor, string $action): void
    {
        $supportRequest->audits()->create([
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'created_at' => now(),
        ]);
    }
}
