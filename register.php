<?php
/**
 * GP.Parts - Register Page
 * Design: Clean Card (No border top), Capsule UI
 */
session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit();
}

$error = '';

// ========================================
// OAUTH SETUP (Google + LINE) - โหลดแบบไม่ให้ error ล้มทั้งหน้า
// ========================================
$google_login_url = null;
$line_login_url = null;
try {
    require_once __DIR__ . '/config/oauth_config.php';
    $google_login_url = get_google_auth_url();
    $line_login_url = get_line_auth_url();
} catch (Throwable $e) {
    error_log('Register OAuth config: ' . $e->getMessage());
}
// ========================================

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $phone = trim($_POST['phone']);
    $role = $_POST['role'] ?? 'buyer';

    if (empty($name) || empty($email) || empty($password) || empty($phone)) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } elseif ($password !== $confirm_password) {
        $error = 'รหัสผ่านยืนยันไม่ตรงกัน';
    } elseif (strlen($password) < 6) {
        $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            if ($stmt->fetchColumn() > 0) {
                $error = 'อีเมลนี้ถูกใช้งานแล้ว';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $is_verified = ($role === 'buyer') ? 1 : 0;
                $sql = "INSERT INTO users (name, email, password, phone, role, is_verified, created_at) 
                        VALUES (:name, :email, :pass, :phone, :role, :verified, NOW())";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':pass' => $hashed_password,
                    ':phone' => $phone,
                    ':role' => $role,
                    ':verified' => $is_verified
                ]);
                header("Location: login.php?msg=registered");
                exit();
            }
        } catch (PDOException $e) {
            error_log('Register Error: ' . $e->getMessage());
            $error = 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
        }
    }
    }
}

$page_title = "สมัครสมาชิก | GP.Parts";
require_once __DIR__ . '/includes/header.php';
?>

<div class="min-h-[90vh] flex items-center justify-center p-4 bg-[#f8fafc] font-sans">
    
    <div class="w-full max-w-2xl bg-white rounded-[32px] shadow-[0_10px_40px_-10px_rgba(0,0,0,0.08)] p-8 md:p-12 relative animate-fade-in-up">
        
        <div class="text-center mb-10">
            <h1 class="text-3xl font-black text-gray-900 tracking-tight mb-2">สร้างบัญชีใหม่</h1>
            <p class="text-gray-500 font-medium text-sm">สมัครสมาชิกฟรี เริ่มต้นใช้งานได้ทันที</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 mb-8 border border-red-100">
                <span class="material-symbols-outlined text-lg">error</span>
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
            
            <div class="grid grid-cols-2 gap-4 mb-8">
                <label class="cursor-pointer relative group">
                    <input type="radio" name="role" value="buyer" class="peer hidden" checked>
                    <div class="bg-gray-50 border-2 border-transparent peer-checked:border-[#e60000] peer-checked:bg-white peer-checked:shadow-lg peer-checked:shadow-red-500/10 rounded-[24px] p-6 text-center transition-all h-full flex flex-col items-center justify-center">
                        <span class="material-symbols-outlined text-3xl mb-2 text-gray-400 peer-checked:text-[#e60000] transition-colors">shopping_bag</span>
                        <span class="text-xs font-black uppercase tracking-wider text-gray-500 peer-checked:text-[#e60000]">ผู้ซื้อ (Buyer)</span>
                        <span class="absolute top-3 right-3 opacity-0 peer-checked:opacity-100 text-[#e60000] transition-opacity">
                            <span class="material-symbols-outlined text-xl">check_circle</span>
                        </span>
                    </div>
                </label>
                <label class="cursor-pointer relative group">
                    <input type="radio" name="role" value="seller" class="peer hidden">
                    <div class="bg-gray-50 border-2 border-transparent peer-checked:border-[#e60000] peer-checked:bg-white peer-checked:shadow-lg peer-checked:shadow-red-500/10 rounded-[24px] p-6 text-center transition-all h-full flex flex-col items-center justify-center">
                        <span class="material-symbols-outlined text-3xl mb-2 text-gray-400 peer-checked:text-[#e60000] transition-colors">storefront</span>
                        <span class="text-xs font-black uppercase tracking-wider text-gray-500 peer-checked:text-[#e60000]">ผู้ขาย (Seller)</span>
                        <span class="absolute top-3 right-3 opacity-0 peer-checked:opacity-100 text-[#e60000] transition-opacity">
                            <span class="material-symbols-outlined text-xl">check_circle</span>
                        </span>
                    </div>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="space-y-2">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">ชื่อ-นามสกุล</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000]">person</span>
                        <input type="text" name="name" required placeholder="สมชาย ใจดี"
                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-6 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">เบอร์โทรศัพท์</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000]">call</span>
                        <input type="tel" name="phone" id="reg-phone" required placeholder="08x-xxx-xxxx"
                               pattern="^0[0-9]{8,9}$" title="กรุณากรอกเบอร์โทร 9-10 หลัก"
                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-6 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-2 md:col-span-2">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">อีเมล</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000]">mail</span>
                        <input type="email" name="email" required placeholder="name@example.com"
                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-6 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">รหัสผ่าน</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000]">lock</span>
                        <input type="password" name="password" id="reg-password" required placeholder="6 ตัวขึ้นไป" minlength="6"
                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-14 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                        <button type="button" onclick="togglePassword('reg-password', this)" class="absolute right-5 top-4 text-gray-400 hover:text-gray-600 transition-colors">
                            <span class="material-symbols-outlined">visibility</span>
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">ยืนยันรหัสผ่าน</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000]">lock_reset</span>
                        <input type="password" name="confirm_password" id="reg-confirm" required placeholder="กรอกอีกครั้ง" minlength="6"
                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-14 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                        <button type="button" onclick="togglePassword('reg-confirm', this)" class="absolute right-5 top-4 text-gray-400 hover:text-gray-600 transition-colors">
                            <span class="material-symbols-outlined">visibility</span>
                        </button>
                    </div>
                </div>
            </div>

            <button type="submit" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white font-bold py-4 rounded-full shadow-lg shadow-red-500/30 hover:shadow-red-500/40 transition-all transform hover:-translate-y-1 flex items-center justify-center gap-2 text-base tracking-wide mt-4">
                <span class="material-symbols-outlined">person_add</span>
                สมัครสมาชิก
            </button>
        </form>

        <?php if ($google_login_url): ?>
        <!-- Google OAuth -->
        <div class="relative my-8">
            <div class="absolute inset-0 flex items-center">
                <div class="w-full border-t border-gray-200"></div>
            </div>
            <div class="relative flex justify-center text-sm">
                <span class="px-4 bg-white text-gray-400 font-bold uppercase tracking-wider">หรือ</span>
            </div>
        </div>

        <div class="space-y-3">
            <a href="<?php echo htmlspecialchars($google_login_url); ?>" 
               class="w-full flex items-center justify-center gap-3 py-4 border-2 border-gray-200 rounded-full font-bold text-gray-700 hover:bg-gray-50 hover:border-gray-300 transition-all">
                <svg class="w-6 h-6" viewBox="0 0 24 24">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                </svg>
                สมัครด้วย Google
            </a>

            <?php if ($line_login_url): ?>
            <a href="<?php echo htmlspecialchars($line_login_url); ?>" 
               class="w-full flex items-center justify-center gap-3 py-4 border-2 border-gray-200 rounded-full font-bold text-white bg-[#06C755] hover:bg-[#05b34c] hover:border-[#05b34c] transition-all">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="white">
                    <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                </svg>
                สมัครด้วย LINE
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="mt-10 text-center pt-8 border-t border-gray-100">
            <p class="text-sm text-gray-500 font-medium">
                มีบัญชีอยู่แล้ว? 
                <a href="login.php" class="text-[#e60000] font-bold hover:underline ml-1">เข้าสู่ระบบ</a>
            </p>
        </div>
    </div>
</div>

<script>
function togglePassword(inputId, btn) {
    const input = document.getElementById(inputId);
    const icon = btn.querySelector('span');
    if (input.type === 'password') {
        input.type = 'text';
        icon.textContent = 'visibility_off';
    } else {
        input.type = 'password';
        icon.textContent = 'visibility';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const phone = document.getElementById('reg-phone');
    const password = document.getElementById('reg-password');
    const confirm = document.getElementById('reg-confirm');
    
    // Phone validation
    if (phone) {
        phone.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    }
    
    // Password match validation
    if (confirm && password) {
        confirm.addEventListener('input', function() {
            if (this.value !== password.value) {
                this.setCustomValidity('รหัสผ่านไม่ตรงกัน');
                this.classList.add('ring-2', 'ring-red-300');
            } else {
                this.setCustomValidity('');
                this.classList.remove('ring-2', 'ring-red-300');
            }
        });
        
        password.addEventListener('input', function() {
            if (confirm.value && confirm.value !== this.value) {
                confirm.classList.add('ring-2', 'ring-red-300');
            } else {
                confirm.classList.remove('ring-2', 'ring-red-300');
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>