<!doctype html>
<html lang="fr">
<body style="margin:0;background:#f3f4f6;padding:32px 16px;font-family:Arial,sans-serif;color:#111827">
    <main style="max-width:720px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px">
        <p style="margin:0 0 8px;color:#4f46e5;font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase">
            Gestion des présences
        </p>
        <h1 style="margin:0 0 8px;font-size:24px">Rapport quotidien des tâches</h1>
        <p style="margin:0 0 24px;color:#4b5563">Journée du {{ $reportDate }}</p>

        @forelse ($employees as $employee)
            <section style="margin-top:20px;border:1px solid #e5e7eb;border-radius:12px;padding:18px">
                <h2 style="margin:0 0 12px;font-size:18px">{{ $employee['employee_name'] }}</h2>
                @if (count($employee['tasks']) === 0)
                    <p style="margin:0;color:#6b7280">Aucune tâche déclarée pour cette journée.</p>
                @else
                    <ul style="margin:0;padding-left:22px">
                        @foreach ($employee['tasks'] as $task)
                            <li style="margin:8px 0;line-height:1.5">
                                <strong>{{ $task['title'] }}</strong>
                                @if ($task['description'])
                                    <div style="margin-top:3px;color:#4b5563">{{ $task['description'] }}</div>
                                @endif
                                @if ($task['completed'])
                                    <span style="color:#15803d"> — Terminée</span>
                                    @if ($task['completed_at'])
                                        <span style="color:#6b7280"> à {{ $task['completed_at'] }}</span>
                                    @endif
                                @else
                                    <span style="color:#b45309"> — Non terminée à 17 h 45</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @empty
            <p style="margin:0;color:#6b7280">Aucun employé actif n’a déclaré de tâche aujourd’hui.</p>
        @endforelse

        <p style="margin:24px 0 0;color:#6b7280;font-size:12px">
            Rapport généré automatiquement à 17 h 45.
        </p>
    </main>
</body>
</html>
