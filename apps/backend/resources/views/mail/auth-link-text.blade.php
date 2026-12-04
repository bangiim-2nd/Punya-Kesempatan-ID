BUKA JALAN — {{ $subjectLine }}

{{ $greetingName !== null ? 'Halo '.$greetingName.',' : 'Halo,' }}

{{ $intro }}
@foreach ($details as $line)
- {{ $line }}
@endforeach

{{ $actionLabel }}:
{{ $actionUrl }}

Tautan berlaku {{ $ttlMinutes }} menit dan hanya bisa dipakai sekali. Jangan teruskan email ini kepada siapa pun.
{{ $ignoreNote }}
