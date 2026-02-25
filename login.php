<?php
/**
 * GP.Parts - Login Page
 * Design: Clean Card (No border top), Capsule UI
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/login_log.php';
require_once 'config/oauth_config.php'; // ← ใช้ไฟล์เดียวพอ!

if (is_logged_in()) {
    $redirect = $_GET['redirect'] ?? 'index.php';
    header("Location: $redirect");
    exit();
}

$error = '';
$redirect_to = $_GET['redirect'] ?? 'index.php';

// ========================================
// OAUTH SETUP (Google + LINE)
// ========================================
$google_login_url = get_google_auth_url(); // จาก oauth_config.php
$line_login_url = get_line_auth_url(); // จาก oauth_config.php
// ========================================

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $redirect_url = $_POST['redirect_url'] ?? 'index.php';

    if (empty($email) || empty($password)) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_avatar'] = !empty($user['profile_image']) ? $user['profile_image'] : null;
                log_login($pdo, 'user', $user['id'], $user['email'], 'form');
                header("Location: $redirect_url");
                exit();
            } else {
                $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
            }
        } catch (PDOException $e) {
            error_log('Login Error: ' . $e->getMessage());
            $error = 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง';
        }
    }
    }
}

$page_title = "เข้าสู่ระบบ | GP.Parts";
require_once 'includes/header.php';
?>

<div class="min-h-[80vh] flex items-center justify-center p-4 bg-[#f8fafc] font-sans">
    
    <div class="w-full max-w-[480px] bg-white rounded-[32px] shadow-[0_10px_40px_-10px_rgba(0,0,0,0.08)] p-10 md:p-12 relative animate-fade-in-up">
        
        <div class="text-center mb-10">
            <div class="inline-flex items-center justify-center w-16 h-16 bg-red-50 text-[#e60000] rounded-2xl mb-6">
                <span class="material-symbols-outlined text-3xl">lock</span>
            </div>
            <h1 class="text-3xl font-black text-gray-900 tracking-tight mb-2">ยินดีต้อนรับ</h1>
            <p class="text-gray-500 font-medium text-sm">จัดการออเดอร์และซื้อสินค้าได้ง่ายๆ</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 mb-8 border border-red-100">
                <span class="material-symbols-outlined text-lg">error</span>
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['msg']) && $_GET['msg'] == 'registered'): ?>
            <div class="bg-emerald-50 text-emerald-600 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 mb-8 border border-emerald-100">
                <span class="material-symbols-outlined text-lg">check_circle</span>
                สมัครสมาชิกเรียบร้อย!
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
            <input type="hidden" name="redirect_url" value="<?php echo htmlspecialchars($redirect_to); ?>">

            <div class="space-y-2">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider ml-4">อีเมล</label>
                <div class="relative group">
                    <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000] transition-colors">mail</span>
                    <input type="email" name="email" required placeholder="name@example.com"
                           class="w-full bg-gray-100 border-none rounded-full pl-14 pr-6 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex justify-between items-center ml-4 mr-1">
                    <label class="text-xs font-bold text-gray-400 uppercase tracking-wider">รหัสผ่าน</label>
                    <a href="forgot-password.php" class="text-xs font-bold text-[#e60000] hover:underline">ลืมรหัสผ่าน?</a>
                </div>
                <div class="relative group">
                    <span class="material-symbols-outlined absolute left-5 top-4 text-gray-400 group-focus-within:text-[#e60000] transition-colors">lock</span>
                    <input type="password" name="password" id="login-password" required placeholder="••••••••"
                           class="w-full bg-gray-100 border-none rounded-full pl-14 pr-14 py-4 text-sm font-bold text-gray-800 placeholder-gray-400 focus:bg-white focus:ring-2 focus:ring-[#e60000] transition-all outline-none">
                    <button type="button" onclick="togglePassword('login-password', this)" class="absolute right-5 top-4 text-gray-400 hover:text-gray-600 transition-colors">
                        <span class="material-symbols-outlined">visibility</span>
                    </button>
                </div>
            </div>

            <button type="submit" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white font-bold py-4 rounded-full shadow-lg shadow-red-500/30 hover:shadow-red-500/40 transition-all transform hover:-translate-y-1 flex items-center justify-center gap-2 text-base tracking-wide mt-4">
                <span class="material-symbols-outlined">login</span>
                เข้าสู่ระบบ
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
                เข้าสู่ระบบด้วย Google
            </a>

            <?php if ($line_login_url): ?>
            <a href="<?php echo htmlspecialchars($line_login_url); ?>" 
               class="w-full flex items-center justify-center gap-3 py-4 border-2 border-gray-200 rounded-full font-bold text-gray-700 hover:bg-gray-50 hover:border-gray-300 transition-all bg-[#06C755] text-white hover:bg-[#05b34c] hover:border-[#05b34c]">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="white">
                    <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                </svg>
                เข้าสู่ระบบด้วย LINE
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="mt-10 text-center pt-8 border-t border-gray-100">
            <p class="text-sm text-gray-500 font-medium">
                ยังไม่มีบัญชีสมาชิก? 
                <a href="register.php" class="text-[#e60000] font-bold hover:underline ml-1">สมัครสมาชิกฟรี</a>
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
</script>

<?php require_once 'includes/footer.php'; ?>