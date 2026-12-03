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
        <p>Utilisez le lien ci-dessous pour définir votre mot de passe. Ce lien expirera dans 24 heures.</p>
        <p style="text-align:center;">
            <a href="{{ $activationUrl }}" style="display:inline-block;background:#2E5090;color:#fff;padding:12px 30px;text-decoration:none;border-radius:6px;">
                Activer mon compte
            </a>
        </p>
        <p>Après activation, un code de vérification vous sera envoyé par e-mail lors de votre première connexion.</p>
        <p style="font-size:12px;color:#666;">Si vous n’attendiez pas cette invitation, ignorez ce message.</p>
    </div>
</div>
</body>
</html>
