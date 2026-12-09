<?php /** @var array $rows @var int $total @var int $page @var int $per @var string $kind @var string $status @var string $tool */
$qs = fn(int $p) => url('admin/logs') . '?' . http_build_query(['kind' => $kind, 'status' => $status, 'tool' => $tool, 'page' => $p]);
$rowInfo = static function (array $r): array {
    $name = trim((string)($r['user_display_name'] ?? ''));
    $email = (string)($r['user_email'] ?? '');
    $user = $name !== '' ? ($email !== '' ? "$name <$email>" : $name) : ($email !== '' ? $email : '');
    $key = '';
    if (!empty($r['token_name']) || !empty($r['token_prefix'])) {
        $key = trim((string)($r['token_name'] ?? 'Token'));
        if (!empty($r['token_prefix'])) $key .= ' (' . $r['token_prefix'] . '…)';
    } elseif (!empty($r['oauth_client_id']) || !empty($r['oauth_client_name'])) {
        $key = (string)($r['oauth_client_name'] ?: $r['oauth_client_id']);
        if (!empty($r['oauth_client_name']) && !empty($r['oauth_client_id'])) {
            $key .= ' [' . $r['oauth_client_id'] . ']';
        }
    }
    return [
        'id' => (int)$r['id'],
        'user' => $user,
        'key' => $key,
        'auth' => !empty($r['token_id']) ? 'Bearer PAT' : (!empty($r['grant_id']) ? 'OAuth' : ''),
        'client_info' => (string)($r['client_info'] ?? ''),
        'oauth_client_id' => (string)($r['oauth_client_id'] ?? ''),
        'user_agent' => (string)($r['user_agent'] ?? ''),
        'kind' => (string)$r['kind'],
        'method' => (string)($r['method'] ?? ''),
        'tool' => (string)($r['tool'] ?? ''),
        'format' => (string)($r['format'] ?? ''),
    ];
};
?>
<div class="relative" x-data="{ info: null, detailId: null }">
<div class="overflow-x-auto"><table class="w-full text-sm">
  <thead class="text-left text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3"><?= e(t('logs.time')) ?> (<?= e(\AudistoMcp\Core\Util::tzAbbr()) ?>)</th><th class="pr-3"><?= e(t('logs.kind')) ?></th><th class="pr-3"><?= e(t('logs.method')) ?></th><th class="pr-3">Tool</th><th class="pr-3"><?= e(t('logs.status')) ?></th><th class="pr-3">ms</th><th class="pr-3">~Tokens</th><th class="pr-3 w-8"></th><th><?= e(t('logs.error')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $bad = (int)$r['status'] >= 400; $info = $rowInfo($r); $rid = (int)$r['id']; ?>
    <tr class="border-t dark:border-slate-700 align-top">
      <td class="py-1.5 pr-3 whitespace-nowrap text-slate-500"><?= e(dt($r['created_at'])) ?></td>
      <td class="pr-3"><?= e($r['kind']) ?></td>
      <td class="pr-3 max-w-[14rem] truncate" title="<?= e($r['method']) ?>"><?= e($r['method']) ?></td>
      <td class="pr-3"><?= e($r['tool']) ?></td>
      <td class="pr-3 <?= $bad ? 'text-red-600 font-medium' : 'text-green-600' ?>"><?= (int)$r['status'] ?></td>
      <td class="pr-3"><?= (int)$r['duration_ms'] ?></td>
      <td class="pr-3"><?= $r['tokens_est'] ? number_format((int)$r['tokens_est']) : '' ?></td>
      <td class="pr-3">
        <button type="button" class="text-indigo-500 hover:text-indigo-700" title="<?= e(t('logs.info')) ?>"
          @click='info = <?= json_encode($info, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>'>
          <i class="fa-solid fa-circle-info"></i>
        </button>
      </td>
      <td class="max-w-sm"><span class="block truncate" title="<?= e($r['error']) ?>"><?= e($r['error']) ?></span>
        <?php $tipKey = audisto_status_tip_key((int)$r['status']); if ($tipKey): ?>
          <p class="text-xs text-amber-700 dark:text-amber-300 mt-0.5"><?= e(t('logs.' . $tipKey)) ?></p>
        <?php endif; ?>
        <?php if ($r['detail']): ?>
          <button type="button" class="text-xs text-indigo-600" @click="detailId = detailId === <?= $rid ?> ? null : <?= $rid ?>"><?= e(t('logs.detail')) ?></button>
          <pre x-show="detailId === <?= $rid ?>" x-cloak class="text-xs bg-slate-50 dark:bg-slate-900 p-2 rounded mt-1 whitespace-pre-wrap"><?= e($r['detail']) ?></pre>
        <?php endif; ?></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="py-4 text-slate-500"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
  </tbody></table></div>
<div class="flex items-center justify-between mt-3 text-sm text-slate-500">
  <span><?= number_format($total) ?> <?= e(t('logs.entries')) ?></span>
  <span class="flex gap-3">
    <?php if ($page > 0): ?><a hx-get="<?= e($qs($page - 1)) ?>" hx-target="#logTable" class="cursor-pointer text-indigo-600">← <?= e(t('common.prev')) ?></a><?php endif; ?>
    <?php if (($page + 1) * $per < $total): ?><a hx-get="<?= e($qs($page + 1)) ?>" hx-target="#logTable" class="cursor-pointer text-indigo-600"><?= e(t('common.next')) ?> →</a><?php endif; ?>
  </span>
</div>

<div x-show="info" x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4"
     style="background:rgba(15,23,42,.45)"
     @click.self="info = null"
     @keydown.escape.window="info = null">
  <div class="relative w-full max-w-md bg-white dark:bg-slate-800 rounded-xl shadow-lg p-5 space-y-3" role="dialog" aria-modal="true" @click.stop>
    <div class="flex items-start justify-between gap-3">
      <h3 class="font-medium text-base"><i class="fa-solid fa-circle-info text-indigo-500 mr-2"></i><?= e(t('logs.info_title')) ?></h3>
      <button type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-xl leading-none" @click="info = null" aria-label="<?= e(t('common.close')) ?>">&times;</button>
    </div>
    <dl class="text-sm space-y-2">
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_user')) ?></dt><dd class="break-all" x-text="info?.user || '–'"></dd></div>
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_key')) ?></dt><dd class="break-all" x-text="info?.key || '–'"></dd></div>
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_auth')) ?></dt><dd x-text="info?.auth || '–'"></dd></div>
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_client')) ?></dt><dd class="break-all" x-text="info?.client_info || '–'"></dd></div>
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_oauth_client')) ?></dt><dd class="break-all font-mono text-xs" x-text="info?.oauth_client_id || '–'"></dd></div>
      <div><dt class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('logs.info_ua')) ?></dt><dd class="break-all text-xs text-slate-600 dark:text-slate-300" x-text="info?.user_agent || '–'"></dd></div>
      <div class="pt-1 border-t dark:border-slate-700 grid grid-cols-2 gap-2 text-xs text-slate-500">
        <div><span class="uppercase"><?= e(t('logs.kind')) ?></span>: <span x-text="info?.kind || '–'"></span></div>
        <div><span class="uppercase"><?= e(t('logs.info_format')) ?></span>: <span x-text="info?.format || '–'"></span></div>
        <div class="truncate" :title="info?.method || ''"><span class="uppercase"><?= e(t('logs.method')) ?></span>: <span x-text="info?.method || '–'"></span></div>
        <div class="truncate" :title="info?.tool || ''">Tool: <span x-text="info?.tool || '–'"></span></div>
      </div>
    </dl>
  </div>
</div>
</div>
