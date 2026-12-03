<!DOCTYPE html>
<html lang="fr">
<body style="font-family:Arial,sans-serif;background:#f3f4f6;padding:20px;">
<div style="max-width:640px;margin:auto;background:#fff;border-radius:8px;padding:24px;color:#333;">
    <h1 style="color:#1a3a6a;">Demande d’assistance à distance</h1>
    <p>Bonjour,</p>
    <p><strong>{{ $supportRequest->supportUser->name }}</strong> demande un accès d’assistance temporaire à <strong>{{ $supportRequest->company->name }}</strong>.</p>
    <p><strong>Motif :</strong> {{ $supportRequest->reason }}</p>
    <p>L’accès complet ne sera ouvert qu’après votre approbation. Il expirera automatiquement au bout de 4 heures et toutes les pages consultées et actions seront journalisées.</p>
    <p><a href="{{ $reviewUrl }}" style="display:inline-block;background:#1a3a6a;color:#fff;padding:12px 24px;text-decoration:none;border-radius:6px;">Examiner la demande</a></p>
    <p style="font-size:12px;color:#666;">Si vous n’attendiez pas cette demande, ignorez ce message.</p>
</div>
</body>
</html>
