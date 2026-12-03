<!DOCTYPE html>
<html lang="fr">
<body style="font-family:Arial,sans-serif;background:#f3f4f6;padding:20px;">
<div style="max-width:600px;margin:auto;background:#fff;border-radius:8px;overflow:hidden;">
    <div style="background:#2E5090;color:#fff;padding:25px;text-align:center;">
        <h1 style="margin:0;">Vérification de première connexion</h1>
    </div>
    <div style="padding:25px;color:#333;">
        <p>Bonjour <strong>{{ $user->name }}</strong>,</p>
        <p>Voici votre code de vérification à usage unique :</p>
        <p style="text-align:center;font-size:28px;font-weight:bold;letter-spacing:8px;">{{ $code }}</p>
        <p>Ce code expire dans 10 minutes. Ne le communiquez à personne.</p>
    </div>
</div>
</body>
</html>
