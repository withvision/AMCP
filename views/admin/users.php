<?php
/** @var array $users @var array $user @var array $pendingInvites @var ?string $inviteUrl @var bool $isAdmin @var array $defaults */
$roleLabel = static function (string $r): string {
    return match ($r) {
        'admin' => t('users.admin'),
        'operator' => t('users.operator'),
        default => t('users.user'),
    };
};
$roleOptions = static function (string $selected, bool $allowAdmin) use ($roleLabel): void {
    $opts = $allowAdmin ? ['user', 'operator', 'admin'] : ['user', 'operator'];
    foreach ($opts as $r) {
        echo '<option value="' . e($r) . '"' . ($selected === $r ? ' selected' : '') . '>' . e($roleLabel($r)) . '</option>';
    }
};
$copyJs = 'async copy(){ const t=this.text; try { if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(t); else { const ta=document.createElement("textarea"); ta.value=t; ta.setAttribute("readonly",""); ta.style.cssText="position:fixed;left:-9999px;top:0"; document.body.appendChild(ta); ta.select(); document.execCommand("copy"); document.body.removeChild(ta); } this.copied=true; clearTimeout(this._t); this._t=setTimeout(()=>this.copied=false,1500); } catch(e) { alert("Copy failed"); } }';
?>
<h1 class="text-2xl font-semibold mb-2"><?= e(t('nav.users')) ?></h1>
<p class="text-sm text-slate-500 mb-6"><?= e(t('users.intro')) ?></p>

<?php if (!empty($inviteUrl)): ?>
<div class="bg-green-50 dark:bg-green-950 border border-green-300 dark:border-green-800 rounded-xl p-5 mb-6" x-data='{ copied: false, text: <?= json_encode($inviteUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, <?= $copyJs ?> }'>
  <div class="font-medium mb-1"><?= e(t('users.invite_link')) ?></div>
  <p class="text-xs mb-2"><?= e(t('users.invite_link_hint')) ?></p>
  <div class="flex items-center gap-2">
    <code class="text-sm bg-white dark:bg-slate-900 rounded px-2 py-1 break-all" x-text="text"></code>
    <button type="button" class="text-xs text-indigo-600" @click="copy()"><span x-show="!copied"><?= e(t('common.copy')) ?></span><span x-show="copied" x-cloak>✔</span></button>
  </div>
</div>
<?php endif; ?>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 mb-6" x-data="{ role: <?= e(json_encode($defaults['role'] ?? 'user')) ?> }">
  <h2 class="font-medium mb-1"><?= e(t('users.invite')) ?></h2>
  <p class="text-xs text-slate-500 mb-3"><?= e(t('users.invite_hint')) ?></p>
  <form method="post" class="flex flex-wrap items-end gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="invite">
    <label class="text-sm"><?= e(t('users.name')) ?><input name="display_name" required maxlength="120" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <label class="text-sm"><?= e(t('users.email')) ?><input type="email" name="email" required class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <label class="text-sm"><?= e(t('users.role')) ?><select name="role" x-model="role" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"><?php $roleOptions($defaults['role'] ?? 'user', $isAdmin); ?></select></label>
    <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role !== 'admin'" x-cloak title="<?= e(t('users.own_audisto_key_hint')) ?>">
      <input type="checkbox" name="own_audisto_key" value="1" <?= !empty($defaults['own_audisto_key']) ? 'checked' : '' ?>> <?= e(t('users.own_audisto_key')) ?>
    </label>
    <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role === 'operator'" x-cloak title="<?= e(t('users.see_all_stats_hint')) ?>">
      <input type="checkbox" name="see_all_stats" value="1" <?= !empty($defaults['see_all_stats']) ? 'checked' : '' ?>> <?= e(t('users.see_all_stats')) ?>
    </label>
    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('users.invite_send')) ?></button>
  </form>
</div>

<?php if (!empty($pendingInvites)): ?>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 mb-6">
  <h2 class="font-medium mb-3"><?= e(t('users.invite_pending')) ?></h2>
  <div class="overflow-x-auto"><table class="w-full text-sm">
    <thead class="text-left text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3"><?= e(t('users.name')) ?></th><th class="pr-3"><?= e(t('users.email')) ?></th><th class="pr-3"><?= e(t('users.role')) ?></th><th class="pr-3"><?= e(t('access.expires')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pendingInvites as $inv): ?>
      <tr class="border-t dark:border-slate-700">
        <td class="py-2 pr-3"><?= e($inv['display_name'] ?: '–') ?></td>
        <td class="pr-3"><?= e($inv['email']) ?></td>
        <td class="pr-3"><?= e($roleLabel((string)$inv['role'])) ?><?= !empty($inv['own_audisto_key']) ? ' · ' . e(t('users.own_audisto_key_short')) : '' ?><?= !empty($inv['see_all_stats']) ? ' · ' . e(t('users.see_all')) : '' ?></td>
        <td class="pr-3 text-xs text-slate-500"><?= e(dt($inv['expires_at'])) ?></td>
        <td class="text-right">
          <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode(t('common.confirm'), JSON_UNESCAPED_UNICODE)) ?>)"><?= csrf_field() ?>
            <input type="hidden" name="action" value="revoke_invite"><input type="hidden" name="invite_id" value="<?= (int)$inv['id'] ?>">
            <button class="text-xs text-red-600"><?= e(t('users.invite_revoke')) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<details class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 mb-6 group" x-data="{ role: <?= e(json_encode($defaults['role'] ?? 'user')) ?> }">
  <summary class="font-medium cursor-pointer list-none flex items-center justify-between">
    <span><?= e(t('users.create')) ?></span>
    <span class="text-xs font-normal text-slate-400 group-open:hidden"><?= e(t('users.create_alt')) ?></span>
  </summary>
  <form method="post" class="flex flex-wrap items-end gap-3 mt-4 pt-4 border-t dark:border-slate-700"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label class="text-sm"><?= e(t('users.name')) ?><input name="display_name" required maxlength="120" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <label class="text-sm"><?= e(t('users.email')) ?><input type="email" name="email" required class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <label class="text-sm"><?= e(t('setup.password')) ?><input type="password" name="password" minlength="10" required class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
    <label class="text-sm"><?= e(t('users.role')) ?><select name="role" x-model="role" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"><?php $roleOptions($defaults['role'] ?? 'user', $isAdmin); ?></select></label>
    <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role !== 'admin'" x-cloak title="<?= e(t('users.own_audisto_key_hint')) ?>">
      <input type="checkbox" name="own_audisto_key" value="1" <?= !empty($defaults['own_audisto_key']) ? 'checked' : '' ?>> <?= e(t('users.own_audisto_key')) ?>
    </label>
    <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role === 'operator'" x-cloak title="<?= e(t('users.see_all_stats_hint')) ?>">
      <input type="checkbox" name="see_all_stats" value="1" <?= !empty($defaults['see_all_stats']) ? 'checked' : '' ?>> <?= e(t('users.see_all_stats')) ?>
    </label>
    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('users.create')) ?></button>
  </form>
  <p class="text-xs text-slate-500 mt-2"><?= e(t('users.own_audisto_key_hint')) ?></p>
</details>

<div class="space-y-4">
<?php foreach ($users as $u):
  $self = (int)$u['id'] === (int)$user['id'];
  $shown = trim((string)($u['display_name'] ?? ''));
  if ($shown === '') $shown = (string)$u['email'];
  $canEdit = !$self && ($isAdmin || ($u['role'] ?? '') !== 'admin');
?>
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 <?= $u['active'] ? '' : 'opacity-60' ?>">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
      <div class="text-sm space-y-1">
        <div class="font-medium">
          <?= e($shown) ?>
          <?= $self ? ' <span class="text-xs font-normal text-slate-400">(' . e(t('users.you')) . ')</span>' : '' ?>
        </div>
        <div class="text-xs text-slate-500">
          <?= e($u['email']) ?>
          · <?= e(t('users.role')) ?>: <?= e($roleLabel((string)$u['role'])) ?>
          · <?= e(t('users.see_all_stats_short')) ?>: <?= ($u['role'] === 'admin' || ($u['role'] === 'operator' && !empty($u['see_all_stats']))) ? e(t('users.see_all')) : e(t('users.see_own')) ?>
          · <?= e(t('users.own_audisto_key_short')) ?>: <?= ($u['role'] === 'admin' || $u['role'] === 'operator' || !empty($u['own_audisto_key'])) ? e(t('common.yes')) : e(t('common.no')) ?>
          · Audisto: <?= $u['audisto_user'] ? '<i class="fa-solid fa-check text-green-600"></i>' : '–' ?>
          · Tokens: <?= (int)$u['tokens'] ?>
          · OAuth: <?= (int)$u['grants'] ?>
          · <?= e(t('users.last_login')) ?>: <?= e($u['last_login_at'] ? dt($u['last_login_at']) : '–') ?>
        </div>
        <div class="text-xs text-slate-500">
          <?= e(t('users.activity_7d')) ?>:
          <?= (int)$u['calls7'] ?> <?= e(t('dashboard.calls')) ?>
          · <?= (int)$u['errors7'] ?> <?= e(t('dashboard.errors')) ?>
        </div>
      </div>
      <?php if ($canEdit): ?>
      <div class="flex flex-wrap gap-2">
        <form method="post" class="inline"<?= $u['active'] ? ' onsubmit="return confirm(' . e(json_encode(t('users.disable_confirm'), JSON_UNESCAPED_UNICODE)) . ')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button name="action" value="toggle" class="text-xs text-indigo-600"><?= e($u['active'] ? t('users.disable') : t('users.enable')) ?></button></form>
        <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode(t('common.confirm'), JSON_UNESCAPED_UNICODE)) ?>)"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button name="action" value="delete" class="text-xs text-red-600"><?= e(t('common.delete')) ?></button></form>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($self || $canEdit || $isAdmin): ?>
    <form method="post" class="flex flex-wrap items-end gap-3 pt-3 border-t dark:border-slate-700" x-data="{ role: <?= e(json_encode((string)$u['role'])) ?> }"><?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
      <label class="text-sm"><?= e(t('users.name')) ?><input name="display_name" value="<?= e((string)($u['display_name'] ?? '')) ?>" required maxlength="120" class="mt-1 block w-44 border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
      <?php if ($self || $isAdmin): ?>
      <label class="text-sm"><?= e(t('users.email')) ?><input type="email" name="email" value="<?= e($u['email']) ?>" required class="mt-1 block w-56 border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
      <label class="text-sm"><?= e(t('users.new_password')) ?><input type="password" name="password" minlength="10" autocomplete="new-password" placeholder="<?= e(t('users.password_optional')) ?>" class="mt-1 block w-56 border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"></label>
      <?php else: ?>
      <input type="hidden" name="email" value="<?= e($u['email']) ?>">
      <p class="text-xs text-slate-500 pb-2 max-w-xs"><?= e(t('users.credentials_admin_only')) ?></p>
      <?php endif; ?>
      <?php if (!$self && $canEdit): ?>
      <label class="text-sm"><?= e(t('users.role')) ?><select name="role" x-model="role" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5"><?php $roleOptions((string)$u['role'], $isAdmin); ?></select></label>
      <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role !== 'admin'" x-cloak title="<?= e(t('users.own_audisto_key_hint')) ?>">
        <input type="checkbox" name="own_audisto_key" value="1" <?= !empty($u['own_audisto_key']) ? 'checked' : '' ?>>
        <?= e(t('users.own_audisto_key')) ?>
      </label>
      <label class="flex items-center gap-2 text-sm pb-1.5" x-show="role === 'operator'" x-cloak title="<?= e(t('users.see_all_stats_hint')) ?>">
        <input type="checkbox" name="see_all_stats" value="1" <?= !empty($u['see_all_stats']) ? 'checked' : '' ?>>
        <?= e(t('users.see_all_stats')) ?>
      </label>
      <?php elseif ($u['role'] === 'admin'): ?>
      <p class="text-xs text-slate-500 pb-2"><?= e(t('users.see_all_stats_admin')) ?></p>
      <?php endif; ?>
      <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('common.save')) ?></button>
    </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>

<section class="mt-8 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 p-5 text-sm">
  <h2 class="font-medium mb-3"><?= e(t('users.roles_help_title')) ?></h2>
  <ul class="space-y-2 text-slate-600 dark:text-slate-300">
    <li><span class="font-medium text-slate-800 dark:text-slate-100"><?= e(t('users.admin')) ?>:</span> <?= e(t('users.roles_help_admin')) ?></li>
    <li><span class="font-medium text-slate-800 dark:text-slate-100"><?= e(t('users.operator')) ?>:</span> <?= e(t('users.roles_help_operator')) ?></li>
    <li><span class="font-medium text-slate-800 dark:text-slate-100"><?= e(t('users.user')) ?>:</span> <?= e(t('users.roles_help_user')) ?></li>
  </ul>
  <p class="text-xs text-slate-500 mt-3"><?= e(t('users.roles_help_stats')) ?></p>
  <p class="text-xs text-slate-500 mt-1"><?= e(t('users.roles_help_own_key')) ?></p>
</section>
