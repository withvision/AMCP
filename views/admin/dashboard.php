<?php /** @var array $stats @var array $recentErrors @var bool $configured */
$card = fn(string $label, string $val, string $icon) => '<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-4"><div class="text-xs uppercase tracking-wide text-slate-500 flex items-center gap-2"><i class="fa-solid ' . $icon . '"></i>' . e($label) . '</div><div class="text-2xl font-semibold mt-1">' . e($val) . '</div></div>'; ?>
<h1 class="text-2xl font-semibold mb-6"><?= e(t('nav.dashboard')) ?></h1>
<?php if (!empty($statsScopeOwn)): ?>
  <p class="text-xs text-slate-500 mb-4"><i class="fa-solid fa-user mr-1"></i><?= e(t('dashboard.stats_own_only')) ?></p>
<?php endif; ?>
<?php if (!$configured): ?>
  <div class="mb-6 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 dark:bg-amber-950 dark:text-amber-100 dark:border-amber-900 p-4 text-sm">
    <i class="fa-solid fa-triangle-exclamation mr-2"></i><?= e(t('dashboard.not_configured')) ?>
    <a class="underline font-medium" href="<?= e(url('admin/connection')) ?>"><?= e(t('nav.connection')) ?></a>
  </div>
<?php endif; ?>
<?php if (empty($user['hide_docs_teaser'])): ?>
<div class="relative mb-6 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-950 dark:bg-indigo-950/40 dark:text-indigo-100 dark:border-indigo-900 p-4 pr-12 text-sm flex flex-wrap items-center justify-between gap-3">
  <span><i class="fa-solid fa-book-open mr-2 text-indigo-500"></i><?= e(t('dashboard.docs_teaser')) ?></span>
  <a href="<?= e(url('admin/docs')) ?>" class="font-medium text-indigo-700 dark:text-indigo-300 hover:underline whitespace-nowrap"><?= e(t('dashboard.docs_link')) ?> →</a>
  <form method="post" action="<?= e(url('admin')) ?>" class="absolute top-2.5 right-2.5">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="dismiss_docs_teaser">
    <button type="submit" class="w-6 h-6 rounded-full border border-indigo-200 dark:border-indigo-800 text-indigo-500 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 hover:text-indigo-800 dark:hover:text-indigo-100 flex items-center justify-center text-xs leading-none" title="<?= e(t('dashboard.docs_teaser_dismiss')) ?>" aria-label="<?= e(t('dashboard.docs_teaser_dismiss')) ?>">×</button>
  </form>
</div>
<?php endif; ?>
<?php if (($stats['queue24'] ?? 0) > 0): ?>
  <div class="mb-6 rounded-xl bg-amber-50 border border-amber-200 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100 dark:border-amber-900 p-4 text-sm leading-relaxed">
    <i class="fa-solid fa-hourglass-half mr-2 text-amber-600"></i><?= e(t('dashboard.queue_tip', ['n' => (string)(int)$stats['queue24']])) ?>
    <a class="underline font-medium ml-1" href="<?= e(url('admin/logs') . '?status=error') ?>"><?= e(t('nav.logs')) ?></a>
  </div>
<?php endif; ?>
<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
  <?= $card(t('dashboard.calls24'), number_format($stats['calls24']), 'fa-bolt') ?>
  <?= $card(t('dashboard.errors24'), number_format($stats['errors24']), 'fa-bug') ?>
  <?= $card(t('dashboard.avg_ms'), $stats['avg_ms'] . ' ms', 'fa-stopwatch') ?>
  <?= $card(t('dashboard.tokens24'), number_format($stats['tokens24']), 'fa-coins') ?>
  <?= $card(t('dashboard.active_tokens'), (string)$stats['tokens'], 'fa-key') ?>
  <?= $card(t('dashboard.oauth_grants'), (string)$stats['grants'], 'fa-handshake') ?>
</div>
<div class="grid lg:grid-cols-3 gap-4 mb-6" x-data="dash()" x-init="load()">
  <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-xl shadow p-4">
    <div class="flex items-center justify-between mb-2"><h2 class="font-medium"><?= e(t('dashboard.calls_chart')) ?></h2>
      <select x-model="days" @change="load()" class="text-sm border dark:border-slate-600 dark:bg-slate-700 rounded px-2 py-1"><option value="7">7</option><option value="14">14</option><option value="30">30</option><option value="90">90</option></select></div>
    <div class="h-64"><canvas id="chCalls"></canvas></div>
  </div>
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-4"><h2 class="font-medium mb-2"><?= e(t('dashboard.tools_chart')) ?></h2><div class="h-64"><canvas id="chTools"></canvas></div></div>
  <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-xl shadow p-4"><h2 class="font-medium mb-2"><?= e(t('dashboard.tokens_chart')) ?></h2><div class="h-56"><canvas id="chTokens"></canvas></div></div>
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow p-4"><h2 class="font-medium mb-2"><?= e(t('dashboard.format_chart')) ?></h2>
    <div class="h-40"><canvas id="chFormat"></canvas></div><p class="text-xs text-slate-500 mt-2"><?= e(t('dashboard.format_hint')) ?></p></div>
</div>
<div class="bg-white dark:bg-slate-800 rounded-xl shadow p-4">
  <h2 class="font-medium mb-3"><?= e(t('dashboard.recent_errors')) ?></h2>
  <?php if (!$recentErrors): ?><p class="text-sm text-slate-500"><?= e(t('common.none')) ?></p><?php else: ?>
  <table class="w-full text-sm"><tbody>
    <?php foreach ($recentErrors as $r):
      $st = (int)$r['status'];
      $tipKey = audisto_status_tip_key($st);
    ?>
      <tr class="border-t dark:border-slate-700 align-top">
        <td class="py-1.5 pr-3 whitespace-nowrap text-slate-500" title="UTC <?= e($r['created_at']) ?>"><?= e(dt($r['created_at'])) ?></td>
        <td class="pr-3"><?= e($r['kind']) ?></td>
        <td class="pr-3 max-w-[12rem] truncate" title="<?= e((string)($r['method'] ?? '')) ?>"><?= e((string)($r['method'] ?? '')) ?></td>
        <td class="pr-3"><?= e((string)($r['tool'] ?? '')) ?></td>
        <td class="pr-3"><?= $st ?></td>
        <td class="max-w-md">
          <div class="truncate" title="<?= e($r['error']) ?>"><?= e($r['error']) ?></div>
          <?php if ($tipKey): ?><p class="text-xs text-amber-700 dark:text-amber-300 mt-0.5"><?= e(t('dashboard.' . $tipKey)) ?></p><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <p class="mt-3 text-sm">
    <a href="<?= e(url('admin/logs') . '?status=error') ?>" class="text-indigo-600 dark:text-indigo-400 hover:underline"><?= e(t('dashboard.view_all_errors')) ?> →</a>
  </p>
</div>
<script src="<?= e(url('assets/js/chart.umd.min.js')) ?>"></script>
<script>
const CHARTS = {}; // kept outside Alpine's reactive scope (Chart.js and Alpine proxies do not mix)
function dash() {
  return {
    days: 14,
    async load() {
      const r = await fetch('<?= e(url('admin/stats.json')) ?>?days=' + this.days, {credentials: 'same-origin'});
      const d = await r.json();
      const dark = document.documentElement.classList.contains('dark');
      Chart.defaults.color = dark ? '#cbd5e1' : '#475569';
      const mk = (id, cfg) => { if (CHARTS[id]) CHARTS[id].destroy(); CHARTS[id] = new Chart(document.getElementById(id), cfg); };
      const opt = () => ({responsive: true, maintainAspectRatio: false}); // fresh object per chart: Chart.js mutates the options it is given
      mk('chCalls', {type: 'bar', data: {labels: d.labels, datasets: [{label: '<?= e(t('dashboard.calls')) ?>', data: d.calls, backgroundColor: '#6366f1'}, {label: '<?= e(t('dashboard.errors')) ?>', data: d.errors, backgroundColor: '#ef4444'}]}, options: opt()});
      mk('chTools', {type: 'doughnut', data: {labels: d.tools.map(t => t.tool), datasets: [{data: d.tools.map(t => t.n)}]}, options: {...opt(), plugins: {legend: {position: 'bottom', labels: {boxWidth: 10, font: {size: 10}}}}}});
      mk('chTokens', {type: 'line', data: {labels: d.labels, datasets: [{label: '<?= e(t('dashboard.tokens_est')) ?>', data: d.tokens, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.15)', fill: true, tension: .3}]}, options: opt()});
      mk('chFormat', {type: 'bar', data: {labels: d.formats.map(f => f.format.toUpperCase()), datasets: [{label: '<?= e(t('dashboard.avg_tokens')) ?>', data: d.formats.map(f => f.avg_tokens), backgroundColor: ['#6366f1', '#f59e0b']}]}, options: {...opt(), indexAxis: 'y', plugins: {legend: {display: false}}}});
    }
  };
}
</script>
