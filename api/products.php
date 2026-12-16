<?php
require_once __DIR__ . '/../config.php';
session_start();

header('Content-Type: application/json');
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── GET — liste publique ──────────────────────────
if ($method === 'GET' && $action === 'list') {
    $db  = getDB();
    $cat = isset($_GET['category']) ? (int)$_GET['category'] : 0;

    if ($cat > 0) {
        $stmt = $db->prepare('SELECT p.*, c.name AS category_name, c.icon AS category_icon
            FROM products p LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.active = 1 AND p.category_id = ?
            ORDER BY p.display_order, p.name');
        $stmt->execute([$cat]);
    } else {
        $stmt = $db->query('SELECT p.*, c.name AS category_name, c.icon AS category_icon
            FROM products p LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.active = 1
            ORDER BY c.display_order, p.display_order, p.name');
    }
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── GET — recherche par barcode ───────────────────
if ($method === 'GET' && $action === 'find_barcode') {
    $barcode = trim($_GET['barcode'] ?? '');
    if (!$barcode) { echo json_encode(null); exit; }
    $db = getDB();
    // Exact match first
    $stmt = $db->prepare('SELECT p.*, c.name AS category_name, c.icon AS category_icon
        FROM products p LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.active = 1 AND p.barcode = ? LIMIT 1');
    $stmt->execute([$barcode]);
    $product = $stmt->fetch();
    // Fallback: strip leading zeros from both sides and compare
    if (!$product) {
        $stripped = ltrim($barcode, '0') ?: $barcode;
        $stmt2 = $db->prepare('SELECT p.*, c.name AS category_name, c.icon AS category_icon
            FROM products p LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.active = 1 AND (LTRIM(p.barcode, "0") = ? OR p.barcode = ?) LIMIT 1');
        $stmt2->execute([$stripped, $stripped]);
        $product = $stmt2->fetch();
    }
    echo json_encode($product ?: null);
    exit;
}

// ── GET — catégories ──────────────────────────────
if ($method === 'GET' && $action === 'categories') {
    $db   = getDB();
    $stmt = $db->query('SELECT * FROM categories ORDER BY display_order, name');
    echo json_encode($stmt->fetchAll());
    exit;
}

// ══ Tout ce qui suit nécessite d'être connecté admin ══
if (!isset($_SESSION['admin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Non autorisé']);
    exit;
}
verifyCsrf();

function findDuplicateBarcode(PDO $db, string $barcode, int $excludeId = 0): ?array {
    $barcode = trim($barcode);
    if ($barcode === '') {
        return null;
    }
    $stripped = ltrim($barcode, '0') ?: $barcode;
    $sql = 'SELECT p.id, p.name, p.brand, p.size, p.price, p.barcode, p.active,
                   c.name AS category_name, c.icon AS category_icon
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.barcode <> "" AND p.id <> ?
              AND (p.barcode = ? OR p.barcode = ? OR TRIM(LEADING \'0\' FROM p.barcode) = ?)
            LIMIT 1';
    $stmt = $db->prepare($sql);
    $stmt->execute([$excludeId, $barcode, $stripped, $stripped]);
    $product = $stmt->fetch();
    return $product ?: null;
}

// ── GET — admin duplicate barcode check ───────────
if ($method === 'GET' && $action === 'check_barcode') {
    $db = getDB();
    $barcode = trim($_GET['barcode'] ?? '');
    $excludeId = (int)($_GET['exclude_id'] ?? 0);
    echo json_encode(findDuplicateBarcode($db, $barcode, $excludeId));
    exit;
}

function cleanRayon($v): string {
    return mb_substr(trim((string)$v), 0, 10);
}

// ── POST — ajouter produit ────────────────────────
if ($method === 'POST' && $action === 'add') {
    $data = json_decode(file_get_contents('php://input'), true);
    $db   = getDB();
    $duplicate = findDuplicateBarcode($db, (string)($data['barcode'] ?? ''));
    if ($duplicate) {
        http_response_code(409);
        echo json_encode(['error' => 'Ce code-barres existe déjà.', 'duplicate' => $duplicate]);
        exit;
    }
    $stmt = $db->prepare('INSERT INTO products
        (name, brand, rayon, flavor, size, barcode, category_id, price, image_url, description, sur_commande, image_zoom, nouveau)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $data['name']         ?? '',
        $data['brand']        ?? '',
        cleanRayon($data['rayon'] ?? ''),
        $data['flavor']       ?? '',
        $data['size']         ?? '',
        $data['barcode']      ?? '',
        $data['category_id']  ?? null,
        $data['price']        ?? null,
        $data['image_url']    ?? '',
        $data['description']  ?? '',
        $data['sur_commande'] ?? 0,
        $data['image_zoom']   ?? 1.00,
        !empty($data['nouveau']) ? 1 : 0,
    ]);
    $newId = $db->lastInsertId();
    if (!empty($data['affiche'])) {
        $db->prepare('UPDATE products SET affiche=1 WHERE id=?')->execute([$newId]);
    }
    echo json_encode(['id' => $newId, 'ok' => true]);
    exit;
}

// ── PUT — modifier produit ────────────────────────
if ($method === 'PUT' && $action === 'edit') {
    $data = json_decode(file_get_contents('php://input'), true);
    $db   = getDB();
    $duplicate = findDuplicateBarcode($db, (string)($data['barcode'] ?? ''), (int)($data['id'] ?? 0));
    if ($duplicate) {
        http_response_code(409);
        echo json_encode(['error' => 'Ce code-barres existe déjà.', 'duplicate' => $duplicate]);
        exit;
    }
    $stmt = $db->prepare('UPDATE products
        SET name=?, brand=?, flavor=?, size=?, barcode=?, category_id=?, price=?, image_url=?, active=?, description=?, sur_commande=?, image_zoom=?, nouveau=?
        WHERE id=?');
    $stmt->execute([
        $data['name']         ?? '',
        $data['brand']        ?? '',
        $data['flavor']       ?? '',
        $data['size']         ?? '',
        $data['barcode']      ?? '',
        $data['category_id']  ?? null,
        $data['price']        ?? null,
        $data['image_url']    ?? '',
        $data['active']       ?? 1,
        $data['description']  ?? '',
        $data['sur_commande'] ?? 0,
        $data['image_zoom']   ?? 1.00,
        !empty($data['nouveau']) ? 1 : 0,
        $data['id'],
    ]);
    // « À l'affiche » : seulement s'il est envoyé
    if (array_key_exists('affiche', $data)) {
        $db->prepare('UPDATE products SET affiche=? WHERE id=?')->execute([!empty($data['affiche']) ? 1 : 0, $data['id']]);
    }
    // N° de rayon : seulement s'il est envoyé (un ancien écran ne l'efface pas)
    if (array_key_exists('rayon', $data)) {
        $db->prepare('UPDATE products SET rayon=? WHERE id=?')->execute([cleanRayon($data['rayon']), $data['id']]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── DELETE — supprimer produit ────────────────────
if ($method === 'DELETE' && $action === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $db = getDB();
        $db->prepare('DELETE FROM products WHERE id=?')->execute([$id]);
        echo json_encode(['ok' => true]);
    }
    exit;
}

// ── POST — bulk active/inactive ──────────────────
if ($method === 'POST' && $action === 'bulk_active') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data = json_decode(file_get_contents('php://input'), true);
    $ids  = array_map('intval', $data['ids'] ?? []);
    $val  = (int)($data['active'] ?? 0);
    if ($ids) {
        $db   = getDB();
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET active=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$val], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk « Nouveau » oui/non ───────────────
if ($method === 'POST' && $action === 'bulk_nouveau') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data = json_decode(file_get_contents('php://input'), true);
    $ids  = array_map('intval', $data['ids'] ?? []);
    $val  = !empty($data['nouveau']) ? 1 : 0;
    if ($ids) {
        $db   = getDB();
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET nouveau=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$val], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk « À l'affiche » oui/non ───────────
if ($method === 'POST' && $action === 'bulk_affiche') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data = json_decode(file_get_contents('php://input'), true);
    $ids  = array_map('intval', $data['ids'] ?? []);
    $val  = !empty($data['affiche']) ? 1 : 0;
    if ($ids) {
        $db   = getDB();
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET affiche=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$val], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk marque ─────────────────────────────
if ($method === 'POST' && $action === 'bulk_brand') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data  = json_decode(file_get_contents('php://input'), true);
    $ids   = array_map('intval', $data['ids'] ?? []);
    $brand = mb_substr(trim((string)($data['brand'] ?? '')), 0, 100);
    if ($ids) {
        $db   = getDB();
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET brand=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$brand], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk delete ────────────────────────────
if ($method === 'POST' && $action === 'bulk_delete') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data = json_decode(file_get_contents('php://input'), true);
    $ids  = array_map('intval', $data['ids'] ?? []);
    if ($ids) {
        $db = getDB();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $db->prepare("DELETE FROM products WHERE id IN ($ph)")->execute($ids);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk price change ──────────────────────
if ($method === 'POST' && $action === 'bulk_price') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data  = json_decode(file_get_contents('php://input'), true);
    $ids   = array_map('intval', $data['ids'] ?? []);
    $price = round((float)($data['price'] ?? 0), 2);
    if ($ids && $price >= 0) {
        $db = getDB();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET price=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$price], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — bulk change category ──────────────────
if ($method === 'POST' && $action === 'bulk_category') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data   = json_decode(file_get_contents('php://input'), true);
    $ids    = array_map('intval', $data['ids'] ?? []);
    $catId  = (int)($data['category_id'] ?? 0);
    if ($ids && $catId > 0) {
        $db = getDB();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("UPDATE products SET category_id=? WHERE id IN ($ph)");
        $stmt->execute(array_merge([$catId], $ids));
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── POST — reorder products ───────────────────────
if ($method === 'POST' && $action === 'reorder') {
    if (!isset($_SESSION['admin'])) { http_response_code(403); exit; }
    $data = json_decode(file_get_contents('php://input'), true);
    $ids  = array_map('intval', $data['ids'] ?? []);
    if ($ids) {
        $db   = getDB();
        $stmt = $db->prepare('UPDATE products SET display_order=? WHERE id=?');
        foreach ($ids as $order => $id) {
            $stmt->execute([$order, $id]);
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['error' => 'Action inconnue']);
