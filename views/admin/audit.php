<?php /** @var array $rows @var int $total @var int $page @var int $per */ ?>
<h1 class="text-2xl font-semibold mb-2"><?= e(t('nav.audit')) ?></h1>
<p class="text-sm text-slate-500 mb-6"><?= e(t('audit.intro')) ?></p>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-4 overflow-x-auto">
  <table class="w-full text-sm">
    <thead class="text-left text-xs uppercase text-slate-500">
      <tr>
        <th class="py-2 pr-3"><?= e(t('logs.time')) ?></th>
        <th class="pr-3"><?= e(t('audit.actor')) ?></th>
        <th class="pr-3"><?= e(t('audit.action')) ?></th>
        <th class="pr-3"><?= e(t('audit.target')) ?></th>
        <th class="pr-3"><?= e(t('logs.detail')) ?></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r):
      $actor = trim((string)($r['actor_name'] ?? ''));
      if ($actor === '') $actor = (string)($r['actor_email'] ?? '–');
      $target = trim(($r['target_type'] ?? '') . (($r['target_id'] ?? null) !== null ? ' #' . $r['target_id'] : ''));
    ?>
      <tr class="border-t dark:border-slate-700 align-top">
        <td class="py-2 pr-3 text-xs text-slate-500 whitespace-nowrap"><?= e(dt($r['created_at'])) ?></td>
        <td class="pr-3"><?= e($actor) ?></td>
        <td class="pr-3"><code class="text-xs"><?= e($r['action']) ?></code></td>
        <td class="pr-3 text-xs"><?= e($target !== '' ? $target : '–') ?></td>
        <td class="pr-3 text-xs text-slate-500 break-all"><?= e($r['detail'] ?: '–') ?></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="5" class="py-3 text-slate-500"><?= e(t('common.none')) ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  <?php
  $pages = (int)ceil($total / max(1, $per));
  if ($pages > 1): ?>
  <div class="flex items-center justify-between mt-4 text-sm">
    <span class="text-slate-500"><?= e(t('logs.entries')) ?>: <?= (int)$total ?></span>
    <div class="flex gap-3">
      <?php if ($page > 0): ?><a class="text-indigo-600" href="<?= e(url('admin/audit?page=' . ($page - 1))) ?>"><?= e(t('common.prev')) ?></a><?php endif; ?>
      <?php if ($page + 1 < $pages): ?><a class="text-indigo-600" href="<?= e(url('admin/audit?page=' . ($page + 1))) ?>"><?= e(t('common.next')) ?></a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
