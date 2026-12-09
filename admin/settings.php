<?php
require __DIR__ . '/includes/cms-ui.php';
require_perm('settings.manage');

$fields = [
    'General' => [
        'site_name'     => ['Site name', 'text', 'Used in share previews and the browser title of blog posts.'],
        'contact_email' => ['Contact email', 'email', ''],
        'default_og_image' => ['Default share image', 'image', 'Shown when a page is shared on Facebook, X, WhatsApp… and has no image of its own. 1200×630.'],
        'site_noindex'  => ['Hide the whole site from Google (noindex)', 'switch', 'Only for a staging copy — never turn this on for the live site.'],
    ],
    'Logo & favicon' => [
        'site_logo'        => ['Site logo', 'image', 'Replaces the icon + “SMART Prediction Hub” text in the header. The header is dark, so use a light / white logo. PNG or WebP with a transparent background works best (e.g. 400×100).'],
        'site_logo_height' => ['Logo height in the header (px)', 'number', '24–80. Default 40.'],
        'site_favicon'     => ['Favicon (browser tab icon)', 'image', 'A square image, at least 180×180 PNG. The 32×32 tab icon and the iPhone home-screen icon are made from it automatically.'],
    ],
    'Announcement bar' => [
        'announce_on'   => ['Show the announcement bar', 'switch', 'A thin bar at the very top of every page.'],
        'announce_text' => ['Text', 'text', 'e.g. “New: compare live odds across 4 platforms”'],
        'announce_link' => ['Link (optional)', 'text', '/markets or https://…'],
        'announce_bg'   => ['Background colour', 'color', ''],
    ],
    'Blog & News' => [
        'blog_title'    => ['Blog page heading', 'text', ''],
        'blog_intro'    => ['Blog page intro', 'textarea', ''],
        'news_title'    => ['News page heading', 'text', ''],
        'news_intro'    => ['News page intro', 'textarea', ''],
        'posts_per_page' => ['Posts per page', 'number', ''],
    ],
    'Markets page' => [
        'markets_heading' => ['Heading on /markets', 'text', 'Empty = “Prediction market odds across every platform”'],
        'markets_intro'   => ['Intro text on /markets', 'textarea', 'Empty = default text'],
    ],
    'Social profiles' => [
        'social_x' => ['X (Twitter)', 'text', 'https://x.com/…'], 'social_linkedin' => ['LinkedIn', 'text', ''], 'social_facebook' => ['Facebook', 'text', ''],
        'social_instagram' => ['Instagram', 'text', ''], 'social_youtube' => ['YouTube', 'text', ''], 'social_telegram' => ['Telegram', 'text', ''],
    ],
    'Google Analytics & Search Console' => [
        'ga4_id'           => ['Google Analytics 4 — Measurement ID', 'text', 'Looks like G-XXXXXXXXXX (GA4 → Admin → Data streams → your website). Adds the Google tag to every public page.'],
        'gsc_verification' => ['Google Search Console — verification code', 'text', 'Search Console → Add property → URL prefix → “HTML tag”. Paste the whole <meta …> tag or only the content="…" value.'],
        'bing_verification' => ['Bing Webmaster — verification code (optional)', 'text', 'Paste the <meta name="msvalidate.01" …> tag or its content value.'],
    ],
    'Email (SMTP)' => [
        'smtp_host'      => ['SMTP server', 'text', 'e.g. smtp.gmail.com, smtp.zoho.in, smtp.hostinger.com, email-smtp.<region>.amazonaws.com. Empty = PHP mail() (often lands in spam).'],
        'smtp_port'      => ['Port', 'text', '587 for TLS (recommended) or 465 for SSL.'],
        'smtp_secure'    => ['Encryption', 'select:tls=TLS (port 587)|ssl=SSL (port 465)|none=None', ''],
        'smtp_user'      => ['SMTP username', 'text', 'Usually the full email address.'],
        'secret_smtp_pass' => ['SMTP password', 'password', 'For Gmail use an App Password (Google account → Security → App passwords). Leave empty to keep the saved one.'],
        'mail_from'      => ['From email', 'text', 'e.g. no-reply@smartpredictionhub.com — must be allowed by your SMTP account.'],
        'mail_from_name' => ['From name', 'text', 'e.g. Smart Prediction Hub'],
    ],
    'Sign-in & accounts' => [
        'google_login_on'      => ['Show “Continue with Google”', 'switch', 'Needs the Client ID and Client secret below.'],
        'google_client_id'     => ['Google OAuth Client ID', 'text', 'Google Cloud Console → APIs & Services → Credentials → Create credentials → OAuth client ID → Web application.'],
        'secret_google_secret' => ['Google OAuth Client secret', 'password', 'Leave empty to keep the saved one.'],
        'require_verified_post' => ['Members must verify their email before posting reviews and comments', 'switch', 'Off = they can post right away and see a reminder to verify.'],
    ],
    'Tracking & custom code' => [
        'head_code' => ['Code in <head> on every page', 'code', 'Google Analytics, Search Console verification, Meta Pixel… Paste exactly what the service gives you.'],
        'body_code' => ['Code before </body> on every page', 'code', 'Chat widgets and other scripts.'],
    ],
];

/** From the chosen favicon, make a 32×32 tab icon and a 180×180 Apple touch icon (needs PHP GD). */
function settings_make_icons(string $src): void
{
    cms_setting_set('site_favicon_32', '');
    cms_setting_set('site_apple_icon', '');
    $file = realpath(SPH_ROOT . $src);
    if ($src === '' || !$file || !str_starts_with($file, realpath(SPH_ROOT . '/uploads') . '/') || !function_exists('imagecreatetruecolor')) return;
    $data = @file_get_contents($file);
    $im = $data !== false ? @imagecreatefromstring($data) : false;
    if (!$im) return;
    $w = imagesx($im); $h = imagesy($im); $side = min($w, $h);
    $dir = SPH_ROOT . '/uploads/brand';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $tag = substr(md5($src . filemtime($file)), 0, 10);
    foreach (['site_favicon_32' => 32, 'site_apple_icon' => 180] as $key => $size) {
        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), $size, $size, $side, $side);
        $name = "icon-$size-$tag.png";
        if (imagepng($out, "$dir/$name")) cms_setting_set($key, "/uploads/brand/$name");
        imagedestroy($out);
    }
    imagedestroy($im);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('settings.php');
    $changed = [];
    $old = cms_settings();
    if (($_POST['action'] ?? '') === 'test_email') {
        require_once __DIR__ . '/../app/mailer.php';
        $to = trim((string)($_POST['test_to'] ?? ''));
        [$ok, $err] = sph_mail($to, 'Test email from ' . SITE_NAME, sph_mail_layout('It works!', '<p>This is a test email from your website. Email sending is set up correctly.</p>'));
        audit('settings.test_email', 'settings', null, $to . ($ok ? ' ok' : ' failed'));
        flash($ok ? 'success' : 'error', $ok ? "Test email sent to $to — check the inbox (and spam)." : 'Sending failed: ' . $err);
        redirect('settings.php#email');
    }
    foreach ($fields as $group) {
        foreach ($group as $k => [$label, $type]) {
            if ($type === 'password') {
                $v = trim((string)($_POST[$k] ?? ''));
                if (!empty($_POST[$k . '__clear'])) { cms_setting_set($k, ''); $changed[] = $k; }
                elseif ($v !== '') { cms_setting_set($k, $v); $changed[] = $k; }
                continue;
            }
            if (str_starts_with($type, 'select:')) {
                $opts = [];
                foreach (explode('|', substr($type, 7)) as $o) $opts[] = explode('=', $o, 2)[0];
                $v = in_array($_POST[$k] ?? '', $opts, true) ? (string)$_POST[$k] : $opts[0];
                if (($old[$k] ?? '') !== $v) { cms_setting_set($k, $v); $changed[] = $k; }
                continue;
            }
            $v = $type === 'switch' ? (!empty($_POST[$k]) ? '1' : '0') : str_replace("\r\n", "\n", trim((string)($_POST[$k] ?? '')));
            if ($type === 'number') $v = (string)max(1, min(50, (int)$v));
            if ($type === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $v = '#6D4AFF';
            if (in_array($k, ['default_og_image', 'announce_link'], true) && $v !== '' && !cms_safe_url($v)) $v = '';
            if (strpos($k, 'social_') === 0 && $v !== '' && !preg_match('~^https://~i', $v)) $v = '';
            if (in_array($k, ['gsc_verification', 'bing_verification'], true) && preg_match('~content=["\']([^"\']+)["\']~i', $v, $mm)) $v = $mm[1];
            if (in_array($k, ['gsc_verification', 'bing_verification'], true)) $v = preg_replace('/[^A-Za-z0-9_\-]/', '', $v);
            if ($k === 'ga4_id') $v = preg_match('/^G-[A-Z0-9]{4,16}$/i', $v) ? strtoupper($v) : '';
            if ($k === 'smtp_port') $v = (string)(int)$v ?: '587';
            if (in_array($k, ['site_logo', 'site_favicon'], true) && $v !== '' && (!preg_match('~^/uploads/[A-Za-z0-9/._-]+\.(png|jpe?g|webp|gif|ico)$~i', $v) || str_contains($v, '..'))) {
                flash('error', $label . ': choose an image from the Media library (PNG, JPG, WebP).');
                $v = (string)($old[$k] ?? '');
            }
            if ($k === 'site_logo_height') $v = $v === '' ? '' : (string)max(24, min(80, (int)$v));
            if ($k === 'site_favicon' && $v !== ($old[$k] ?? '')) settings_make_icons($v);
            if (($old[$k] ?? '') !== $v) { cms_setting_set($k, $v); $changed[] = $k; }
        }
    }
    cms_publish_cache();
    if ($changed) audit('settings.update', 'settings', null, implode(', ', $changed));
    flash('success', $changed ? 'Settings saved — live now.' : 'No changes.');
    redirect('settings.php');
}

$s = cms_settings();
layout_start('Site Settings', 'settings', 'Site-wide options. Page content is edited under Pages and Header & Footer.');
echo cms_assets();
?>
<form method="post" class="form"><?= csrf_field() ?>
<div class="grid grid-2">
<?php foreach ($fields as $group => $items): ?>
    <div class="card mb" id="<?= e(cms_slugify($group)) ?>" <?= $group === 'Tracking & custom code' ? 'style="grid-column:1/-1"' : '' ?>><div class="card-head"><h2><?= e($group) ?></h2></div><div class="card-body">
    <?php if ($group === 'Logo & favicon' && (($s['site_logo'] ?? '') !== '' || ($s['site_favicon'] ?? '') !== '')): ?>
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:14px;padding:12px;border-radius:10px;background:#0F0C29">
            <?php if (($s['site_logo'] ?? '') !== ''): ?><img src="<?= e($s['site_logo']) ?>" alt="Logo preview" style="height:<?= max(24, min(80, (int)($s['site_logo_height'] ?? 40) ?: 40)) ?>px;width:auto;max-width:240px"><?php endif; ?>
            <?php if (($s['site_favicon'] ?? '') !== ''): ?><img src="<?= e($s['site_apple_icon'] ?? '' ?: $s['site_favicon']) ?>" alt="Favicon preview" style="width:40px;height:40px;border-radius:8px;background:#fff"><?php endif; ?>
            <span style="color:#C9C4E6;font-size:12px">Preview on the dark header</span>
        </div>
    <?php endif; ?>
    <?php if ($group === 'Sign-in & accounts'): ?>
        <div style="display:block;margin-bottom:16px;padding:12px 14px;border:1px solid #C7D2FE;background:#EEF2FF;border-radius:10px;font-size:13px;line-height:1.7;color:#312E81">
            <div style="font-weight:600;margin-bottom:4px">In Google Cloud → Credentials → your OAuth client, add:</div>
            <div>Authorized redirect URI:</div>
            <code style="display:block;background:#fff;border:1px solid #E0E7FF;border-radius:6px;padding:4px 8px;margin:2px 0 8px;word-break:break-all;user-select:all"><?= e(SPH_SITE_URL) ?>/user/google-callback.php</code>
            <div>Authorized JavaScript origin:</div>
            <code style="display:block;background:#fff;border:1px solid #E0E7FF;border-radius:6px;padding:4px 8px;margin-top:2px;word-break:break-all;user-select:all"><?= e(SPH_SITE_URL) ?></code>
        </div>
    <?php endif; ?>
    <?php foreach ($items as $k => [$label, $type, $hint]): $v = (string)($s[$k] ?? ''); ?>
        <?php if ($type === 'password'): $has = cms_setting_get($k, '') !== ''; ?>
            <div class="field"><label class="lbl"><?= e($label) ?> <?= $has ? '<span class="badge b-green">Saved</span>' : '<span class="badge">Not set</span>' ?></label>
                <input type="password" name="<?= $k ?>" value="" autocomplete="new-password" placeholder="<?= $has ? '•••••••• (saved)' : '' ?>">
                <?php if ($has): ?><label class="switch" style="margin-top:6px"><input type="checkbox" name="<?= $k ?>__clear" value="1"> Remove saved value</label><?php endif; ?>
                <?= $hint ? '<div class="hint">' . e($hint) . '</div>' : '' ?></div>
        <?php elseif (str_starts_with($type, 'select:')): ?>
            <div class="field"><label class="lbl"><?= e($label) ?></label><select name="<?= $k ?>">
                <?php foreach (explode('|', substr($type, 7)) as $o): [$ov, $ol] = explode('=', $o, 2); ?><option value="<?= e($ov) ?>" <?= $v === $ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?>
            </select></div>
        <?php elseif ($type === 'switch'): ?>
            <div class="field"><label class="switch"><input type="checkbox" name="<?= $k ?>" value="1" <?= $v === '1' ? 'checked' : '' ?>> <?= e($label) ?></label>
                <?= $hint ? '<div class="hint">' . e($hint) . '</div>' : '' ?></div>
        <?php elseif ($type === 'image'): ?>
            <?= image_field($k, $v, $label) ?><?= $hint ? '<div class="hint" style="margin:-8px 0 14px">' . e($hint) . '</div>' : '' ?>
        <?php else: ?>
            <div class="field"><label class="lbl"><?= e($label) ?></label>
            <?php if ($type === 'textarea' || $type === 'code'): ?>
                <textarea name="<?= $k ?>" rows="<?= $type === 'code' ? 7 : 3 ?>" <?= $type === 'code' ? 'class="mono" spellcheck="false" style="font-size:12.5px"' : '' ?>><?= e($v) ?></textarea>
            <?php else: ?>
                <input type="<?= $type === 'color' ? 'color' : ($type === 'number' ? 'number' : 'text') ?>" name="<?= $k ?>" value="<?= e($v) ?>" <?= $type === 'color' ? 'style="width:70px;height:40px;padding:2px"' : '' ?>>
            <?php endif; ?>
            <?= $hint ? '<div class="hint">' . e($hint) . '</div>' : '' ?></div>
        <?php endif; ?>
    <?php endforeach; ?>
    </div></div>
<?php endforeach; ?>
</div>
<button class="btn btn-primary"><?= icon('check', 16) ?>Save settings</button>
</form>
<form method="post" class="card form" style="margin-top:18px;max-width:640px"><?= csrf_field() ?><input type="hidden" name="action" value="test_email">
    <div class="card-head"><h2>Send a test email</h2></div>
    <div class="card-body"><p class="muted small" style="margin-bottom:10px">Save your SMTP settings first, then send a test to check that verification and password-reset emails will arrive.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><input type="text" name="test_to" placeholder="you@example.com" style="flex:1;min-width:220px" value="<?= e((string)(current_admin()['email'] ?? '')) ?>">
        <button class="btn btn-light"><?= icon('mail', 16) ?>Send test</button></div></div>
</form>
<?= media_modal() ?>
<?php layout_end();
