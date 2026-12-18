<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SupportAccessRequest;
use App\Models\User;
use App\Services\SupportAccessService;
use App\Services\UserActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class SupportUserController extends Controller
{
    public function index()
    {
        return Inertia::render('SuperAdmin/SupportUsers/Index', [
            'users' => User::query()
                ->where('is_support_account', true)
                ->select('id', 'name', 'email', 'email_verified_at', 'is_active as account_is_active', 'created_at')
                ->with('roles:id,name')
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request, UserActivationService $activation)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);
        $validated['email'] = strtolower($validated['email']);

        $user = DB::transaction(function () use ($validated, $activation) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(64)),
                'is_active' => true,
                'is_support_account' => true,
                'first_login_otp_required' => true,
                'must_change_password' => true,
            ]);
            $role = Role::firstOrCreate(['name' => 'support', 'guard_name' => 'web']);
            $user->syncRoles([$role]);
            $user->activation_token_hash = null;
            $user->save();
            $user->setAttribute('activation_token', $activation->issue($user));

            return $user;
        });

        $activationUrl = route('activation.show', [
            'user' => $user->id,
            'token' => $user->activation_token,
        ]);
        $sent = $activation->send($user, $user->activation_token, $request->user()->name);
        $user->offsetUnset('activation_token');

        if (! $sent) {
            Log::warning('Compte Support créé sans e-mail d’activation.', ['user_id' => $user->id]);
        }

        $flash = [
            $sent ? 'success' : 'error' => $sent
                ? "Compte Support créé. Le lien d’activation a été envoyé à {$user->email}."
                : "Compte Support créé, mais l’e-mail n’a pas été envoyé. Copiez et transmettez le lien de secours ci-dessous.",
        ];
        if (! $sent) {
            $flash['activation_url'] = $activationUrl;
        }

        return back()->with($flash);
    }

    public function toggle(Request $request, User $user, SupportAccessService $support)
    {
        abort_unless($user->is_support_account, 404);

        if ($user->is_active) {
            SupportAccessRequest::query()
                ->where('support_user_id', $user->id)
                ->whereIn('status', ['pending', 'approved', 'active'])
                ->get()
                ->each(fn (SupportAccessRequest $supportRequest) => $support->revoke($supportRequest, $request->user()));
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', 'Statut du compte Support mis à jour.');
    }

    public function resendActivation(User $user, UserActivationService $activation)
    {
        abort_unless($user->is_support_account, 404);
        abort_if($user->email_verified_at, 409, 'Ce compte est déjà activé.');

        $token = $activation->issue($user);
        $activationUrl = route('activation.show', ['user' => $user->id, 'token' => $token]);
        $sent = $activation->send($user, $token, request()->user()->name);

        $flash = [
            $sent ? 'success' : 'error' => $sent
                ? "Invitation renvoyée à {$user->email}."
                : 'L’invitation n’a pas pu être envoyée. Copiez et transmettez le lien de secours ci-dessous.',
        ];
        if (! $sent) {
            $flash['activation_url'] = $activationUrl;
        }

        return back()->with($flash);
    }
}
