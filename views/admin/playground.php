<?php /** @var array $defs @var ?int $defaultCrawlId */ ?>
<h1 class="text-2xl font-semibold mb-2"><?= e(t('nav.playground')) ?></h1>
<p class="text-sm text-slate-500 mb-4 max-w-3xl leading-relaxed"><?= e(t('playground.intro')) ?></p>
<div class="mb-6 max-w-3xl rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 p-4 space-y-3">
  <p class="text-sm font-medium text-slate-700 dark:text-slate-200"><?= e(t('playground.about_title')) ?></p>
  <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed"><?= e(t('playground.about_body')) ?></p>
  <p class="text-sm">
    <a href="<?= e(audisto_api_docs_url()) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
      <i class="fa-solid fa-book-open text-xs mr-1.5"></i><?= e(t('playground.api_docs')) ?><i class="fa-solid fa-arrow-up-right-from-square text-[10px] opacity-70 ml-1.5"></i>
    </a>
    <span class="text-xs text-slate-500 ml-2"><?= e(t('playground.api_docs_hint')) ?></span>
  </p>
  <p class="text-xs text-slate-500">
    <a href="<?= e(url('admin/docs')) ?>" class="text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"><?= e(t('nav.docs')) ?></a>
  </p>
</div>
<?php if ($defaultCrawlId): ?>
  <p class="text-xs text-slate-500 mb-4"><i class="fa-solid fa-spider mr-1"></i><?= e(t('playground.default_crawl', ['id' => (string)$defaultCrawlId])) ?></p>
<?php endif; ?>
<div x-data='pg(<?= json_encode($defs, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>, <?= (int)($defaultCrawlId ?? 0) ?>)' class="grid lg:grid-cols-3 gap-6">
  <form class="lg:col-span-1 bg-white dark:bg-slate-800 rounded-xl shadow p-5 space-y-3 self-start" hx-post="<?= e(url('admin/playground/run')) ?>" hx-target="#pgResult" hx-indicator="#pgSpin">
    <label class="block text-sm">Tool
      <select name="tool" x-model="tool" @change="reset()" class="mt-1 w-full border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2">
        <template x-for="(d, n) in defs" :key="n"><option :value="n" x-text="n"></option></template></select></label>
    <p class="text-xs text-slate-500" x-text="defs[tool].description"></p>
    <div class="text-xs text-slate-500"><span class="font-medium"><?= e(t('playground.params')) ?>:</span>
      <ul class="mt-1 space-y-0.5"><template x-for="(p, k) in defs[tool].schema.properties" :key="k"><li><code x-text="k"></code><span x-show="(defs[tool].schema.required||[]).includes(k)" class="text-red-500">*</span> <span class="opacity-70" x-text="p.type + (p.enum ? ' ['+p.enum.join('|')+']' : '')"></span></li></template></ul></div>
    <label class="block text-sm"><?= e(t('playground.args')) ?> (JSON)
      <textarea name="args" x-model="args" rows="8" spellcheck="false" class="mt-1 w-full font-mono text-xs border dark:border-slate-600 dark:bg-slate-700 rounded-lg px-3 py-2"></textarea></label>
    <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-4 py-2 text-sm"><i class="fa-solid fa-play mr-1"></i><?= e(t('playground.run')) ?></button>
    <span id="pgSpin" class="htmx-indicator text-slate-500"><i class="fa-solid fa-spinner fa-spin"></i></span>
  </form>
  <div id="pgResult" class="lg:col-span-2 text-sm text-slate-500"><?= e(t('playground.empty')) ?></div>
</div>
<script>
function pg(defs, defaultCrawlId) {
  const first = Object.keys(defs)[0];
  const crawl = defaultCrawlId > 0 ? defaultCrawlId : 1;
  const sample = (n) => {
    const o = {};
    const s = defs[n].schema;
    (s.required || []).forEach(k => {
      const p = s.properties[k];
      if (p.default !== undefined && p.default !== null) o[k] = p.default;
      else if (k === 'crawl_id' && p.type === 'integer') o[k] = crawl;
      else if (p.type === 'integer') o[k] = 1;
      else if (p.enum) o[k] = p.enum[0];
      else o[k] = '';
    });
    return JSON.stringify(o, null, 2);
  };
  return { defs, tool: first, args: sample(first), reset() { this.args = sample(this.tool); } };
}
</script>
