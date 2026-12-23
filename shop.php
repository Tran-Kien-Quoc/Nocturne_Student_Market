<?php // shop.php - Nguyễn Trần Gia Bảo (feature/shop) — Bản nâng cấp đầy đủ nghiệp vụ thương mại
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

const MAX_PRODUCT_PRICE = 500000000;
const ALLOWED_CATEGORIES = ['laptop', 'phu-kien', 'giao-trinh', 'do-dung', 'dien-tu', 'khac'];
const ALLOWED_CONDITIONS = ['new', 'like_new', 'used'];
const ORDER_STATUS_LABELS = [
    'pending' => 'Chờ người bán xác nhận',
    'confirmed' => 'Đã xác nhận / đang hẹn giao',
    'completed' => 'Hoàn tất',
    'cancelled' => 'Đã hủy',
];

/**
 * Trả về phản hồi JSON chuẩn và dừng thực thi.
 */
function json_response(bool $ok, string $msg, array $extra = [], int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode(
        array_merge(['ok' => $ok, 'msg' => $msg], $extra),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/**
 * Format giá tiền VNĐ (giữ riêng price số nguyên để frontend tính toán).
 */
function format_vnd(int $price): string
{
    return number_format($price, 0, ',', '.') . ' đ';
}

/**
 * Lấy thông tin người dùng đang đăng nhập từ session.
 */
function get_current_user_session(): ?array
{
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        $seqCode = trim((string)($_SESSION['user']['seq_code'] ?? $_SESSION['user']['user_code'] ?? ''));
        if ($seqCode !== '') {
            return [
                'seq_code' => $seqCode,
                'role' => (string)($_SESSION['user']['role'] ?? 'student'),
                'display_name' => (string)($_SESSION['user']['display_name'] ?? $seqCode),
            ];
        }
    }

    $seqCode = trim((string)($_SESSION['seq_code'] ?? $_SESSION['user_code'] ?? ''));
    if ($seqCode !== '') {
        return [
            'seq_code' => $seqCode,
            'role' => (string)($_SESSION['role'] ?? 'student'),
            'display_name' => (string)($_SESSION['display_name'] ?? $seqCode),
        ];
    }

    return null;
}

/**
 * Yêu cầu người dùng phải đăng nhập trước khi thực hiện thao tác.
 */
function require_login(): array
{
    $user = get_current_user_session();
    if ($user === null) {
        json_response(false, 'Bạn cần đăng nhập để thực hiện chức năng này.', [], 401);
    }
    return $user;
}

/**
 * Đọc dữ liệu gửi lên từ POST form hoặc JSON body.
 */
function get_request_data(): array
{
    $data = $_POST;
    $contentType = (string)($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = array_merge($data, $decoded);
            }
        }
    }
    return $data;
}

/**
 * Kiểm tra CSRF token bắt buộc cho mọi thao tác POST.
 */
function verify_csrf_required(array $data): void
{
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    $incomingToken = (string)($data['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    if ($sessionToken === '' || $incomingToken === '' || !hash_equals($sessionToken, $incomingToken)) {
        json_response(false, 'Phiên làm việc không hợp lệ hoặc thiếu CSRF token. Vui lòng tải lại trang.', [], 403);
    }
}

/**
 * Xử lý ảnh sản phẩm từ file upload hoặc chuỗi base64 hợp lệ.
 */
function resolve_product_image(array $data): ?string
{
    if (isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['image'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            json_response(false, 'Tải ảnh sản phẩm lên thất bại.', [], 400);
        }

        // Giới hạn dung lượng ảnh tối đa 2MB để phù hợp InfinityFree và cột MySQL
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            json_response(false, 'Ảnh sản phẩm không được vượt quá 2MB.', [], 400);
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedMimes, true)) {
            json_response(false, 'Chỉ chấp nhận ảnh định dạng JPG, PNG, WEBP hoặc GIF.', [], 400);
        }

        $bytes = file_get_contents($tmpPath);
        if ($bytes === false) {
            json_response(false, 'Không thể đọc dữ liệu ảnh.', [], 400);
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    $rawImage = trim((string)($data['image_data'] ?? ''));
    if ($rawImage === '') {
        return null;
    }

    if (preg_match('/^data:image\/(jpeg|png|webp|gif);base64,[A-Za-z0-9+\/=]+$/', $rawImage) === 1) {
        if (strlen($rawImage) > 3 * 1024 * 1024) {
            json_response(false, 'Dữ liệu ảnh quá lớn.', [], 400);
        }
        return $rawImage;
    }

    json_response(false, 'Định dạng dữ liệu ảnh không hợp lệ.', [], 400);
}

/**
 * Tạo mã đơn hàng dễ tra cứu: NSM-YYYYMMDD-XXXXXX
 */
function generate_order_code(): string
{
    return 'NSM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Ghi một thông báo vào bảng notifications.
 */
function create_notification(PDO $pdo, string $userCode, string $type, string $title, string $message, ?int $refId = null): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_code, type, title, message, ref_id)
         VALUES (:user_code, :type, :title, :message, :ref_id)'
    );
    $stmt->execute([
        ':user_code' => $userCode,
        ':type' => $type,
        ':title' => mb_substr($title, 0, 160),
        ':message' => mb_substr($message, 0, 500),
        ':ref_id' => $refId,
    ]);
}

/**
 * Lấy phương thức POST và xác thực đăng nhập + CSRF trong 1 bước.
 */
function require_post_auth_csrf(): array
{
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'POST') {
        json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
    }
    $user = require_login();
    $data = get_request_data();
    verify_csrf_required($data);
    return [$user, $data];
}

try {
    $pdo = get_pdo();
    $action = trim((string)($_GET['action'] ?? $_POST['action'] ?? 'list'));
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    switch ($action) {
        // 1. Lấy danh sách sản phẩm đang bán (hỗ trợ tìm kiếm, lọc danh mục, sắp xếp, giới hạn)
        case 'list':
            $search = trim((string)($_GET['q'] ?? ''));
            $category = trim((string)($_GET['category'] ?? ''));
            $sort = trim((string)($_GET['sort'] ?? 'newest'));
            $limit = (int)($_GET['limit'] ?? 50);
            $limit = max(1, min(100, $limit));

            $where = [
                'COALESCE(u.is_banned, 0) = 0',
                "p.status = 'available'",
            ];
            $params = [];

            if ($search !== '') {
                $where[] = '(p.name LIKE :q OR COALESCE(p.description, "") LIKE :q)';
                $params[':q'] = '%' . $search . '%';
            }
            if ($category !== '' && in_array($category, ALLOWED_CATEGORIES, true)) {
                $where[] = 'p.category = :category';
                $params[':category'] = $category;
            }

            $orderBy = match ($sort) {
                'price_asc' => 'p.price ASC, p.id DESC',
                'price_desc' => 'p.price DESC, p.id DESC',
                default => 'p.created_at DESC, p.id DESC',
            };

            $sql = 'SELECT p.id, p.seller_code, p.name, p.price, p.status, p.category,
                           p.item_condition, p.description, p.created_at,
                           u.display_name AS seller_name, u.role AS seller_role
                    FROM products p
                    LEFT JOIN users u ON u.seq_code = p.seller_code
                    WHERE ' . implode(' AND ', $where) . '
                    ORDER BY ' . $orderBy . '
                    LIMIT ' . $limit;

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $products = $stmt->fetchAll();

            foreach ($products as &$p) {
                $p['price'] = (int)$p['price'];
                $p['price_formatted'] = format_vnd($p['price']);
            }
            unset($p);

            json_response(true, 'Tải danh sách sản phẩm thành công.', [
                'products' => $products,
                'total' => count($products),
            ]);
            break;

        // 1b. Chi tiết đầy đủ 1 sản phẩm
        case 'detail':
            if ($method !== 'GET') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng GET.', [], 405);
            }
            $productId = (int)($_GET['product_id'] ?? $_GET['id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $stmt = $pdo->prepare(
                'SELECT p.id, p.seller_code, p.name, p.price, p.status, p.category,
                        p.item_condition, p.description, p.image_data, p.created_at, p.updated_at,
                        u.display_name AS seller_name, u.role AS seller_role
                 FROM products p
                 LEFT JOIN users u ON u.seq_code = p.seller_code
                 WHERE p.id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $productId]);
            $product = $stmt->fetch();

            if (!$product) {
                json_response(false, 'Không tìm thấy sản phẩm.', [], 404);
            }

            $product['price'] = (int)$product['price'];
            $product['price_formatted'] = format_vnd($product['price']);

            json_response(true, 'Tải chi tiết sản phẩm thành công.', [
                'product' => $product,
            ]);
            break;

        // 1c. Lấy image_data của một sản phẩm theo product_id (giữ tương thích frontend cũ)
        case 'product_image':
            if ($method !== 'GET') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng GET.', [], 405);
            }
            $productId = (int)($_GET['product_id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $stmt = $pdo->prepare('SELECT image_data FROM products WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $productId]);
            $product = $stmt->fetch();

            if (!$product) {
                json_response(false, 'Không tìm thấy sản phẩm.', [], 404);
            }

            json_response(true, 'Tải ảnh sản phẩm thành công.', [
                'image_data' => $product['image_data'],
            ]);
            break;

        // 2. Lấy danh sách sản phẩm do người dùng hiện tại đăng bán (kèm cả đã bán / đang ẩn)
        case 'my_items':
            $user = require_login();
            $stmt = $pdo->prepare(
                'SELECT id, seller_code, name, price, status, category, item_condition,
                        description, image_data, created_at, updated_at
                 FROM products
                 WHERE seller_code = :seller_code
                 ORDER BY created_at DESC, id DESC'
            );
            $stmt->execute([':seller_code' => $user['seq_code']]);
            $products = $stmt->fetchAll();

            foreach ($products as &$p) {
                $p['price'] = (int)$p['price'];
                $p['price_formatted'] = format_vnd($p['price']);
            }
            unset($p);

            json_response(true, 'Tải danh sách mặt hàng của bạn thành công.', [
                'products' => $products,
                'total' => count($products),
            ]);
            break;

        // 3. Đăng bán sản phẩm mới
        case 'create':
            [$user, $data] = require_post_auth_csrf();

            $name = trim((string)($data['name'] ?? ''));
            $priceRaw = $data['price'] ?? null;
            $category = trim((string)($data['category'] ?? 'khac'));
            $condition = trim((string)($data['item_condition'] ?? $data['condition'] ?? 'used'));
            $description = trim((string)($data['description'] ?? ''));

            if (mb_strlen($name) < 3 || mb_strlen($name) > 255) {
                json_response(false, 'Tên mặt hàng phải từ 3 đến 255 ký tự.', [], 400);
            }
            if ($priceRaw === null || !is_numeric($priceRaw) || (float)$priceRaw <= 0 || (float)$priceRaw > MAX_PRODUCT_PRICE) {
                json_response(false, 'Giá bán phải là số lớn hơn 0 và tối đa 500.000.000 đ.', [], 400);
            }
            if (!in_array($category, ALLOWED_CATEGORIES, true)) {
                $category = 'khac';
            }
            if (!in_array($condition, ALLOWED_CONDITIONS, true)) {
                $condition = 'used';
            }
            if (mb_strlen($description) > 2000) {
                json_response(false, 'Mô tả sản phẩm tối đa 2000 ký tự.', [], 400);
            }

            $price = (int)round((float)$priceRaw);
            $imageData = resolve_product_image($data);

            $stmt = $pdo->prepare(
                'INSERT INTO products (seller_code, name, price, status, category, item_condition, description, image_data)
                 VALUES (:seller_code, :name, :price, \'available\', :category, :item_condition, :description, :image_data)'
            );
            $stmt->execute([
                ':seller_code' => $user['seq_code'],
                ':name' => $name,
                ':price' => $price,
                ':category' => $category,
                ':item_condition' => $condition,
                ':description' => $description !== '' ? $description : null,
                ':image_data' => $imageData,
            ]);

            $newId = (int)$pdo->lastInsertId();
            json_response(true, 'Đăng bán mặt hàng lên Shop thành công.', [
                'product_id' => $newId,
                'price_formatted' => format_vnd($price),
            ]);
            break;

        // 3b. Chỉnh sửa / ẩn hiện sản phẩm (chỉ chủ SP hoặc admin, không sửa SP đã bán)
        case 'update':
            [$user, $data] = require_post_auth_csrf();

            $productId = (int)($data['product_id'] ?? $data['id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $checkStmt = $pdo->prepare('SELECT id, seller_code, status FROM products WHERE id = :id LIMIT 1');
            $checkStmt->execute([':id' => $productId]);
            $product = $checkStmt->fetch();

            if (!$product) {
                json_response(false, 'Không tìm thấy sản phẩm.', [], 404);
            }

            $isAdmin = ($user['role'] === 'admin');
            $isOwner = ($product['seller_code'] === $user['seq_code']);
            if (!$isAdmin && !$isOwner) {
                json_response(false, 'Bạn không có quyền chỉnh sửa sản phẩm này.', [], 403);
            }
            if ($product['status'] === 'sold' && !$isAdmin) {
                json_response(false, 'Sản phẩm đã bán nên không thể chỉnh sửa.', [], 400);
            }

            $fields = [];
            $params = [':id' => $productId];

            if (isset($data['name'])) {
                $name = trim((string)$data['name']);
                if (mb_strlen($name) < 3 || mb_strlen($name) > 255) {
                    json_response(false, 'Tên mặt hàng phải từ 3 đến 255 ký tự.', [], 400);
                }
                $fields[] = 'name = :name';
                $params[':name'] = $name;
            }
            if (isset($data['price'])) {
                if (!is_numeric($data['price']) || (float)$data['price'] <= 0 || (float)$data['price'] > MAX_PRODUCT_PRICE) {
                    json_response(false, 'Giá bán phải là số lớn hơn 0 và tối đa 500.000.000 đ.', [], 400);
                }
                $fields[] = 'price = :price';
                $params[':price'] = (int)round((float)$data['price']);
            }
            if (isset($data['description'])) {
                $desc = trim((string)$data['description']);
                if (mb_strlen($desc) > 2000) {
                    json_response(false, 'Mô tả sản phẩm tối đa 2000 ký tự.', [], 400);
                }
                $fields[] = 'description = :description';
                $params[':description'] = $desc !== '' ? $desc : null;
            }
            if (isset($data['category']) && in_array((string)$data['category'], ALLOWED_CATEGORIES, true)) {
                $fields[] = 'category = :category';
                $params[':category'] = (string)$data['category'];
            }
            if (isset($data['item_condition']) && in_array((string)$data['item_condition'], ALLOWED_CONDITIONS, true)) {
                $fields[] = 'item_condition = :item_condition';
                $params[':item_condition'] = (string)$data['item_condition'];
            }
            if (isset($data['status']) && in_array((string)$data['status'], ['available', 'hidden'], true)) {
                $fields[] = 'status = :status';
                $params[':status'] = (string)$data['status'];
            }

            if (count($fields) === 0) {
                json_response(false, 'Không có thông tin nào cần cập nhật.', [], 400);
            }

            $updStmt = $pdo->prepare('UPDATE products SET ' . implode(', ', $fields) . ' WHERE id = :id');
            $updStmt->execute($params);

            json_response(true, 'Cập nhật sản phẩm thành công.');
            break;

        // 4. Gỡ sản phẩm (chỉ chủ SP hoặc admin)
        case 'delete':
            [$user, $data] = require_post_auth_csrf();

            $productId = (int)($data['product_id'] ?? $data['id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $checkStmt = $pdo->prepare('SELECT id, seller_code, status FROM products WHERE id = :id LIMIT 1');
            $checkStmt->execute([':id' => $productId]);
            $product = $checkStmt->fetch();

            if (!$product) {
                json_response(false, 'Không tìm thấy sản phẩm.', [], 404);
            }

            $isAdmin = ($user['role'] === 'admin');
            $isOwner = ($product['seller_code'] === $user['seq_code']);
            if (!$isAdmin && !$isOwner) {
                json_response(false, 'Bạn không có quyền gỡ sản phẩm này.', [], 403);
            }

            $pdo->beginTransaction();
            $delCartStmt = $pdo->prepare('DELETE FROM cart_items WHERE product_id = :product_id');
            $delCartStmt->execute([':product_id' => $productId]);

            if ($product['status'] === 'sold') {
                // Giữ lại bản ghi đã bán để không làm gãy lịch sử đơn hàng
                $hideStmt = $pdo->prepare("UPDATE products SET status = 'hidden' WHERE id = :id");
                $hideStmt->execute([':id' => $productId]);
            } else {
                $delProdStmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
                $delProdStmt->execute([':id' => $productId]);
            }
            $pdo->commit();

            json_response(true, 'Đã gỡ sản phẩm khỏi Shop.');
            break;

        // 5. Xem giỏ hàng cá nhân
        case 'cart':
            $user = require_login();
            $stmt = $pdo->prepare(
                'SELECT c.id AS cart_item_id, c.product_id, c.created_at AS added_at,
                        p.name, p.price, p.status AS product_status, p.image_data,
                        p.seller_code, u.display_name AS seller_name
                 FROM cart_items c
                 INNER JOIN products p ON p.id = c.product_id
                 LEFT JOIN users u ON u.seq_code = p.seller_code
                 WHERE c.user_code = :user_code
                 ORDER BY c.created_at DESC, c.id DESC'
            );
            $stmt->execute([':user_code' => $user['seq_code']]);
            $items = $stmt->fetchAll();

            $totalPrice = 0;
            foreach ($items as &$item) {
                $item['price'] = (int)$item['price'];
                $item['price_formatted'] = format_vnd($item['price']);
                if ($item['product_status'] === 'available') {
                    $totalPrice += $item['price'];
                }
            }
            unset($item);

            json_response(true, 'Tải giỏ hàng thành công.', [
                'items' => $items,
                'count' => count($items),
                'total_price' => $totalPrice,
                'total_price_formatted' => format_vnd($totalPrice),
            ]);
            break;

        // 6. Thêm sản phẩm vào giỏ (chặn tự mua đồ mình, chặn trùng, chặn SP đã bán/ẩn)
        case 'add_to_cart':
            [$user, $data] = require_post_auth_csrf();

            $productId = (int)($data['product_id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $checkStmt = $pdo->prepare('SELECT id, seller_code, status FROM products WHERE id = :id LIMIT 1');
            $checkStmt->execute([':id' => $productId]);
            $product = $checkStmt->fetch();

            if (!$product || $product['status'] !== 'available') {
                json_response(false, 'Sản phẩm không còn mở bán hoặc đã bị gỡ.', [], 404);
            }
            if ($product['seller_code'] === $user['seq_code']) {
                json_response(false, 'Bạn không thể tự thêm sản phẩm của chính mình vào giỏ hàng.', [], 400);
            }

            $dupStmt = $pdo->prepare('SELECT id FROM cart_items WHERE user_code = :user_code AND product_id = :product_id LIMIT 1');
            $dupStmt->execute([
                ':user_code' => $user['seq_code'],
                ':product_id' => $productId,
            ]);
            $existing = $dupStmt->fetch();
            if ($existing) {
                json_response(true, 'Sản phẩm này đã có sẵn trong giỏ hàng của bạn.', [
                    'cart_item_id' => (int)$existing['id'],
                ]);
            }

            $insertStmt = $pdo->prepare(
                'INSERT INTO cart_items (user_code, product_id)
                 VALUES (:user_code, :product_id)'
            );
            $insertStmt->execute([
                ':user_code' => $user['seq_code'],
                ':product_id' => $productId,
            ]);

            json_response(true, 'Đã thêm sản phẩm vào giỏ hàng.', [
                'cart_item_id' => (int)$pdo->lastInsertId(),
            ]);
            break;

        // 7. Loại bỏ 1 dòng khỏi giỏ hàng
        case 'remove_from_cart':
            [$user, $data] = require_post_auth_csrf();

            $cartItemId = (int)($data['cart_item_id'] ?? $data['id'] ?? 0);
            if ($cartItemId <= 0) {
                json_response(false, 'Mã mục giỏ hàng không hợp lệ.', [], 400);
            }

            $stmt = $pdo->prepare(
                'DELETE FROM cart_items
                 WHERE id = :id AND user_code = :user_code'
            );
            $stmt->execute([
                ':id' => $cartItemId,
                ':user_code' => $user['seq_code'],
            ]);

            if ($stmt->rowCount() === 0) {
                json_response(false, 'Không tìm thấy sản phẩm trong giỏ hàng của bạn.', [], 404);
            }

            json_response(true, 'Đã loại bỏ sản phẩm khỏi giỏ hàng.');
            break;

        // 8. Xóa toàn bộ giỏ hàng
        case 'clear_cart':
            [$user, $data] = require_post_auth_csrf();

            $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_code = :user_code');
            $stmt->execute([':user_code' => $user['seq_code']]);

            json_response(true, 'Đã dọn sạch giỏ hàng.');
            break;

        // 9. Đặt mua / Thanh toán (lưu đơn vào orders, chuyển SP thành sold, gửi thông báo cho người bán & người mua)
        case 'checkout':
            [$user, $data] = require_post_auth_csrf();

            $cartItemIds = array_values(array_filter(
                array_map('intval', (array)($data['cart_item_ids'] ?? [])),
                static fn($v) => $v > 0
            ));
            if (count($cartItemIds) === 0) {
                json_response(false, 'Vui lòng chọn ít nhất một mặt hàng để đặt mua.', [], 400);
            }

            $buyerContact = trim((string)($data['buyer_contact'] ?? ''));
            $note = trim((string)($data['note'] ?? ''));
            if (mb_strlen($buyerContact) > 255) {
                json_response(false, 'Thông tin liên hệ tối đa 255 ký tự.', [], 400);
            }
            if (mb_strlen($note) > 500) {
                json_response(false, 'Ghi chú đơn hàng tối đa 500 ký tự.', [], 400);
            }

            $pdo->beginTransaction();

            $ph = implode(',', array_fill(0, count($cartItemIds), '?'));
            $stmt = $pdo->prepare(
                "SELECT DISTINCT p.id, p.name, p.price, p.seller_code, p.status
                 FROM cart_items c
                 INNER JOIN products p ON p.id = c.product_id
                 WHERE c.user_code = ? AND c.id IN ($ph)
                 FOR UPDATE"
            );
            $stmt->execute(array_merge([$user['seq_code']], $cartItemIds));
            $products = $stmt->fetchAll();

            if (count($products) === 0) {
                $pdo->rollBack();
                json_response(false, 'Không tìm thấy mặt hàng hợp lệ trong giỏ của bạn.', [], 400);
            }

            $createdOrders = [];
            $soldProductIds = [];

            $insertOrderStmt = $pdo->prepare(
                'INSERT INTO orders (order_code, product_id, product_name, unit_price, buyer_code, seller_code, status, buyer_contact, note)
                 VALUES (:order_code, :product_id, :product_name, :unit_price, :buyer_code, :seller_code, \'pending\', :buyer_contact, :note)'
            );
            $markSoldStmt = $pdo->prepare("UPDATE products SET status = 'sold' WHERE id = :id");

            foreach ($products as $prod) {
                if ($prod['status'] !== 'available') {
                    $pdo->rollBack();
                    json_response(false, 'Mặt hàng "' . $prod['name'] . '" đã có người mua trước đó.', [], 409);
                }
                if ($prod['seller_code'] === $user['seq_code']) {
                    $pdo->rollBack();
                    json_response(false, 'Bạn không thể tự mua sản phẩm của chính mình.', [], 400);
                }

                $orderCode = generate_order_code();
                $unitPrice = (int)$prod['price'];

                $insertOrderStmt->execute([
                    ':order_code' => $orderCode,
                    ':product_id' => (int)$prod['id'],
                    ':product_name' => (string)$prod['name'],
                    ':unit_price' => $unitPrice,
                    ':buyer_code' => $user['seq_code'],
                    ':seller_code' => (string)$prod['seller_code'],
                    ':buyer_contact' => $buyerContact !== '' ? $buyerContact : null,
                    ':note' => $note !== '' ? $note : null,
                ]);
                $orderId = (int)$pdo->lastInsertId();

                $markSoldStmt->execute([':id' => (int)$prod['id']]);
                $soldProductIds[] = (int)$prod['id'];

                // Gửi thông báo cho người bán (chủ bài đăng)
                $contactText = $buyerContact !== '' ? ' Liên hệ: ' . $buyerContact : '';
                create_notification(
                    $pdo,
                    (string)$prod['seller_code'],
                    'order_new',
                    'Có người đặt mua sản phẩm của bạn!',
                    $user['display_name'] . ' vừa đặt mua "' . $prod['name'] . '" (' . format_vnd($unitPrice) . '). Mã đơn: ' . $orderCode . '.' . $contactText,
                    $orderId
                );

                // Gửi thông báo xác nhận cho người mua
                create_notification(
                    $pdo,
                    $user['seq_code'],
                    'order_placed',
                    'Đặt mua thành công',
                    'Bạn đã đặt mua "' . $prod['name'] . '" (' . format_vnd($unitPrice) . '). Mã đơn: ' . $orderCode . '. Chờ người bán xác nhận.',
                    $orderId
                );

                $createdOrders[] = [
                    'order_id' => $orderId,
                    'order_code' => $orderCode,
                    'product_id' => (int)$prod['id'],
                    'product_name' => (string)$prod['name'],
                    'unit_price' => $unitPrice,
                    'price_formatted' => format_vnd($unitPrice),
                    'status' => 'pending',
                    'status_label' => ORDER_STATUS_LABELS['pending'],
                ];
            }

            // Dọn các sản phẩm vừa bán khỏi tất cả giỏ hàng
            $ph2 = implode(',', array_fill(0, count($soldProductIds), '?'));
            $delCartStmt = $pdo->prepare("DELETE FROM cart_items WHERE product_id IN ($ph2)");
            $delCartStmt->execute($soldProductIds);

            $pdo->commit();

            json_response(true, 'Đặt mua thành công! Người bán đã nhận được thông báo.', [
                'sold_count' => count($createdOrders),
                'orders' => $createdOrders,
            ]);
            break;

        // 10. Lịch sử đơn hàng (người mua & người bán)
        case 'my_orders':
            $user = require_login();
            $role = trim((string)($_GET['role'] ?? 'all'));

            if ($role === 'buyer') {
                $where = 'o.buyer_code = :me';
            } elseif ($role === 'seller') {
                $where = 'o.seller_code = :me';
            } else {
                $where = '(o.buyer_code = :me OR o.seller_code = :me)';
            }

            $stmt = $pdo->prepare(
                "SELECT o.id, o.order_code, o.product_id, o.product_name, o.unit_price,
                        o.buyer_code, o.seller_code, o.status, o.buyer_contact, o.note,
                        o.created_at, o.updated_at,
                        ub.display_name AS buyer_name,
                        us.display_name AS seller_name
                 FROM orders o
                 LEFT JOIN users ub ON ub.seq_code = o.buyer_code
                 LEFT JOIN users us ON us.seq_code = o.seller_code
                 WHERE $where
                 ORDER BY o.created_at DESC, o.id DESC"
            );
            $stmt->execute([':me' => $user['seq_code']]);
            $orders = $stmt->fetchAll();

            foreach ($orders as &$o) {
                $o['unit_price'] = (int)$o['unit_price'];
                $o['price_formatted'] = format_vnd($o['unit_price']);
                $o['status_label'] = ORDER_STATUS_LABELS[$o['status']] ?? $o['status'];
                $o['my_role'] = ($o['seller_code'] === $user['seq_code']) ? 'seller' : 'buyer';
            }
            unset($o);

            json_response(true, 'Tải danh sách đơn hàng thành công.', [
                'orders' => $orders,
                'total' => count($orders),
            ]);
            break;

        // 11. Cập nhật trạng thái đơn hàng (xác nhận / hoàn tất / hủy & tự mở bán lại SP)
        case 'update_order_status':
            [$user, $data] = require_post_auth_csrf();

            $orderId = (int)($data['order_id'] ?? 0);
            $newStatus = trim((string)($data['status'] ?? ''));

            if ($orderId <= 0 || !isset(ORDER_STATUS_LABELS[$newStatus])) {
                json_response(false, 'Mã đơn hoặc trạng thái không hợp lệ.', [], 400);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute([':id' => $orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                $pdo->rollBack();
                json_response(false, 'Không tìm thấy đơn hàng.', [], 404);
            }

            $isAdmin = ($user['role'] === 'admin');
            $isSeller = ($order['seller_code'] === $user['seq_code']);
            $isBuyer = ($order['buyer_code'] === $user['seq_code']);

            if (!$isAdmin && !$isSeller && !$isBuyer) {
                $pdo->rollBack();
                json_response(false, 'Bạn không có quyền thao tác đơn hàng này.', [], 403);
            }

            $cur = (string)$order['status'];
            $allowed = false;

            if ($isAdmin) {
                $allowed = ($cur !== $newStatus);
            } elseif ($isSeller) {
                $allowed = ($cur === 'pending' && in_array($newStatus, ['confirmed', 'cancelled'], true))
                    || ($cur === 'confirmed' && in_array($newStatus, ['completed', 'cancelled'], true));
            } elseif ($isBuyer) {
                $allowed = ($cur === 'pending' && $newStatus === 'cancelled')
                    || ($cur === 'confirmed' && $newStatus === 'completed');
            }

            if (!$allowed) {
                $pdo->rollBack();
                json_response(false, 'Không thể chuyển trạng thái đơn hàng từ "' . (ORDER_STATUS_LABELS[$cur] ?? $cur) . '" sang "' . ORDER_STATUS_LABELS[$newStatus] . '".', [], 400);
            }

            $updStmt = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
            $updStmt->execute([':status' => $newStatus, ':id' => $orderId]);

            // Nếu hủy đơn thì tự động mở bán lại sản phẩm
            if ($newStatus === 'cancelled') {
                $reopenStmt = $pdo->prepare("UPDATE products SET status = 'available' WHERE id = :pid");
                $reopenStmt->execute([':pid' => (int)$order['product_id']]);
            }

            // Báo cho bên còn lại biết cập nhật mới
            $notifyUser = $isSeller ? (string)$order['buyer_code'] : (string)$order['seller_code'];
            create_notification(
                $pdo,
                $notifyUser,
                'order_status',
                'Cập nhật đơn hàng ' . $order['order_code'],
                'Đơn "' . $order['product_name'] . '" đã chuyển sang: ' . ORDER_STATUS_LABELS[$newStatus] . '.',
                $orderId
            );

            $pdo->commit();

            json_response(true, 'Đã cập nhật trạng thái đơn hàng.', [
                'status' => $newStatus,
                'status_label' => ORDER_STATUS_LABELS[$newStatus],
            ]);
            break;

        // 12. Lấy thông báo của người dùng đang đăng nhập
        case 'notifications':
            $user = require_login();
            $limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));

            $stmt = $pdo->prepare(
                'SELECT id, type, title, message, ref_id, is_read, created_at
                 FROM notifications
                 WHERE user_code = :user_code
                 ORDER BY is_read ASC, created_at DESC, id DESC
                 LIMIT ' . $limit
            );
            $stmt->execute([':user_code' => $user['seq_code']]);
            $rows = $stmt->fetchAll();

            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_code = :user_code AND is_read = 0');
            $countStmt->execute([':user_code' => $user['seq_code']]);
            $unreadCount = (int)$countStmt->fetchColumn();

            json_response(true, 'Tải thông báo thành công.', [
                'notifications' => $rows,
                'unread_count' => $unreadCount,
            ]);
            break;

        // 13. Đánh dấu đã đọc 1 thông báo hoặc tất cả
        case 'mark_notification_read':
            [$user, $data] = require_post_auth_csrf();

            $notifId = (int)($data['notification_id'] ?? $data['id'] ?? 0);
            if ($notifId > 0) {
                $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_code = :user_code');
                $stmt->execute([':id' => $notifId, ':user_code' => $user['seq_code']]);
            } else {
                $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_code = :user_code AND is_read = 0');
                $stmt->execute([':user_code' => $user['seq_code']]);
            }

            json_response(true, 'Đã cập nhật trạng thái đọc thông báo.');
            break;

        // 14. Báo cáo sản phẩm nghi vấn / vi phạm / lỗi
        case 'report':
            [$user, $data] = require_post_auth_csrf();

            $targetType = trim((string)($data['target_type'] ?? 'product'));
            if (!in_array($targetType, ['product', 'order', 'forum', 'other'], true)) {
                $targetType = 'product';
            }
            $targetId = (int)($data['target_id'] ?? 0);
            $reason = trim((string)($data['reason'] ?? ''));

            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                json_response(false, 'Nội dung báo cáo phải từ 5 đến 500 ký tự.', [], 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO reports (reporter_code, target_type, target_id, reason, status)
                 VALUES (:reporter_code, :target_type, :target_id, :reason, \'open\')'
            );
            $stmt->execute([
                ':reporter_code' => $user['seq_code'],
                ':target_type' => $targetType,
                ':target_id' => $targetId > 0 ? $targetId : null,
                ':reason' => $reason,
            ]);
            $reportId = (int)$pdo->lastInsertId();

            // Gửi thông báo cho các tài khoản admin
            $adminStmt = $pdo->query("SELECT seq_code FROM users WHERE role = 'admin' LIMIT 10");
            $admins = $adminStmt ? $adminStmt->fetchAll() : [];
            foreach ($admins as $adm) {
                create_notification(
                    $pdo,
                    (string)$adm['seq_code'],
                    'report_new',
                    'Có báo cáo vi phạm mới',
                    $user['display_name'] . ' đã báo cáo (' . $targetType . ($targetId > 0 ? ' #' . $targetId : '') . '): ' . $reason,
                    $reportId
                );
            }

            json_response(true, 'Đã gửi báo cáo. Quản trị viên sẽ kiểm tra sớm nhất.', [
                'report_id' => $reportId,
            ]);
            break;

        default:
            json_response(false, 'Hành động (action) không được hỗ trợ.', [], 400);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(false, 'Đã xảy ra lỗi hệ thống. Vui lòng thử lại sau.', [], 500);
}