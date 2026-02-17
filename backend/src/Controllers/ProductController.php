<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\AuditLogger;
use PDO;

final class ProductController {
  public function list(): array {
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 12);
    if ($perPage <= 0) $perPage = 12;
    if ($perPage > 100) $perPage = 100;
    $categoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
    $categoryIds = [];
    if (isset($_GET['category_ids'])) {
      $raw = $_GET['category_ids'];
      if (is_string($raw)) {
        foreach (explode(',', $raw) as $part) {
          $cid = (int)trim($part);
          if ($cid > 0) {
            $categoryIds[] = $cid;
          }
        }
      }
      $categoryIds = array_values(array_unique($categoryIds));
    }
    $conds = ['p.deleted_at IS NULL', 'p.available_qty > 0'];
    $params = [];
    if ($categoryIds) {
      $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
      $conds[] = 'p.category_id IN (' . $placeholders . ')';
      $params = array_merge($params, $categoryIds);
    } elseif ($categoryId > 0) {
      $conds[] = 'p.category_id = ?';
      $params[] = $categoryId;
    }
    $where = 'WHERE ' . implode(' AND ', $conds);
    $countSql = 'SELECT COUNT(*) FROM products p ' . $where;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0
        ]
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $sql = 'SELECT p.id, p.name, p.price, p.category_id, p.pricing_type, COALESCE(pi.url, CONCAT("/uploads/products/", p.id, "/main.jpg")) AS thumbnail_url
            FROM products p
            LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.sort_order = 0
            ' . $where . ' ORDER BY p.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'price' => (float)$row['price'],
        'category_id' => (int)$row['category_id'],
        'pricing_type' => $row['pricing_type'] ?? 'weight',
        'thumbnailUrl' => (string)$row['thumbnail_url']
      ];
    }
    return [
      'items' => $items,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total
      ]
    ];
  }
  public function get($id): array {
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT p.id, p.name, p.description, p.price, p.pricing_type, COALESCE(pi.url, CONCAT("/uploads/products/", p.id, "/main.jpg")) AS thumbnail_url FROM products p LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.sort_order = 0 WHERE p.id = ?');
    $stmt->execute([ (int)$id ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) { http_response_code(404); return ['error' => 'not_found']; }
    $images = [];
    $imgStmt = $pdo->prepare('SELECT url, alt_text FROM product_images WHERE product_id = ? ORDER BY sort_order');
    $imgStmt->execute([ (int)$id ]);
    while ($img = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
      $images[] = ['url' => $img['url'], 'alt_text' => $img['alt_text']];
    }
    return [
      'id' => (int)$row['id'],
      'name' => $row['name'],
      'description' => $row['description'],
      'price' => (float)$row['price'],
      'pricing_type' => $row['pricing_type'] ?? 'weight',
      'images' => $images,
      'thumbnailUrl' => (string)$row['thumbnail_url']
    ];
  }
  public function adminList(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 20);
    if ($perPage <= 0) $perPage = 20;
    if ($perPage > 200) $perPage = 200;
    $countStmt = $pdo->query('SELECT COUNT(*) FROM products');
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0
        ]
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $stmt = $pdo->prepare('SELECT p.id, p.name, p.price, p.available_qty, p.category_id, p.deleted_at, p.pricing_type, COALESCE(pi.url, CONCAT("/uploads/products/", p.id, "/main.jpg")) AS thumbnail_url FROM products p LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.sort_order = 0 ORDER BY p.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
    $stmt->execute();
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'price' => (float)$row['price'],
        'available_qty' => (int)$row['available_qty'],
        'available_kg' => (int)$row['available_qty'] * 0.25,
        'category_id' => (int)$row['category_id'],
        'deleted_at' => $row['deleted_at'],
        'pricing_type' => $row['pricing_type'] ?? 'weight',
        'thumbnailUrl' => (string)$row['thumbnail_url'],
      ];
    }
    return [
      'items' => $items,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total
      ]
    ];
  }
  private function validateAndProcessImage(array $file, int $productId): ?string {
    if ($file['error'] !== UPLOAD_ERR_OK) { http_response_code(400); return null; }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) { http_response_code(413); return null; }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowed = ['image/jpeg','image/png','image/webp'];
    if (!in_array($mime, $allowed, true)) { http_response_code(415); return null; }
    $dir = $_SERVER['DOCUMENT_ROOT'].'/uploads/products/'.$productId;
    if (!is_dir($dir)) { mkdir($dir, 0755, true); }
    $supportsGd = function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
    if ($supportsGd && (($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg'))
      || ($mime === 'image/png' && function_exists('imagecreatefrompng'))
      || ($mime === 'image/webp' && function_exists('imagecreatefromwebp')))) {
      $img = null;
      if ($mime === 'image/jpeg') { $img = @imagecreatefromjpeg($file['tmp_name']); }
      elseif ($mime === 'image/png') { $img = @imagecreatefrompng($file['tmp_name']); }
      elseif ($mime === 'image/webp') { $img = @imagecreatefromwebp($file['tmp_name']); }
      if (!$img) { http_response_code(415); return null; }
      $w = imagesx($img); $h = imagesy($img);
      if ($w < 100 || $h < 100) { imagedestroy($img); http_response_code(422); return null; }
      $sizes = [ 'main' => 1200, 'main_medium' => 600, 'main_small' => 300 ];
      foreach ($sizes as $name => $max) {
        $scale = min(1.0, $max / max($w, $h));
        $tw = (int)round($w * $scale); $th = (int)round($h * $scale);
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagejpeg($dst, $dir.'/'.$name.'.jpg', 82);
        imagedestroy($dst);
      }
      imagedestroy($img);
      return '/uploads/products/'.$productId.'/main.jpg';
    }
    // Fallback when GD is unavailable: save original as main.jpg if JPEG, else save as original name
    if ($mime === 'image/jpeg') {
      $dest = $dir.'/main.jpg';
      if (!move_uploaded_file($file['tmp_name'], $dest)) { http_response_code(400); return null; }
      return '/uploads/products/'.$productId.'/main.jpg';
    }
    $ext = $mime === 'image/png' ? 'png' : 'webp';
    $name = bin2hex(random_bytes(8)).'.'.$ext;
    $path = $dir.'/'.$name;
    if (!move_uploaded_file($file['tmp_name'], $path)) { http_response_code(400); return null; }
    return '/uploads/products/'.$productId.'/'.$name;
  }

  public function create(): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    $isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
    $input = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
    $name = trim((string)($input['name'] ?? ''));
    $description = (string)($input['description'] ?? '');
    $price = (float)($input['price'] ?? 0);
    $availableKg = (float)($input['available_qty'] ?? 0);
    $pricingType = (string)($input['pricing_type'] ?? 'weight');
    $category = (int)($input['category_id'] ?? 0);
    if ($name === '' || $price < 0 || $availableKg < 0 || $category <= 0) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    if ($pricingType === 'weight') {
      if ($availableKg > 0 && fmod($availableKg * 100, 25) !== 0.0) {
        http_response_code(422);
        return ['error' => 'invalid_weight'];
      }
      $availableUnits = $availableKg > 0 ? (int)round($availableKg / 0.25) : 0;
    } else {
      $availableUnits = (int)round($availableKg);
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('INSERT INTO products (name, description, price, available_qty, stock_status, category_id, pricing_type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
    $stmt->execute([$name, $description, $price, $availableUnits, 'in_stock', $category, $pricingType === 'unit' ? 'unit' : 'weight']);
    $id = (int)$pdo->lastInsertId();
    if ($isMultipart && isset($_FILES['image'])) {
      $thumb = $this->validateAndProcessImage($_FILES['image'], $id);
      if ($thumb) {
        $pdo->prepare('INSERT INTO product_images (product_id, url, alt_text, sort_order) VALUES (?, ?, ?, 0)')
            ->execute([$id, $thumb, '' ]);
      }
    }
    AuditLogger::log($payload['sub'] ?? 'admin', 'create', 'product', $id, $input);
    return ['id' => $id, 'thumbnailUrl' => isset($thumb) && $thumb ? $thumb : '/uploads/products/'.$id.'/main.jpg'];
  }
  public function update($id): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    $isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
    $input = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
    $name = trim((string)($input['name'] ?? ''));
    $description = (string)($input['description'] ?? '');
    $price = isset($input['price']) ? (float)$input['price'] : null;
    $availableKg = isset($input['available_qty']) ? (float)$input['available_qty'] : null;
    $pricingType = isset($input['pricing_type']) ? (string)$input['pricing_type'] : null;
    $category = isset($input['category_id']) ? (int)$input['category_id'] : null;
    $pdo = Database::pdo();
    $fields = [];
    $vals = [];
    if ($name !== '') { $fields[] = 'name = ?'; $vals[] = $name; }
    $fields[] = 'description = ?'; $vals[] = $description;
    if ($price !== null && $price >= 0) { $fields[] = 'price = ?'; $vals[] = $price; }
    if ($availableKg !== null) {
      $currentPricingType = $pricingType;
      if ($currentPricingType === null) {
        $currentPricingType = 'weight';
      }
      if ($currentPricingType === 'weight') {
        if ($availableKg < 0 || fmod($availableKg * 100, 25) !== 0.0) {
          http_response_code(422);
          return ['error' => 'invalid_weight'];
        }
        $availableUnits = (int)round($availableKg / 0.25);
      } else {
        if ($availableKg < 0) {
          http_response_code(422);
          return ['error' => 'invalid_units'];
        }
        $availableUnits = (int)round($availableKg);
      }
      $fields[] = 'available_qty = ?';
      $vals[] = $availableUnits;
    }
    if ($pricingType !== null) {
      $fields[] = 'pricing_type = ?';
      $vals[] = $pricingType === 'unit' ? 'unit' : 'weight';
    }
    if ($category !== null && $category > 0) { $fields[] = 'category_id = ?'; $vals[] = $category; }
    $fields[] = 'updated_at = NOW()';
    $sql = 'UPDATE products SET '.implode(', ', $fields).' WHERE id = ?';
    $vals[] = (int)$id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($vals);
    if ($isMultipart && isset($_FILES['image'])) {
      $thumb = $this->validateAndProcessImage($_FILES['image'], (int)$id);
      if ($thumb) {
        $exists = $pdo->prepare('SELECT id FROM product_images WHERE product_id = ? AND sort_order = 0');
        $exists->execute([(int)$id]);
        $pid = $exists->fetchColumn();
        if ($pid) {
          $pdo->prepare('UPDATE product_images SET url = ?, alt_text = ? WHERE id = ?')
              ->execute([$thumb, '', (int)$pid]);
        } else {
          $pdo->prepare('INSERT INTO product_images (product_id, url, alt_text, sort_order) VALUES (?, ?, ?, 0)')
              ->execute([(int)$id, $thumb, '' ]);
        }
      }
    }
    AuditLogger::log($payload['sub'] ?? 'admin', 'update', 'product', (int)$id, $input);
    return ['updated' => true, 'thumbnailUrl' => isset($thumb) && $thumb ? $thumb : '/uploads/products/'.$id.'/main.jpg'];
  }
  public function delete($id): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    $pdo = Database::pdo();
    $flag = strtolower((string)($_GET['hard'] ?? ''));
    $hard = in_array($flag, ['1','true','yes'], true);
    if ($hard) {
      $dir = $_SERVER['DOCUMENT_ROOT'].'/uploads/products/'.(int)$id;
      $this->deleteDirectory($dir);
      $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
      $stmt->execute([ (int)$id ]);
      AuditLogger::log($payload['sub'] ?? 'admin', 'hard_delete', 'product', (int)$id, ['deleted' => true]);
      return ['deleted' => true, 'mode' => 'hard'];
    }
    $stmt = $pdo->prepare('UPDATE products SET deleted_at = NOW() WHERE id = ?');
    $stmt->execute([ (int)$id ]);
    AuditLogger::log($payload['sub'] ?? 'admin', 'soft_delete', 'product', (int)$id, ['deleted' => true]);
    return ['deleted' => true, 'mode' => 'soft'];
  }
  private function deleteDirectory(string $dir): void {
    if (!is_dir($dir)) return;
    $items = scandir($dir);
    foreach ($items as $item) {
      if ($item === '.' || $item === '..') continue;
      $path = $dir . DIRECTORY_SEPARATOR . $item;
      if (is_dir($path)) $this->deleteDirectory($path);
      else @unlink($path);
    }
    @rmdir($dir);
  }
  public function uploadImage($id): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    if (!isset($_FILES['image'])) { http_response_code(400); return ['error' => 'no_file']; }
    $file = $_FILES['image'];
    if ($file['error'] !== UPLOAD_ERR_OK) { http_response_code(400); return ['error' => 'upload_error']; }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowed = ['image/jpeg','image/png','image/webp'];
    if (!in_array($mime, $allowed, true)) { http_response_code(415); return ['error' => 'invalid_type']; }
    $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
    $dir = $_SERVER['DOCUMENT_ROOT'].'/uploads/products/'.(int)$id;
    if (!is_dir($dir)) { mkdir($dir, 0755, true); }
    $name = bin2hex(random_bytes(8)).'.'.$ext;
    $path = $dir.'/'.$name;
    move_uploaded_file($file['tmp_name'], $path);
    $url = '/uploads/products/'.(int)$id.'/'.$name;
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('INSERT INTO product_images (product_id, url, alt_text, sort_order) VALUES (?, ?, ?, 0)');
    $stmt->execute([ (int)$id, $url, '' ]);
    AuditLogger::log($payload['sub'] ?? 'admin', 'upload_image', 'product', (int)$id, ['url' => $url]);
    return ['url' => $url];
  }
}
