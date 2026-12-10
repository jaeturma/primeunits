<div id="cookie-consent" role="region" aria-label="Cookie notice" hidden
    style="position:fixed;left:12px;right:12px;bottom:12px;z-index:1000;max-width:720px;margin:0 auto;padding:14px 16px;border-radius:12px;background:#111827;color:#f9fafb;box-shadow:0 10px 30px rgba(0,0,0,.35);font-size:14px;line-height:1.5">
    <span>By continuing to use this site you accept our use of cookies. See our <a href="/privacy" style="color:#93c5fd;text-decoration:underline">Privacy Policy</a>.</span>
    <button type="button" style="margin-left:12px;padding:6px 16px;border-radius:8px;background:#f9fafb;color:#111827;font-weight:600;cursor:pointer">Accept</button>
</div>
<script>
    (function () {
        const banner = document.getElementById('cookie-consent');

        if (document.cookie.split('; ').includes('cookie_consent=1')) {
            return;
        }

        banner.hidden = false;
        banner.querySelector('button').addEventListener('click', function () {
            document.cookie = 'cookie_consent=1; max-age=86400; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
            banner.hidden = true;
        });
    })();
</script>
