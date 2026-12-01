@php
    $company = \App\Models\SystemSetting::get('company_profile', [
        'name' => 'PT AGUNG TRANS SOLUSINDO',
        'address' => 'Gedung Cyber 2 Lantai 15, Jl. H.R. Rasuna Said Blok X-5 No. 13, Jakarta Selatan',
        'phone' => '+62 21 5299 8000',
        'email' => 'ops@genie-logistics.co.id',
    ]);
    $urgentCount = collect($tasks)->where('priority', 'URGENT')->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $emailSubject }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #1c1c1e; margin: 0; padding: 24px; background-color: #f5f5f7; }
        .card { max-width: 640px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #e5e5ea; }
        .header { border-bottom: 2px solid #0284c7; padding-bottom: 14px; margin-bottom: 18px; }
        .title { font-size: 18px; font-weight: 700; color: #0f172a; margin: 0; }
        .meta { font-size: 13px; color: #475569; margin-top: 4px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; margin-top: 8px; }
        .badge-info { background: #e0f2fe; color: #0369a1; }
        .badge-urgent { background: #fee2e2; color: #b91c1c; margin-left: 6px; }
        .task-item { padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: 10px; background: #f8fafc; }
        .task-top { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 4px; }
        .prio-URGENT { color: #b91c1c; }
        .prio-HIGH { color: #b45309; }
        .prio-MEDIUM { color: #0369a1; }
        .prio-LOW { color: #475569; }
        .task-label { font-size: 13px; font-weight: 600; color: #0f172a; }
        .task-link { display: inline-block; margin-top: 4px; font-size: 11px; color: #0284c7; text-decoration: none; font-weight: 600; }
        .cta { display: inline-block; margin-top: 16px; padding: 10px 18px; border-radius: 10px; background: #0284c7; color: #ffffff !important; text-decoration: none; font-weight: 700; font-size: 13px; }
        .footer { margin-top: 26px; padding-top: 14px; border-top: 1px solid #e5e5ea; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
<div class="card">
    <div class="header">
        <h2 class="title">To-Do List Pagi ({{ $briefingDate->format('d M Y') }} • 07:00 WIB)</h2>
        <div class="meta">Halo <strong>{{ $recipient->name }}</strong> — {{ $recipient->job_title ?? $roleDisplay }}</div>
        <div>
            <span class="badge badge-info">Role: {{ $roleDisplay }} ({{ count($tasks) }} Tugas)</span>
            @if($urgentCount > 0)
                <span class="badge badge-urgent">{{ $urgentCount }} Prioritas URGENT</span>
            @endif
        </div>
    </div>

    <p style="font-size: 13px; color: #334155;">
        Berikut ringkasan kegiatan operasional hari ini yang disusun otomatis oleh sistem GENIE berdasarkan job desk dan jatuh tempo aktual:
    </p>

    @foreach($tasks as $idx => $task)
        @php $prio = $task['priority'] ?? 'MEDIUM'; @endphp
        <div class="task-item">
            <div class="task-top prio-{{ $prio }}">#{{ $idx + 1 }} • {{ $prio }} • {{ $task['category'] ?? 'Tugas Harian' }}</div>
            <div class="task-label">{{ $task['label'] }}</div>
            @if(!empty($task['url']))
                <a class="task-link" href="{{ $task['url'] }}">Buka Modul Terkait &rarr;</a>
            @endif
        </div>
    @endforeach

    <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="cta">Buka Papan To-Do Saya di GENIE</a>

    <div class="footer">
        <strong>{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong><br>
        {{ $company['address'] ?? 'Jakarta Selatan' }}<br>
        Email ini dikirim otomatis setiap pukul 07:00 WIB oleh GENIE Daily Role To-Do Engine.
    </div>
</div>
</body>
</html>
