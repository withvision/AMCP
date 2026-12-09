<?php /** @var array $client @var string $redirectHost @var array $user @var array $params */
$keep = ['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope']; ?>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
  <div class="text-center">
    <div class="mx-auto w-12 h-12 rounded-full bg-indigo-100 dark:bg-indigo-900 flex items-center justify-center text-indigo-600 dark:text-indigo-300 mb-3"><i class="fa-solid fa-shield-halved"></i></div>
    <h1 class="text-lg font-semibold"><?= e(t('oauth.title')) ?></h1>
  </div>
  <p class="text-sm"><?= t('oauth.intro', ['client' => '<strong>' . e($client['client_name'] ?: $client['client_id']) . '</strong>', 'host' => '<code class="text-xs">' . e($redirectHost) . '</code>']) ?></p>
  <ul class="text-sm space-y-1 list-disc pl-5 text-slate-600 dark:text-slate-300">
    <li><?= e(t('oauth.scope_read')) ?></li>
    <li><?= e(t('oauth.scope_account', ['email' => $user['email']])) ?></li>
  </ul>
  <p class="text-xs text-slate-500"><?= e(t('oauth.warning')) ?></p>
  <form method="post" class="flex gap-3">
    <?= csrf_field() ?>
    <?php foreach ($keep as $k): if (isset($params[$k])): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($params[$k]) ?>"><?php endif; endforeach; ?>
    <button name="decision" value="deny" class="flex-1 border border-slate-300 dark:border-slate-600 rounded-lg py-2"><?= e(t('oauth.deny')) ?></button>
    <button name="decision" value="allow" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg py-2"><?= e(t('oauth.allow')) ?></button>
  </form>
</div>
