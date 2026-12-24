<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Get Finance</title>
    <link rel="icon" href="/ikon.svg" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-cream p-4 text-black">
<main class="card w-full max-w-sm p-6">
    <h1><img src="/logo.svg" alt="Get Finance" class="h-9"></h1>
    <p class="mt-3 mb-6 text-sm text-stone-600">Masuk untuk melanjutkan</p>
    <form method="post" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <x-input name="username" label="Username" required autocomplete="username" autocapitalize="none" autofocus />
        <x-input name="password" label="Password" type="password" required autocomplete="current-password" />
        <button class="btn btn-primary w-full">Masuk</button>
    </form>
</main>
</body>
</html>
