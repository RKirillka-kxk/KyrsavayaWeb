<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ident(string $name): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Имя может содержать только латинские буквы, цифры и символ _');
    }
    return '"' . $name . '"';
}

function column_types(): array
{
    return ['INTEGER', 'TEXT', 'CHAR', 'VARCHAR', 'REAL', 'NUMERIC', 'BLOB'];
}

function sql_type(string $type, string $length = ''): string
{
    $type = strtoupper(trim($type));
    if (!in_array($type, column_types(), true)) {
        throw new InvalidArgumentException('Недопустимый тип столбца');
    }
    if ($type === 'CHAR' || $type === 'VARCHAR') {
        $length = trim($length);
        if ($length === '') {
            $length = $type === 'CHAR' ? '1' : '255';
        }
        if (!preg_match('/^[1-9][0-9]{0,4}$/', $length)) {
            throw new InvalidArgumentException('Длина CHAR/VARCHAR — целое число от 1 до 99999');
        }
        return $type . '(' . $length . ')';
    }
    return $type;
}

function type_options(string $selected = 'TEXT'): string
{
    $html = '';
    foreach (column_types() as $t) {
        $sel = strtoupper($selected) === $t ? ' selected' : '';
        $html .= '<option value="' . $t . '"' . $sel . '>' . $t . '</option>';
    }
    return $html;
}

function is_read_sql(string $sql): bool
{
    return (bool) preg_match('/^\s*(SELECT|PRAGMA|EXPLAIN|WITH|SHOW)\b/i', $sql);
}

function list_tables(PDO $pdo): array
{
    return $pdo->query(
        "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
    )->fetchAll(PDO::FETCH_COLUMN);
}

function table_info(PDO $pdo, string $table): array
{
    return $pdo->query('PRAGMA table_info(' . ident($table) . ')')->fetchAll(PDO::FETCH_ASSOC);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function is_int_pk(array $col): bool
{
    return (int) $col['pk'] > 0 && strtoupper((string) $col['type']) === 'INTEGER';
}

session_start();

$error = '';
$ok = (string) ($_GET['ok'] ?? '');
$mode = (string) ($_GET['mode'] ?? '');
$action = (string) ($_POST['action'] ?? '');
$table = (string) ($_GET['table'] ?? $_POST['table'] ?? '');
$sql = trim((string) ($_POST['sql'] ?? 'SELECT * FROM notes LIMIT 100'));
$resultRows = null;
$resultColumns = [];
$affected = null;
$tables = [];
$columns = [];
$rows = [];
$authError = '';

if ($table !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
    $table = '';
}

try {
    if ($action === 'logout') {
        unset($_SESSION['db_user']);
        redirect('db.php?ok=' . urlencode('Вы вышли'));
    }

    if ($action === 'setup_auth') {
        $password = (string) ($_POST['password'] ?? '');
        $repeat = (string) ($_POST['password_repeat'] ?? '');
        if ($password !== $repeat) {
            throw new InvalidArgumentException('Пароль и повтор не совпадают');
        }
        mivlgu_auth_save((string) ($_POST['username'] ?? ''), $password);
        $_SESSION['db_user'] = trim((string) ($_POST['username'] ?? ''));
        redirect('db.php?ok=' . urlencode('Логин и пароль сохранены'));
    }

    if ($action === 'login') {
        $user = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!mivlgu_auth_verify($user, $password)) {
            throw new InvalidArgumentException('Неверный логин или пароль');
        }
        $_SESSION['db_user'] = $user;
        redirect('db.php?ok=' . urlencode('Вход выполнен'));
    }

    if ($action === 'change_auth') {
        if (!mivlgu_logged_in()) {
            throw new InvalidArgumentException('Сначала войдите');
        }
        $current = (string) ($_POST['current_password'] ?? '');
        if (!mivlgu_auth_verify((string) $_SESSION['db_user'], $current)) {
            throw new InvalidArgumentException('Текущий пароль неверный');
        }
        $password = (string) ($_POST['password'] ?? '');
        $repeat = (string) ($_POST['password_repeat'] ?? '');
        if ($password !== $repeat) {
            throw new InvalidArgumentException('Новый пароль и повтор не совпадают');
        }
        $newUser = trim((string) ($_POST['username'] ?? ''));
        mivlgu_auth_save($newUser, $password);
        $_SESSION['db_user'] = $newUser;
        redirect('db.php?ok=' . urlencode('Логин и пароль обновлены'));
    }
} catch (Throwable $e) {
    $authError = $e->getMessage();
}

try {
    $pdo = mivlgu_pdo();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && mivlgu_logged_in() && !in_array($action, ['login', 'setup_auth', 'logout', 'change_auth'], true)) {
        if ($action === 'create_table') {
            $name = trim((string) ($_POST['new_table'] ?? ''));
            $colDefs = [];
            $pkCols = [];
            foreach ((array) ($_POST['cols'] ?? []) as $col) {
                $colName = trim((string) ($col['name'] ?? ''));
                if ($colName === '') {
                    continue;
                }
                $type = sql_type((string) ($col['type'] ?? 'TEXT'), (string) ($col['length'] ?? ''));
                $piece = ident($colName) . ' ' . $type;
                if (!empty($col['pk']) && $type === 'INTEGER') {
                    $piece .= ' PRIMARY KEY AUTOINCREMENT';
                } elseif (!empty($col['pk'])) {
                    $pkCols[] = ident($colName);
                }
                if (!empty($col['notnull']) && empty($col['pk'])) {
                    $piece .= ' NOT NULL';
                }
                $colDefs[] = $piece;
            }
            if ($name === '' || $colDefs === []) {
                throw new InvalidArgumentException('Укажите имя таблицы и хотя бы один столбец');
            }
            if ($pkCols !== []) {
                $colDefs[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
            }
            $pdo->exec('CREATE TABLE ' . ident($name) . ' (' . implode(', ', $colDefs) . ')');
            redirect('db.php?table=' . urlencode($name) . '&ok=' . urlencode('Таблица создана'));
        }

        if ($action === 'drop_table' && $table !== '') {
            $pdo->exec('DROP TABLE ' . ident($table));
            redirect('db.php?ok=' . urlencode('Таблица удалена'));
        }

        if ($action === 'add_column' && $table !== '') {
            $colName = trim((string) ($_POST['col_name'] ?? ''));
            $type = sql_type((string) ($_POST['col_type'] ?? 'TEXT'), (string) ($_POST['col_length'] ?? ''));
            $default = trim((string) ($_POST['col_default'] ?? ''));
            $notNull = !empty($_POST['col_notnull']);
            $sqlAdd = 'ALTER TABLE ' . ident($table) . ' ADD COLUMN ' . ident($colName) . ' ' . $type;
            if ($default !== '') {
                $sqlAdd .= ' DEFAULT ' . $pdo->quote($default);
            } elseif ($notNull) {
                $sqlAdd .= " DEFAULT ''";
            }
            if ($notNull) {
                $sqlAdd .= ' NOT NULL';
            }
            $pdo->exec($sqlAdd);
            redirect('db.php?table=' . urlencode($table) . '&ok=' . urlencode('Столбец добавлен'));
        }

        if ($action === 'drop_column' && $table !== '') {
            $colName = trim((string) ($_POST['col_name'] ?? ''));
            $pdo->exec('ALTER TABLE ' . ident($table) . ' DROP COLUMN ' . ident($colName));
            redirect('db.php?table=' . urlencode($table) . '&ok=' . urlencode('Столбец удалён'));
        }

        if ($action === 'insert_row' && $table !== '') {
            $info = table_info($pdo, $table);
            $names = [];
            $placeholders = [];
            $values = [];
            foreach ($info as $col) {
                $colName = (string) $col['name'];
                $raw = (string) (($_POST['row'][$colName] ?? ''));
                if (is_int_pk($col) && $raw === '') {
                    continue;
                }
                $names[] = ident($colName);
                $placeholders[] = '?';
                $values[] = $raw === '' ? null : $raw;
            }
            if ($names === []) {
                throw new InvalidArgumentException('Нечего вставлять: заполните поля');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO ' . ident($table) . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $placeholders) . ')'
            );
            $stmt->execute($values);
            redirect('db.php?table=' . urlencode($table) . '&ok=' . urlencode('Запись добавлена'));
        }

        if ($action === 'delete_row' && $table !== '') {
            $rowid = (int) ($_POST['rowid'] ?? 0);
            $pdo->prepare('DELETE FROM ' . ident($table) . ' WHERE rowid = ?')->execute([$rowid]);
            redirect('db.php?table=' . urlencode($table) . '&ok=' . urlencode('Запись удалена'));
        }

        if ($action === 'run_sql') {
            if ($sql === '') {
                throw new InvalidArgumentException('Пустой SQL');
            }
            if (is_read_sql($sql)) {
                $stmt = $pdo->query($sql);
                $resultRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $resultColumns = $resultRows !== [] ? array_keys($resultRows[0]) : [];
            } else {
                $affected = $pdo->exec($sql);
                $tables = list_tables($pdo);
                if ($table !== '' && in_array($table, $tables, true)) {
                    redirect('db.php?table=' . urlencode($table) . '&ok=' . urlencode('SQL выполнен'));
                }
                redirect('db.php?ok=' . urlencode('SQL выполнен, затронуто строк: ' . (int) $affected));
            }
        }
    }

    if (mivlgu_logged_in()) {
        $tables = list_tables($pdo);
        if ($table !== '') {
            $columns = table_info($pdo, $table);
            $rows = $pdo->query('SELECT rowid AS "__rowid__", * FROM ' . ident($table) . ' LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
    try {
        if (mivlgu_logged_in()) {
            $tables = isset($pdo) ? list_tables($pdo) : [];
            if ($table !== '' && isset($pdo)) {
                $columns = table_info($pdo, $table);
                $rows = $pdo->query('SELECT rowid AS "__rowid__", * FROM ' . ident($table) . ' LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } catch (Throwable) {
        $tables = $tables ?? [];
    }
}

$colSlots = $_POST['cols'] ?? [
    ['name' => 'id', 'type' => 'INTEGER', 'pk' => '1', 'notnull' => ''],
    ['name' => '', 'type' => 'TEXT', 'pk' => '', 'notnull' => ''],
    ['name' => '', 'type' => 'TEXT', 'pk' => '', 'notnull' => ''],
];
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Клиент БД · МИВлГУ</title>
  <style>
    :root { color: #122033; font-family: "Segoe UI", system-ui, sans-serif; }
    body { margin: 0; background: #eef3f8; }
    a { color: #1f5fa8; text-decoration: none; }
    a:hover { text-decoration: underline; }
    code { background: #e7eef6; padding: 1px 6px; border-radius: 6px; }
    .wrap { max-width: 1180px; margin: 0 auto; padding: 24px 20px 72px; }
    .hero h1 { margin: 6px 0 8px; }
    .muted { color: #4a5b70; }
    .grid { display: grid; grid-template-columns: 230px 1fr; gap: 16px; }
    .card { background: #fff; border: 1px solid #d7e1ec; border-radius: 16px; padding: 16px 18px; margin-bottom: 16px; }
    .access { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 8px 16px; }
    .access div { margin: 0; }
    .access dt { color: #6b7c90; font-size: 0.82rem; }
    .access dd { margin: 2px 0 0; font-weight: 650; }
    nav ul { list-style: none; padding: 0; margin: 0; }
    nav li { margin: 0 0 6px; }
    nav a.active { font-weight: 700; }
    input, select, textarea {
      width: 100%; font: inherit; border: 1px solid #c5d3e2; border-radius: 10px; padding: 8px 10px; box-sizing: border-box;
    }
    textarea { min-height: 90px; font: 14px/1.4 ui-monospace, monospace; }
    button, .btn {
      border: 0; border-radius: 10px; background: #1f5fa8; color: #fff; padding: 8px 14px; font: inherit; cursor: pointer;
      display: inline-block;
    }
    .danger { background: #9a3b3b; }
    .ghost { background: #e7eef6; color: #122033; }
    .row { display: flex; gap: 8px; align-items: end; flex-wrap: wrap; margin-bottom: 8px; }
    .row > * { flex: 1; min-width: 120px; }
    .row > .len { flex: 0 0 88px; min-width: 88px; }
    .row label { display: block; font-size: 0.82rem; color: #6b7c90; margin-bottom: 4px; }
    .check { flex: 0 0 auto; min-width: 0; padding-bottom: 8px; }
    .check label { color: #122033; font-size: 0.9rem; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border-bottom: 1px solid #edf2f7; text-align: left; padding: 8px 6px; vertical-align: top; font-size: 14px; }
    .error { color: #9a3b3b; }
    .ok { color: #1f6b43; }
    .flash { margin: 0 0 16px; }
    .insert-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; margin-bottom: 12px; }
    h2 { margin-top: 0; }
    h3 { margin: 0 0 12px; font-size: 1.05rem; }
    .toolbar { display: flex; gap: 8px; flex-wrap: wrap; margin: 10px 0 0; }
    .auth-card { max-width: 440px; }
    .field { margin: 0 0 12px; }
    .field label { display: block; font-size: 0.82rem; color: #6b7c90; margin-bottom: 4px; }
    @media (max-width: 800px) { .grid { grid-template-columns: 1fr; } }
  </style>
</head>
<body>
  <div class="wrap">
    <header class="hero">
      <p class="muted">Учебный клиент базы данных</p>
      <h1>База данных</h1>
      <p class="muted"><a href="/">PHP</a> · <a href="http://localhost:5173">React</a></p>
    </header>

    <?php if ($ok !== ''): ?><p class="ok flash"><?= h($ok) ?></p><?php endif; ?>
    <?php if ($authError !== ''): ?><p class="error flash">Ошибка: <?= h($authError) ?></p><?php endif; ?>

    <?php if (!mivlgu_auth_configured()): ?>
    <section class="card auth-card">
      <h2>Задать логин и пароль</h2>
      <p class="muted">SQLite сам пароль не проверяет. Эти данные нужны, чтобы войти в клиент базы (как в phpMyAdmin).</p>
      <form method="post">
        <input type="hidden" name="action" value="setup_auth">
        <div class="field">
          <label for="username">Логин</label>
          <input id="username" name="username" required autocomplete="username" value="<?= h((string) ($_POST['username'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="password">Пароль</label>
          <input id="password" name="password" type="password" required autocomplete="new-password">
        </div>
        <div class="field">
          <label for="password_repeat">Повтор пароля</label>
          <input id="password_repeat" name="password_repeat" type="password" required autocomplete="new-password">
        </div>
        <button type="submit">Сохранить и войти</button>
      </form>
    </section>
    <?php elseif (!mivlgu_logged_in()): ?>
    <section class="card auth-card">
      <h2>Вход</h2>
      <p class="muted">Логин задаётся в этом клиенте или в <code>backend/config.php</code>.</p>
      <form method="post">
        <input type="hidden" name="action" value="login">
        <div class="field">
          <label for="username">Логин</label>
          <input id="username" name="username" required autocomplete="username" value="<?= h((string) ($_POST['username'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="password">Пароль</label>
          <input id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <button type="submit">Войти</button>
      </form>
    </section>
    <?php else: ?>
    <?php if ($error !== ''): ?><p class="error flash">Ошибка: <?= h($error) ?></p><?php endif; ?>

    <section class="card">
      <h2>Доступы</h2>
      <dl class="access">
        <div><dt>Тип</dt><dd><?= h(DB_DRIVER) ?></dd></div>
        <div><dt>Файл</dt><dd><code>backend/data/app.db</code></dd></div>
        <div><dt>Логин</dt><dd><?= h((string) $_SESSION['db_user']) ?></dd></div>
        <div><dt>Пароль</dt><dd>задан</dd></div>
      </dl>
      <div class="toolbar">
        <button type="button" class="ghost" id="toggle-auth" aria-expanded="false">Сменить логин и пароль</button>
        <form method="post">
          <input type="hidden" name="action" value="logout">
          <button class="ghost" type="submit">Выйти</button>
        </form>
      </div>
      <div id="auth-form" hidden>
        <h3 style="margin-top:18px">Сменить логин и пароль</h3>
        <form method="post">
          <input type="hidden" name="action" value="change_auth">
          <div class="row">
            <div>
              <label>Текущий пароль</label>
              <input name="current_password" type="password" required autocomplete="current-password">
            </div>
            <div>
              <label>Новый логин</label>
              <input name="username" required value="<?= h((string) $_SESSION['db_user']) ?>" autocomplete="username">
            </div>
            <div>
              <label>Новый пароль</label>
              <input name="password" type="password" required autocomplete="new-password">
            </div>
            <div>
              <label>Повтор пароля</label>
              <input name="password_repeat" type="password" required autocomplete="new-password">
            </div>
          </div>
          <button type="submit">Сохранить доступы</button>
        </form>
      </div>
    </section>

    <div class="grid">
      <aside>
        <section class="card">
          <h2>Таблицы</h2>
          <nav>
            <ul>
              <?php foreach ($tables as $name): ?>
                <li>
                  <a class="<?= $name === $table ? 'active' : '' ?>" href="?table=<?= h($name) ?>"><?= h($name) ?></a>
                </li>
              <?php endforeach; ?>
              <?php if (!$tables): ?>
                <li class="muted">Таблиц пока нет</li>
              <?php endif; ?>
            </ul>
          </nav>
          <div class="toolbar">
            <a class="btn" href="?mode=create">Новая таблица</a>
          </div>
        </section>
      </aside>

      <div>
        <?php if ($mode === 'create' || $table === ''): ?>
        <section class="card">
          <h2>Создать таблицу</h2>
          <form method="post" id="create-form">
            <input type="hidden" name="action" value="create_table">
            <p>
              <label class="muted" for="new_table">Имя таблицы</label>
              <input id="new_table" name="new_table" required placeholder="students" value="<?= h((string) ($_POST['new_table'] ?? '')) ?>">
            </p>
            <h3>Столбцы</h3>
            <p class="muted">Типы CHAR и VARCHAR — с длиной (если пусто: CHAR(1), VARCHAR(255)).</p>
            <div id="col-slots">
              <?php foreach (array_values($colSlots) as $i => $col): ?>
                <div class="row">
                  <div>
                    <label>Имя</label>
                    <input name="cols[<?= $i ?>][name]" value="<?= h((string) ($col['name'] ?? '')) ?>">
                  </div>
                  <div>
                    <label>Тип</label>
                    <select name="cols[<?= $i ?>][type]">
                      <?= type_options((string) ($col['type'] ?? 'TEXT')) ?>
                    </select>
                  </div>
                  <div class="len">
                    <label>Длина</label>
                    <input name="cols[<?= $i ?>][length]" inputmode="numeric" placeholder="255" value="<?= h((string) ($col['length'] ?? '')) ?>">
                  </div>
                  <div class="check">
                    <label><input type="checkbox" name="cols[<?= $i ?>][pk]" value="1" <?= !empty($col['pk']) ? 'checked' : '' ?>> PRIMARY KEY</label>
                  </div>
                  <div class="check">
                    <label><input type="checkbox" name="cols[<?= $i ?>][notnull]" value="1" <?= !empty($col['notnull']) ? 'checked' : '' ?>> NOT NULL</label>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <p class="toolbar">
              <button type="button" class="ghost" id="add-col">Ещё столбец</button>
              <button type="submit">Создать таблицу</button>
            </p>
          </form>
        </section>
        <?php endif; ?>

        <?php if ($table !== ''): ?>
        <section class="card">
          <h2>Таблица <code><?= h($table) ?></code></h2>
          <form method="post" onsubmit="return confirm('Удалить таблицу <?= h($table) ?> целиком?')">
            <input type="hidden" name="action" value="drop_table">
            <input type="hidden" name="table" value="<?= h($table) ?>">
            <button class="danger" type="submit">Удалить таблицу</button>
          </form>
        </section>

        <section class="card">
          <h3>Столбцы</h3>
          <table>
            <thead>
              <tr><th>Имя</th><th>Тип</th><th>NULL</th><th>PK</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($columns as $col): ?>
                <tr>
                  <td><?= h((string) $col['name']) ?></td>
                  <td><?= h((string) $col['type']) ?></td>
                  <td><?= ((int) $col['notnull'] === 1) ? 'нет' : 'да' ?></td>
                  <td><?= ((int) $col['pk'] > 0) ? 'да' : '' ?></td>
                  <td>
                    <form method="post" onsubmit="return confirm('Удалить столбец <?= h((string) $col['name']) ?>?')">
                      <input type="hidden" name="action" value="drop_column">
                      <input type="hidden" name="table" value="<?= h($table) ?>">
                      <input type="hidden" name="col_name" value="<?= h((string) $col['name']) ?>">
                      <button class="danger" type="submit">Удалить</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <h3 style="margin-top:18px">Добавить столбец</h3>
          <form method="post">
            <input type="hidden" name="action" value="add_column">
            <input type="hidden" name="table" value="<?= h($table) ?>">
            <div class="row">
              <div>
                <label>Имя</label>
                <input name="col_name" required placeholder="email">
              </div>
              <div>
                <label>Тип</label>
                <select name="col_type">
                  <?= type_options('TEXT') ?>
                </select>
              </div>
              <div class="len">
                <label>Длина</label>
                <input name="col_length" inputmode="numeric" placeholder="255">
              </div>
              <div>
                <label>DEFAULT</label>
                <input name="col_default" placeholder="необязательно">
              </div>
              <div class="check">
                <label><input type="checkbox" name="col_notnull" value="1"> NOT NULL</label>
              </div>
            </div>
            <button type="submit">Добавить столбец</button>
          </form>
        </section>

        <section class="card">
          <h3>Добавить запись</h3>
          <form method="post">
            <input type="hidden" name="action" value="insert_row">
            <input type="hidden" name="table" value="<?= h($table) ?>">
            <div class="insert-grid">
              <?php foreach ($columns as $col): ?>
                <div>
                  <label><?= h((string) $col['name']) ?> <span class="muted"><?= h((string) $col['type']) ?></span></label>
                  <input name="row[<?= h((string) $col['name']) ?>]" placeholder="<?= is_int_pk($col) ? 'авто, можно пусто' : '' ?>">
                </div>
              <?php endforeach; ?>
            </div>
            <button type="submit">Добавить запись</button>
          </form>
        </section>

        <section class="card">
          <h3>Записи</h3>
          <?php if ($rows === []): ?>
            <p class="muted">В таблице нет строк.</p>
          <?php else: ?>
            <div style="overflow:auto">
              <table>
                <thead>
                  <tr>
                    <?php foreach (array_keys($rows[0]) as $column): ?>
                      <?php if ($column === '__rowid__') continue; ?>
                      <th><?= h($column) ?></th>
                    <?php endforeach; ?>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rows as $row): ?>
                    <tr>
                      <?php foreach ($row as $column => $value): ?>
                        <?php if ($column === '__rowid__') continue; ?>
                        <td><?= h((string) ($value ?? '')) ?></td>
                      <?php endforeach; ?>
                      <td>
                        <form method="post" onsubmit="return confirm('Удалить эту запись?')">
                          <input type="hidden" name="action" value="delete_row">
                          <input type="hidden" name="table" value="<?= h($table) ?>">
                          <input type="hidden" name="rowid" value="<?= h((string) $row['__rowid__']) ?>">
                          <button class="danger" type="submit">Удалить</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="card">
          <h3>SQL</h3>
          <form method="post">
            <input type="hidden" name="action" value="run_sql">
            <?php if ($table !== ''): ?>
              <input type="hidden" name="table" value="<?= h($table) ?>">
            <?php endif; ?>
            <textarea name="sql"><?= h($sql) ?></textarea>
            <p><button type="submit">Выполнить</button></p>
          </form>
          <?php if (is_array($resultRows)): ?>
            <p class="muted">Строк: <?= count($resultRows) ?></p>
            <div style="overflow:auto">
              <table>
                <thead>
                  <tr>
                    <?php foreach ($resultColumns as $column): ?>
                      <th><?= h($column) ?></th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($resultRows === []): ?>
                    <tr><td class="muted">Пусто</td></tr>
                  <?php endif; ?>
                  <?php foreach ($resultRows as $row): ?>
                    <tr>
                      <?php foreach ($resultColumns as $column): ?>
                        <td><?= h((string) ($row[$column] ?? '')) ?></td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <script>
    (function () {
      var toggle = document.getElementById("toggle-auth");
      var form = document.getElementById("auth-form");
      if (toggle && form) {
        var open = <?= $action === 'change_auth' && $authError !== '' ? 'true' : 'false' ?>;
        function setOpen(next) {
          form.hidden = !next;
          toggle.setAttribute("aria-expanded", next ? "true" : "false");
          toggle.textContent = next ? "Скрыть форму" : "Сменить логин и пароль";
        }
        setOpen(open);
        toggle.addEventListener("click", function () {
          setOpen(form.hidden);
        });
      }

      var slots = document.getElementById("col-slots");
      var button = document.getElementById("add-col");
      if (!slots || !button) return;
      button.addEventListener("click", function () {
        var i = slots.children.length;
        var row = document.createElement("div");
        row.className = "row";
        row.innerHTML =
          '<div><label>Имя</label><input name="cols[' + i + '][name]"></div>' +
          '<div><label>Тип</label><select name="cols[' + i + '][type]"><?= type_options('TEXT') ?></select></div>' +
          '<div class="len"><label>Длина</label><input name="cols[' + i + '][length]" inputmode="numeric" placeholder="255"></div>' +
          '<div class="check"><label><input type="checkbox" name="cols[' + i + '][pk]" value="1"> PRIMARY KEY</label></div>' +
          '<div class="check"><label><input type="checkbox" name="cols[' + i + '][notnull]" value="1"> NOT NULL</label></div>';
        slots.appendChild(row);
      });
    })();
  </script>
</body>
</html>
