<?php
$title = $pageTitle ?? '429 - Too Many Requests';
$message = $errorMessage ?? $message ?? "You have temporarily exceeded the request rate limit. Please slow down and try again in a moment.";
$reqUrl = $requested_url ?? $_SERVER['REQUEST_URI'] ?? '';
$cleanUrl = parse_url($reqUrl, PHP_URL_PATH) ?? '';
$retrySeconds = max(1, (int)($retrySeconds ?? $retryAfter ?? 60));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($title) ?> | <?= htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= function_exists('asset') ? asset('css/error-standalone.css') : '/css/error-standalone.css' ?>">
</head>
<body class="nh-err-429">
    <div class="rate-limit-card">
        <div class="icon-wrap">
            &#9203;
        </div>
        <div class="badge-429">HTTP 429 &bull; Rate Limit Exceeded</div>
        <h1>Too Many Requests</h1>
        <p class="subtitle"><?= htmlspecialchars($message) ?></p>

        <div class="timer-box">
            <div class="timer-title">Automatic Retry Available In</div>
            <div class="timer-count" id="countdown"><?= (int)$retrySeconds ?></div>
            <div class="timer-unit">seconds</div>
        </div>

        <div class="actions">
            <button type="button" id="btn429Back" class="btn btn-outline">&larr; Go Back</button>
            <a href="/" class="btn btn-primary"><?= htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Platform', ENT_QUOTES, 'UTF-8') ?> Home</a>
        </div>

        <div class="footnote">
            Rate limiting is enforced to protect application security, prevent abuse, and safeguard shared cloud resources.
        </div>
    </div>

    <script nonce="<?= cspNonce() ?>">
        (function() {
            var backBtn = document.getElementById('btn429Back');
            if (backBtn) backBtn.addEventListener('click', function() { history.back(); });
            var remaining = <?= (int)$retrySeconds ?>;
            var el = document.getElementById('countdown');
            if (!el || remaining <= 0) return;
            var interval = setInterval(function() {
                remaining--;
                if (remaining <= 0) {
                    clearInterval(interval);
                    el.innerText = 'Ready!';
                    el.style.color = '#10b981';
                } else {
                    el.innerText = remaining;
                }
            }, 1000);
        })();
    </script>
</body>
</html>
