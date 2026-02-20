<?php
/**
 * GP.Parts - Shipping Helper Functions
 * Description: ฟังก์ชันช่วยเหลือสำหรับคำนวณค่าส่งและจัดการ Shipping Settings
 */

/**
 * ดึงค่า Shipping Setting จาก Database
 * @param PDO $pdo
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function getShippingSetting($pdo, $key, $default = null) {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM shipping_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetchColumn();
        return $result !== false ? $result : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * บันทึก/อัปเดต Shipping Setting
 * @param PDO $pdo
 * @param string $key
 * @param mixed $value
 * @return bool
 */
function setShippingSetting($pdo, $key, $value) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO shipping_settings (setting_key, setting_value) 
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = ?
        ");
        return $stmt->execute([$key, $value, $value]);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * คำนวณค่าส่งสำหรับตะกร้าสินค้า
 * @param PDO $pdo
 * @param array $cart - รูปแบบ [product_id => quantity]
 * @return array ['shipping_cost' => float, 'breakdown' => array, 'free_shipping_applied' => bool]
 */
function calculateShippingCost($pdo, $cart) {
    if (empty($cart)) {
        return [
            'shipping_cost' => 0,
            'breakdown' => [],
            'free_shipping_applied' => false
        ];
    }
    
    // ดึงการตั้งค่าระบบ
    $rate_per_kg = (float)getShippingSetting($pdo, 'rate_per_kg', 25);
    $base_fee = (float)getShippingSetting($pdo, 'base_shipping_fee', 30);
    $free_threshold = (float)getShippingSetting($pdo, 'free_shipping_threshold', 1000);
    $enable_free = (int)getShippingSetting($pdo, 'enable_free_threshold', 1);
    
    // ดึงข้อมูลสินค้า
    $ids = implode(',', array_keys($cart));
    $sql = "SELECT id, name, price, shipping_type, shipping_flat_rate, weight_kg 
            FROM products WHERE id IN ($ids)";
    $stmt = $pdo->query($sql);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $total_product_price = 0;
    $total_shipping = 0;
    $breakdown = [];
    
    foreach ($products as $p) {
        $qty = $cart[$p['id']];
        $product_price = $p['price'] * $qty;
        $total_product_price += $product_price;
        
        $shipping_for_item = 0;
        $shipping_note = '';
        
        switch ($p['shipping_type']) {
            case 'free':
                $shipping_for_item = 0;
                $shipping_note = 'ฟรีค่าส่ง';
                break;
                
            case 'flat':
                $shipping_for_item = ($p['shipping_flat_rate'] ?? 50) * $qty;
                $shipping_note = 'เหมา ฿' . number_format($p['shipping_flat_rate'], 2) . ' x ' . $qty;
                break;
                
            case 'weight':
                if (!empty($p['weight_kg']) && $p['weight_kg'] > 0) {
                    $total_weight = $p['weight_kg'] * $qty;
                    $weight_cost = $total_weight * $rate_per_kg;
                    $shipping_for_item = max($weight_cost, $base_fee);
                    $shipping_note = number_format($total_weight, 2) . ' กก. x ฿' . number_format($rate_per_kg, 2);
                } else {
                    // ถ้าไม่มีน้ำหนัก ใช้ base fee
                    $shipping_for_item = $base_fee;
                    $shipping_note = 'ค่าส่งขั้นต่ำ';
                }
                break;
        }
        
        $total_shipping += $shipping_for_item;
        
        $breakdown[] = [
            'product_id' => $p['id'],
            'product_name' => $p['name'],
            'quantity' => $qty,
            'shipping_type' => $p['shipping_type'],
            'shipping_cost' => $shipping_for_item,
            'shipping_note' => $shipping_note
        ];
    }
    
    // เช็คเงื่อนไขฟรีค่าส่ง
    $free_shipping_applied = false;
    if ($enable_free && $total_product_price >= $free_threshold) {
        $total_shipping = 0;
        $free_shipping_applied = true;
    }
    
    return [
        'shipping_cost' => $total_shipping,
        'breakdown' => $breakdown,
        'free_shipping_applied' => $free_shipping_applied,
        'total_product_price' => $total_product_price,
        'free_threshold' => $free_threshold
    ];
}

/**
 * แสดง Shipping Badge สำหรับสินค้า (ใช้ในหน้า Listing)
 * @param array $product - ข้อมูลสินค้า
 * @return string HTML
 */
function renderShippingBadge($product) {
    $type = $product['shipping_type'] ?? 'flat';
    
    switch ($type) {
        case 'free':
            return '<span class="inline-flex items-center gap-1 bg-green-100 text-green-700 text-xs font-bold px-3 py-1 rounded-full">
                        <span class="material-symbols-outlined" style="font-size:14px;">local_shipping</span>
                        ฟรีค่าส่ง
                    </span>';
                    
        case 'flat':
            $rate = number_format($product['shipping_flat_rate'] ?? 50, 0);
            return '<span class="inline-flex items-center gap-1 bg-blue-50 text-blue-700 text-xs font-medium px-3 py-1 rounded-full">
                        <span class="material-symbols-outlined" style="font-size:14px;">local_shipping</span>
                        +฿' . $rate . '
                    </span>';
                    
        case 'weight':
            return '<span class="inline-flex items-center gap-1 bg-purple-50 text-purple-700 text-xs font-medium px-3 py-1 rounded-full">
                        <span class="material-symbols-outlined" style="font-size:14px;">scale</span>
                        คิดตามน้ำหนัก
                    </span>';
                    
        default:
            return '';
    }
}

/**
 * Validate Shipping Data (ใช้ตอน Save Product)
 * @param array $data
 * @return array ['valid' => bool, 'errors' => array]
 */
function validateShippingData($data) {
    $errors = [];
    
    $shipping_type = $data['shipping_type'] ?? 'flat';
    
    // Validate based on type
    switch ($shipping_type) {
        case 'flat':
            if (empty($data['shipping_flat_rate']) || $data['shipping_flat_rate'] < 0) {
                $errors[] = 'กรุณากรอกค่าส่งเหมาต่อชิ้นให้ถูกต้อง';
            }
            break;
            
        case 'weight':
            if (empty($data['weight_kg']) || $data['weight_kg'] <= 0) {
                $errors[] = 'กรุณากรอกน้ำหนักสินค้า (กก.) สำหรับการคำนวณค่าส่ง';
            }
            break;
            
        case 'free':
            // ไม่ต้อง validate อะไร
            break;
    }
    
    return [
        'valid' => empty($errors),
        'errors' => $errors
    ];
}

/**
 * Format ค่าส่งเป็นข้อความแสดงผล
 * @param array $product
 * @param PDO $pdo
 * @return string
 */
function formatShippingText($product, $pdo) {
    $type = $product['shipping_type'] ?? 'flat';
    
    switch ($type) {
        case 'free':
            return 'ฟรีค่าส่ง 🎁';
            
        case 'flat':
            $rate = number_format($product['shipping_flat_rate'] ?? 50, 2);
            return 'ค่าส่ง ฿' . $rate;
            
        case 'weight':
            $rate_per_kg = getShippingSetting($pdo, 'rate_per_kg', 25);
            $weight = $product['weight_kg'] ?? 0;
            if ($weight > 0) {
                $estimated = $weight * $rate_per_kg;
                return 'น้ำหนัก ' . number_format($weight, 2) . ' กก. (ประมาณ ฿' . number_format($estimated, 0) . ')';
            } else {
                return 'คิดตามน้ำหนัก (฿' . $rate_per_kg . '/กก.)';
            }
            
        default:
            return '';
    }
}