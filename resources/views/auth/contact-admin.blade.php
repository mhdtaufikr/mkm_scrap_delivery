<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#00677f"><title>Hubungi Administrator / IT | MKM Scrap Delivery</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body>
<main class="flex min-h-dvh items-center justify-center px-4 py-6">
<section class="w-full max-w-md rounded-xl border border-border bg-white p-6 shadow-lg">
<img src="{{ asset('assets/img/mms.png') }}" alt="MKM" class="mb-5 h-12 w-auto">
<h1 class="text-xl font-bold">Hubungi Administrator / IT</h1>
<p class="mt-3 text-sm leading-6">Akun Anda belum dapat mengakses MKM Scrap Delivery. Hubungi Administrator atau tim IT untuk memeriksa aktivasi akun, hak akses, dan koneksi SSO.</p>
<p class="mt-3 text-xs leading-5 text-muted">Sampaikan email akun Microsoft MKM yang digunakan dan pesan yang muncul saat masuk.</p>
<a href="{{ route('auth.azure', ['select_account'=>1]) }}" class="btn mt-5 w-full">Coba masuk kembali dengan SSO</a>
</section>
</main>
</body>
</html>
