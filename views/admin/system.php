<?php
/** @var array $exts @var array $info @var array $sizes @var array $endpoints @var array $cache @var string $base */
use AudistoMcp\Core\Util;
$row = fn(string $k, string $v, ?bool $ok = null) => '<tr class="border-t dark:border-slate-700"><td class="py-1.5 pr-4 text-slate-500">' . e($k) . '</td><td class="' . ($ok === true ? 'text-green-600' : ($ok === false ? 'text-red-600' : '')) . '">' . e($v) . '</td></tr>';
$maxLabel = ((int)$cache['max_mb'] > 0) ? ((int)$cache['max_mb'] . ' MB') : t('system.cache_unlimited');
?>
<h1 class="text-2xl font-semibold mb-6"><?= e(t('nav.system')) ?></h1>
<div class="grid lg:grid-cols-2 gap-6">
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5"><h2 class="font-medium mb-2"><?= e(t('system.environment')) ?></h2>
    <table class="w-full text-sm"><tbody>
      <?= $row('Audisto MCP Server', $info['version']) ?><?= $row('PHP', $info['php'], version_compare($info['php'], '8.2.0', '>=')) ?><?= $row(t('system.db'), $info['db']) ?>
      <?= $row(t('system.server'), $info['server']) ?><?= $row('HTTP', $info['proto']) ?><?= $row('HTTPS (base_url)', $info['https'] ? 'yes' : 'NO', $info['https']) ?>
      <?= $row(t('system.auth_header'), $info['auth_header'] ? 'yes' : t('system.auth_header_no'), $info['auth_header'] ? true : null) ?><?= $row(t('system.time'), $info['time']) ?>
      <?php foreach ($exts as $x => $ok) echo $row('ext-' . $x, $ok ? 'ok' : 'missing', $ok); ?>
    </tbody></table>
    <?php if (!$info['https']): ?><p class="text-xs text-amber-700 mt-3"><?= e(t('system.https_warning')) ?></p><?php endif; ?>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5"><h2 class="font-medium mb-2"><?= e(t('system.endpoints')) ?></h2>
    <table class="w-full text-sm"><tbody>
      <?php foreach ($endpoints as $k => $v): ?><tr class="border-t dark:border-slate-700"><td class="py-1.5 pr-3 text-slate-500 align-top"><?= e($k) ?></td><td><code class="text-xs break-all"><?= e($v) ?></code></td></tr><?php endforeach; ?>
    </tbody></table>
    <p class="text-xs text-slate-500 mt-3"><?= e(t('system.endpoints_hint')) ?></p>
    <h3 class="font-medium mt-5 mb-2 text-sm"><?= e(t('system.client_config')) ?></h3>
    <pre class="text-xs bg-slate-50 dark:bg-slate-900 rounded p-3 overflow-auto">{
  "mcpServers": {
    "audisto": {
      "type": "http",
      "url": "<?= e($base) ?>/mcp",
      "headers": { "Authorization": "Bearer amcp_pat_…" }
    }
  }
}</pre>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 lg:col-span-2"><h2 class="font-medium mb-2"><?= e(t('system.tables')) ?></h2>
    <table class="w-full text-sm"><tbody><?php foreach ($sizes as $tbl => $n) echo $row($tbl, $n < 0 ? 'missing' : number_format($n), $n < 0 ? false : null); ?></tbody></table>
    <form method="post" class="flex gap-3 mt-4"><?= csrf_field() ?>
      <button name="action" value="prune" class="text-sm border rounded-lg px-3 py-1.5 dark:border-slate-600"><?= e(t('system.prune')) ?></button>
      <button name="action" value="clear_logs" onclick="return confirm('<?= e(t('common.confirm')) ?>')" class="text-sm border border-red-300 text-red-700 rounded-lg px-3 py-1.5"><?= e(t('system.clear_logs')) ?></button>
    </form>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 lg:col-span-2">
    <h2 class="font-medium mb-1"><?= e(t('system.cache_title')) ?></h2>
    <p class="text-xs text-slate-500 mb-4"><?= e(t('system.cache_hint')) ?></p>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-4 text-sm">
      <div class="rounded-lg bg-slate-50 dark:bg-slate-900/50 p-3">
        <div class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('system.cache_size')) ?></div>
        <div class="text-lg font-semibold <?= !empty($cache['over_limit']) ? 'text-amber-600' : '' ?>"><?= e(Util::bytes((int)$cache['bytes'])) ?></div>
      </div>
      <div class="rounded-lg bg-slate-50 dark:bg-slate-900/50 p-3">
        <div class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('system.cache_entries')) ?></div>
        <div class="text-lg font-semibold"><?= e(number_format((int)$cache['entries'])) ?></div>
        <div class="text-xs text-slate-500"><?= e(t('system.cache_live_expired', ['l' => number_format((int)$cache['live']), 'x' => number_format((int)$cache['expired'])])) ?></div>
      </div>
      <div class="rounded-lg bg-slate-50 dark:bg-slate-900/50 p-3">
        <div class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('system.cache_limit')) ?></div>
        <div class="text-lg font-semibold"><?= e($maxLabel) ?></div>
        <?php if (!empty($cache['over_limit'])): ?><div class="text-xs text-amber-600"><?= e(t('system.cache_over')) ?></div><?php endif; ?>
      </div>
      <div class="rounded-lg bg-slate-50 dark:bg-slate-900/50 p-3">
        <div class="text-xs uppercase tracking-wide text-slate-500"><?= e(t('settings.cache_ttl')) ?></div>
        <div class="text-lg font-semibold"><?= e((string)\AudistoMcp\Core\Settings::get('cache_ttl')) ?> s</div>
        <div class="text-xs text-slate-500"><a href="<?= e(url('admin/settings')) ?>" class="text-indigo-600 hover:underline"><?= e(t('nav.settings')) ?></a></div>
      </div>
    </div>
    <form method="post" class="flex flex-wrap items-end gap-3 mb-4"><?= csrf_field() ?>
      <input type="hidden" name="action" value="cache_max">
      <label class="text-sm"><?= e(t('system.cache_max_mb')) ?>
        <input type="number" name="cache_max_mb" value="<?= (int)$cache['max_mb'] ?>" min="0" max="10240" class="mt-1 block w-36 border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5">
        <span class="text-xs text-slate-500 block"><?= e(t('system.cache_max_mb_hint')) ?></span>
      </label>
      <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm"><?= e(t('common.save')) ?></button>
    </form>
    <div class="flex flex-wrap gap-2">
      <form method="post"><?= csrf_field() ?><button name="action" value="cache_enforce" class="text-sm border rounded-lg px-3 py-1.5 dark:border-slate-600"><?= e(t('system.cache_run_purge')) ?></button></form>
      <form method="post"><?= csrf_field() ?><button name="action" value="cache_purge_expired" class="text-sm border rounded-lg px-3 py-1.5 dark:border-slate-600"><?= e(t('system.cache_purge_expired')) ?></button></form>
      <form method="post" onsubmit="return confirm('<?= e(t('common.confirm')) ?>')"><?= csrf_field() ?><button name="action" value="cache_purge_all" class="text-sm border border-red-300 text-red-700 rounded-lg px-3 py-1.5"><?= e(t('system.cache_purge_all')) ?></button></form>
    </div>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 lg:col-span-2"><h2 class="font-medium mb-2"><?= e(t('system.selftest')) ?></h2>
    <p class="text-xs text-slate-500 mb-3"><?= e(t('system.selftest_hint')) ?></p>
    <div x-data="{r:'', run: async function(){ this.r='…'; try { const x = await fetch('<?= e($base) ?>/mcp', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({jsonrpc:'2.0',id:1,method:'ping'})}); this.r = 'HTTP ' + x.status + ' · WWW-Authenticate: ' + (x.headers.get('www-authenticate') || '(not visible)'); } catch (e) { this.r = 'Error: ' + e.message; } }}">
      <button type="button" @click="run()" class="text-sm border rounded-lg px-3 py-1.5 dark:border-slate-600"><i class="fa-solid fa-vial mr-1"></i><?= e(t('system.selftest_run')) ?></button>
      <pre class="text-xs mt-3 whitespace-pre-wrap" x-text="r"></pre>
    </div>
  </section>
  <section class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 lg:col-span-2">
    <h2 class="font-medium mb-2"><?= e(t('about.title')) ?></h2>
    <p class="text-sm mb-2"><strong>Audisto MCP Server</strong> — <?= e(t('about.credit')) ?></p>
    <p class="text-sm text-slate-600 dark:text-slate-300 mb-3"><?= e(t('about.blurb')) ?></p>
    <p class="text-xs text-slate-500 mb-2"><?= e(t('about.audisto')) ?></p>
    <p class="text-xs text-slate-500 mb-2"><?= str_replace(
        '{link}',
        '<a class="text-indigo-600 hover:underline" href="' . e(audisto_url()) . '" target="_blank" rel="noopener noreferrer sponsored">' . e(t('about.audisto_site')) . '</a>',
        e(t('about.support'))
    ) ?></p>
    <p class="text-xs text-slate-500 mb-2"><?= e(t('about.disclaimer')) ?></p>
    <p class="text-xs text-slate-500 mb-3"><?= e(t('about.contact')) ?></p>
    <div class="flex flex-wrap gap-3 text-sm">
      <a class="text-indigo-600 hover:underline" href="https://github.com/withvision/AMCP" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-code-branch mr-1"></i><?= e(t('about.github')) ?></a>
      <a class="text-indigo-600 hover:underline" href="https://dlx-media.com" target="_blank" rel="noopener noreferrer">DLx-Media.com</a>
      <a class="text-indigo-600 hover:underline" href="<?= e(audisto_url()) ?>" target="_blank" rel="noopener noreferrer sponsored"><?= e(t('about.audisto_site')) ?></a>
      <a class="text-indigo-600 hover:underline" href="https://opensource.org/licenses/MIT" target="_blank" rel="noopener noreferrer"><?= e(t('about.license')) ?></a>
    </div>
  </section>
</div>
