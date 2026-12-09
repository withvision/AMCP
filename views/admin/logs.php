<?php /** @var string $kind @var string $status @var string $tool */
$exportQs = http_build_query(array_filter(['kind' => $kind, 'status' => $status, 'tool' => $tool], static fn($v) => $v !== '' && $v !== null));
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
  <h1 class="text-2xl font-semibold"><?= e(t('nav.logs')) ?></h1>
  <a href="<?= e(url('admin/logs/export.csv' . ($exportQs !== '' ? '?' . $exportQs : ''))) ?>" class="text-sm text-indigo-600 hover:underline inline-flex items-center gap-2" title="<?= e(t('logs.export')) ?>">
    <i class="fa-solid fa-file-csv"></i><?= e(t('logs.export')) ?>
  </a>
</div>
<form class="flex flex-wrap items-end gap-3 mb-4" hx-get="<?= e(url('admin/logs')) ?>" hx-target="#logTable" hx-trigger="change, keyup changed delay:400ms from:input[name=tool]">
  <label class="text-sm"><?= e(t('logs.kind')) ?><select name="kind" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5">
    <option value="">–</option><?php foreach (['mcp', 'audisto', 'auth'] as $k): ?><option value="<?= $k ?>" <?= $kind === $k ? 'selected' : '' ?>><?= $k ?></option><?php endforeach; ?></select></label>
  <label class="text-sm"><?= e(t('logs.status')) ?><select name="status" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5">
    <option value="">–</option><option value="ok" <?= $status === 'ok' ? 'selected' : '' ?>>OK</option><option value="error" <?= $status === 'error' ? 'selected' : '' ?>><?= e(t('logs.errors')) ?></option></select></label>
  <label class="text-sm">Tool<input name="tool" value="<?= e($tool) ?>" class="mt-1 block border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-1.5" placeholder="audisto_list_pages"></label>
</form>
<div id="logTable" class="bg-white dark:bg-slate-800 rounded-xl shadow p-4"><?= \AudistoMcp\Core\View::partial('admin/_logs_table', get_defined_vars()) ?></div>
