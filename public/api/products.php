<?php
declare(strict_types=1);
header('Content-Type: application/json');
require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$id = (isset($_GET['id']) && is_numeric($_GET['id']) && (int)$_GET['id'] > 0 && (string)(int)$_GET['id'] === trim((string)$_GET['id']))
    ? (int)$_GET['id'] : null;

$raw = file_get_contents('php://input');
$input = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];

function send(int $code, mixed $d): void {
    http_response_code($code);
    echo json_encode($d);
    exit;
}

function check(array $d): array {
    $e = [];
    $name = is_string($d['name'] ?? null) ? trim($d['name']) : '';
    if ($name === '' || mb_strlen($name) > 100) $e['name'] = '1-100 chars';

    $price = $d['price'] ?? null;
    if (is_bool($price) || !is_numeric($price) || (float)$price < 0) $e['price'] = '>=0';

    $stock = $d['stock'] ?? 0;
    if (is_bool($stock) || is_float($stock) || !is_numeric($stock) || (int)$stock != $stock || (int)$stock < 0) {
        $e['stock'] = 'int>=0';
    }

    if ($e) send(422, ['error' => 'validation', 'fields' => $e]);
    return [$name, (float)$price, (int)$stock];
}

try {
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            if (!$id) send(404, ['error' => 'not found']);
            $s = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
            $s->execute([$id]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            $r ? send(200, $r) : send(404, ['error' => 'not found']);
        }
        send(200, $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    }

    if ($method === 'POST') {
        if (!is_array($input)) send(422, ['error' => 'validation', 'fields' => ['body' => 'invalid']]);
        [$name, $price, $stock] = check($input);
        $s = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
        $s->execute([$name, $price, $stock]);
        $newId = (int)$pdo->lastInsertId();
        $f = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
        $f->execute([$newId]);
        send(201, $f->fetch(PDO::FETCH_ASSOC));
    }

    if ($method === 'PUT') {
        if (!$id || !is_array($input)) {
            $id ? send(422, ['error' => 'validation', 'fields' => ['body' => 'invalid']])
                : send(404, ['error' => 'not found']);
        }
        $c = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $c->execute([$id]);
        if (!$c->fetch()) send(404, ['error' => 'not found']);

        [$name, $price, $stock] = check($input);
        $s = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
        $s->execute([$name, $price, $stock, $id]);
        $f = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
        $f->execute([$id]);
        send(200, $f->fetch(PDO::FETCH_ASSOC));
    }

    if ($method === 'DELETE') {
        if (!$id) send(404, ['error' => 'not found']);
        $s = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $s->execute([$id]);
        $s->rowCount() ? send(200, ['deleted' => true]) : send(404, ['error' => 'not found']);
    }

    send(405, ['error' => 'method not allowed']);
} catch (Throwable $e) {
    send(500, ['error' => 'server error']);
}
?>



