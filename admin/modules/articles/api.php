<?php
// admin/modules/content/articles/api.php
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
rate_limit($pdo, 'articles_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// =====================================================
// ACTION: FETCH (list with filters + pagination)
// =====================================================
if ($action === 'fetch') {
    try {
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 10;
        $offset = ($page - 1) * $limit;

        $search   = $_GET['search']   ?? '';
        $category = $_GET['category'] ?? '';
        $status   = $_GET['status']   ?? '';

        $where  = "WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $where .= " AND (title LIKE :s OR excerpt LIKE :s2)";
            $params[':s']  = "%$search%";
            $params[':s2'] = "%$search%";
        }
        if (!empty($category)) {
            $where .= " AND category = :cat";
            $params[':cat'] = $category;
        }
        if (!empty($status)) {
            $where .= " AND status = :status";
            $params[':status'] = $status;
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM articles $where");
        $stmt->execute($params);
        $total_items = (int)$stmt->fetchColumn();
        $total_pages = (int)ceil($total_items / $limit);

        $sql = "SELECT id, title, slug, category, cover_image, excerpt,
                       status, view_count, author_name, published_at, created_at
                FROM articles
                $where
                ORDER BY created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit',  (int)$limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['cover_thumb'] = !empty($r['cover_image'])
                ? '../../../' . $r['cover_image']
                : null;
            $r['date_fmt'] = !empty($r['published_at'])
                ? date('d M Y', strtotime($r['published_at']))
                : date('d M Y', strtotime($r['created_at']));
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
// ACTION: UPLOAD IMAGE (Summernote inline upload)
// =====================================================
if ($action === 'upload_image') {
    try {
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== 0) {
            echo json_encode(['error' => 'ไม่พบไฟล์']);
            exit;
        }

        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            echo json_encode(['error' => 'ไฟล์ไม่รองรับ']);
            exit;
        }

        $upload_dir = '../../../assets/uploads/articles/content/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $filename = 'art_content_' . uniqid() . '.' . $ext;
        if (move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $filename)) {
            // Summernote expects { url: '...' }
            echo json_encode(['url' => '../../../assets/uploads/articles/content/' . $filename]);
        } else {
            echo json_encode(['error' => 'อัปโหลดไม่สำเร็จ']);
        }
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: SAVE (create / update)
// =====================================================
if ($action === 'save') {
    try {
        $pdo->beginTransaction();

        $id          = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $title       = trim($_POST['title'] ?? '');
        $slug        = trim($_POST['slug'] ?? '');
        $category    = $_POST['category'] ?? '';
        $excerpt     = trim($_POST['excerpt'] ?? '');
        $content     = $_POST['content'] ?? '';
        $status      = $_POST['status'] ?? 'hidden';
        $author_name = trim($_POST['author_name'] ?? 'Admin');
        $seo_title   = trim($_POST['seo_title'] ?? '');
        $seo_desc    = trim($_POST['seo_description'] ?? '');
        $cover_image = trim($_POST['cover_image'] ?? '');

        if (empty($title)) {
            echo json_encode(['success' => false, 'message' => 'กรุณากรอกชื่อบทความ']);
            exit;
        }

        // Auto generate slug
        if (empty($slug)) {
            $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower(str_replace(' ', '-', $title)));
            $slug = preg_replace('/-+/', '-', $slug) ?: 'article-' . time();
        }

        // ตรวจ slug ซ้ำ
        $check = $pdo->prepare("SELECT id FROM articles WHERE slug = ? AND id != ?");
        $check->execute([$slug, $id ?? 0]);
        if ($check->fetch()) {
            $slug .= '-' . time();
        }

        $published_at = ($status === 'active') ? date('Y-m-d H:i:s') : null;

        if ($id) {
            // ถ้าเคย active แล้วอย่า reset published_at
            $old = $pdo->prepare("SELECT published_at FROM articles WHERE id = ?");
            $old->execute([$id]);
            $oldRow = $old->fetch();
            if (!empty($oldRow['published_at'])) $published_at = $oldRow['published_at'];
            if ($status === 'active' && empty($published_at)) $published_at = date('Y-m-d H:i:s');

            $pdo->prepare("UPDATE articles SET
                title=?, slug=?, category=?, cover_image=?, excerpt=?, content=?,
                status=?, author_name=?, seo_title=?, seo_description=?, published_at=?,
                updated_at=NOW()
                WHERE id=?")
                ->execute([
                    $title, $slug, $category, $cover_image, $excerpt, $content,
                    $status, $author_name, $seo_title, $seo_desc, $published_at,
                    $id
                ]);
        } else {
            $pdo->prepare("INSERT INTO articles
                (title, slug, category, cover_image, excerpt, content,
                 status, author_name, seo_title, seo_description, published_at, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())")
                ->execute([
                    $title, $slug, $category, $cover_image, $excerpt, $content,
                    $status, $author_name, $seo_title, $seo_desc, $published_at
                ]);
            $id = $pdo->lastInsertId();
        }

        // ---- Images Gallery ----
        $upload_dir = '../../../assets/uploads/articles/gallery/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        // existing images ที่ keep ไว้
        $existing = isset($_POST['existing_images_data'])
            ? json_decode($_POST['existing_images_data'], true)
            : [];
        $kept_paths = array_column($existing, 'path');

        // ลบรูปที่ถูกเอาออก
        $stmt_old = $pdo->prepare("SELECT image_path FROM article_images WHERE article_id = ?");
        $stmt_old->execute([$id]);
        $db_images = $stmt_old->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_diff($db_images, $kept_paths) as $del) {
            $real = '../../../' . $del;
            if (file_exists($real)) unlink($real);
        }
        $pdo->prepare("DELETE FROM article_images WHERE article_id = ?")->execute([$id]);

        // ใส่ existing ที่ keep
        $sort = 0;
        $stmt_img = $pdo->prepare(
            "INSERT INTO article_images (article_id, image_path, alt_text, is_cover, sort_order) VALUES (?,?,?,?,?)"
        );

        foreach ($existing as $img) {
            $is_cover = ($img['path'] === $cover_image) ? 1 : 0;
            $stmt_img->execute([$id, $img['path'], $img['alt'] ?? '', $is_cover, $sort++]);
        }

        // อัปโหลดรูปใหม่
        if (!empty($_FILES['new_images']['name'][0])) {
            $new_alts = $_POST['new_images_alt'] ?? [];
            for ($i = 0; $i < count($_FILES['new_images']['name']); $i++) {
                if ($_FILES['new_images']['error'][$i] !== 0) continue;
                $ext  = strtolower(pathinfo($_FILES['new_images']['name'][$i], PATHINFO_EXTENSION));
                $name = 'art_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['new_images']['tmp_name'][$i], $upload_dir . $name)) {
                    $path     = 'assets/uploads/articles/gallery/' . $name;
                    $is_cover = ($path === $cover_image) ? 1 : 0;
                    $stmt_img->execute([$id, $path, $new_alts[$i] ?? '', $is_cover, $sort++]);
                }
            }
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'id' => $id, 'slug' => $slug]);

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
        $uploadDir = '../../../assets/uploads/articles/gallery/';
        $relativePath = 'assets/uploads/articles/gallery/' . $fileName;
        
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
        
        $ch = curl_init($imageUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
        
        $imageData = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($curlError) {
            echo json_encode(['success' => false, 'message' => 'Connection Error: ' . $curlError]);
            exit;
        }
        
        if ($httpCode !== 200 || empty($imageData) || strlen($imageData) < 1000) {
            echo json_encode(['success' => false, 'message' => 'ไม่ได้รับรูปภาพจาก Pollinations']);
            exit;
        }
        
        // Save file
        $fileName = 'ai_pollinations_' . time() . '_' . uniqid() . '.png';
        $uploadDir = '../../../assets/uploads/articles/gallery/';
        $relativePath = 'assets/uploads/articles/gallery/' . $fileName;
        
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
// ACTION: BULK UPDATE STATUS
// =====================================================
if ($action === 'bulk_status') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        $status = $_POST['status'] ?? '';
        
        if (empty($ids) || !is_array($ids)) {
            echo json_encode(['success' => false, 'message' => 'No items selected']);
            exit;
        }
        
        if (!in_array($status, ['active', 'hidden'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            exit;
        }
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([$status], $ids);
        
        if ($status === 'active') {
            $stmt = $pdo->prepare("UPDATE articles SET status = ?, published_at = COALESCE(published_at, NOW()) WHERE id IN ($placeholders)");
        } else {
            $stmt = $pdo->prepare("UPDATE articles SET status = ? WHERE id IN ($placeholders)");
        }
        $stmt->execute($params);
        
        echo json_encode(['success' => true, 'message' => 'Updated ' . count($ids) . ' items']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: BULK DELETE
// =====================================================
if ($action === 'bulk_delete') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        
        if (empty($ids) || !is_array($ids)) {
            echo json_encode(['success' => false, 'message' => 'No items selected']);
            exit;
        }
        
        $pdo->beginTransaction();
        
        foreach ($ids as $id) {
            $id = (int)$id;
            
            $stmt = $pdo->prepare("SELECT image_path FROM article_images WHERE article_id = ?");
            $stmt->execute([$id]);
            while ($row = $stmt->fetch()) {
                $p = '../../../' . $row['image_path'];
                if (file_exists($p)) @unlink($p);
            }
            
            $pdo->prepare("DELETE FROM article_images WHERE article_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM articles WHERE id = ?")->execute([$id]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Deleted ' . count($ids) . ' items']);
    } catch (Exception $e) {
        $pdo->rollBack();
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

        // ลบไฟล์รูป gallery
        $stmt = $pdo->prepare("SELECT image_path FROM article_images WHERE article_id = ?");
        $stmt->execute([$id]);
        while ($row = $stmt->fetch()) {
            $p = '../../../../' . $row['image_path'];
            if (file_exists($p)) unlink($p);
        }

        $pdo->prepare("DELETE FROM article_images WHERE article_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM articles WHERE id = ?")->execute([$id]);

        $pdo->commit();
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>