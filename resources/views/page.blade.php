<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $projectName }} - EyeBeam</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M2 12 22 4v16z' fill='%23e5a00d'/%3E%3Ccircle cx='6' cy='12' r='4' fill='%231f2a37'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ $styleAddress }}">
</head>
<body>
    <div id="eyebeam" data-project-name="{{ $projectName }}" data-page-address="{{ route('eyebeam.page', absolute: false) }}"></div>
    <noscript>EyeBeam needs JavaScript to draw the map.</noscript>
    <script type="module" src="{{ $scriptAddress }}"></script>
</body>
</html>
