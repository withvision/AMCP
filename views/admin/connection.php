<?php
/** @var bool $hasPass @var bool $hasOwn @var string $baseUrl @var array $user @var bool $sharedEnabled @var string $credSource @var bool $isAdmin */
$sharedEnabled = !empty($sharedEnabled);
$hasOwn = !empty($hasOwn);
$credSource = $credSource ?? 'none';
$isAdmin = !empty($isAdmin);
?>
<h1 class="text-2xl font-semibold mb-2"><?= e(t('nav.connection')) ?></h1>
<p class="text-sm text-slate-500 mb-4"><?= e(t('connection.intro')) ?></p>
<?php if ($sharedEnabled): ?>
  <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/40 p-4 text-sm text-emerald-950 dark:text-emerald-100 leading-relaxed">
    <p class="font-medium mb-1"><i class="fa-solid fa-share-nodes mr-2"></i><?= e(t('connection.shared_title')) ?></p>
    <p><?= e($credSource === 'shared' ? t('connection.shared_using') : ($credSource === 'own' ? t('connection.shared_own_active') : ($isAdmin ? t('connection.shared_admin_hint') : t('connection.shared_optional')))) ?></p>
  </div>
<?php endif; ?>
<div class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50 dark:border-indigo-900 dark:bg-indigo-950/40 p-4 text-sm text-indigo-950 dark:text-indigo-100 leading-relaxed">
  <p class="mb-2"><?= e(t('connection.need_account')) ?></p>
  <a class="font-medium text-indigo-700 dark:text-indigo-300 underline underline-offset-2 hover:text-indigo-900 dark:hover:text-indigo-200" href="<?= e(audisto_url()) ?>" target="_blank" rel="noopener noreferrer sponsored"><?= e(t('about.audisto_site')) ?></a>
</div>
<div class="grid lg:grid-cols-2 gap-6">
  <div class="space-y-4">
  <form method="post" class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <label class="block text-sm"><?= e(t('connection.user')) ?>
      <input name="audisto_user" value="<?= e((string)($user['audisto_user'] ?? '')) ?>" autocomplete="off" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"></label>
    <label class="block text-sm"><?= e(t('connection.pass')) ?>
      <input type="password" name="audisto_pass" autocomplete="new-password" placeholder="<?= $hasPass ? '••••••••  (' . e(t('connection.keep')) . ')' : '' ?>" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"></label>
    <p class="text-xs text-slate-500"><?= e(t('connection.stored_encrypted')) ?></p>
    <p class="text-xs text-slate-500"><?= e(t('connection.base_url')) ?>: <code><?= e($baseUrl) ?></code></p>
    <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-5 py-2"><?= e(t('common.save')) ?></button>
  </form>
  <?php if ($sharedEnabled && $hasOwn): ?>
  <form method="post" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 space-y-2" onsubmit="return confirm(<?= e(json_encode(t('connection.clear_own_confirm'), JSON_UNESCAPED_UNICODE)) ?>)">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clear_own">
    <p class="text-sm text-slate-600 dark:text-slate-300"><?= e(t('connection.clear_own_hint')) ?></p>
    <button class="text-sm border border-red-300 text-red-700 dark:border-red-800 dark:text-red-300 rounded-lg px-4 py-2 hover:bg-red-50 dark:hover:bg-red-950/40"><?= e(t('connection.clear_own')) ?></button>
  </form>
  <?php endif; ?>
  </div>
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-6">
    <h2 class="font-medium mb-3"><?= e(t('connection.test')) ?></h2>
    <button hx-post="<?= e(url('admin/connection/test')) ?>" hx-target="#testResult" hx-indicator="#spin" class="border border-indigo-600 text-indigo-700 dark:text-indigo-300 rounded-lg px-4 py-2 text-sm hover:bg-indigo-50 dark:hover:bg-slate-700"><i class="fa-solid fa-plug-circle-check mr-1"></i><?= e(t('connection.run_test')) ?></button>
    <span id="spin" class="htmx-indicator text-sm text-slate-500 ml-2"><i class="fa-solid fa-spinner fa-spin"></i></span>
    <div id="testResult" class="mt-4 text-sm"></div>
  </div>
</div>
