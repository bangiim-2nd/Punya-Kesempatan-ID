<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#f7f4ee;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#181e25">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e6e2db;border-radius:20px;padding:28px">
        <tr><td>
          <p style="margin:0 0 4px;font-size:11px;font-weight:800;letter-spacing:1.7px;color:#a63c0d">BUKA JALAN</p>
          <h1 style="margin:0 0 16px;font-size:22px">{{ $subjectLine }}</h1>
          <p style="margin:0 0 12px">Halo {{ $greetingName }},</p>
          <p style="margin:0 0 12px;color:#3d454d">{{ $intro }}</p>
          <p style="margin:0 0 20px;color:#3d454d">{{ $note }}</p>
          <p style="margin:0 0 20px">
            <a href="{{ $actionUrl }}" style="display:inline-block;background:#ec6b2e;color:#181e25;font-weight:800;text-decoration:none;padding:13px 21px;border-radius:11px">{{ $actionLabel }}</a>
          </p>
          <p style="margin:0;font-size:13px;color:#606972">Layanan Buka Jalan tidak mensyaratkan keanggotaan atau dukungan politik.</p>
          @if ($unsubscribeUrl)
          <p style="margin:12px 0 0;font-size:12px;color:#606972"><a href="{{ $unsubscribeUrl }}" style="color:#606972">Berhenti menerima pengingat tindak lanjut</a></p>
          @endif
        </td></tr>
      </table>
      <p style="font-size:11px;color:#606972;margin-top:14px">Buka Jalan — #PunyaKesempatanSama</p>
    </td></tr>
  </table>
</body>
</html>
