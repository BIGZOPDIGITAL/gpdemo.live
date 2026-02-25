<?php
session_start();
require_once '../config/database.php';
require_once '../includes/login_log.php';

// ถ้า Login อยู่แล้ว ให้ดีดไปหน้า Dashboard
if (isset($_SESSION['admin_logged_in'])) {
    header("Location: index.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // รับค่าจากฟอร์ม (เปลี่ยนจากรับ email เป็น username เพื่อให้สอดคล้องกับ input)
    $username_input = trim($_POST['username']);
    $password_input = $_POST['password'];

    if (empty($username_input) || empty($password_input)) {
        $error = "กรุณากรอกข้อมูลให้ครบถ้วน";
    } else {
        try {
            // ค้นหา Admin จาก Username หรือ Email
            // ใช้ :user และ :email แยกกันเพื่อป้องกันปัญหา Invalid parameter number ในบาง Driver
            $sql = "SELECT * FROM admins WHERE username = :user OR email = :email LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user' => $username_input,
                ':email' => $username_input
            ]);
            
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            // ตรวจสอบรหัสผ่าน
            if ($admin && password_verify($password_input, $admin['password'])) {
                // Login สำเร็จ
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_name'] = $admin['name'];
                $_SESSION['admin_role'] = 'super_admin'; // เผื่อใช้ในอนาคต

                // อัปเดตเวลา Login ล่าสุด
                $updateStmt = $pdo->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
                $updateStmt->execute([$admin['id']]);

                // Log การ Login (ใคร, เบราว์เซอร์, IP)
                log_login($pdo, 'admin', $admin['id'], $admin['username'] ?? $admin['email'] ?? '', 'form');

                header("Location: index.php");
                exit();
            } else {
                $error = "ชื่อผู้ใช้งาน หรือ รหัสผ่าน ไม่ถูกต้อง";
            }
        } catch (PDOException $e) {
            $error = "เกิดข้อผิดพลาดของระบบ: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | GP.Parts</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Thai:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1" rel="stylesheet"/>
    <style>
        body { font-family: 'Noto Sans Thai', sans-serif; background-color: #f3f4f6; }
    </style>
</head>
<body class="flex items-center justify-center min-h-screen bg-gray-100">

    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl overflow-hidden">
        <div class="p-8">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-red-50 text-[#e60000] mb-4">
                    <span class="material-symbols-outlined text-4xl">admin_panel_settings</span>
                </div>
                <h1 class="text-2xl font-black text-gray-900 tracking-tight">GP.Parts Admin</h1>
                <p class="text-sm text-gray-500 mt-1">เข้าสู่ระบบจัดการหลังบ้าน</p>
            </div>

            <?php if ($error): ?>
                <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-r flex items-center gap-2" role="alert">
                    <span class="material-symbols-outlined text-red-500">error</span>
                    <div>
                        <p class="text-sm font-bold">เข้าสู่ระบบไม่สำเร็จ</p>
                        <p class="text-xs"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-5">
                    <label class="block text-gray-700 text-sm font-bold mb-2" for="username">ชื่อผู้ใช้ หรือ อีเมล</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                            <span class="material-symbols-outlined text-xl">person</span>
                        </span>
                        <input class="w-full pl-10 pr-3 py-3 rounded-full border border-gray-300 focus:outline-none focus:border-[#e60000] focus:ring-1 focus:ring-[#e60000] transition-colors" 
                               id="username" name="username" type="text" placeholder="username หรือ admin@gp.parts" required>
                    </div>
                </div>
                
                <div class="mb-8">
                    <label class="block text-gray-700 text-sm font-bold mb-2" for="password">รหัสผ่าน</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                            <span class="material-symbols-outlined text-xl">lock</span>
                        </span>
                        <input class="w-full pl-10 pr-3 py-3 rounded-full border border-gray-300 focus:outline-none focus:border-[#e60000] focus:ring-1 focus:ring-[#e60000] transition-colors" 
                               id="password" name="password" type="password" placeholder="••••••••" required>
                    </div>
                </div>

                <button type="submit" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white font-bold py-3 px-4 rounded-full shadow-lg shadow-red-500/30 transition-all transform hover:-translate-y-0.5">
                    เข้าสู่ระบบ
                </button>
            </form>
        </div>
        <div class="bg-gray-50 px-8 py-4 text-center">
            <p class="text-xs text-gray-500">© 2026 GP.Parts System. Protected Area.</p>
        </div>
    </div>

</body>
</html>