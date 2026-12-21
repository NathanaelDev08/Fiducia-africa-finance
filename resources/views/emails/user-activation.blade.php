<!DOCTYPE html>
<html lang="fr">
<body style="font-family:Arial,sans-serif;background:#f3f4f6;padding:20px;">
<div style="max-width:600px;margin:auto;background:#fff;border-radius:8px;overflow:hidden;">
    <div style="background:#2E5090;color:#fff;padding:25px;text-align:center;">
        <h1 style="margin:0;">Bienvenue sur FIDUCIA AFRIC</h1>
    </div>
    <div style="padding:25px;color:#333;">
        <p>Bonjour <strong>{{ $user->name }}</strong>,</p>
        <p>{{ $invitedBy }} vous a créé un compte pour accéder à FIDUCIA AFRIC.</p>
        <p><strong>Adresse de connexion :</strong> {{ $user->email }}</p>
        @if ($memberships->isNotEmpty())
            <p><strong>Entreprise(s) et rôle(s) :</strong></p>
            <ul>
                @foreach ($memberships as $membership)
                    <li>{{ $membership['name'] }} — {{ $membership['role'] }}</li>
                @endforeach
            </ul>
        @endif
        @if ($moduleAccess->isNotEmpty())
            <p><strong>Vos modules et actions autorisés :</strong></p>
            <ul>
                @foreach ($moduleAccess as $module)
                    <li>{{ $module['name'] }} — {{ implode(', ', $module['actions']) }}</li>
                @endforeach
            </ul>
        @else
            <p>Aucun module n’est actuellement attribué à votre compte. Contactez l’administrateur si cela vous semble incorrect.</p>
        @endif
        <p>Utilisez le lien ci-dessous pour définir votre mot de passe. Ce lien expirera dans 24 heures.</p>
        <p style="text-align:center;">
            <a href="{{ $activationUrl }}" style="display:inline-block;background:#2E5090;color:#fff;padding:12px 30px;text-decoration:none;border-radius:6px;">
                Activer mon compte
            </a>
        </p>
        <p>Si le bouton ne s’affiche pas, utilisez ce lien :
            <a href="{{ $activationUrl }}">{{ $activationUrl }}</a>
        </p>
        <p>Après avoir défini votre mot de passe, connectez-vous ici :
            <a href="{{ $loginUrl }}">{{ $loginUrl }}</a>.
            Entrez votre adresse e-mail et votre mot de passe. Lors de votre première connexion, saisissez également le code à usage unique qui vous sera envoyé par e-mail.
        </p>
        <p>Pour les prochaines connexions, utilisez la même adresse e-mail et le mot de passe que vous aurez choisi.</p>
        <p style="font-size:12px;color:#666;">Si vous n’attendiez pas cette invitation, ignorez ce message.</p>
    </div>
</div>
</body>
</html>
