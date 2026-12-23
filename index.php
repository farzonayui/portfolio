<?php
require __DIR__ . '/includes/bootstrap.php';

/* ---------- Работы из базы ---------- */
$works = [];
try {
    // Колонки для 3D есть не у всех: проверяем, чтобы сайт не ломался до обновления базы
    $hasModel = (bool)db()->query("SHOW COLUMNS FROM works LIKE 'model_type'")->fetch();
    $extra = $hasModel ? ', w.model_type, w.model_texture, w.model_color' : '';

    $rows = db()->query(
        "SELECT w.id, w.title, w.client_name, w.summary, w.description, w.cover, c.title AS category $extra
           FROM works w JOIN categories c ON c.id = w.category_id
          WHERE w.status = 'published' AND (w.publish_at IS NULL OR w.publish_at <= NOW())
          ORDER BY w.is_featured DESC, w.sort_order ASC, w.id DESC
          LIMIT 20"
    )->fetchAll();

    if ($rows) {
        $ids = array_column($rows, 'id');
        $st = db()->prepare(
            'SELECT work_id, file FROM work_images WHERE work_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY sort_order, id'
        );
        $st->execute($ids);
        $imgs = [];
        foreach ($st->fetchAll() as $im) {
            $imgs[$im['work_id']][] = url('uploads/works/' . $im['file']);
        }
        foreach ($rows as $r) {
            $list = $imgs[$r['id']] ?? [];
            if ($r['cover']) array_unshift($list, url('uploads/works/' . $r['cover']));

            $model = null;
            if (!empty($r['model_type'])) {
                $model = [
                    'type'    => (string)$r['model_type'],
                    'texture' => !empty($r['model_texture']) ? url('uploads/works/' . $r['model_texture']) : null,
                    'color'   => !empty($r['model_color']) ? (string)$r['model_color'] : null,
                ];
            }
            $works[] = [
                'id'       => (int)$r['id'],
                'title'    => (string)$r['title'],
                'category' => (string)$r['category'],
                'client'   => (string)$r['client_name'],
                'desc'     => (string)($r['summary'] ?: $r['description']),
                'images'   => array_values(array_unique($list)),
                'model'    => $model,
            ];
        }
    }
} catch (PDOException $ex) {
    // база ещё не создана: покажем пустые блоки
}

// Пока нет работ: пустые блоки, а три из них с 3D-примерами (бутылка, пакет, коробка)
if (!$works) {
    $demoCats = ['Логотипы', 'Упаковка', 'Этикетки', 'Печать'];
    $demo3d = [1 => ['bottle', '#E5007D'], 5 => ['pouch', '#00A3E0'], 9 => ['box', '#FFD500']];
    for ($i = 0; $i < 10; $i++) {
        $works[] = [
            'id' => 0, 'title' => 'Название работы', 'category' => $demoCats[$i % 4],
            'client' => '', 'desc' => '', 'images' => [],
            'model' => isset($demo3d[$i]) ? ['type' => $demo3d[$i][0], 'texture' => null, 'color' => $demo3d[$i][1]] : null,
        ];
    }
}

/* ---------- Фото для экрана выставок ---------- */
$expoImgs = [];
foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
    foreach (glob(__DIR__ . '/assets/img/expo/*.' . $ext) ?: [] as $f) {
        $expoImgs[] = url('assets/img/expo/' . basename($f));
    }
}
sort($expoImgs);
$expoImgs = array_slice($expoImgs, 0, 9);

/* ---------- Вспомогательное ---------- */
$icoHeart   = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
$icoComment = ico('<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>');
$icoSend    = ico('<path d="M22 3L10 14M22 3l-7 18-5-7-7-5 19-6z"/>');
$icoSave    = ico('<path d="M6 3h12v18l-6-4.5L6 21V3z"/>');

$siteName = (string)cfg('site.name');
$about    = cfg('about', []);
$expo     = cfg('expo', []);
$photo    = file_exists(__DIR__ . '/assets/img/photo.jpg') ? url('assets/img/photo.jpg') : null;

require __DIR__ . '/includes/header.php';
?>

<!-- ============ ЭКРАН 1: заголовок и колесо ============ -->
<section class="hero" id="top" data-screen="top" data-theme="light">
  <div class="wheel" id="wheel">
    <h1 class="hero__title"><span>От эскиза</span><span>до тиража</span></h1>

    <span class="folder folder--back"></span>

    <?php for ($i = 0; $i < 10; $i++):
        $cover = ($i < 5 && !empty($works[$i]['images'])) ? $works[$i]['images'][0] : null; ?>
      <div class="wheel__card <?= $i < 5 ? 'wheel__card--c' . $i : 'wheel__card--grey' ?>" style="--i: <?= $i ?>">
        <?php if ($cover): ?>
          <img src="<?= e($cover) ?>" alt="">
        <?php elseif ($i < 5): ?>
          <span>Фото</span>
        <?php endif; ?>
      </div>
    <?php endfor; ?>

    <button class="folder folder--front" type="button" id="folder" aria-label="Раскрыть и собрать работы"></button>
    <p class="folder__cap">folio 2026</p>
    <svg class="cursor" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2l16 9-7 2-3 7z" fill="#fff" stroke="#111" stroke-width="1.4" stroke-linejoin="round"/></svg>
  </div>
</section>

<!-- ============ ЭКРАН 2: работы на глубоком синем ============ -->
<section class="works" id="works" data-screen="works" data-theme="dark">
  <div class="works__top">
    <div class="logo" aria-label="<?= e($siteName) ?>">
      <span class="logo__mark" aria-hidden="true"><span><?= e(mb_substr($siteName, 0, 1)) ?></span></span>
      <span class="logo__word"><?= e($siteName) ?></span>
    </div>
    <span class="works__tag">Печать и упаковка</span>
  </div>

  <div class="feed">
    <?php foreach ($works as $i => $w): ?>
      <div class="feed__item">
        <button class="feed__card" type="button" data-open="<?= $i ?>" aria-label="<?= e($w['title']) ?>">
          <?php if ($w['images']): ?>
            <img src="<?= e($w['images'][0]) ?>" alt="<?= e($w['title']) ?>" loading="lazy">
          <?php else: ?>
            <span class="ph">Фото работы</span>
          <?php endif; ?>
          <?php if ($w['model']): ?><span class="badge3d">3D</span><?php endif; ?>
        </button>
        <div class="feed__actions">
          <button class="ic ic--heart" type="button" aria-pressed="false" aria-label="Нравится"><?= $icoHeart ?></button>
          <button class="ic" type="button" data-open="<?= $i ?>" aria-label="Подробнее"><?= $icoComment ?></button>
          <button class="ic" type="button" data-share="<?= $i ?>" aria-label="Скопировать ссылку"><?= $icoSend ?></button>
          <button class="ic ic--save" type="button" aria-pressed="false" aria-label="Сохранить"><?= $icoSave ?></button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ ЭКРАН 3: выставки и ярмарки ============ -->
<section class="expo" id="expo" data-screen="expo" data-theme="warm">
  <div class="expo__text">
    <h2>Выставки и ярмарки</h2>
    <p><?= e($expo['intro'] ?? '') ?></p>
    <h3>Посещённые</h3>
    <ul class="expo__list">
      <?php foreach (($expo['list'] ?? []) as $r): ?>
        <li>
          <span class="expo__year"><?= e($r[0]) ?></span>
          <div><b><?= e($r[1]) ?></b><span><?= e($r[2] ?? '') ?></span></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <div class="expo__cards">
    <?php for ($i = 0; $i < 9; $i++): ?>
      <div class="expo__card">
        <?php if (!empty($expoImgs[$i])): ?><img src="<?= e($expoImgs[$i]) ?>" alt="" loading="lazy"><?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
</section>

<!-- ============ ЭКРАН 4: обо мне ============ -->
<section class="about" id="about" data-screen="about" data-theme="light">

  <div class="about__col">
    <div class="photo">
      <?php if ($photo): ?>
        <img src="<?= e($photo) ?>" alt="">
      <?php else: ?>
        <span>Фото</span>
      <?php endif; ?>
    </div>
    <div class="me">
      <h2 class="big">О себе</h2>
      <p><?= e($about['text'] ?? '') ?></p>
    </div>
  </div>

  <div class="about__col">
    <div class="panel grow">
      <h2>Образование</h2>
      <ul class="rows">
        <?php foreach (($about['education'] ?? []) as $r): ?>
          <li><span class="year"><?= e($r[0]) ?></span><div><b><?= e($r[1]) ?></b><span><?= e($r[2] ?? '') ?></span></div></li>
        <?php endforeach; ?>
      </ul>
      <h2>Опыт</h2>
      <ul class="rows">
        <?php foreach (($about['experience'] ?? []) as $r): ?>
          <li><span class="year"><?= e($r[0]) ?></span><div><b><?= e($r[1]) ?></b><span><?= e($r[2] ?? '') ?></span></div></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="about__col">
    <div class="panel">
      <h2>Инструменты</h2>
      <ul class="tools">
        <?php foreach (($about['software'] ?? []) as $s): ?>
          <li>
            <span class="badge badge--<?= e($s[0]) ?>">
              <?php if ($s[0] === 'print'): ?>
                <?= ico('<path d="M7 9V3h10v6M7 17H4v-6h16v6h-3M7 14h10v7H7z"/>') ?>
              <?php else: ?>
                <?= e(['ps' => 'Ps', 'cdr' => 'Cdr'][$s[0]] ?? strtoupper(substr($s[0], 0, 2))) ?>
              <?php endif; ?>
            </span>
            <span><?= e($s[1]) ?><br><b><?= e($s[2]) ?></b></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="panel grow">
      <h2>Навыки</h2>
      <ul class="plain">
        <?php foreach (($about['core'] ?? []) as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
      </ul>
      <h2>Технологии</h2>
      <ul class="plain">
        <?php foreach (($about['tech'] ?? []) as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>

<!-- ============ Окно работы: тёмное, по центру, с прокруткой ============ -->
<div class="sheet" id="sheet" hidden>
  <div class="sheet__scrim" data-close></div>
  <section class="sheet__panel" role="dialog" aria-modal="true" aria-labelledby="sheet-title">
    <div class="sheet__bar">
      <span class="sheet__count" id="sheet-count"></span>
      <div class="sheet__nav">
        <button class="round" type="button" id="sheet-prev" aria-label="Предыдущая работа"><?= ico('<path d="M15 5l-7 7 7 7"/>') ?></button>
        <button class="round" type="button" id="sheet-next" aria-label="Следующая работа"><?= ico('<path d="M9 5l7 7-7 7"/>') ?></button>
        <button class="round" type="button" id="sheet-close" data-close aria-label="Закрыть"><?= ico('<path d="M6 6l12 12M18 6L6 18"/>') ?></button>
      </div>
    </div>

    <div class="sheet__body" id="sheet-body">
      <div class="hero3" id="sheet-hero"></div>

      <div class="sheet__info">
        <div class="info__head">
          <span class="pill" id="sheet-cat"></span>
          <h3 id="sheet-title"></h3>
          <p class="muted" id="sheet-client"></p>
        </div>
        <div class="info__text">
          <p id="sheet-desc"></p>
          <a class="btn" href="#contacts" id="sheet-ask">Хочу такую</a>
        </div>
      </div>

      <div class="sheet__more" id="sheet-more"></div>
    </div>

    <div class="sheet__strip" id="sheet-strip" aria-label="Другие работы"></div>
  </section>
</div>

<script>
window.SP_WORKS = <?= json_encode($works, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>