<?php
$pageTitle = $pageTitle ?? cfg('site.name') . ' — графический дизайн и печать';
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="Логотипы, упаковка и печать для производителей напитков и молочной продукции.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@500;700;800&family=Onest:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/chat.css') ?>">
</head>
<body>
<a class="skip" href="#works">К работам</a>
<header class="site-header" id="siteHeader" data-theme="light">
  <a class="brand" href="#top"><?= e(cfg('site.name')) ?></a>
  <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="nav">Меню</button>
  <nav class="nav" id="nav" aria-label="Разделы">
    <a href="#works" data-nav="works">Работы</a>
    <a href="#expo" data-nav="expo">Выставки</a>
    <a href="#about" data-nav="about">Обо мне</a>
    <a href="#contacts" data-nav="contacts">Контакты</a>
    <a class="nav__cta" href="#contacts" data-chat="order">Заказать</a>
  </nav>
</header>
<main id="main">