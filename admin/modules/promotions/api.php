<?php
// admin/modules/promotions/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_logged_in'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'promotions_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// =====================================================
// ACTION: FETCH
// =====================================================
if ($action === 'fetch') {
    try {
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 10;
        $offset = ($page - 1) * $limit;

        $search = $_GET['search'] ?? '';
        $status = $_GET['status'] ?? '';

        $where  = "WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $where .= " AND (title LIKE :s OR subtitle LIKE :s2)";
            $params[':s']  = "%$search%";
            $params[':s2'] = "%$search%";
        }
        if (!empty($status)) {
            $where .= " AND status = :status";
            $params[':status'] = $status;
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM promotions $where");
        $stmt->execute($params);
        $total_items = (int)$stmt->fetchColumn();
        $total_pages = (int)ceil($total_items / $limit);

        $sql = "SELECT id, title, subtitle, cover_image, link_url,
                       status, start_date, end_date, sort_order, created_at
                FROM promotions
                $where
                ORDER BY sort_order ASC, created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  (int)$limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $now = date('Y-m-d H:i:s');
        foreach ($rows as &$r) {
            $r['cover_thumb'] = !empty($r['cover_image'])
                ? '../../../' . $r['cover_image']
                : null;

            // คำนวณสถานะวันที่
            if ($r['status'] === 'active' && !empty($r['end_date']) && $r['end_date'] < $now) {
                $r['date_status'] = 'expired';
            } elseif ($r['status'] === 'active' && !empty($r['start_date']) && $r['start_date'] > $now) {
                $r['date_status'] = 'scheduled';
            } elseif ($r['status'] === 'active') {
                $r['date_status'] = 'live';
            } else {
                $r['date_status'] = 'inactive';
            }

            $r['start_fmt'] = !empty($r['start_date']) ? date('d/m/Y', strtotime($r['start_date'])) : '—';
            $r['end_fmt']   = !empty($r['end_date'])   ? date('d/m/Y', strtotime($r['end_date']))   : '—';
        }

        echo json_encode([
            'success'    => true,
            'data'       => $rows,
            'pagination' => [
                'current_page' => $page,
                'total_pages'  => $total_pages,
                'total_items'  => $total_items
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: SAVE
// =====================================================
if ($action === 'save') {
    try {
        $pdo->beginTransaction();

        $id          = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $title       = trim($_POST['title'] ?? '');
        $subtitle    = trim($_POST['subtitle'] ?? '');
        $link_url    = trim($_POST['link_url'] ?? '#');
        $status      = $_POST['status'] ?? 'inactive';
        $start_date  = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
        $end_date    = !empty($_POST['end_date'])   ? $_POST['end_date']   : null;
        $sort_order  = (int)($_POST['sort_order'] ?? 0);
        $cover_image = trim($_POST['cover_image'] ?? '');

        if (empty($title)) {
            echo json_encode(['success' => false, 'message' => 'กรุณากรอกชื่อโปรโมชั่น']);
            exit;
        }

        if ($id) {
            $pdo->prepare("UPDATE promotions SET
                title=?, subtitle=?, cover_image=?, link_url=?,
                status=?, start_date=?, end_date=?, sort_order=?
                WHERE id=?")
                ->execute([
                    $title, $subtitle, $cover_image, $link_url,
                    $status, $start_date, $end_date, $sort_order,
                    $id
                ]);
        } else {
            $pdo->prepare("INSERT INTO promotions
                (title, subtitle, cover_image, link_url, status, start_date, end_date, sort_order, created_at)
                VALUES (?,?,?,?,?,?,?,?,NOW())")
                ->execute([
                    $title, $subtitle, $cover_image, $link_url,
                    $status, $start_date, $end_date, $sort_order
                ]);
            $id = $pdo->lastInsertId();
        }

        // ---- Images Gallery ----
        $upload_dir = '../../../assets/uploads/promotions/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $existing   = isset($_POST['existing_images_data'])
            ? json_decode($_POST['existing_images_data'], true)
            : [];
        $kept_paths = array_column($existing, 'path');

        // ลบรูปที่ถูกเอาออก
        $stmt_old = $pdo->prepare("SELECT image_path FROM promotion_images WHERE promo_id = ?");
        $stmt_old->execute([$id]);
        $db_images = $stmt_old->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_diff($db_images, $kept_paths) as $del) {
            $real = '../../../' . $del;
            if (file_exists($real)) unlink($real);
        }
        $pdo->prepare("DELETE FROM promotion_images WHERE promo_id = ?")->execute([$id]);

        $sort   = 0;
        $stmt_img = $pdo->prepare(
            "INSERT INTO promotion_images (promo_id, image_path, alt_text, is_cover, sort_order) VALUES (?,?,?,?,?)"
        );

        foreach ($existing as $img) {
            $is_cover = ($img['path'] === $cover_image) ? 1 : 0;
            $stmt_img->execute([$id, $img['path'], $img['alt'] ?? '', $is_cover, $sort++]);
        }

        if (!empty($_FILES['new_images']['name'][0])) {
            $new_alts = $_POST['new_images_alt'] ?? [];
            for ($i = 0; $i < count($_FILES['new_images']['name']); $i++) {
                if ($_FILES['new_images']['error'][$i] !== 0) continue;
                $ext  = strtolower(pathinfo($_FILES['new_images']['name'][$i], PATHINFO_EXTENSION));
                $name = 'promo_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['new_images']['tmp_name'][$i], $upload_dir . $name)) {
                    $path     = 'assets/uploads/promotions/' . $name;
                    $is_cover = ($path === $cover_image) ? 1 : 0;
                    $stmt_img->execute([$id, $path, $new_alts[$i] ?? '', $is_cover, $sort++]);
                }
            }
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'id' => $id]);

    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: GENERATE COVER WITH OPENAI DALL-E 3
// =====================================================
if ($action === 'gen_cover_ai') {
    try {
        $prompt = trim($_POST['prompt'] ?? '');
        if (empty($prompt)) {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุ Prompt']);
            exit;
        }
        
        // ดึง OpenAI API Key จาก settings
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'openai_api_key'");
        $stmt->execute();
        $apiKey = $stmt->fetchColumn();
        
        if (empty($apiKey)) {
            echo json_encode(['success' => false, 'message' => 'ไม่พบ OpenAI API Key กรุณาตั้งค่าที่เมนู Settings']);
            exit;
        }
        
        // OpenAI DALL-E 3 Endpoint
        $endpoint = "https://api.openai.com/v1/images/generations";
        
        $postData = [
            'model' => 'dall-e-3',
            'prompt' => $prompt,
            'n' => 1,
            'size' => '1792x1024', // 16:9 landscape
            'quality' => 'standard',
            'response_format' => 'b64_json'
        ];
        
        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            echo json_encode(['success' => false, 'message' => 'Connection Error: ' . $curlError]);
            exit;
        }
        
        $result = json_decode($response, true);
        
        if (isset($result['error'])) {
            echo json_encode(['success' => false, 'message' => 'OpenAI Error: ' . ($result['error']['message'] ?? 'Unknown')]);
            exit;
        }
        
        if (!isset($result['data'][0]['b64_json'])) {
            echo json_encode(['success' => false, 'message' => 'AI ไม่ส่งรูปกลับมา']);
            exit;
        }
        
        // Decode & Save
        $imageData = base64_decode($result['data'][0]['b64_json']);
        $fileName = 'ai_openai_' . time() . '_' . uniqid() . '.png';
        $uploadDir = '../../../assets/uploads/promotions/';
        $relativePath = 'assets/uploads/promotions/' . $fileName;
        
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        file_put_contents($uploadDir . $fileName, $imageData);
        
        echo json_encode([
            'success' => true,
            'filename' => $fileName,
            'image_path' => $relativePath,
            'image_url' => '../../../' . $relativePath
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: GENERATE COVER WITH POLLINATIONS (FREE)
// =====================================================
if ($action === 'gen_cover_pollinations') {
    try {
        $prompt = trim($_POST['prompt'] ?? '');
        if (empty($prompt)) {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุ Prompt']);
            exit;
        }
        
        // Pollinations API - Free, No Key Required
        $encodedPrompt = urlencode($prompt);
        $imageUrl = "https://image.pollinations.ai/prompt/{$encodedPrompt}?width=1792&height=1024&nologo=true&enhance=true";

        // ดาวน์โหลดรูปจาก Pollinations
        $ch = curl_init($imageUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');

        $imageData = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            echo json_encode(['success' => false, 'message' => 'Connection Error: ' . $curlError]);
            exit;
        }
        if ($httpCode !== 200) {
            echo json_encode(['success' => false, 'message' => 'Pollinations API Error - HTTP ' . $httpCode]);
            exit;
        }
        if (empty($imageData) || strlen($imageData) < 1000) {
            echo json_encode(['success' => false, 'message' => 'ไม่ได้รับรูปภาพจาก Pollinations']);
            exit;
        }

        // บันทึกไฟล์
        $fileName = 'ai_pollinations_' . time() . '_' . uniqid() . '.png';
        $uploadDir = __DIR__ . '/../../../assets/uploads/promotions/';
        $relativePath = 'assets/uploads/promotions/' . $fileName;
        
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        
        file_put_contents($uploadDir . $fileName, $imageData);

        echo json_encode([
            'success' => true, 
            'filename' => $fileName,
            'image_path' => $relativePath,
            'image_url' => '../../../' . $relativePath
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: DELETE
// =====================================================
if ($action === 'delete') {
    try {
        $id = (int)$_POST['id'];
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT image_path FROM promotion_images WHERE promo_id = ?");
        $stmt->execute([$id]);
        while ($row = $stmt->fetch()) {
            $p = '../../../' . $row['image_path'];
            if (file_exists($p)) unlink($p);
        }

        $pdo->prepare("DELETE FROM promotion_images WHERE promo_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM promotions WHERE id = ?")->execute([$id]);

        $pdo->commit();
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: TOGGLE STATUS (quick toggle จาก index)
// =====================================================
if ($action === 'toggle_status') {
    try {
        $id  = (int)$_POST['id'];
        $new = $_POST['status'] === 'active' ? 'inactive' : 'active';
        $pdo->prepare("UPDATE promotions SET status = ? WHERE id = ?")->execute([$new, $id]);
        echo json_encode(['success' => true, 'new_status' => $new]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>