<?php
/** @var ?string $error */
use AudistoMcp\Core\Settings;
$brand = Settings::get('sidebar_brand') === 'text' ? 'text' : 'logo';
?>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-6">
  <?php if ($brand === 'logo'): ?>
    <div class="mb-4">
      <img src="<?= e(url('assets/brand/AMCP.svg')) ?>" alt="Audisto MCP Server" class="h-8 w-auto max-w-full">
    </div>
  <?php else: ?>
    <h1 class="inline-flex items-center text-xl font-semibold mb-1 tracking-tight">
      <img src="<?= e(url('assets/favicon/favicon.svg')) ?>" alt="" class="mr-2 shrink-0" style="width:1.2em;height:1.2em" width="20" height="20">Audisto MCP Server
    </h1>
  <?php endif; ?>
  <p class="text-sm text-slate-500 mb-5"><?= e(t('login.subtitle')) ?></p>
  <?php if ($error): ?><div class="mb-4 text-sm rounded-lg bg-red-50 text-red-800 border border-red-200 px-3 py-2"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="space-y-4" autocomplete="on">
    <?= csrf_field() ?>
    <?php // Honeypot: bots fill it, humans never see it. Leave empty. ?>
    <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">
      <label>Website<input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
    </div>
    <label class="block text-sm"><?= e(t('users.email')) ?><input type="email" name="email" required autofocus autocomplete="username" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"></label>
    <label class="block text-sm"><?= e(t('login.password')) ?><input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"></label>
    <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300 select-none">
      <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500">
      <?= e(t('login.remember')) ?>
    </label>
    <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg py-2.5 font-medium"><?= e(t('login.submit')) ?></button>
  </form>
</div>
