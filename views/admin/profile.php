<?php /** @var array $user */ ?>
<h1 class="text-2xl font-semibold mb-6"><?= e(t('nav.profile')) ?></h1>
<div class="grid lg:grid-cols-2 gap-6">
  <form method="post" class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <h2 class="font-medium"><?= e(t('users.name')) ?></h2>
    <p class="text-xs text-slate-500"><?= e(t('users.name_hint')) ?></p>
    <input name="display_name" value="<?= e((string)($user['display_name'] ?? '')) ?>" maxlength="120" required class="w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
    <div class="text-sm text-slate-500"><?= e(t('users.email')) ?>: <?= e((string)$user['email']) ?></div>
    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('common.save')) ?></button>
  </form>
  <form method="post" class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="lang">
    <h2 class="font-medium"><?= e(t('profile.language')) ?></h2>
    <select name="lang" class="w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"><option value="en" <?= $user['lang'] === 'en' ? 'selected' : '' ?>>English</option><option value="de" <?= $user['lang'] === 'de' ? 'selected' : '' ?>>Deutsch</option></select>
    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('common.save')) ?></button>
  </form>
  <form method="post" class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-3 lg:col-span-2"><?= csrf_field() ?><input type="hidden" name="action" value="password">
    <h2 class="font-medium"><?= e(t('profile.change_password')) ?></h2>
    <input type="password" name="current" placeholder="<?= e(t('profile.current')) ?>" required class="w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
    <input type="password" name="new" placeholder="<?= e(t('profile.new')) ?>" minlength="10" required class="w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
    <input type="password" name="confirm" placeholder="<?= e(t('setup.password2')) ?>" minlength="10" required class="w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('common.save')) ?></button>
  </form>
</div>
