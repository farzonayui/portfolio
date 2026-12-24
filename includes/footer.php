</main>

<!-- ============ КОНТАКТЫ (футер) ============ -->
<?php
$siteName = (string)cfg('site.name');
$qrFile   = file_exists(__DIR__ . '/../assets/img/qr.png') ? url('assets/img/qr.png') : null;
$telHref  = 'tel:' . preg_replace('/[^\d+]/', '', (string)cfg('site.phone'));
$threeLocal = is_file(__DIR__ . '/../assets/js/vendor/three.min.js') ? url('assets/js/vendor/three.min.js') : null;
?>
<footer class="contacts" id="contacts" data-screen="contacts" data-theme="dark">
  <div class="contacts__main">
    <div class="contacts__brand">
      <div class="logo logo--lg" aria-label="<?= e($siteName) ?>">
        <span class="logo__mark" aria-hidden="true"><span><?= e(mb_substr($siteName, 0, 1)) ?></span></span>
        <span class="logo__word"><?= e($siteName) ?></span>
      </div>
      <button class="btn btn--light" type="button" data-chat="order">Оставить заявку</button>
    </div>

    <div class="contacts__info">
      <div class="qr">
        <?php if ($qrFile): ?><img src="<?= e($qrFile) ?>" alt="QR-код"><?php else: ?><span>QR</span><?php endif; ?>
      </div>
      <ul class="contact__list">
        <li><?= ico('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>') ?><a href="mailto:<?= e(cfg('site.email')) ?>"><?= e(cfg('site.email')) ?></a></li>
        <li><?= ico('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>') ?><a href="<?= e($telHref) ?>"><?= e(cfg('site.phone')) ?></a></li>
        <li><?= ico('<path d="M22 3L10 14M22 3l-7 18-5-7-7-5 19-6z"/>') ?><a href="<?= e(cfg('site.telegram')) ?>" rel="noopener"><?= e(handle((string)cfg('site.telegram'))) ?></a></li>
        <li><?= ico('<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/>') ?><a href="<?= e(cfg('site.instagram')) ?>" rel="noopener"><?= e(handle((string)cfg('site.instagram'))) ?></a></li>
      </ul>
    </div>
  </div>
  <p class="contacts__copy">© <?= date('Y') ?> <?= e($siteName) ?></p>
</footer>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>window.SP_THREE_LOCAL = <?= json_encode($threeLocal) ?>;</script>
<script src="<?= url('assets/js/viewer3d.js') ?>" defer></script>
<script src="<?= url('assets/js/main.js') ?>" defer></script>
<?php require __DIR__ . '/chat_widget.php'; ?>
</body>
</html>