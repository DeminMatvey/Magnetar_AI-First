<?php
// ============================================
// МАГНЕТАР — Панель управления заявками
// URL: /managment
// ============================================

ini_set('display_errors', '0');
error_reporting(E_ALL);

// ============================================
// БЕЗОПАСНЫЕ СЕССИИ
// ============================================
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 0) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if ($isHttps) {
    ini_set('session.cookie_secure', '1');
}

session_start();

// ============================================
// НАСТРОЙКИ
// ============================================
const AUTH_PASSWORD    = 'magnetar_9758';
const SESSION_LIFETIME = 86400; // 24 часа

const DB_HOST = 'localhost';
const DB_NAME = 'u0678442_magnetar_requests';
const DB_USER = 'u0678442_admin';
const DB_PASS = 'admin975863142';

// Статусы заявок
$STATUSES = [
    'new'        => ['label' => 'Новая',        'color' => '#f75903'],
    'processing' => ['label' => 'В обработке',  'color' => '#ff9800'],
    'accepted'   => ['label' => 'Принята',      'color' => '#4caf50'],
    'rejected'   => ['label' => 'Отклонена',    'color' => '#f44336'],
    'spam'       => ['label' => 'Спам',         'color' => '#666666'],
];

// ============================================
// ВЫХОД
// ============================================
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: /managment');
    exit;
}

// ============================================
// ОБРАБОТКА ВХОДА
// ============================================
$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password']) && !isset($_POST['ajax_action'])) {
    if (hash_equals(AUTH_PASSWORD, (string)$_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['authorized'] = true;
        $_SESSION['auth_time']  = time();
        header('Location: /managment');
        exit;
    } else {
        $loginError = 'Неверный пароль';
        sleep(1); // защита от брутфорса
    }
}

// Проверка авторизации
$isAuthorized = !empty($_SESSION['authorized']);
if ($isAuthorized && (time() - ($_SESSION['auth_time'] ?? 0)) > SESSION_LIFETIME) {
    session_destroy();
    $isAuthorized = false;
}

// ============================================
// ПОДКЛЮЧЕНИЕ К БД
// ============================================
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Ошибка подключения к БД');
}

// ============================================
// AJAX-ДЕЙСТВИЯ (только для авторизованных)
// ============================================
if ($isAuthorized && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');

    $ajaxAction = $_POST['ajax_action'];

    // --- Смена статуса заявки ---
    if ($ajaxAction === 'update_status') {
        $id     = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? '');

        if ($id <= 0 || !isset($STATUSES[$status])) {
            echo json_encode(['success' => false, 'error' => 'Неверные данные']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            error_log('Status update failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Ошибка БД']);
        }
        exit;
    }

    // --- Получение статистики для графиков ---
    if ($ajaxAction === 'get_stats') {
        $counts = [];
        foreach (array_keys($STATUSES) as $s) $counts[$s] = 0;

        $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM requests GROUP BY status");
        while ($row = $stmt->fetch()) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int)$row['cnt'];
            }
        }

        // Способы связи
        $methods = [];
        $stmt = $pdo->query("SELECT contact_method, COUNT(*) as cnt FROM requests GROUP BY contact_method");
        while ($row = $stmt->fetch()) {
            $methods[$row['contact_method'] ?? 'phone'] = (int)$row['cnt'];
        }

        $total = (int)$pdo->query("SELECT COUNT(*) FROM requests")->fetchColumn();

        echo json_encode([
            'success' => true,
            'counts'  => $counts,
            'methods' => $methods,
            'total'   => $total,
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Неизвестное действие']);
    exit;
}

// ============================================
// СТРАНИЦА ВХОДА
// ============================================
if (!$isAuthorized):
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Вход — Магнетар</title>
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: 'PT Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background: #303030;
      background-image:
        radial-gradient(circle at 20% 10%, rgba(247, 89, 3, 0.12) 0%, transparent 45%),
        radial-gradient(circle at 80% 80%, rgba(247, 89, 3, 0.08) 0%, transparent 45%);
      color: #fff;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }

    .login-card {
      width: 100%;
      max-width: 400px;
      padding: 48px 36px;
      border-radius: 28px;
      background: rgba(255, 255, 255, 0.06);
      backdrop-filter: blur(20px) saturate(140%);
      -webkit-backdrop-filter: blur(20px) saturate(140%);
      border: 1px solid rgba(255, 255, 255, 0.14);
      box-shadow: 0 24px 64px rgba(0, 0, 0, 0.5);
    }

    .login-card__title {
      font-size: 26px;
      font-weight: 700;
      text-align: center;
      margin-bottom: 8px;
    }

    .login-card__title span { color: #f75903; }

    .login-card__subtitle {
      text-align: center;
      color: #b3b3b3;
      font-size: 14px;
      margin-bottom: 32px;
    }

    .login-form {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .login-form__input {
      width: 100%;
      padding: 16px 20px;
      border-radius: 14px;
      border: 1px solid rgba(255, 255, 255, 0.14);
      background: rgba(255, 255, 255, 0.05);
      color: #fff;
      font-size: 16px;
      font-family: inherit;
      outline: none;
      transition: border-color 0.2s, background 0.2s;
    }

    .login-form__input:focus {
      border-color: #f75903;
      background: rgba(255, 255, 255, 0.08);
    }

    .login-form__input::placeholder { color: rgba(255, 255, 255, 0.4); }

    .login-form__btn {
      padding: 16px 24px;
      border-radius: 999px;
      background: #f75903;
      color: #fff;
      font-size: 16px;
      font-weight: 600;
      border: none;
      cursor: pointer;
      box-shadow: 0 8px 24px rgba(247, 89, 3, 0.35);
      transition: background 0.2s, transform 0.2s;
      font-family: inherit;
    }

    .login-form__btn:hover {
      background: #d94d02;
      transform: translateY(-2px);
    }

    .login-form__error {
      padding: 12px 16px;
      border-radius: 12px;
      background: rgba(244, 67, 54, 0.15);
      border: 1px solid rgba(244, 67, 54, 0.4);
      color: #ff8a80;
      font-size: 14px;
      text-align: center;
    }

    /* Скрытое поле для сохранения пароля браузером */
    .visually-hidden {
      position: absolute;
      width: 1px; height: 1px;
      padding: 0; margin: -1px;
      overflow: hidden; clip: rect(0,0,0,0);
      white-space: nowrap; border: 0;
    }
  </style>
</head>
<body>

  <div class="login-card">
    <h1 class="login-card__title"><span>МАГНЕТАР</span> — Панель</h1>
    <p class="login-card__subtitle">Введите пароль для доступа</p>

    <?php if ($loginError): ?>
      <div class="login-form__error"><?= htmlspecialchars($loginError) ?></div>
      <div style="height: 16px;"></div>
    <?php endif; ?>

    <form method="post" class="login-form" autocomplete="on">
      <!-- Скрытое поле логина — нужно, чтобы браузер предлагал сохранить пароль -->
      <input
        type="text"
        name="login"
        value="manager"
        autocomplete="username"
        class="visually-hidden"
        tabindex="-1"
        aria-hidden="true"
      >

      <input
        type="password"
        name="password"
        class="login-form__input"
        placeholder="Пароль"
        autocomplete="current-password"
        required
        autofocus
      >

      <button type="submit" class="login-form__btn">Войти</button>
    </form>
  </div>

</body>
</html>
<?php
exit;
endif;

// ============================================
// ЗАГРУЗКА ДАННЫХ ДЛЯ ПАНЕЛИ
// ============================================

// Заявки
$statusFilter = $_GET['status'] ?? 'all';
$allowedFilters = array_merge(['all'], array_keys($STATUSES));
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

$sql = "SELECT * FROM requests";
$params = [];
if ($statusFilter !== 'all') {
    $sql .= " WHERE status = ?";
    $params[] = $statusFilter;
}
$sql .= " ORDER BY created_at DESC LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Счётчики по статусам
$counts = [];
foreach (array_keys($STATUSES) as $s) $counts[$s] = 0;

$stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM requests GROUP BY status");
while ($row = $stmt->fetch()) {
    if (isset($counts[$row['status']])) {
        $counts[$row['status']] = (int)$row['cnt'];
    }
}
$totalCount = array_sum($counts);

// Способы связи
$methodLabels = [
    'phone'    => 'Телефон',
    'email'    => 'Email',
    'vk'       => 'VK',
    'tg'       => 'Telegram',
    'whatsapp' => 'WhatsApp',
];
$methodCounts = [];
$stmt = $pdo->query("SELECT contact_method, COUNT(*) as cnt FROM requests GROUP BY contact_method");
while ($row = $stmt->fetch()) {
    $methodCounts[$row['contact_method'] ?? 'phone'] = (int)$row['cnt'];
}

// Данные для графиков
$chartStatusLabels = [];
$chartStatusValues = [];
$chartStatusColors = [];
foreach ($STATUSES as $key => $s) {
    $chartStatusLabels[] = $s['label'];
    $chartStatusValues[] = $counts[$key];
    $chartStatusColors[] = $s['color'];
}

$chartMethodLabels = [];
$chartMethodValues = [];
$chartMethodColors = ['#f75903', '#4caf50', '#2196f3', '#9c27b0', '#ff9800'];
$mi = 0;
foreach ($methodCounts as $key => $val) {
    $chartMethodLabels[] = $methodLabels[$key] ?? $key;
    $chartMethodValues[] = $val;
    $mi++;
}

// Хелперы
function statusLabel(string $s, array $STATUSES): string {
    return $STATUSES[$s]['label'] ?? $s;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Панель управления — Магнетар</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <style>
    :root {
      --color-primary: #f75903;
      --color-primary-hover: #d94d02;
      --color-dark: #303030;
      --color-black: #1a1a1a;
      --color-light: #fff;
      --color-gray: #b3b3b3;
      --color-gray-2: #d4d4d4;
      --glass-bg: rgba(255, 255, 255, 0.06);
      --glass-bg-strong: rgba(255, 255, 255, 0.12);
      --glass-border: rgba(255, 255, 255, 0.14);
      --radius-md: 14px;
      --radius-lg: 20px;
      --radius-pill: 999px;
      --font-base: 'PT Sans', -apple-system, BlinkMacSystemFont, sans-serif;
    }

    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: var(--font-base);
      background: var(--color-dark);
      background-image:
        radial-gradient(circle at 20% 10%, rgba(247, 89, 3, 0.08) 0%, transparent 45%),
        radial-gradient(circle at 80% 80%, rgba(247, 89, 3, 0.05) 0%, transparent 45%);
      background-attachment: fixed;
      color: var(--color-light);
      line-height: 1.5;
      min-height: 100vh;
    }

    /* Шапка панели */
    .panel-header {
      background: rgba(26, 26, 26, 0.85);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border-bottom: 1px solid var(--glass-border);
      padding: 16px 0;
      position: sticky;
      top: 0;
      z-index: 100;
    }

    .panel-header__inner {
      max-width: 1600px;
      margin: 0 auto;
      padding: 0 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
    }

    .panel-header__title {
      font-size: 20px;
      font-weight: 700;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .panel-header__title span { color: var(--color-primary); }

    .panel-header__actions {
      display: flex;
      gap: 12px;
      align-items: center;
    }

    .btn-panel {
      padding: 8px 18px;
      border-radius: var(--radius-pill);
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
      transition: all 0.2s;
      border: 1px solid var(--glass-border);
      background: var(--glass-bg);
      color: var(--color-gray-2);
      cursor: pointer;
      font-family: inherit;
    }
    .btn-panel:hover { background: var(--glass-bg-strong); color: #fff; }
    .btn-panel--danger {
      border-color: rgba(244, 67, 54, 0.4);
      color: #ff8a80;
    }
    .btn-panel--danger:hover {
      background: rgba(244, 67, 54, 0.15);
      color: #fff;
    }

    /* Контейнер */
    .panel-container {
      max-width: 1600px;
      margin: 0 auto;
      padding: 32px 24px 80px;
    }

    /* Аккордеон */
    .accordion {
      background: var(--glass-bg);
      border: 1px solid var(--glass-border);
      border-radius: var(--radius-lg);
      margin-bottom: 20px;
      overflow: hidden;
    }

    .accordion__summary {
      padding: 20px 24px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      font-size: 18px;
      font-weight: 700;
      list-style: none;
      user-select: none;
      transition: background 0.2s;
    }
    .accordion__summary::-webkit-details-marker { display: none; }
    .accordion__summary:hover { background: rgba(255, 255, 255, 0.04); }

    .accordion__title {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .accordion__icon {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      background: var(--color-primary);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      flex-shrink: 0;
    }

    .accordion__arrow {
      font-size: 14px;
      color: var(--color-gray);
      transition: transform 0.25s;
    }
    details[open] > .accordion__summary .accordion__arrow {
      transform: rotate(180deg);
    }

    .accordion__body {
      padding: 0 24px 24px;
      border-top: 1px solid var(--glass-border);
    }

    /* Счётчики */
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: 12px;
      margin-bottom: 24px;
      margin-top: 20px;
    }
    .stat-card {
      padding: 16px 20px;
      border-radius: var(--radius-md);
      background: var(--glass-bg);
      border: 1px solid var(--glass-border);
      text-align: center;
    }
    .stat-card__value {
      font-size: 28px;
      font-weight: 700;
      color: var(--color-primary);
      line-height: 1.2;
    }
    .stat-card__label {
      font-size: 11px;
      color: var(--color-gray);
      text-transform: uppercase;
      letter-spacing: 1px;
      margin-top: 4px;
    }

    /* Фильтры */
    .filters {
      display: flex;
      gap: 8px;
      margin: 20px 0;
      flex-wrap: wrap;
      align-items: center;
    }
    .filter-btn {
      padding: 8px 16px;
      border-radius: var(--radius-pill);
      background: var(--glass-bg);
      border: 1px solid var(--glass-border);
      color: var(--color-gray-2);
      text-decoration: none;
      font-size: 13px;
      font-weight: 600;
      transition: all 0.2s;
    }
    .filter-btn:hover { background: var(--glass-bg-strong); }
    .filter-btn.is-active {
      background: var(--color-primary);
      color: #fff;
      border-color: var(--color-primary);
    }
    .filter-btn--export {
      margin-left: auto;
      background: transparent;
      color: var(--color-primary);
      border-color: var(--color-primary);
    }
    .filter-btn--export:hover { background: var(--color-primary); color: #fff; }

    /* Таблица */
    .table-wrap {
      background: var(--glass-bg);
      border: 1px solid var(--glass-border);
      border-radius: var(--radius-md);
      overflow: auto;
      margin-top: 20px;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
      min-width: 1100px;
    }
    thead {
      background: rgba(0, 0, 0, 0.3);
      position: sticky;
      top: 0;
      z-index: 2;
    }
    th {
      padding: 12px 14px;
      text-align: left;
      font-weight: 600;
      color: var(--color-gray);
      text-transform: uppercase;
      font-size: 11px;
      letter-spacing: 1px;
      white-space: nowrap;
    }
    td {
      padding: 12px 14px;
      border-top: 1px solid var(--glass-border);
      vertical-align: top;
    }
    tr:hover { background: rgba(255, 255, 255, 0.03); }

    /* Select статуса */
    .status-select {
      padding: 6px 10px;
      border-radius: var(--radius-pill);
      border: 1px solid var(--glass-border);
      background: var(--glass-bg-strong);
      color: #fff;
      font-size: 12px;
      font-weight: 600;
      font-family: inherit;
      cursor: pointer;
      outline: none;
      transition: all 0.2s;
      min-width: 130px;
    }
    .status-select:focus { border-color: var(--color-primary); }
    .status-select.is-loading { opacity: 0.5; pointer-events: none; }
    .status-select.is-saved {
      box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.5);
    }
    .status-select[data-status="new"]        { background: rgba(247, 89, 3, 0.25);  border-color: rgba(247, 89, 3, 0.5); }
    .status-select[data-status="processing"] { background: rgba(255, 152, 0, 0.25); border-color: rgba(255, 152, 0, 0.5); }
    .status-select[data-status="accepted"]   { background: rgba(76, 175, 80, 0.25); border-color: rgba(76, 175, 80, 0.5); }
    .status-select[data-status="rejected"]   { background: rgba(244, 67, 54, 0.25); border-color: rgba(244, 67, 54, 0.5); }
    .status-select[data-status="spam"]       { background: rgba(102, 102, 102, 0.25); border-color: rgba(102, 102, 102, 0.5); }

    /* Графики */
    .charts {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
      gap: 24px;
      margin-top: 24px;
    }

    .chart-card {
      padding: 24px;
      border-radius: var(--radius-lg);
      background: var(--glass-bg);
      border: 1px solid var(--glass-border);
    }

    .chart-card__title {
      font-size: 16px;
      font-weight: 700;
      margin-bottom: 20px;
      text-align: center;
    }

    .chart-card__canvas-wrap {
      position: relative;
      height: 280px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    /* Пустое состояние */
    .empty {
      padding: 60px 20px;
      text-align: center;
      color: var(--color-gray);
    }

    /* Toast */
    .toast {
      position: fixed;
      top: 24px;
      right: 24px;
      padding: 14px 20px;
      border-radius: var(--radius-md);
      background: rgba(48, 48, 48, 0.95);
      border: 1px solid var(--glass-border);
      color: #fff;
      font-size: 14px;
      font-weight: 600;
      z-index: 1000;
      opacity: 0;
      transform: translateY(-10px);
      transition: all 0.3s;
      pointer-events: none;
    }
    .toast.is-visible { opacity: 1; transform: translateY(0); }
    .toast--success { border-color: rgba(76, 175, 80, 0.5); color: #a5d6a7; }
    .toast--error   { border-color: rgba(244, 67, 54, 0.5); color: #ff8a80; }

    /* Адаптив */
    @media (max-width: 768px) {
      .panel-container { padding: 16px 12px 60px; }
      .panel-header__inner { padding: 0 12px; }
      .stat-card__value { font-size: 22px; }
      .accordion__summary { padding: 16px 16px; font-size: 16px; }
      .accordion__body { padding: 0 16px 16px; }
    }
  </style>
</head>
<body>

<header class="panel-header">
  <div class="panel-header__inner">
    <div class="panel-header__title">
      <span>МАГНЕТАР</span> — Панель управления
    </div>
    <div class="panel-header__actions">
      <a href="/" class="btn-panel" target="_blank">На сайт</a>
      <a href="?logout=1" class="btn-panel btn-panel--danger">Выйти</a>
    </div>
  </div>
</header>

<div class="panel-container">

  <!-- ============================================
       БЛОК 1: ЗАЯВКИ
       ============================================ -->
  <details class="accordion" open>
    <summary class="accordion__summary">
      <div class="accordion__title">
        <span class="accordion__icon">📋</span>
        Заявки с сайта
      </div>
      <span class="accordion__arrow">▼</span>
    </summary>

    <div class="accordion__body">
      <!-- Счётчики -->
      <div class="stats">
        <?php foreach ($STATUSES as $key => $s): ?>
          <div class="stat-card">
            <div class="stat-card__value" style="color: <?= $s['color'] ?>;">
              <?= $counts[$key] ?>
            </div>
            <div class="stat-card__label"><?= $s['label'] ?></div>
          </div>
        <?php endforeach; ?>
        <div class="stat-card">
          <div class="stat-card__value"><?= $totalCount ?></div>
          <div class="stat-card__label">Всего</div>
        </div>
      </div>

      <!-- Фильтры -->
      <div class="filters">
        <a href="?status=all" class="filter-btn <?= $statusFilter === 'all' ? 'is-active' : '' ?>">
          Все
        </a>
        <?php foreach ($STATUSES as $key => $s): ?>
          <a href="?status=<?= $key ?>"
             class="filter-btn <?= $statusFilter === $key ? 'is-active' : '' ?>">
            <?= $s['label'] ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Таблица -->
      <div class="table-wrap">
        <?php if (empty($requests)): ?>
          <div class="empty">Заявок пока нет</div>
        <?php else: ?>
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Дата</th>
                <th>Имя</th>
                <th>Телефон</th>
                <th>Email</th>
                <th>Способ связи</th>
                <th>Комментарий</th>
                <th>Статус</th>
                <th>IP</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($requests as $r): ?>
                <tr>
                  <td>#<?= (int)$r['id'] ?></td>
                  <td style="white-space: nowrap;">
                    <?= date('d.m.Y', strtotime($r['created_at'])) ?><br>
                    <span style="color: var(--color-gray); font-size: 11px;">
                      <?= date('H:i', strtotime($r['created_at'])) ?>
                    </span>
                  </td>
                  <td><strong><?= htmlspecialchars($r['name']) ?></strong></td>
                  <td>
                    <?php if ($r['phone']): ?>
                      <a href="tel:<?= htmlspecialchars($r['phone']) ?>"
                         style="color: var(--color-primary); white-space: nowrap;">
                        <?= htmlspecialchars($r['phone']) ?>
                      </a>
                    <?php else: ?>
                      <span style="color: var(--color-gray);">—</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($r['email']): ?>
                      <a href="mailto:<?= htmlspecialchars($r['email']) ?>"
                         style="color: var(--color-gray-2);">
                        <?= htmlspecialchars($r['email']) ?>
                      </a>
                    <?php else: ?>
                      <span style="color: var(--color-gray);">—</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span style="font-size: 12px;">
                      <?= htmlspecialchars($methodLabels[$r['contact_method'] ?? 'phone'] ?? '—') ?>
                    </span>
                  </td>
                  <td style="max-width: 320px;">
                    <?= nl2br(htmlspecialchars($r['message'] ?? '')) ?>
                  </td>
                  <td>
                    <select class="status-select"
                            data-id="<?= (int)$r['id'] ?>"
                            data-status="<?= htmlspecialchars($r['status']) ?>"
                            onchange="updateStatus(this)">
                      <?php foreach ($STATUSES as $key => $s): ?>
                        <option value="<?= $key ?>" <?= $r['status'] === $key ? 'selected' : '' ?>>
                          <?= $s['label'] ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td style="font-size: 11px; color: var(--color-gray); white-space: nowrap;">
                    <?= htmlspecialchars($r['ip'] ?? '—') ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
  </details>

  <!-- ============================================
       БЛОК 2: СТАТИСТИКА
       ============================================ -->
  <details class="accordion" open>
    <summary class="accordion__summary">
      <div class="accordion__title">
        <span class="accordion__icon">📊</span>
        Статистика
      </div>
      <span class="accordion__arrow">▼</span>
    </summary>

    <div class="accordion__body">
      <div class="charts">
        <!-- График по статусам -->
        <div class="chart-card">
          <div class="chart-card__title">Распределение по статусам</div>
          <div class="chart-card__canvas-wrap">
            <canvas id="statusChart"></canvas>
          </div>
        </div>

        <!-- График по способам связи -->
        <div class="chart-card">
          <div class="chart-card__title">Способы связи</div>
          <div class="chart-card__canvas-wrap">
            <canvas id="methodChart"></canvas>
          </div>
        </div>
      </div>
    </div>
  </details>

  <!-- ============================================
       БЛОК 3: ИНФОРМАЦИЯ
       ============================================ -->
  <details class="accordion">
    <summary class="accordion__summary">
      <div class="accordion__title">
        <span class="accordion__icon">ℹ️</span>
        Информация о системе
      </div>
      <span class="accordion__arrow">▼</span>
    </summary>

    <div class="accordion__body" style="padding-top: 20px;">
      <p style="color: var(--color-gray-2); line-height: 1.8;">
        <strong style="color: #fff;">Панель управления заявками</strong><br>
        URL: <code style="background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px;">/managment</code><br>
        Статусы: Новая → В обработке → Принята / Отклонена / Спам<br>
        Сессия: 24 часа с момента входа<br>
        База: <code style="background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px;">u0678442_magnetar_requests</code>
      </p>
    </div>
  </details>

</div>

<div class="toast" id="toast"></div>

<script>
// ============================================
// СМЕНА СТАТУСА
// ============================================
async function updateStatus(select) {
    const id     = select.dataset.id;
    const status = select.value;

    select.classList.add('is-loading');

    const fd = new FormData();
    fd.append('ajax_action', 'update_status');
    fd.append('id', id);
    fd.append('status', status);

    try {
        const res = await fetch('', { method: 'POST', body: fd });
        const data = await res.json();

        if (!data.success) {
            throw new Error(data.error || 'Ошибка обновления');
        }

        // Обновляем data-атрибут для стиля
        select.dataset.status = status;
        select.classList.remove('is-loading');
        select.classList.add('is-saved');
        setTimeout(() => select.classList.remove('is-saved'), 1000);

        showToast('Статус обновлён', 'success');
        refreshStats();
    } catch (e) {
        select.classList.remove('is-loading');
        showToast('Ошибка: ' + e.message, 'error');
        // Откатываем обратно (по data-атрибуту)
        select.value = select.dataset.status;
    }
}

// ============================================
// ОБНОВЛЕНИЕ ГРАФИКОВ
// ============================================
let statusChart = null;
let methodChart = null;

async function refreshStats() {
    const fd = new FormData();
    fd.append('ajax_action', 'get_stats');

    try {
        const res = await fetch('', { method: 'POST', body: fd });
        const data = await res.json();

        if (!data.success) return;

        // Обновляем график статусов
        if (statusChart && data.counts) {
            const order = ['new', 'processing', 'accepted', 'rejected', 'spam'];
            statusChart.data.datasets[0].data = order.map(k => data.counts[k] || 0);
            statusChart.update();
        }

        // Обновляем график способов связи
        if (methodChart && data.methods) {
            const methodLabels = {
                'phone': 'Телефон',
                'email': 'Email',
                'vk': 'VK',
                'tg': 'Telegram',
                'whatsapp': 'WhatsApp',
            };
            const keys = Object.keys(data.methods);
            methodChart.data.labels = keys.map(k => methodLabels[k] || k);
            methodChart.data.datasets[0].data = keys.map(k => data.methods[k]);
            methodChart.update();
        }
    } catch (e) {
        console.error('Stats refresh failed', e);
    }
}

// ============================================
// ИНИЦИАЛИЗАЦИЯ ГРАФИКОВ
// ============================================
function initCharts() {
    // График статусов
    const statusCtx = document.getElementById('statusChart');
    if (statusCtx) {
        statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chartStatusLabels, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    data: <?= json_encode($chartStatusValues) ?>,
                    backgroundColor: <?= json_encode($chartStatusColors) ?>,
                    borderColor: '#303030',
                    borderWidth: 3,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            color: '#d4d4d4',
                            font: { size: 12, family: "'PT Sans', sans-serif" },
                            padding: 12,
                            boxWidth: 14,
                            boxHeight: 14,
                            usePointStyle: true,
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(26,26,26,0.95)',
                        borderColor: 'rgba(255,255,255,0.14)',
                        borderWidth: 1,
                        titleColor: '#fff',
                        bodyColor: '#d4d4d4',
                        padding: 12,
                    }
                }
            }
        });
    }

    // График способов связи
    const methodCtx = document.getElementById('methodChart');
    if (methodCtx && <?= json_encode(!empty($chartMethodValues)) ?>) {
        methodChart = new Chart(methodCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chartMethodLabels, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    data: <?= json_encode($chartMethodValues) ?>,
                    backgroundColor: <?= json_encode($chartMethodColors) ?>,
                    borderColor: '#303030',
                    borderWidth: 3,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            color: '#d4d4d4',
                            font: { size: 12, family: "'PT Sans', sans-serif" },
                            padding: 12,
                            boxWidth: 14,
                            boxHeight: 14,
                            usePointStyle: true,
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(26,26,26,0.95)',
                        borderColor: 'rgba(255,255,255,0.14)',
                        borderWidth: 1,
                        titleColor: '#fff',
                        bodyColor: '#d4d4d4',
                        padding: 12,
                    }
                }
            }
        });
    }
}

// ============================================
// TOAST
// ============================================
const toastEl = document.getElementById('toast');
let toastTimer = null;

function showToast(text, type = 'success') {
    toastEl.textContent = text;
    toastEl.className = 'toast is-visible toast--' + type;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastEl.classList.remove('is-visible');
    }, 2500);
}

// ============================================
// ИНИЦИАЛИЗАЦИЯ
// ============================================
document.addEventListener('DOMContentLoaded', () => {
    initCharts();
});
</script>

</body>
</html>