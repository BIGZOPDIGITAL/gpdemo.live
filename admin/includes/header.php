<?php
// admin/includes/header.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database first (needed for functions)
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php';



if (!isset($_SESSION['admin_logged_in']) && basename($_SERVER['PHP_SELF']) != 'login.php') {
    // ปรับ Path Redirect ให้รองรับทั้งหน้า Index และหน้า Module ย่อย
    $redirect_path = file_exists('../../login.php') ? '../../login.php' : 'login.php';
    header("Location: $redirect_path");
    exit();
}

// คำนวณ Base Path สำหรับเรียก API (รองรับการเข้าจาก sub-folder)
$is_in_module = strpos($_SERVER['PHP_SELF'], '/modules/') !== false;
$api_nav_url = $is_in_module ? '../../modules/ai/api-navigator.php' : 'modules/ai/api-navigator.php';
$ai_page_url = $is_in_module ? '../../modules/ai/index.php' : 'modules/ai/index.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') . ' | GP.Admin' : 'GP.Parts Admin'; ?></title>
    
    <?php echo csrf_meta(); ?>
    
    <script src="https://cdn.tailwindcss.com"></script>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;500;600;700;800&family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<script src="https://kit.fontawesome.com/867b201773.js" crossorigin="anonymous"></script>
    
    <script>
        // ========================================
        // CSRF Token Helper - อ่าน fresh ทุกครั้ง
        // ========================================
        function getCSRFToken() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        }
        
        // For backward compatibility
        Object.defineProperty(window, 'CSRF_TOKEN', {
            get: function() { return getCSRFToken(); }
        });
        
        // ========================================
        // GLOBAL FETCH INTERCEPTOR
        // Auto-add CSRF token to ALL fetch requests
        // ========================================
        (function() {
            const originalFetch = window.fetch;
            
            window.fetch = function(url, options = {}) {
                const token = getCSRFToken();
                
                options = options || {};
                options.headers = options.headers || {};
                
                // Convert Headers object to plain object if needed
                if (options.headers instanceof Headers) {
                    const plainHeaders = {};
                    options.headers.forEach((value, key) => {
                        plainHeaders[key] = value;
                    });
                    options.headers = plainHeaders;
                }
                
                // Add CSRF token to header for non-GET requests
                const method = (options.method || 'GET').toUpperCase();
                if (method !== 'GET' && token) {
                    options.headers['X-CSRF-TOKEN'] = token;
                }
                
                // If body is FormData, also append csrf_token to it
                if (options.body instanceof FormData && token) {
                    if (!options.body.has('csrf_token')) {
                        options.body.append('csrf_token', token);
                    }
                }
                
                // If body is URL-encoded string (ไม่ใช่ JSON), append csrf_token
                if (typeof options.body === 'string' && token && method !== 'GET') {
                    const isJson = /^\s*[{\[]/.test(options.body);
                    if (!isJson && !options.body.includes('csrf_token=')) {
                        options.body += (options.body ? '&' : '') + 'csrf_token=' + encodeURIComponent(token);
                    }
                }
                
                return originalFetch.call(this, url, options);
            };
        })();
        
        // Helper function สำหรับ fetch with CSRF (backward compatible)
        window.secureFetch = async function(url, options = {}) {
            const token = getCSRFToken();
            const defaultHeaders = {
                'X-CSRF-TOKEN': token
            };
            
            if (options.body && !(options.body instanceof FormData)) {
                defaultHeaders['Content-Type'] = 'application/json';
            }
            
            options.headers = { ...defaultHeaders, ...options.headers };
            return fetch(url, options);
        };
        
        // Auto-add CSRF to FormData
        window.appendCSRF = function(formData) {
            formData.append('csrf_token', getCSRFToken());
            return formData;
        };
    </script>
    
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Noto Sans Thai"', '"Sarabun"', 'sans-serif'],
                        display: ['"Noto Sans Thai"', 'sans-serif'],
                    },
                    colors: {
                        "primary": "#e60000",
                        "primary-hover": "#cc0000",
                        "brand-dark": "#1a1a1a",
                    },
                    boxShadow: {
                        'soft': '0 4px 20px -2px rgba(0, 0, 0, 0.05)',
                        'glow': '0 0 15px rgba(230, 0, 0, 0.3)',
                        'nav': '0 10px 40px -10px rgba(0,0,0,0.1)',
                    },
                    animation: {
                        'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                    }
                }
            }
        }
    </script>
    
    <style>
        /* Global Reset */
        html, body {
            font-family: 'Noto Sans Thai', sans-serif !important;
            background-color: #f8f9fa;
            overflow-x: hidden;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: #e60000; }

        /* Robot Animation */
        @keyframes robot-shake {
            0% { transform: rotate(0deg); }
            15% { transform: rotate(-12deg); }
            30% { transform: rotate(10deg); }
            45% { transform: rotate(-8deg); }
            60% { transform: rotate(5deg); }
            75% { transform: rotate(-2deg); }
            100% { transform: rotate(0deg); }
        }
        .animate-robot {
            animation: robot-shake 2.5s ease-in-out infinite;
            transform-origin: bottom center;
            display: inline-block;
        }
        .group:hover .animate-robot { animation-duration: 1.5s; }

        /* Search Result Item Animation */
        .search-result-item {
            animation: slideDown 0.2s ease-out forwards;
            opacity: 0;
            transform: translateY(-5px);
        }
        @keyframes slideDown {
            to { opacity: 1; transform: translateY(0); }
        }
        .search-result-item:nth-child(1) { animation-delay: 0.05s; }
        .search-result-item:nth-child(2) { animation-delay: 0.1s; }
        .search-result-item:nth-child(3) { animation-delay: 0.15s; }
    </style>
</head>
<body class="bg-gray-50 font-sans text-gray-800 antialiased selection:bg-red-100 selection:text-red-900">

<div class="flex min-h-screen">

    <?php 
    $sidebar_path = __DIR__ . '/sidebar.php';
    if (file_exists($sidebar_path)) {
        require_once $sidebar_path;
    }
    ?>

    <div id="main-content" class="flex-1 ml-64 transition-all duration-300 flex flex-col">
        
        <header class="h-16 sticky top-0 z-40 px-6 flex items-center justify-between
                       bg-white/90 backdrop-blur-md border-b border-gray-100 shadow-soft transition-all gap-4">
            
            <div class="flex items-center gap-4 min-w-max">
                <button onclick="toggleSidebar()" class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 hover:text-gray-700 flex items-center justify-center transition-all" title="หุบ/ขยาย Sidebar">
                    <span class="material-symbols-outlined toggle-icon transition-transform duration-300" style="font-size:20px">menu</span>
                </button>
            </div>
            
            <div class="hidden md:flex items-center gap-4 min-w-max">
                <h2 class="text-lg font-bold text-gray-800 tracking-tight flex items-center gap-2">
                    <?php if(isset($page_title)): ?>
                        <span class="text-gray-300 font-light">/</span> 
                        <span class="bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent">
                            <?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    <?php else: ?>
                        Dashboard
                    <?php endif; ?>
                </h2>
            </div>

            <div class="flex-1 max-w-xl mx-auto relative group z-50">
                <div class="relative transition-all duration-300 transform group-focus-within:scale-105">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-search text-gray-400 group-focus-within:text-primary transition-colors"></i>
                    </div>
                    <input type="text" 
                           id="ai-navigator-input"
                           class="block w-full pl-10 pr-12 py-2 bg-gray-50 border border-gray-200 rounded-full 
                                  text-sm placeholder-gray-400 text-gray-700
                                  focus:outline-none focus:bg-white focus:border-red-200 focus:ring-4 focus:ring-red-50/50 
                                  transition-all" 
                           placeholder="พิมพ์เพื่อค้นหาเมนู หรือถาม AI... (เช่น 'ดูสลิป', 'เพิ่มสินค้า')"
                           autocomplete="off">
                    
                    <div class="absolute inset-y-0 right-0 pr-3 flex items-center cursor-pointer" id="ai-loading-icon">
                        <i class="fas fa-robot text-gray-300 hover:text-primary transition-colors"></i>
                    </div>
                </div>

                <div id="ai-navigator-results" 
                     class="absolute top-full left-0 right-0 mt-2 bg-white rounded-2xl shadow-nav border border-gray-100 
                            overflow-hidden hidden transition-all origin-top scale-95 opacity-0">
                    </div>
            </div>
            
            <div class="flex items-center gap-3 md:gap-5 min-w-max">
   
                <div class="relative group hidden sm:block">
                    <a href="<?php echo SITE_URL; ?>" 
                       class="w-10 h-10 flex items-center justify-center rounded-full 
                              bg-white text-gray-500 border border-gray-100
                              hover:bg-red-50 hover:text-primary hover:border-red-100
                              transition-all duration-300 transform hover:scale-105">
                        <i class="fa-thin fa-desktop text-lg  text-gray-400 group-hover:text-primary transition-colors"></i>
                    </a>
                </div>				


                <div class="relative group hidden sm:block">
                    <a href="<?php echo $ai_page_url; ?>" 
                       class="w-10 h-10 flex items-center justify-center rounded-full 
                              bg-white text-gray-500 border border-gray-100
                              hover:bg-red-50 hover:text-primary hover:border-red-100
                              transition-all duration-300 transform hover:scale-105">
                        <i class="fas fa-robot text-lg animate-robot text-red-600 group-hover:text-primary transition-colors"></i>
                        <span class="absolute top-0 right-0 -mt-0.5 -mr-0.5 flex h-3 w-3">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-3 w-3 bg-green-500 border-2 border-white"></span>
                        </span>
                    </a>
                    <div class="absolute top-12 left-1/2 -translate-x-1/2 w-max px-2 py-1 bg-gray-800 text-white text-xs rounded opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
                        AI Chat
                    </div>
                </div>

                <div class="h-6 w-px bg-gray-200 hidden sm:block"></div>

                <div class="flex items-center gap-3 pl-1 cursor-pointer group">
                    <div class="text-right hidden lg:block">
                        <div class="text-sm font-bold text-gray-700 leading-none group-hover:text-primary transition-colors">
                            <?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="text-[10px] font-medium text-gray-400 uppercase tracking-wide mt-1">
                            Super Admin
                        </div>
                    </div>
                    
                    <div class="relative">
                        <div class="w-10 h-10 rounded-full p-0.5 border-2 border-gray-100 group-hover:border-red-200 transition-colors overflow-hidden bg-white">
                            <img src="https://ui-avatars.com/api/?name=<?php echo urlencode(htmlspecialchars($_SESSION['admin_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8')); ?>&background=e60000&color=fff&font-size=0.4" 
                                 class="w-full h-full object-cover rounded-full" 
                                 alt="Profile">
                        </div>
                    </div>
                </div>

            </div>
        </header>

        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const input = document.getElementById('ai-navigator-input');
            const results = document.getElementById('ai-navigator-results');
            const loadingIcon = document.getElementById('ai-loading-icon');
            const API_URL = '<?php echo $api_nav_url; ?>';
            let debounceTimer;

            // Base URL Calculation (for linking)
            // หา path ย้อนกลับไป admin root
            const isInModule = <?php echo $is_in_module ? 'true' : 'false'; ?>;
            const baseUrl = isInModule ? '../../' : '';

            input.addEventListener('input', (e) => {
                const query = e.target.value.trim();
                
                clearTimeout(debounceTimer);
                
                if (query.length < 2) {
                    hideResults();
                    return;
                }

                showLoading();

                debounceTimer = setTimeout(() => {
                    fetchNavigator(query);
                }, 400); // รอ 400ms หลังหยุดพิมพ์
            });

            // Hide results when clicking outside
            document.addEventListener('click', (e) => {
                if (!input.contains(e.target) && !results.contains(e.target)) {
                    hideResults();
                }
            });

            async function fetchNavigator(query) {
                try {
                    const response = await fetch(API_URL, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ query: query })
                    });
                    
                    const data = await response.json();
                    renderResults(data);
                } catch (error) {
                    console.error('Navigator Error:', error);
                    renderError();
                } finally {
                    hideLoading();
                }
            }

            function renderResults(data) {
                if (!data || data.length === 0) {
                    results.innerHTML = `
                        <div class="p-4 text-center text-gray-500 text-sm">
                            <i class="fas fa-search-minus mb-2 text-2xl text-gray-300"></i><br>
                            ไม่พบเมนูที่ค้นหา ลองถาม AI Chat ดูไหม?
                        </div>`;
                } else {
                    let html = '<div class="py-2">';
                    
                    // Group 1: Exact Matches (Menu Navigation)
                    if (data.menus && data.menus.length > 0) {
                        html += '<div class="px-4 py-1 text-xs font-bold text-gray-400 uppercase tracking-wider">เมนูแนะนำ</div>';
                        data.menus.forEach(item => {
                            html += `
                                <a href="${baseUrl}${item.url}" class="block px-4 py-2.5 hover:bg-red-50 transition-colors flex items-center gap-3 search-result-item group">
                                    <div class="w-8 h-8 rounded-lg bg-red-100 text-red-600 flex items-center justify-center group-hover:bg-red-600 group-hover:text-white transition-colors">
                                        <i class="${item.icon || 'fas fa-link'}"></i>
                                    </div>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-800 group-hover:text-red-700">${item.title}</div>
                                        <div class="text-xs text-gray-500">${item.desc}</div>
                                    </div>
                                    <i class="fas fa-chevron-right ml-auto text-gray-300 text-xs"></i>
                                </a>
                            `;
                        });
                    }

                    // Group 2: AI Suggestion (Link to AI Chat)
                    html += `
                        <div class="border-t border-gray-100 mt-2 pt-2">
                            <a href="<?php echo $ai_page_url; ?>?q=${encodeURIComponent(input.value)}" class="block px-4 py-2 hover:bg-gray-50 flex items-center gap-3 search-result-item">
                                <div class="w-8 h-8 rounded-full bg-gray-800 text-white flex items-center justify-center">
                                    <i class="fas fa-robot"></i>
                                </div>
                                <div>
                                    <div class="text-sm font-medium text-gray-700">ถาม AI เกี่ยวกับ "${input.value}"</div>
                                    <div class="text-xs text-gray-400">คลิกเพื่อสนทนาต่อใน AI Dashboard</div>
                                </div>
                            </a>
                        </div>
                    `;

                    html += '</div>';
                    results.innerHTML = html;
                }
                showResults();
            }

            function renderError() {
                results.innerHTML = '<div class="p-3 text-red-500 text-sm text-center">เกิดข้อผิดพลาดในการเชื่อมต่อ</div>';
                showResults();
            }

            function showResults() {
                results.classList.remove('hidden');
                // Use setTimeout to allow display:block to apply before transition
                setTimeout(() => {
                    results.classList.remove('scale-95', 'opacity-0');
                    results.classList.add('scale-100', 'opacity-100');
                }, 10);
            }

            function hideResults() {
                results.classList.add('scale-95', 'opacity-0');
                results.classList.remove('scale-100', 'opacity-100');
                setTimeout(() => {
                    results.classList.add('hidden');
                }, 200);
            }

            function showLoading() {
                loadingIcon.innerHTML = '<i class="fas fa-circle-notch fa-spin text-primary"></i>';
            }

            function hideLoading() {
                loadingIcon.innerHTML = '<i class="fas fa-robot text-gray-300 hover:text-primary transition-colors"></i>';
            }
        });
        </script>

        <div class="p-6">