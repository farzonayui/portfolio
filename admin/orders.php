<?php
// Заявки: бриф, файлы и смена статуса.
declare(strict_types=1);
require_once __DIR__ . '/panel.php';

$filter = $_GET['status'] ?? '';
if (!is_string($filter) || !isset(ORDER_STATUSES[$filter])) $filter = '';

/* ---------- Смена статуса: заказчик видит её в чате ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Неверный CSRF-токен. Вернитесь назад и обновите страницу.');
    }
    $id     = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $st = db()->prepare('SELECT chat_id, status FROM orders WHERE id = ?');
    $st->execute([$id]);
    $o = $st->fetch();
    if ($o && is_string($status) && isset(ORDER_STATUSES[$status]) && $status !== $o['status']) {
        db()->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status, $id]);
        if ($o['chat_id']) add_message((int)$o['chat_id'], 'admin', "Заявка №$id: " . ORDER_STATUSES[$status]);
    }
    header('Location: orders.php' . ($filter ? '?status=' . $filter : ''));
    exit;
}

$sql = 'SELECT o.*, c.name, c.contact, c.email FROM orders o JOIN clients c ON c.id = o.client_id'
     . ($filter ? ' WHERE o.status = ?' : '') . ' ORDER BY o.id DESC LIMIT 200';
$st = db()->prepare($sql);
$st->execute($filter ? [$filter] : []);
$orders = $st->fetchAll();

$files = [];
if ($orders) {
    $ids = array_column($orders, 'id');
    $st  = db()->prepare('SELECT id, order_id, file_name FROM order_files WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    $st->execute($ids);
    foreach ($st->fetchAll() as $f) $files[$f['order_id']][] = $f;
}

panel_head('Заявки', 'orders.php');
?>
<nav class="filters" aria-label="Статус">
  <a href="orders.php"<?= $filter ? '' : ' class="active"' ?>>Все</a>
  <?php foreach (ORDER_STATUSES as $key => $label): ?>
    <a href="orders.php?status=<?= $key ?>"<?= $key === $filter ? ' class="active"' : '' ?>><?= $label ?></a>
  <?php endforeach; ?>
</nav>

<?php foreach ($orders as $o): ?>
  <article class="panel order">
    <div class="order__top">
      <div>
        <h2><?= e($o['title']) ?></h2>
        <div class="muted">№<?= (int)$o['id'] ?> · <?= date('d.m.Y H:i', strtotime((string)$o['created_at'])) ?></div>
      </div>
      <div class="order__side">
        <form method="POST" action="orders.php<?= $filter ? '?status=' . e($filter) : '' ?>">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
          <select name="status" aria-label="Статус заявки">
            <?php foreach (ORDER_STATUSES as $key => $label): ?>
              <option value="<?= $key ?>"<?= $key === $o['status'] ? ' selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn" type="submit">Сохранить</button>
        </form>
        <?php if ($o['chat_id']): ?><a href="chats.php?chat=<?= (int)$o['chat_id'] ?>">Открыть диалог</a><?php endif; ?>
      </div>
    </div>
    <dl>
      <div><dt>Тип</dt><dd><?= e(ORDER_KINDS[$o['kind']] ?? $o['kind']) ?></dd></div>
      <div><dt>Срок</dt><dd><?= $o['deadline'] ? date('d.m.Y', strtotime((string)$o['deadline'])) : 'не указан' ?></dd></div>
      <div><dt>Бюджет</dt><dd><?= e($o['budget'] ?: 'не указан') ?></dd></div>
      <div><dt>Заказчик</dt><dd><?= e($o['name']) ?>, <?= e($o['contact']) ?><?= $o['email'] ? ', ' . e($o['email']) : '' ?></dd></div>
    </dl>
    <?php if ($o['brief']): ?><div class="order__brief"><?= e($o['brief']) ?></div><?php endif; ?>
    <?php if (!empty($files[$o['id']])): ?>
      <ul class="order__files">
        <?php foreach ($files[$o['id']] as $f): ?>
          <li><a href="<?= url('api/file.php?o=' . (int)$f['id']) ?>" target="_blank" rel="noopener"><?= e($f['file_name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
<?php if (!$orders): ?><p class="panel empty"><?= $filter ? 'Заявок с таким статусом нет.' : 'Заявок пока нет.' ?></p><?php endif; ?>
<?php panel_foot();