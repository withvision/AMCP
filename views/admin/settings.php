<?php /** @var array $s @var array $ranges */
$num = function (string $k, string $label, string $hint = '') use ($s, $ranges) { [$min, $max] = $ranges[$k]; ?>
  <label class="block text-sm"><?= e($label) ?><input type="number" name="<?= $k ?>" value="<?= e($s[$k]) ?>" min="<?= $min ?>" max="<?= $max ?>" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"><?php if ($hint): ?><span class="text-xs text-slate-500"><?= e($hint) ?></span><?php endif; ?></label>
<?php };
$chk = fn(string $k, string $label) => '<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="' . $k . '" value="1" ' . (($s[$k] ?? '0') === '1' ? 'checked' : '') . '> ' . e($label) . '</label>'; ?>
<h1 class="text-2xl font-semibold mb-6"><?= e(t('nav.settings')) ?></h1>
<form method="post" class="space-y-6">
  <?= csrf_field() ?>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium"><?= e(t('settings.output')) ?></h2>
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm"><?= e(t('settings.output_format')) ?>
        <select name="output_format" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"><option value="toon" <?= $s['output_format'] === 'toon' ? 'selected' : '' ?>>TOON (<?= e(t('settings.recommended')) ?>)</option><option value="json" <?= $s['output_format'] === 'json' ? 'selected' : '' ?>>JSON</option></select>
        <span class="text-xs text-slate-500"><?= e(t('settings.output_format_hint')) ?></span></label>
      <label class="block text-sm"><?= e(t('settings.default_lang')) ?>
        <select name="default_lang" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"><option value="en" <?= $s['default_lang'] === 'en' ? 'selected' : '' ?>>English</option><option value="de" <?= $s['default_lang'] === 'de' ? 'selected' : '' ?>>Deutsch</option></select></label>
      <label class="block text-sm"><?= e(t('settings.display_timezone')) ?>
        <select name="display_timezone" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
          <?php
          $serverTz = \AudistoMcp\Core\Util::serverTimezone();
          $curTz = ($s['display_timezone'] ?? '') !== '' ? $s['display_timezone'] : 'server';
          ?>
          <option value="server" <?= $curTz === 'server' ? 'selected' : '' ?>><?= e(t('settings.display_timezone_server', ['tz' => $serverTz])) ?></option>
          <?php
          $tzOpts = \AudistoMcp\Core\Util::DISPLAY_TIMEZONES;
          if ($curTz !== 'server' && $curTz !== '' && !in_array($curTz, $tzOpts, true)) array_unshift($tzOpts, $curTz);
          foreach ($tzOpts as $tz): ?>
            <option value="<?= e($tz) ?>" <?= $curTz === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="text-xs text-slate-500"><?= e(t('settings.display_timezone_hint', ['abbr' => \AudistoMcp\Core\Util::tzAbbr(), 'tz' => \AudistoMcp\Core\Util::displayTimezone()])) ?></span>
      </label>
      <?php $num('max_output_chars', t('settings.max_output_chars'), t('settings.max_output_chars_hint')); ?>
      <?php $num('max_string_chars', t('settings.max_string_chars')); ?>
      <?php $num('default_chunk_size', t('settings.default_chunk_size')); ?>
      <?php $num('max_chunk_size', t('settings.max_chunk_size')); ?>
    </div>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium"><?= e(t('settings.audisto')) ?></h2>
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm sm:col-span-2"><?= e(t('settings.audisto_base_url')) ?><input name="audisto_base_url" value="<?= e($s['audisto_base_url']) ?>" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"><span class="text-xs text-slate-500"><?= e(t('settings.audisto_base_url_hint')) ?></span></label>
      <?php $num('audisto_timeout', t('settings.timeout'), t('settings.timeout_hint')); ?>
      <?php $num('audisto_retries', t('settings.retries'), t('settings.retries_hint')); ?>
      <?php $num('cache_ttl', t('settings.cache_ttl'), t('settings.cache_ttl_hint')); ?>
      <?php $num('cache_max_mb', t('settings.cache_max_mb'), t('settings.cache_max_mb_hint')); ?>
      <?php $num('rate_limit_per_min', t('settings.rate_limit'), t('settings.rate_limit_hint')); ?>
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="purge_cache" value="1"> <?= e(t('settings.purge_cache')) ?></label>
    <p class="text-xs text-slate-500"><?= e(t('settings.cache_system_link')) ?> <a href="<?= e(url('admin/system')) ?>" class="text-indigo-600 hover:underline"><?= e(t('nav.system')) ?></a></p>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-3">
    <h2 class="font-medium"><?= e(t('settings.audisto_shared')) ?></h2>
    <p class="text-sm text-slate-500"><?= e(t('settings.audisto_shared_credentials_hint')) ?></p>
    <?= $chk('audisto_shared_credentials', t('settings.audisto_shared_credentials')) ?>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium"><?= e(t('settings.team')) ?></h2>
    <p class="text-sm text-slate-500"><?= e(t('settings.team_hint')) ?></p>
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm"><?= e(t('settings.default_user_role')) ?>
        <select name="default_user_role" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
          <option value="user" <?= ($s['default_user_role'] ?? 'user') !== 'operator' ? 'selected' : '' ?>><?= e(t('users.user')) ?></option>
          <option value="operator" <?= ($s['default_user_role'] ?? '') === 'operator' ? 'selected' : '' ?>><?= e(t('users.operator')) ?></option>
        </select>
        <span class="text-xs text-slate-500"><?= e(t('settings.default_user_role_hint')) ?></span>
      </label>
      <?php $num('invite_ttl_days', t('settings.invite_ttl_days'), t('settings.invite_ttl_days_hint')); ?>
    </div>
    <?= $chk('default_own_audisto_key', t('settings.default_own_audisto_key')) ?>
    <p class="text-xs text-slate-500"><?= e(t('settings.default_own_audisto_key_hint')) ?></p>
    <?= $chk('default_see_all_stats', t('settings.default_see_all_stats')) ?>
    <p class="text-xs text-slate-500"><?= e(t('settings.default_see_all_stats_hint')) ?></p>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium">OAuth</h2>
    <div class="grid sm:grid-cols-2 gap-4">
      <?php $num('oauth_access_ttl', t('settings.access_ttl')); ?>
      <?php $num('oauth_refresh_ttl', t('settings.refresh_ttl')); ?>
    </div>
    <?= $chk('oauth_dcr_enabled', t('settings.dcr')) ?>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium"><?= e(t('settings.logging')) ?></h2>
    <?= $chk('log_enabled', t('settings.log_enabled')) ?>
    <?= $chk('log_detail', t('settings.log_detail')) ?>
    <div class="max-w-xs"><?php $num('log_retention_days', t('settings.log_retention')); ?></div>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4">
    <h2 class="font-medium"><?= e(t('settings.crawl_diff')) ?></h2>
    <p class="text-sm text-slate-500"><?= e(t('settings.crawl_diff_hint')) ?></p>
    <?= $chk('crawl_diff_enabled', t('settings.crawl_diff_enabled')) ?>
    <div class="max-w-xs"><?php $num('crawl_diff_max_pages', t('settings.crawl_diff_max_pages'), t('settings.crawl_diff_max_pages_hint')); ?></div>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-6 space-y-4" x-data="{ brand: '<?= e($s['sidebar_brand'] === 'text' ? 'text' : 'logo') ?>' }">
    <h2 class="font-medium"><?= e(t('settings.appearance')) ?></h2>
    <p class="text-sm text-slate-500"><?= e(t('settings.sidebar_brand_hint')) ?></p>
    <input type="hidden" name="sidebar_brand" :value="brand">
    <div class="grid sm:grid-cols-2 gap-3" role="radiogroup" aria-label="<?= e(t('settings.appearance')) ?>">
      <button type="button" role="radio" :aria-checked="brand === 'logo'" @click="brand = 'logo'"
        class="flex flex-col text-left rounded-xl border-2 p-4 min-h-[8.5rem] transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        :class="brand === 'logo' ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-950/40 ring-1 ring-indigo-600' : 'border-slate-200 dark:border-slate-600 hover:border-slate-400 dark:hover:border-slate-500'">
        <span class="flex items-center justify-between gap-2 mb-3 min-h-[1.5rem]">
          <span class="text-sm font-medium text-slate-800 dark:text-slate-100"><?= e(t('settings.sidebar_brand_logo')) ?></span>
          <span class="text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-indigo-600 text-white" x-show="brand === 'logo'" x-cloak><?= e(t('settings.recommended')) ?></span>
        </span>
        <span class="rounded-lg bg-slate-900 px-3 flex items-center justify-center h-16 mt-auto">
          <img src="<?= e(url('assets/brand/AMCP.svg')) ?>" alt="" class="h-6 w-auto max-w-full">
        </span>
      </button>
      <button type="button" role="radio" :aria-checked="brand === 'text'" @click="brand = 'text'"
        class="flex flex-col text-left rounded-xl border-2 p-4 min-h-[8.5rem] transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        :class="brand === 'text' ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-950/40 ring-1 ring-indigo-600' : 'border-slate-200 dark:border-slate-600 hover:border-slate-400 dark:hover:border-slate-500'">
        <span class="flex items-center justify-between gap-2 mb-3 min-h-[1.5rem]">
          <span class="text-sm font-medium text-slate-800 dark:text-slate-100"><?= e(t('settings.sidebar_brand_text')) ?></span>
          <span class="w-4 h-4 rounded-full border-2 border-indigo-600 flex items-center justify-center shrink-0" x-show="brand === 'text'" x-cloak>
            <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
          </span>
        </span>
        <span class="rounded-lg bg-slate-900 px-3 flex items-center justify-center h-16 mt-auto text-sm font-semibold tracking-tight" style="color:#e2e8f0">
          <span class="inline-flex items-center" style="color:#e2e8f0"><img src="<?= e(url('assets/favicon/favicon.svg')) ?>" alt="" class="mr-2 shrink-0" style="width:1.2em;height:1.2em" width="14" height="14">Audisto MCP Server</span>
        </span>
      </button>
    </div>
  </section>
  <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-6 py-2.5 font-medium"><?= e(t('common.save')) ?></button>
</form>
