<!doctype html>
<html lang="fr">
<body style="margin:0;background:#f3f4f6;padding:32px 16px;font-family:Arial,sans-serif;color:#111827">
    <div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:32px;text-align:center">
        <p style="margin:0 0 8px;color:#4f46e5;font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase">
            Carte de membre
        </p>
        <h1 style="margin:0 0 8px;font-size:24px">Pointage de présence</h1>
        <p style="margin:0 0 24px;color:#4b5563">
            Bonjour {{ $employee->name }} {{ $employee->last_name }}, voici votre carte personnelle.
        </p>
        <div style="display:inline-block;border:1px solid #e5e7eb;border-radius:12px;padding:20px">
            <img
                src="{{ $message->embedData($qrCodePng, 'badge-qr.png', 'image/png') }}"
                width="240"
                height="240"
                alt="Votre code QR personnel"
                style="display:block;width:240px;height:240px"
            >
            <p style="margin:16px 0 0;font-size:18px;font-weight:bold">
                {{ $employee->name }} {{ $employee->last_name }}
            </p>
            <p style="margin:4px 0 0;color:#6b7280;font-size:14px">{{ $employee->email }}</p>
        </div>
        @if ($initialPassword)
            <div style="margin-top:24px;border-radius:12px;background:#f9fafb;padding:16px;text-align:left">
                <p style="margin:0 0 8px;font-size:14px;font-weight:bold">Mot de passe initial</p>
                <p style="margin:0;font-family:monospace;font-size:18px;word-break:break-all">{{ $initialPassword }}</p>
                <p style="margin:8px 0 0;color:#4b5563;font-size:13px">
                    Connectez-vous avec ce mot de passe, puis modifiez-le depuis votre espace personnel.
                </p>
            </div>
        @endif
        <p style="margin:24px 0 0;color:#4b5563;font-size:14px;line-height:1.5">
            Présentez ce QR à la borne pour enregistrer votre arrivée ou votre départ.
            Gardez cette carte confidentielle : toute personne qui possède le QR peut pointer en votre nom.
        </p>
    </div>
</body>
</html>
