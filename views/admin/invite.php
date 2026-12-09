<?php
/** @var ?string $error @var ?array $invite @var string $token */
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
  <h2 class="text-lg font-medium mb-1"><?= e(t('users.invite_title')) ?></h2>
  <?php if (!$invite): ?>
    <p class="text-sm text-red-600 mb-4"><?= e($error ?: t('users.invite_invalid')) ?></p>
    <a href="<?= e(url('admin/login')) ?>" class="text-sm text-indigo-600 hover:underline"><?= e(t('login.submit')) ?></a>
  <?php else: ?>
    <p class="text-sm text-slate-500 mb-5"><?= e(t('users.invite_welcome', ['email' => $invite['email']])) ?></p>
    <?php if ($error): ?><div class="mb-4 text-sm rounded-lg bg-red-50 text-red-800 border border-red-200 px-3 py-2"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="space-y-4" autocomplete="on">
      <?= csrf_field() ?>
      <label class="block text-sm"><?= e(t('users.email')) ?>
        <input type="email" value="<?= e($invite['email']) ?>" disabled class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2 opacity-70">
      </label>
      <label class="block text-sm"><?= e(t('users.name')) ?>
        <input name="display_name" value="<?= e((string)$invite['display_name']) ?>" required maxlength="120" autofocus class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
      </label>
      <label class="block text-sm"><?= e(t('setup.password')) ?>
        <input type="password" name="password" required minlength="10" autocomplete="new-password" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
      </label>
      <label class="block text-sm"><?= e(t('setup.password2')) ?>
        <input type="password" name="confirm" required minlength="10" autocomplete="new-password" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
      </label>
      <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg py-2.5 font-medium"><?= e(t('users.invite_accept')) ?></button>
    </form>
  <?php endif; ?>
</div>
