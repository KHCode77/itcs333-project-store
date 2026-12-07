<?php
declare(strict_types=1);

/**
 * ITCS333 — m2_catalog handler
 * Contract: contracts/catalog.md
 * Read-only endpoints: GET products, GET product by id, GET categories.
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

/**
 * Map a DB row to the exact product shape from the contract:
 * { id:int, category_id:int, name:string, price:number, stock:int }
 */
function m2_product_row(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'category_id' => (int) $r['category_id'],
        'name'        => (string) $r['name'],
        'price'       => (float) $r['price'],
        'stock'       => (int) $r['stock'],
    ];
}

switch (true) {

    // ==================================================================
    // GET /api/catalog/products  [?category_id=N] [?q=search]
    // 200: { "data": [ product, ... ] }
    // ==================================================================
    case $method === 'GET' && $rest === '/products': {
        $sql  = 'SELECT id, category_id, name, price, stock FROM products WHERE 1=1';
        $args = [];

        // Optional category filter (must be a positive int per contract)
        $catId = param_id($_GET['category_id'] ?? null);
        if ($catId !== null) {
            $sql   .= ' AND category_id = ?';
            $args[] = $catId;
        }

        // Optional name search
        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        if ($q !== '') {
            $sql   .= ' AND name LIKE ?';
            $args[] = '%' . $q . '%';
        }

        $sql .= ' ORDER BY id';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        $rows = array_map('m2_product_row', $stmt->fetchAll());

        send_json(200, ['data' => $rows]);
    }

    // ==================================================================
    // GET /api/catalog/products/{id}
    // 200: { product }   |   404: { "error": "NOT_FOUND" }
    // ==================================================================
    case $method === 'GET' && preg_match('#^/products/([^/]+)$#', $rest, $m): {
        $id = param_id($m[1]);
        if ($id === null) {
            send_error(404, 'NOT_FOUND');
        }

        $stmt = $pdo->prepare(
            'SELECT id, category_id, name, price, stock FROM products WHERE id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            send_error(404, 'NOT_FOUND');
        }

        send_json(200, m2_product_row($row));
    }

    // ==================================================================
    // GET /api/catalog/categories
    // 200: { "data": [ { id:int, name:string }, ... ] }
    // ==================================================================
    case $method === 'GET' && $rest === '/categories': {
        $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY id');

        $data = array_map(
            static fn(array $r): array => [
                'id'   => (int) $r['id'],
                'name' => (string) $r['name'],
            ],
            $stmt->fetchAll()
        );

        send_json(200, ['data' => $data]);
    }

    // ==================================================================
    // Anything else → 404 (writes belong to m5_admin)
    // ==================================================================
    default:
        send_error(404, 'NOT_FOUND');
}