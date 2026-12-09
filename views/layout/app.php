<?php
/** @var string $content @var array $user @var string $nav @var array $flash */
use AudistoMcp\Audisto\Credentials;
use AudistoMcp\Core\{I18n, Settings};
$sidebarBrand = Settings::get('sidebar_brand') === 'text' ? 'text' : 'logo';
$items = [
    ['dashboard', 'admin', 'fa-gauge-high', 'nav.dashboard', false],
    ['connection', 'admin/connection', 'fa-plug', 'nav.connection', 'connection'],
    ['access', 'admin/access', 'fa-key', 'nav.access', false],
    ['playground', 'admin/playground', 'fa-flask', 'nav.playground', false],
    ['docs', 'admin/docs', 'fa-book-open', 'nav.docs', false],
    ['logs', 'admin/logs', 'fa-clipboard-list', 'nav.logs', false],
    ['settings', 'admin/settings', 'fa-sliders', 'nav.settings', 'admin'],
    ['users', 'admin/users', 'fa-users', 'nav.users', 'users'],
    ['audit', 'admin/audit', 'fa-shield-halved', 'nav.audit', 'admin'],
    ['system', 'admin/system', 'fa-server', 'nav.system', 'admin'],
];
$role = (string)($user['role'] ?? 'user');
$canNav = static function (bool|string $need) use ($role, $user): bool {
    if ($need === false) return true;
    if ($need === true || $need === 'admin') return $role === 'admin';
    if ($need === 'users') return in_array($role, ['admin', 'operator'], true);
    if ($need === 'connection') return Credentials::canAccessConnection($user);
    return false;
};

?><!doctype html>
<html lang="<?= e(I18n::lang()) ?>" x-data="{dark: localStorage.getItem('amcp-dark') === '1', menu: false}" :class="{'dark': dark}" x-init="$watch('dark', v => localStorage.setItem('amcp-dark', v ? '1' : '0'))">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="csrf" content="<?= e(\AudistoMcp\Core\Csrf::token()) ?>">
<title>Audisto MCP Server</title>
<?= \AudistoMcp\Core\View::partial('partials/favicons') ?>
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<script defer src="<?= e(url('assets/js/htmx.min.js')) ?>"></script>
<script defer src="<?= e(url('assets/js/alpine.min.js')) ?>"></script>
</head>
<body class="bg-slate-100 dark:bg-slate-900 text-slate-800 dark:text-slate-100 min-h-screen" hx-headers='{"X-CSRF-Token": "<?= e(\AudistoMcp\Core\Csrf::token()) ?>"}'>
<div class="flex min-h-screen">
  <aside class="fixed inset-y-0 left-0 z-30 w-60 h-screen bg-slate-900 dark:bg-black text-slate-200 transform transition md:translate-x-0 md:sticky md:top-0 md:flex-shrink-0 md:self-start flex flex-col" :class="menu ? 'translate-x-0' : '-translate-x-full'">
    <div class="px-5 py-4 border-b border-slate-800 shrink-0">
      <?php if ($sidebarBrand === 'logo'): ?>
        <a href="<?= e(url('admin')) ?>" class="block" title="Audisto MCP Server">
          <img src="<?= e(url('assets/brand/AMCP.svg')) ?>" alt="Audisto MCP Server" class="h-8 w-auto max-w-full">
        </a>
      <?php else: ?>
        <a href="<?= e(url('admin')) ?>" class="inline-flex items-center text-lg font-semibold tracking-tight text-slate-200 hover:text-white">
          <img src="<?= e(url('assets/favicon/favicon.svg')) ?>" alt="" class="mr-2 shrink-0" style="width:1.2em;height:1.2em" width="18" height="18">Audisto MCP Server
        </a>
      <?php endif; ?>
    </div>
    <nav class="flex-1 min-h-0 overflow-y-auto px-2 py-3 space-y-1 text-sm">
      <?php foreach ($items as [$id, $path, $icon, $label, $need]): if (!$canNav($need)) continue; ?>
        <a href="<?= e(url($path)) ?>" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= $nav === $id ? 'bg-indigo-600 text-white' : 'hover:bg-slate-800' ?>"><i class="fa-solid <?= $icon ?> w-4 text-center"></i><?= e(t($label)) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="p-3 border-t border-slate-800 text-xs space-y-2 shrink-0">
      <?php $footerName = trim((string)($user['display_name'] ?? '')); if ($footerName === '') $footerName = (string)$user['email']; ?>
      <a href="<?= e(url('admin/profile')) ?>" class="block truncate hover:text-white <?= $nav === 'profile' ? 'text-white' : '' ?>" title="<?= e((string)$user['email']) ?>"><i class="fa-solid fa-user mr-1"></i><?= e($footerName) ?></a>
      <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-3">
          <button type="button" @click="dark = !dark" class="hover:text-white" title="<?= e(t('nav.theme')) ?>"><i class="fa-solid" :class="dark ? 'fa-sun' : 'fa-moon'"></i></button>
          <form method="post" action="<?= e(url('admin/lang')) ?>" class="flex items-center gap-1" title="<?= e(t('profile.language')) ?>">
            <?= csrf_field() ?>
            <?php $cur = I18n::lang(); ?>
            <button name="lang" value="en" class="px-1 rounded <?= $cur === 'en' ? 'text-white font-semibold' : 'opacity-60 hover:opacity-100' ?>">EN</button>
            <span class="opacity-30">|</span>
            <button name="lang" value="de" class="px-1 rounded <?= $cur === 'de' ? 'text-white font-semibold' : 'opacity-60 hover:opacity-100' ?>">DE</button>
          </form>
        </div>
        <form method="post" action="<?= e(url('admin/logout')) ?>"><?= csrf_field() ?><button class="hover:text-white"><i class="fa-solid fa-right-from-bracket mr-1"></i><?= e(t('nav.logout')) ?></button></form>
      </div>
      <p class="pt-1 text-[10px] leading-snug text-slate-500">
        <a href="https://dlx-media.com" target="_blank" rel="noopener noreferrer" class="hover:text-slate-300"><?= e(t('about.credit')) ?></a>
        · <a href="https://github.com/withvision/AMCP" target="_blank" rel="noopener noreferrer" class="hover:text-slate-300"><?= e(t('about.github')) ?></a>
        · <a href="<?= e(audisto_url()) ?>" target="_blank" rel="noopener noreferrer sponsored" class="hover:text-slate-300"><?= e(t('about.audisto_site')) ?></a>
        <?php if (($user['role'] ?? '') === 'admin'): ?>
          · <a href="<?= e(url('admin/system')) ?>" class="hover:text-slate-300"><?= e(t('about.title')) ?></a>
        <?php endif; ?>
      </p>
    </div>
  </aside>
  <div class="flex-1 min-w-0">
    <header class="md:hidden flex items-center gap-3 px-4 py-3 bg-white dark:bg-slate-800 shadow">
      <button type="button" @click="menu = !menu" class="text-slate-600 dark:text-slate-200"><i class="fa-solid fa-bars"></i></button>
      <?php if ($sidebarBrand === 'logo'): ?>
        <img src="<?= e(url('assets/brand/AMCP.svg')) ?>" alt="Audisto MCP Server" class="h-7 w-auto max-w-[11rem]">
      <?php else: ?>
        <span class="inline-flex items-center font-semibold"><img src="<?= e(url('assets/favicon/favicon.svg')) ?>" alt="" class="mr-2 shrink-0" style="width:1.2em;height:1.2em" width="16" height="16">Audisto MCP Server</span>
      <?php endif; ?>
    </header>
    <main class="p-4 md:p-8 max-w-6xl">
      <?php foreach ($flash as [$type, $msg]): ?>
        <div x-data="{open:true}" x-show="open" class="mb-4 rounded-lg px-4 py-3 text-sm flex justify-between <?= $type === 'err' ? 'bg-red-50 text-red-800 border border-red-200 dark:bg-red-950 dark:text-red-200 dark:border-red-900' : 'bg-green-50 text-green-800 border border-green-200 dark:bg-green-950 dark:text-green-200 dark:border-green-900' ?>">
          <span><?= e($msg) ?></span><button type="button" @click="open=false" class="opacity-60">&times;</button>
        </div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
