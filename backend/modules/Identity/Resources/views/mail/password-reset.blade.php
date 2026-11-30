<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Reset your password</title>
</head>
<body>
<h1>Reset your password</h1>
<p>Someone asked to reset the password for your {{ $appName }} account. If it was you, use this link within {{ $minutes }} minutes:</p>
<p><a href="{{ $url }}">Reset my password</a></p>
<p>The link works once. If you didn't ask for this, you can ignore this email; your password stays the same.</p>
</body>
</html>
