{{-- E-mail of a notification (decision 0061): plain HTML, inline styles, no image or remote content. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $message->title }}</title>
</head>
<body style="margin:0;padding:24px;background:#fafaf9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1917;font-size:15px;line-height:1.5;">
<div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e7e5e4;border-radius:8px;padding:24px;">
<p style="margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#b45309;font-weight:600;">JobBrew</p>
<h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;">{{ $message->title }}</h1>
@foreach ($message->lines as $line)
@if ($line === '')
<div style="height:8px;"></div>
@else
<p style="margin:0 0 6px;">{{ $line }}</p>
@endif
@endforeach
@foreach ($message->items as $item)
<div style="margin:16px 0 0;padding:12px 14px;border-left:3px solid #f59e0b;background:#fffbeb;border-radius:4px;">
<p style="margin:0 0 4px;font-weight:600;">{{ $item->title }}</p>
@foreach ($item->details as $detail)
<p style="margin:0 0 2px;color:#44403c;">{{ $detail }}</p>
@endforeach
@if ($item->url !== null || $item->appUrl !== null)
<p style="margin:6px 0 0;">
@if ($item->url !== null)<a href="{{ $item->url }}" style="color:#b45309;">Voir l'offre</a>@endif
@if ($item->url !== null && $item->appUrl !== null) · @endif
@if ($item->appUrl !== null)<a href="{{ $item->appUrl }}" style="color:#57534e;">Fiche JobBrew</a>@endif
</p>
@endif
</div>
@endforeach
@if ($message->footer !== [])
<div style="margin:16px 0 0;">
@foreach ($message->footer as $line)
<p style="margin:0 0 6px;color:#57534e;">{{ $line }}</p>
@endforeach
</div>
@endif
@if ($message->url !== null || $message->appUrl !== null)
<p style="margin:20px 0 0;">
@if ($message->url !== null)<a href="{{ $message->url }}" style="display:inline-block;padding:8px 14px;background:#f59e0b;color:#1c1917;text-decoration:none;border-radius:6px;font-weight:600;">Voir l'offre d'origine</a>@endif
@if ($message->appUrl !== null)<a href="{{ $message->appUrl }}" style="display:inline-block;margin-left:8px;padding:8px 14px;color:#57534e;text-decoration:underline;">Ouvrir dans JobBrew</a>@endif
</p>
@endif
<p style="margin:24px 0 0;font-size:12px;color:#a8a29e;">Les liens « JobBrew » ne s'ouvrent que sur l'ordinateur où JobBrew tourne. Réglages des notifications : « Paramètres » de JobBrew.</p>
</div>
</body>
</html>
