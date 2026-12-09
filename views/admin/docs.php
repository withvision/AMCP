<?php
/** @var array $doc */
$copyJs = 'async copy(){ const t=this.text; try { if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(t); else { const ta=document.createElement("textarea"); ta.value=t; ta.setAttribute("readonly",""); ta.style.cssText="position:fixed;left:-9999px;top:0"; document.body.appendChild(ta); ta.select(); document.execCommand("copy"); document.body.removeChild(ta); } this.copied=true; clearTimeout(this._t); this._t=setTimeout(()=>this.copied=false,1500); } catch(e) { alert("Copy failed"); } }';
$promptCard = static function (string $text) use ($doc, $copyJs): string {
    $json = json_encode($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    ob_start(); ?>
    <div class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 p-3 flex gap-3 items-start" x-data='{ copied: false, text: <?= $json ?>, <?= $copyJs ?> }'>
      <p class="text-sm flex-1 leading-relaxed" x-text="text"></p>
      <button type="button" @click="copy()" class="shrink-0 text-xs text-indigo-600 hover:text-indigo-500 whitespace-nowrap">
        <span x-show="!copied"><i class="fa-regular fa-copy mr-1"></i><?= e($doc['cta_copy']) ?></span>
        <span x-show="copied" x-cloak class="text-green-600">✔ <?= e($doc['cta_copied']) ?></span>
      </button>
    </div>
    <?php return (string)ob_get_clean();
};
$tocItems = array_merge(
    [['how', $doc['how_title']], ['setup', $doc['setup_title']], ['quick', $doc['quick_title']]],
    array_map(static fn ($s) => [$s['id'], $s['title']], $doc['sections']),
    [['limits', $doc['limits_title']], ['power', $doc['power_title']]]
);
$tocCls = 'block hover:text-indigo-600';
$tocActive = 'text-slate-900 dark:text-slate-50 font-medium';
?>
<div class="max-w-4xl" x-data="{ openToc: false, active: 'how' }"
     x-init="
       const sections = () => [...$el.querySelectorAll('section[id]')];
       const sync = () => {
         let cur = sections()[0]?.id || 'how';
         for (const s of sections()) {
           if (s.getBoundingClientRect().top <= 120) cur = s.id;
         }
         active = cur;
       };
       sync();
       window.addEventListener('scroll', sync, { passive: true });
     ">
  <h1 class="text-2xl font-semibold mb-2"><?= e($doc['title']) ?></h1>
  <p class="text-sm text-slate-600 dark:text-slate-300 mb-6 leading-relaxed"><?= e($doc['lead']) ?></p>

  <div class="lg:hidden mb-4">
    <button type="button" @click="openToc = !openToc" class="text-sm border dark:border-slate-600 rounded-lg px-3 py-1.5">
      <i class="fa-solid fa-list mr-1"></i><?= e($doc['toc']) ?>
    </button>
    <nav x-show="openToc" x-cloak class="mt-2 rounded-xl bg-white dark:bg-slate-800 shadow p-3 text-sm space-y-1 text-slate-500">
      <?php foreach ($tocItems as [$tid, $tlabel]): ?>
        <a class="<?= e($tocCls) ?>" :class="active === '<?= e($tid) ?>' ? '<?= e($tocActive) ?>' : ''" href="#<?= e($tid) ?>" @click="openToc = false"><?= e($tlabel) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="grid lg:grid-cols-[11rem_1fr] gap-8">
    <aside class="hidden lg:block">
      <nav class="sticky top-6 text-xs space-y-1.5 text-slate-500">
        <div class="uppercase tracking-wide font-medium text-slate-400 mb-2"><?= e($doc['toc']) ?></div>
        <?php foreach ($tocItems as [$tid, $tlabel]): ?>
          <a class="<?= e($tocCls) ?>" :class="active === '<?= e($tid) ?>' ? '<?= e($tocActive) ?>' : ''" href="#<?= e($tid) ?>"><?= e($tlabel) ?></a>
        <?php endforeach; ?>
      </nav>
    </aside>

    <div class="space-y-8 min-w-0">
      <section id="how" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
        <h2 class="font-medium text-lg mb-3"><?= e($doc['how_title']) ?></h2>
        <ol class="list-decimal pl-5 space-y-2 text-sm text-slate-700 dark:text-slate-200">
          <?php foreach ($doc['how_body'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
        </ol>
        <div class="mt-4 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900 p-3 text-sm">
          <div class="font-medium text-indigo-900 dark:text-indigo-200 mb-1"><i class="fa-solid fa-lightbulb mr-1"></i><?= e($doc['mindset_title']) ?></div>
          <p class="text-indigo-900/80 dark:text-indigo-100/80"><?= e($doc['mindset_body']) ?></p>
        </div>
      </section>

      <section id="setup" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
        <h2 class="font-medium text-lg mb-3"><?= e($doc['setup_title']) ?></h2>
        <ol class="space-y-3">
          <?php foreach ($doc['setup_steps'] as $i => [$t, $d]): ?>
            <li class="flex gap-3 text-sm">
              <span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-xs flex items-center justify-center font-medium"><?= $i + 1 ?></span>
              <div><div class="font-medium"><?= e($t) ?></div><p class="text-slate-600 dark:text-slate-300"><?= e($d) ?></p></div>
            </li>
          <?php endforeach; ?>
        </ol>
        <div class="mt-4 flex flex-wrap gap-3 text-sm">
          <a href="<?= e(url('admin/connection')) ?>" class="text-indigo-600 hover:underline"><?= e(t('nav.connection')) ?></a>
          <a href="<?= e(url('admin/access')) ?>" class="text-indigo-600 hover:underline"><?= e(t('nav.access')) ?></a>
          <a href="<?= e(url('admin/playground')) ?>" class="text-indigo-600 hover:underline"><?= e(t('nav.playground')) ?></a>
        </div>
      </section>

      <section id="quick" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
        <h2 class="font-medium text-lg mb-1"><?= e($doc['quick_title']) ?></h2>
        <p class="text-sm text-slate-500 mb-4"><?= e($doc['quick_blurb']) ?></p>
        <div class="space-y-2">
          <?php foreach ($doc['quick_prompts'] as $p) echo $promptCard($p); ?>
        </div>
      </section>

      <?php foreach ($doc['sections'] as $sec):
        $blurb = e($sec['blurb']);
        if (!empty($sec['affiliate'])) {
            $affHref = ($sec['affiliate'] === 'monitoring') ? audisto_monitoring_url() : audisto_url();
            $affLabel = e((string)($sec['affiliate_label'] ?? t('about.audisto_site')));
            $blurb = str_replace(
                '{link}',
                '<a class="text-indigo-600 hover:underline" href="' . e($affHref) . '" target="_blank" rel="noopener noreferrer sponsored">' . $affLabel . '</a>',
                $blurb
            );
        }
      ?>
        <section id="<?= e($sec['id']) ?>" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
          <h2 class="font-medium text-lg mb-1"><?= e($sec['title']) ?></h2>
          <p class="text-sm text-slate-500 mb-4"><?= $blurb ?></p>
          <div class="space-y-2">
            <?php foreach ($sec['prompts'] as $p) echo $promptCard($p); ?>
          </div>
        </section>
      <?php endforeach; ?>

      <section id="limits" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
        <h2 class="font-medium text-lg mb-3"><?= e($doc['limits_title']) ?></h2>
        <dl class="space-y-3 text-sm">
          <?php foreach ($doc['limits'] as [$k, $v]): ?>
            <div class="border-t dark:border-slate-700 pt-3 first:border-0 first:pt-0">
              <dt class="font-medium"><?= e($k) ?></dt>
              <dd class="text-slate-600 dark:text-slate-300 mt-0.5"><?= e($v) ?></dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </section>

      <section id="power" class="bg-white dark:bg-slate-800 rounded-xl shadow p-5 scroll-mt-6">
        <h2 class="font-medium text-lg mb-1"><?= e($doc['power_title']) ?></h2>
        <p class="text-sm text-slate-500 mb-3"><?= e($doc['power_blurb']) ?></p>
        <ul class="space-y-2 text-sm">
          <?php foreach ($doc['power_tips'] as $tip): ?>
            <li class="flex gap-2"><i class="fa-solid fa-plus text-indigo-500 mt-1 text-xs"></i><span><?= e($tip) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </section>

      <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed px-1"><?= e($doc['outro']) ?></p>
    </div>
  </div>
</div>
