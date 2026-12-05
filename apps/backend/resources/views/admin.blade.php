<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Admin Center: tidak untuk diindeks, tidak di-cache (§9, §16). --}}
    <meta name="robots" content="noindex, nofollow">
    <title inertia>Admin · Buka Jalan</title>
    {{-- Preamble React Refresh untuk Vite dev server (npm run dev); tidak berefek pada build produksi. --}}
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>
<body class="min-h-full antialiased">
    @inertia
</body>
</html>
