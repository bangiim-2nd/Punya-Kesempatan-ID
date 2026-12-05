<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#f7f4ee;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#181e25">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e6e2db;border-radius:20px;padding:28px">
        <tr><td>
          <p style="margin:0 0 4px;font-size:11px;font-weight:800;letter-spacing:1.7px;color:#B23701">BUKA JALAN</p>
          <h1 style="margin:0 0 16px;font-size:22px">{{ $subjectLine }}</h1>
          <p style="margin:0 0 12px">{{ $greetingName !== null ? 'Halo '.$greetingName.',' : 'Halo,' }}</p>
          <p style="margin:0 0 16px;color:#3d454d">{{ $intro }}</p>
          @if (count($details) > 0)
            <ul style="margin:0 0 20px;padding:12px 16px 12px 32px;background:#f7f4ee;border-radius:12px;color:#181e25">
              @foreach ($details as $line)
                <li style="margin:4px 0">{{ $line }}</li>
              @endforeach
            </ul>
          @endif
          <p style="margin:0 0 20px">
            <a href="{{ $actionUrl }}" style="display:inline-block;background:#FF4F01;color:#181e25;font-weight:800;text-decoration:none;padding:13px 21px;border-radius:11px">{{ $actionLabel }}</a>
          </p>
          <p style="margin:0 0 8px;font-size:13px;color:#606972">Tautan berlaku {{ $ttlMinutes }} menit dan hanya bisa dipakai sekali. Jangan teruskan email ini kepada siapa pun.</p>
          <p style="margin:0;font-size:13px;color:#606972">{{ $ignoreNote }}</p>
        </td></tr>
      </table>
      <p style="font-size:11px;color:#606972;margin-top:14px">Buka Jalan — #PunyaKesempatanSama</p>
    </td></tr>
  </table>
</body>
</html>
