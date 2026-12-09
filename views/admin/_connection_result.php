<?php /** @var array $res */ if ($res['ok']): ?>
  <div class="rounded-lg bg-green-50 text-green-800 border border-green-200 dark:bg-green-950 dark:text-green-200 dark:border-green-900 p-3">
    <i class="fa-solid fa-circle-check mr-1"></i><?= e($res['message']) ?> — <?= (int)$res['ms'] ?> ms, <?= e(\AudistoMcp\Core\Util::bytes((int)$res['bytes'])) ?>
    <div class="text-xs mt-1 opacity-80"><code><?= e($res['url']) ?></code></div>
  </div>
  <details class="mt-3"><summary class="cursor-pointer text-xs text-slate-500"><?= e(t('connection.sample')) ?></summary><pre class="mt-2 text-xs bg-slate-50 dark:bg-slate-900 rounded p-3 overflow-auto max-h-64"><?= e(mb_substr((string)$res['sample'], 0, 3000)) ?></pre></details>
<?php else: ?>
  <div class="rounded-lg bg-red-50 text-red-800 border border-red-200 dark:bg-red-950 dark:text-red-200 dark:border-red-900 p-3">
    <i class="fa-solid fa-circle-xmark mr-1"></i><?= e($res['message'] ?? 'Error') ?>
    <?php if (!empty($res['hint'])): ?><div class="text-xs mt-1 opacity-80"><?= e($res['hint']) ?></div><?php endif; ?>
  </div>
<?php endif; ?>
