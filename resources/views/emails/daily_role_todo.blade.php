@php
    $company = \App\Support\CompanyProfile::get();
    $urgentCount = collect($tasks)->where('priority', 'URGENT')->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $emailSubject }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; line-height: 1.55; color: #1c1c1e; margin: 0; padding: 24px 12px; background-color: #f5f5f7;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 620px; background-color: #ffffff; border: 1px solid #e5e5ea; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0284c7; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">To-Do List Pagi ({{ $briefingDate->format('d M Y') }} &bull; 07:00 WIB)</h1>
                            <p style="margin: 4px 0 0; font-size: 13px; color: #475569;">
                                Halo <strong>{{ $recipient->name }}</strong> &mdash; {{ $recipient->job_title ?? $roleDisplay }}
                            </p>
                            <p style="margin: 8px 0 0; font-size: 12px; color: #475569;">
                                Peran: <strong style="color: #0369a1;">{{ $roleDisplay }}</strong> &bull; {{ count($tasks) }} Tugas
                                @if($urgentCount > 0)
                                    &nbsp;<span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background-color: #fee2e2; color: #b91c1c;">{{ $urgentCount }} Prioritas Mendesak</span>
                                @endif
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 22px 28px;">
                            <p style="margin: 0 0 16px; font-size: 13px; color: #334155;">
                                Ringkasan tugas operasional hari ini berdasarkan tanggung jawab peran dan jatuh tempo aktual:
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #e5e5ea; border-radius: 10px; border-collapse: separate; border-spacing: 0;">
                                @foreach($tasks as $idx => $task)
                                    @php
                                        $prio = strtoupper((string) ($task['priority'] ?? 'MEDIUM'));
                                        $prioColor = match ($prio) {
                                            'URGENT' => '#b91c1c',
                                            'HIGH' => '#b45309',
                                            'MEDIUM' => '#0369a1',
                                            default => '#475569',
                                        };
                                        $prioLabel = match ($prio) {
                                            'URGENT' => 'Mendesak',
                                            'HIGH' => 'Prioritas Tinggi',
                                            'MEDIUM' => 'Perlu Dipantau',
                                            default => 'Normal',
                                        };
                                        $isLast = $loop->last;
                                    @endphp
                                    <tr>
                                        <td style="padding: 12px 14px; {{ $isLast ? '' : 'border-bottom: 1px solid #e5e5ea;' }}">
                                            <div style="font-size: 11px; font-weight: 700; color: {{ $prioColor }}; margin-bottom: 3px;">
                                                #{{ $idx + 1 }} &bull; {{ $prioLabel }} &bull; {{ $task['category'] ?? 'Tugas Harian' }}
                                            </div>
                                            <div style="font-size: 13px; font-weight: 600; color: #0f172a;">{{ $task['label'] }}</div>
                                            @if(!empty($task['url']))
                                                <div style="margin-top: 4px;">
                                                    <a href="{{ $task['url'] }}" style="font-size: 11.5px; color: #0284c7; text-decoration: none; font-weight: 600;">Buka Modul Terkait &rarr;</a>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-top: 20px;">
                                <tr>
                                    <td align="left">
                                        <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" style="display: inline-block; padding: 10px 18px; border-radius: 8px; background-color: #0284c7; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 13px;">Buka Papan To-Do Saya di GENIE</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; font-size: 12px; color: #64748b;">
                            <strong style="color: #334155;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong><br>
                            {{ $company['address'] ?? 'Jakarta Selatan' }}<br>
                            Dikirim otomatis setiap pukul 07:00 WIB oleh GENIE.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
