<?php
/** Favicon / touch-icon tags for Audisto MCP Server (assets/favicon/). */
$f = static fn(string $p) => e(url('assets/favicon/' . $p));
?>
<link rel="icon" href="<?= $f('favicon.ico') ?>" sizes="48x48">
<link rel="icon" href="<?= $f('favicon.svg') ?>" sizes="any" type="image/svg+xml">
<link rel="icon" type="image/png" sizes="32x32" href="<?= $f('favicon-32.png') ?>">
<link rel="icon" type="image/png" sizes="48x48" href="<?= $f('favicon-48.png') ?>">
<link rel="icon" type="image/png" sizes="96x96" href="<?= $f('favicon-96.png') ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?= $f('favicon-192.png') ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $f('favicon-180-precomposed.png') ?>">
<link rel="apple-touch-icon" sizes="152x152" href="<?= $f('favicon-152-precomposed.png') ?>">
<link rel="apple-touch-icon" sizes="120x120" href="<?= $f('favicon-120-precomposed.png') ?>">
<link rel="manifest" href="<?= e(url('assets/favicon/site.webmanifest')) ?>">
<meta name="theme-color" content="#4642ed">
