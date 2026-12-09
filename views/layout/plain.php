<?php
/** @var string $content */
use AudistoMcp\Core\I18n;
$cur = I18n::lang();
?><!doctype html>
<html lang="<?= e($cur) ?>" x-data="{dark: localStorage.getItem('amcp-dark') === '1'}" :class="{'dark': dark}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title>Audisto MCP Server</title>
<?= \AudistoMcp\Core\View::partial('partials/favicons') ?>
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
<script defer src="<?= e(url('assets/js/alpine.min.js')) ?>"></script>
</head>
<body class="bg-slate-100 dark:bg-slate-900 text-slate-800 dark:text-slate-100 min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-md space-y-3">
  <?= $content ?>
  <div class="flex items-center justify-center gap-4 text-xs text-slate-500">
    <button type="button" @click="dark = !dark; localStorage.setItem('amcp-dark', dark ? '1' : '0')" class="hover:text-slate-800 dark:hover:text-slate-200" title="<?= e(t('nav.theme')) ?>"><i class="fa-solid" :class="dark ? 'fa-sun' : 'fa-moon'"></i></button>
    <form method="post" action="<?= e(url('admin/lang')) ?>" class="flex items-center gap-1">
      <?= csrf_field() ?>
      <button name="lang" value="en" class="px-1 <?= $cur === 'en' ? 'font-semibold text-slate-800 dark:text-slate-100' : 'hover:text-slate-800 dark:hover:text-slate-200' ?>">EN</button>
      <span class="opacity-40">|</span>
      <button name="lang" value="de" class="px-1 <?= $cur === 'de' ? 'font-semibold text-slate-800 dark:text-slate-100' : 'hover:text-slate-800 dark:hover:text-slate-200' ?>">DE</button>
    </form>
  </div>
  <p class="text-center text-[11px] text-slate-400 leading-snug">
    <?= e(t('about.credit')) ?>
    · <a class="hover:text-slate-600 dark:hover:text-slate-300 underline-offset-2 hover:underline" href="https://github.com/withvision/AMCP" target="_blank" rel="noopener noreferrer"><?= e(t('about.github')) ?></a>
    · <a class="hover:text-slate-600 dark:hover:text-slate-300 underline-offset-2 hover:underline" href="https://dlx-media.com" target="_blank" rel="noopener noreferrer">DLx-Media.com</a>
    · <a class="hover:text-slate-600 dark:hover:text-slate-300 underline-offset-2 hover:underline" href="<?= e(audisto_url()) ?>" target="_blank" rel="noopener noreferrer sponsored"><?= e(t('about.audisto_site')) ?></a>
  </p>
</div>
</body>
</html>
