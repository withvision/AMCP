<?php
/** @var array $tokens @var array $grants @var ?string $shownToken @var bool $isAdmin @var string $globalFormat
 *  @var array $assignUsers @var int $currentUserId */
$userLabel = static function (array $u): string {
    $n = trim((string)($u['display_name'] ?? ''));
    return $n !== '' ? $n . ' (' . $u['email'] . ')' : (string)$u['email'];
};
$iconBtn = static function (string $title, string $icon, string $class = 'text-indigo-600'): string {
    return '<button type="submit" class="' . e($class) . ' p-1.5 rounded hover:bg-slate-100 dark:hover:bg-slate-700" title="' . e($title) . '" aria-label="' . e($title) . '"><i class="fa-solid ' . e($icon) . '"></i></button>';
};
$fmtSelect = function (string $action, int $id, ?string $cur) use ($globalFormat) {
    $eff = in_array($cur, ['toon', 'json'], true) ? $cur : $globalFormat;
    ob_start(); ?>
  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= $id ?>">
    <select name="output_format" onchange="this.form.submit()" class="text-xs border dark:border-slate-600 dark:bg-slate-700 rounded px-1 py-0.5" title="<?= e(t('access.format')) ?>">
      <option value="toon" <?= $eff === 'toon' ? 'selected' : '' ?>>TOON</option>
      <option value="json" <?= $eff === 'json' ? 'selected' : '' ?>>JSON</option>
    </select></form><?php return ob_get_clean();
};
$endpoint = url('mcp'); ?>
<h1 class="text-2xl font-semibold mb-2"><?= e(t('nav.access')) ?></h1>
<p class="text-sm text-slate-500 mb-6"><?= e(t('access.intro')) ?></p>

<?php
$copyJs = 'async copy(){ const t=this.text; try { if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(t); else { const ta=document.createElement("textarea"); ta.value=t; ta.setAttribute("readonly",""); ta.style.cssText="position:fixed;left:-9999px;top:0"; document.body.appendChild(ta); ta.select(); document.execCommand("copy"); document.body.removeChild(ta); } this.copied=true; clearTimeout(this._t); this._t=setTimeout(()=>this.copied=false,1500); } catch(e) { alert("Copy failed"); } }';
?>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 mb-6" x-data='{ copied: false, text: <?= json_encode($endpoint, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, <?= $copyJs ?> }'>
  <div class="text-xs uppercase tracking-wide text-slate-500 mb-1"><?= e(t('access.endpoint')) ?></div>
  <div class="flex items-center gap-2"><code class="text-sm bg-slate-100 dark:bg-slate-900 rounded px-2 py-1 break-all" x-text="text"></code>
    <button type="button" class="text-xs text-indigo-600" @click="copy()"><span x-show="!copied"><?= e(t('common.copy')) ?></span><span x-show="copied" x-cloak>✔</span></button></div>
  <p class="text-xs text-slate-500 mt-2"><?= e(t('access.endpoint_hint')) ?></p>
</div>

<?php if ($shownToken): ?>
<div class="bg-green-50 dark:bg-green-950 border border-green-300 dark:border-green-800 rounded-xl p-5 mb-6" x-data='{ copied: false, text: <?= json_encode($shownToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, <?= $copyJs ?> }'>
  <div class="font-medium mb-1"><?= e(t('access.shown_token')) ?></div>
  <p class="text-xs mb-2"><?= e(t('access.shown_token_hint')) ?></p>
  <div class="flex items-center gap-2"><code class="text-sm bg-white dark:bg-slate-900 rounded px-2 py-1 break-all" x-text="text"></code>
    <button type="button" class="text-xs text-indigo-600" @click="copy()"><span x-show="!copied"><?= e(t('common.copy')) ?></span><span x-show="copied" x-cloak>✔</span></button></div>
</div>
<?php endif; ?>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 mb-6">
  <h2 class="font-medium mb-3"><?= e(t('access.tokens')) ?></h2>
  <form method="post" class="flex flex-wrap items-end gap-3 mb-4">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_token">
    <label class="text-sm"><?= e(t('access.name')) ?><input name="name" placeholder="Claude Desktop" required class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <?php if ($isAdmin && $assignUsers): ?>
    <label class="text-sm"><?= e(t('access.owner')) ?>
      <select name="for_user_id" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5 max-w-xs">
        <option value="<?= (int)$currentUserId ?>"><?= e(t('access.owner_me')) ?></option>
        <?php foreach ($assignUsers as $au): if ((int)$au['id'] === (int)$currentUserId) continue; ?>
          <option value="<?= (int)$au['id'] ?>"><?= e($userLabel($au)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label class="text-sm"><?= e(t('access.expires')) ?><select name="expires_days" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"><option value="0"><?= e(t('access.never')) ?></option><option value="30">30 d</option><option value="90">90 d</option><option value="365">365 d</option></select></label>
    <label class="text-sm"><?= e(t('access.format')) ?><select name="output_format" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"><option value="toon" <?= $globalFormat === 'toon' ? 'selected' : '' ?>>TOON</option><option value="json" <?= $globalFormat === 'json' ? 'selected' : '' ?>>JSON</option></select></label>
    <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('access.create')) ?></button>
  </form>
  <?php if ($isAdmin): ?><p class="text-xs text-slate-500 mb-3"><?= e(t('access.owner_hint')) ?></p><?php endif; ?>
  <div class="overflow-x-auto"><table class="w-full text-sm">
    <thead class="text-left text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3"><?= e(t('access.name')) ?></th><?php if ($isAdmin): ?><th class="pr-3"><?= e(t('access.owner')) ?></th><?php endif; ?><th class="pr-3">Token</th><th class="pr-3"><?= e(t('access.format')) ?></th><th class="pr-3"><?= e(t('access.last_used')) ?></th><th class="pr-3"><?= e(t('access.expires')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tokens as $tk):
        $dead = $tk['revoked_at'] !== null || ($tk['expires_at'] !== null && $tk['expires_at'] < gmdate('Y-m-d H:i:s')); ?>
      <tr class="border-t dark:border-slate-700 <?= $dead ? 'opacity-50' : '' ?>">
        <td class="py-2 pr-3"><?= e($tk['name']) ?><?php if ($tk['revoked_at']): ?> <span class="text-xs text-red-600">(<?= e(t('access.revoked_label')) ?>)</span><?php elseif ($dead): ?> <span class="text-xs text-amber-600">(<?= e(t('access.expired')) ?>)</span><?php endif; ?></td>
        <?php if ($isAdmin): ?>
        <td class="pr-3 align-top">
          <?php if ($dead || !$assignUsers): ?>
            <span class="text-xs"><?= e($tk['email']) ?></span>
          <?php else: ?>
            <form method="post" class="flex flex-wrap items-center gap-1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="assign_token">
              <input type="hidden" name="id" value="<?= (int)$tk['id'] ?>">
              <select name="for_user_id" class="text-xs border dark:border-slate-600 dark:bg-slate-700 rounded px-1 py-0.5 max-w-[12rem]">
                <?php foreach ($assignUsers as $au): ?>
                  <option value="<?= (int)$au['id'] ?>" <?= (int)$au['id'] === (int)$tk['user_id'] ? 'selected' : '' ?>><?= e($userLabel($au)) ?></option>
                <?php endforeach; ?>
              </select>
              <?= $iconBtn(t('access.assign'), 'fa-user-tag') ?>
            </form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
        <td class="pr-3"><code class="text-xs"><?= e($tk['prefix']) ?>…</code></td>
        <td class="pr-3"><?= $dead ? e(strtoupper($tk['output_format'] ?? $globalFormat)) : $fmtSelect('format_token', (int)$tk['id'], $tk['output_format']) ?></td>
        <td class="pr-3 text-xs text-slate-500"><?= e($tk['last_used_at'] ? dt($tk['last_used_at']) : '–') ?></td>
        <td class="pr-3 text-xs text-slate-500"><?= e($tk['expires_at'] ? dt($tk['expires_at']) : '–') ?></td>
        <td class="text-right whitespace-nowrap">
          <div class="inline-flex items-center gap-2 justify-end">
          <?php if (!$dead): ?>
            <?php if (!empty($tk['can_reveal'])): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="reveal_token"><input type="hidden" name="id" value="<?= (int)$tk['id'] ?>"><?= $iconBtn(t('access.reveal'), 'fa-eye') ?></form>
            <?php else: ?>
              <span class="text-xs text-slate-400 p-1.5" title="<?= e(t('access.reveal_legacy_hint')) ?>"><i class="fa-solid fa-eye-slash"></i></span>
            <?php endif; ?>
            <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode(t('common.confirm'), JSON_UNESCAPED_UNICODE)) ?>)"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_token"><input type="hidden" name="id" value="<?= (int)$tk['id'] ?>"><?= $iconBtn(t('access.revoke'), 'fa-ban') ?></form>
          <?php endif; ?>
          <?php if ($isAdmin): ?>
            <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode(t('access.delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>)"><?= csrf_field() ?><input type="hidden" name="action" value="delete_token"><input type="hidden" name="id" value="<?= (int)$tk['id'] ?>"><?= $iconBtn(t('common.delete'), 'fa-trash') ?></form>
          <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; if (!$tokens): ?><tr><td colspan="7" class="py-3 text-slate-500"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
    </tbody></table></div>
</div>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5">
  <h2 class="font-medium mb-1"><?= e(t('access.grants')) ?></h2>
  <p class="text-xs text-slate-500 mb-3"><?= e(t('access.grants_hint')) ?></p>
  <div class="overflow-x-auto"><table class="w-full text-sm">
    <thead class="text-left text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3"><?= e(t('access.client')) ?></th><?php if ($isAdmin): ?><th class="pr-3"><?= e(t('users.email')) ?></th><?php endif; ?><th class="pr-3"><?= e(t('access.format')) ?></th><th class="pr-3"><?= e(t('access.created')) ?></th><th class="pr-3"><?= e(t('access.last_used')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($grants as $g): $dead = $g['revoked_at'] !== null; ?>
      <tr class="border-t dark:border-slate-700 <?= $dead ? 'opacity-50' : '' ?>">
        <td class="py-2 pr-3"><?= e($g['client_name'] ?: $g['client_id']) ?><?php if ($dead): ?> <span class="text-xs text-red-600">(<?= e(t('access.revoked_label')) ?>)</span><?php endif; ?></td>
        <?php if ($isAdmin): ?><td class="pr-3"><?= e($g['email']) ?></td><?php endif; ?>
        <td class="pr-3"><?= $dead ? '–' : $fmtSelect('format_grant', (int)$g['id'], $g['output_format']) ?></td>
        <td class="pr-3 text-xs text-slate-500"><?= e(dt($g['created_at'])) ?></td>
        <td class="pr-3 text-xs text-slate-500"><?= e($g['last_used_at'] ? dt($g['last_used_at']) : '–') ?></td>
        <td class="text-right"><?php if (!$dead): ?><form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode(t('common.confirm'), JSON_UNESCAPED_UNICODE)) ?>)"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_grant"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><?= $iconBtn(t('access.revoke'), 'fa-ban') ?></form><?php endif; ?></td>
      </tr>
    <?php endforeach; if (!$grants): ?><tr><td colspan="6" class="py-3 text-slate-500"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
    </tbody></table></div>
</div>
