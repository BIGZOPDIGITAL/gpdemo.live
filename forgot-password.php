<?php
/**
 * GP.Parts - Forgot Password Page
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit();
}

$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error = 'กรุณากรอกอีเมล';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'รูปแบบอีเมลไม่ถูกต้อง';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                
                $stmt = $pdo->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?");
                $stmt->execute([$token, $expires, $user['id']]);
            }
            
            $success = true;
            
        } catch (PDOException $e) {
            $error = 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
        }
    }
}

$page_title = "ลืมรหัสผ่าน | GP.Parts";
require_once 'includes/header.php';
?>

<main class="min-h-[70vh] flex items-center justify-center py-12 px-4 bg-[#f8fafc]">
    <div class="w-full max-w-md">
        <div class="bg-white rounded-[32px] shadow-[0_10px_40px_-10px_rgba(0,0,0,0.08)] p-8 md:p-10">
            
            <div class="text-center mb-8">
                <div class="w-16 h-16 bg-red-50 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="material-symbols-outlined text-[#e60000] text-3xl">lock_reset</span>
                </div>
                <h1 class="text-2xl font-black text-gray-900 mb-2">ลืมรหัสผ่าน?</h1>
                <p class="text-sm text-gray-500">กรอกอีเมลที่ใช้สมัครสมาชิก เราจะส่งลิงก์รีเซ็ตรหัสผ่านให้คุณ</p>
            </div>

            <?php if ($success): ?>
                <div class="bg-emerald-50 border border-emerald-100 rounded-2xl p-4 mb-6">
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-emerald-600">check_circle</span>
                        <div>
                            <p class="text-emerald-800 font-bold text-sm">ส่งคำขอเรียบร้อยแล้ว!</p>
                            <p class="text-emerald-600 text-xs mt-1">หากอีเมลนี้มีอยู่ในระบบ คุณจะได้รับลิงก์รีเซ็ตรหัสผ่านภายใน 5 นาที กรุณาตรวจสอบกล่องจดหมายของคุณ</p>
                        </div>
                    </div>
                </div>
                <a href="login.php" class="block w-full bg-gray-900 hover:bg-black text-white font-bold py-3.5 rounded-full text-sm text-center transition-all">
                    กลับไปหน้าเข้าสู่ระบบ
                </a>
            <?php else: ?>
                
                <?php if ($error): ?>
                <div class="bg-red-50 border border-red-100 rounded-2xl p-4 mb-6 flex items-center gap-3">
                    <span class="material-symbols-outlined text-red-500">error</span>
                    <span class="text-red-600 font-bold text-sm"><?php echo $error; ?></span>
                </div>
                <?php endif; ?>

                <form method="POST" class="space-y-5">
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">อีเมล</label>
                        <div class="relative mt-2">
                            <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">mail</span>
                            <input 
                                type="email" 
                                name="email" 
                                value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                placeholder="you@example.com" 
                                class="w-full bg-gray-100 border-0 focus:ring-2 focus:ring-[#e60000]/20 rounded-full py-3.5 pl-12 pr-4 text-sm transition-all"
                                required
                            >
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-[#e60000] hover:bg-red-700 text-white font-bold py-3.5 rounded-full text-sm transition-all shadow-lg shadow-red-500/30">
                        ส่งลิงก์รีเซ็ตรหัสผ่าน
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <a href="login.php" class="text-sm text-gray-500 hover:text-[#e60000] font-medium">
                        <span class="material-symbols-outlined text-sm align-middle">arrow_back</span>
                        กลับไปหน้าเข้าสู่ระบบ
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>
</main>

<?php require_once 'includes/footer.php'; ?>
