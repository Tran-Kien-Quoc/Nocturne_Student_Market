<?php // shop.php - Nguyễn Trần Gia Bảo (feature/shop)
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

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
 * Xử lý ảnh sản phẩm từ file upload hoặc chuỗi base64/URL hợp lệ.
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

    // Chỉ cho phép chuỗi data URI ảnh an toàn
    if (preg_match('/^data:image\/(jpeg|png|webp|gif);base64,[A-Za-z0-9+\/=]+$/', $rawImage) === 1) {
        if (strlen($rawImage) > 3 * 1024 * 1024) {
            json_response(false, 'Dữ liệu ảnh quá lớn.', [], 400);
        }
        return $rawImage;
    }

    json_response(false, 'Định dạng dữ liệu ảnh không hợp lệ.', [], 400);
}

try {
    $pdo = get_pdo();
    $action = trim((string)($_GET['action'] ?? $_POST['action'] ?? 'list'));
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    switch ($action) {
        // 1. Lấy danh sách toàn bộ sản phẩm đang bán trên Shop (không trả image_data)
        case 'list':
            $stmt = $pdo->prepare(
                'SELECT p.id, p.seller_code, p.name, p.price, p.created_at,
                        u.display_name AS seller_name, u.role AS seller_role
                 FROM products p
                 LEFT JOIN users u ON u.seq_code = p.seller_code
                 WHERE COALESCE(u.is_banned, 0) = 0
                 ORDER BY p.created_at DESC, p.id DESC'
            );
            $stmt->execute();
            $products = $stmt->fetchAll();

            json_response(true, 'Tải danh sách sản phẩm thành công.', [
                'products' => $products,
            ]);
            break;

        // 1b. Lấy image_data của một sản phẩm theo product_id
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

        // 2. Lấy danh sách sản phẩm do người dùng hiện tại đăng bán
        case 'my_items':
            $user = require_login();
            $stmt = $pdo->prepare(
                'SELECT id, seller_code, name, price, image_data, created_at
                 FROM products
                 WHERE seller_code = :seller_code
                 ORDER BY created_at DESC, id DESC'
            );
            $stmt->execute([':seller_code' => $user['seq_code']]);
            $products = $stmt->fetchAll();

            json_response(true, 'Tải danh sách mặt hàng của bạn thành công.', [
                'products' => $products,
            ]);
            break;

        // 3. Đăng bán sản phẩm mới lên Shop
        case 'create':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

            $name = trim((string)($data['name'] ?? ''));
            $priceRaw = $data['price'] ?? null;

            if ($name === '' || mb_strlen($name) > 255) {
                json_response(false, 'Tên mặt hàng không được để trống và tối đa 255 ký tự.', [], 400);
            }
            if ($priceRaw === null || !is_numeric($priceRaw) || (float)$priceRaw < 0) {
                json_response(false, 'Giá bán phải là số hợp lệ lớn hơn hoặc bằng 0.', [], 400);
            }

            $price = (int)round((float)$priceRaw);
            $imageData = resolve_product_image($data);

            $stmt = $pdo->prepare(
                'INSERT INTO products (seller_code, name, price, image_data)
                 VALUES (:seller_code, :name, :price, :image_data)'
            );
            $stmt->execute([
                ':seller_code' => $user['seq_code'],
                ':name' => $name,
                ':price' => $price,
                ':image_data' => $imageData,
            ]);

            $newId = (int)$pdo->lastInsertId();
            json_response(true, 'Đăng bán mặt hàng lên Shop thành công.', [
                'product_id' => $newId,
            ]);
            break;

        // 4. Gỡ sản phẩm (chỉ người đăng bán hoặc admin được phép gỡ)
        case 'delete':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

            $productId = (int)($data['product_id'] ?? $data['id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $checkStmt = $pdo->prepare('SELECT id, seller_code FROM products WHERE id = :id LIMIT 1');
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

            $delProdStmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $delProdStmt->execute([':id' => $productId]);
            $pdo->commit();

            json_response(true, 'Đã gỡ sản phẩm khỏi Shop.');
            break;

        // 5. Xem giỏ hàng của người đang đăng nhập
        case 'cart':
            $user = require_login();
            $stmt = $pdo->prepare(
                'SELECT c.id AS cart_item_id, c.product_id, c.created_at AS added_at,
                        p.name, p.price, p.image_data, p.seller_code,
                        u.display_name AS seller_name
                 FROM cart_items c
                 INNER JOIN products p ON p.id = c.product_id
                 LEFT JOIN users u ON u.seq_code = p.seller_code
                 WHERE c.user_code = :user_code
                 ORDER BY c.created_at DESC, c.id DESC'
            );
            $stmt->execute([':user_code' => $user['seq_code']]);
            $items = $stmt->fetchAll();

            $totalPrice = 0;
            foreach ($items as $item) {
                $totalPrice += (int)$item['price'];
            }

            json_response(true, 'Tải giỏ hàng thành công.', [
                'items' => $items,
                'count' => count($items),
                'total_price' => $totalPrice,
            ]);
            break;

        // 6. Thêm sản phẩm vào giỏ hàng
        case 'add_to_cart':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

            $productId = (int)($data['product_id'] ?? 0);
            if ($productId <= 0) {
                json_response(false, 'Mã sản phẩm không hợp lệ.', [], 400);
            }

            $checkStmt = $pdo->prepare('SELECT id FROM products WHERE id = :id LIMIT 1');
            $checkStmt->execute([':id' => $productId]);
            if (!$checkStmt->fetch()) {
                json_response(false, 'Sản phẩm không tồn tại hoặc đã bị gỡ.', [], 404);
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

        // 7. Loại bỏ một dòng khỏi giỏ hàng của người đang đăng nhập
        case 'remove_from_cart':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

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

        // 8. Xóa toàn bộ giỏ hàng của người đang đăng nhập
        case 'clear_cart':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

            $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_code = :user_code');
            $stmt->execute([':user_code' => $user['seq_code']]);

            json_response(true, 'Đã dọn sạch giỏ hàng.');
            break;
                case 'checkout':
            if ($method !== 'POST') {
                json_response(false, 'Phương thức không hợp lệ, vui lòng dùng POST.', [], 405);
            }
            $user = require_login();
            $data = get_request_data();
            verify_csrf_required($data);

            $cartItemIds = array_values(array_filter(
                array_map('intval', (array)($data['cart_item_ids'] ?? [])),
                static fn($v) => $v > 0
            ));
            if (count($cartItemIds) === 0) {
                json_response(false, 'Vui lòng chọn ít nhất một mặt hàng để thanh toán.', [], 400);
            }

            $pdo->beginTransaction();
            $ph = implode(',', array_fill(0, count($cartItemIds), '?'));
            $stmt = $pdo->prepare("SELECT DISTINCT product_id FROM cart_items WHERE user_code = ? AND id IN ($ph)");
            $stmt->execute(array_merge([$user['seq_code']], $cartItemIds));
            $productIds = array_map('intval', array_column($stmt->fetchAll(), 'product_id'));

            if (count($productIds) === 0) {
                $pdo->rollBack();
                json_response(false, 'Không tìm thấy mặt hàng hợp lệ trong giỏ của bạn.', [], 400);
            }

            $ph2 = implode(',', array_fill(0, count($productIds), '?'));
            $delCart = $pdo->prepare("DELETE FROM cart_items WHERE product_id IN ($ph2)");
            $delCart->execute($productIds);

            $delProd = $pdo->prepare("DELETE FROM products WHERE id IN ($ph2)");
            $delProd->execute($productIds);

            $pdo->commit();
            json_response(true, 'Thanh toán thành công. Các mặt hàng đã được bán.', [
                'sold_count' => count($productIds),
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
