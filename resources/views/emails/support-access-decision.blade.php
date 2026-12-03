<!DOCTYPE html>
<html lang="fr">
<body style="font-family:Arial,sans-serif;background:#f3f4f6;padding:20px;">
<div style="max-width:640px;margin:auto;background:#fff;border-radius:8px;padding:24px;color:#333;">
    <h1 style="color:#1a3a6a;">Décision de la demande d’assistance</h1>
    <p>La demande d’accès au tenant <strong>{{ $supportRequest->company->name }}</strong> a été
        <strong>{{ $approved ? 'approuvée' : 'refusée' }}</strong>.</p>
    @if($approved)
        <p>La session d’assistance peut être démarrée dans les prochaines 24 heures. Une fois ouverte, elle expirera après 4 heures.</p>
    @endif
    <p>Motif enregistré : {{ $supportRequest->reason }}</p>
</div>
</body>
</html>
