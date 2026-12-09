<?php /** @var array $out */ if ($out['error']): ?>
  <div class="rounded-lg bg-red-50 text-red-800 border border-red-200 dark:bg-red-950 dark:text-red-200 dark:border-red-900 p-3 text-sm"><?= e($out['error']) ?></div>
<?php else:
  $save = $out['json_compact_tokens'] > 0 ? round((1 - $out['toon_tokens'] / $out['json_compact_tokens']) * 100) : 0; ?>
<div x-data="{tab:'toon'}" class="space-y-3">
  <div class="grid sm:grid-cols-3 gap-3 text-sm">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-3"><div class="text-xs text-slate-500">TOON</div><div class="font-semibold"><?= number_format($out['toon_tokens']) ?> ~tokens</div><div class="text-xs text-slate-500"><?= number_format($out['toon_chars']) ?> <?= e(t('common.chars')) ?></div></div>
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-3"><div class="text-xs text-slate-500">JSON (<?= e(t('playground.compact')) ?>)</div><div class="font-semibold"><?= number_format($out['json_compact_tokens']) ?> ~tokens</div><div class="text-xs text-slate-500"><?= number_format($out['json_compact_chars']) ?> <?= e(t('common.chars')) ?></div></div>
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-3"><div class="text-xs text-slate-500"><?= e(t('playground.saving')) ?></div><div class="font-semibold <?= $save > 0 ? 'text-green-600' : '' ?>"><?= $save ?> %</div><div class="text-xs text-slate-500"><?= (int)$out['ms'] ?> ms<?= !empty($out['meta']['cached']) ? ' · cache' : '' ?></div></div>
  </div>
  <?php foreach ($out['warnings'] as $w): ?><div class="rounded-lg bg-amber-50 text-amber-900 border border-amber-200 dark:bg-amber-950 dark:text-amber-100 dark:border-amber-900 p-2 text-xs"><i class="fa-solid fa-triangle-exclamation mr-1"></i><?= e($w) ?></div><?php endforeach; ?>
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow">
    <div class="flex border-b dark:border-slate-700 text-sm">
      <button type="button" @click="tab='toon'" :class="tab==='toon' ? 'border-b-2 border-indigo-600 text-indigo-600' : ''" class="px-4 py-2">TOON</button>
      <button type="button" @click="tab='json'" :class="tab==='json' ? 'border-b-2 border-indigo-600 text-indigo-600' : ''" class="px-4 py-2">JSON</button>
    </div>
    <pre x-show="tab==='toon'" class="p-4 text-xs overflow-auto max-h-[32rem] whitespace-pre-wrap"><?= e($out['toon']) ?></pre>
    <pre x-show="tab==='json'" x-cloak class="p-4 text-xs overflow-auto max-h-[32rem] whitespace-pre-wrap"><?= e($out['json']) ?></pre>
  </div>
</div>
<?php endif; ?>
