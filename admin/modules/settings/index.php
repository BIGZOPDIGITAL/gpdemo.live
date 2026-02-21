<?php
// File: admin/modules/settings/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/header.php';

// Check Auth: ปรับให้ตรงกับระบบหลัก
if (!isset($_SESSION['admin_id'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

$page_title = "ตั้งค่าระบบ";
$current_page = "settings";

// กำหนด Path รูปภาพ (ปรับให้ตรงกับโครงสร้าง Folder จริง)
$assets_path = "../../../assets";
?>

<link rel="stylesheet" href="../../assets/css/custom.css?v=<?php echo time(); ?>"> 
<link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.css" rel="stylesheet">

<style>
    /* Custom Tab Style */
    .tab-btn { 
        transition: all 0.2s ease; 
        color: #374151; 
    }
    .tab-btn .material-symbols-outlined {
        color: #9ca3af;
    }
    .tab-btn:hover {
        background-color: #f3f4f6; 
    }
    .tab-btn.active {
        background-color: #e60000 !important;
        color: white !important;
    }
    .tab-btn.active .material-symbols-outlined { color: white !important; }
    
    /* Summernote Overrides */
    .note-editor.note-frame {
        border-radius: 12px;
        border-color: #e2e8f0;
        overflow: hidden;
    }
    .note-toolbar {
        background-color: #f8fafc !important;
        border-bottom: 1px solid #e2e8f0 !important;
    }
    .note-statusbar { display: none; }

	/* Toggle Switch Style */
	.toggle-checkbox:checked {
		right: 0;
		border-color: #ef4444;
	}
	.toggle-checkbox:checked + .toggle-label {
		background-color: #ef4444;
	}
	.toggle-checkbox {
		position: absolute;
		opacity: 0;
		cursor: pointer;
		height: 0;
		width: 0;
	}
	.toggle-label {
		width: 50px;
		height: 26px;
		background-color: #e2e8f0;
		display: block;
		border-radius: 9999px;
		position: relative;
		cursor: pointer;
		transition: background-color 0.2s ease-in;
	}
	.toggle-label:after {
		content: "";
		position: absolute;
		top: 3px;
		left: 3px;
		width: 20px;
		height: 20px;
		background-color: white;
		border-radius: 50%;
		transition: transform 0.2s ease-in;
		box-shadow: 0 1px 2px rgba(0,0,0,0.1);
	}
	.toggle-checkbox:checked + .toggle-label:after {
		transform: translateX(24px);
	}

	/* LINE Toggle (Green) */
	.toggle-label-green {
		width: 50px;
		height: 26px;
		background-color: #e2e8f0;
		display: block;
		border-radius: 9999px;
		position: relative;
		cursor: pointer;
		transition: background-color 0.2s ease-in;
	}
	.toggle-label-green:after {
		content: "";
		position: absolute;
		top: 3px;
		left: 3px;
		width: 20px;
		height: 20px;
		background-color: white;
		border-radius: 50%;
		transition: transform 0.2s ease-in;
		box-shadow: 0 1px 2px rgba(0,0,0,0.1);
	}
	.toggle-checkbox:checked + .toggle-label-green {
		background-color: #06C755;
	}
	.toggle-checkbox:checked + .toggle-label-green:after {
		transform: translateX(24px);
	}

	textarea { min-height :  250px !important; }
</style>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    <div class="mb-6">
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">settings</span>
            <?php echo $page_title; ?>
        </h1>
        <p class="text-gray-500 text-sm font-medium mt-1">จัดการข้อมูลเว็บไซต์ นโยบาย และ SEO</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        
        <div class="lg:col-span-1 space-y-2">
            <button onclick="switchTab('general')" id="tab-general" class="tab-btn active w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">language</span> ข้อมูลทั่วไป
            </button>
            <button onclick="switchTab('about')" id="tab-about" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">info</span> เกี่ยวกับเรา
            </button>
            <button onclick="switchTab('contact')" id="tab-contact" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">contact_page</span> ข้อมูลติดต่อ
            </button>
            <button onclick="switchTab('seo')" id="tab-seo" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">search</span> SEO & Meta
            </button>
            <button onclick="switchTab('legal')" id="tab-legal" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">gavel</span> นโยบาย (Editor)
            </button>
            <button onclick="switchTab('faq')" id="tab-faq" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">help</span> คำถามที่พบบ่อย (FAQ)
            </button>
            <button onclick="switchTab('api')" id="tab-api" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">api</span> API & เชื่อมต่อระบบ
            </button>
            <button onclick="switchTab('aidb')" id="tab-aidb" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">database</span> AI Database
            </button>
            <button onclick="switchTab('email')" id="tab-email" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">mail</span> Email Config
            </button>
            <button onclick="switchTab('oauth')" id="tab-oauth" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">key</span> OAuth Login (Google/LINE)
            </button>
            <button onclick="switchTab('easyslip')" id="tab-easyslip" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">receipt_long</span> Easy Slip API
            </button>
            <button onclick="switchTab('shipping')" id="tab-shipping" class="tab-btn w-full text-left px-5 py-3 rounded-full font-medium flex items-center gap-3">
                <span class="material-symbols-outlined w-6 text-center text-sm">local_shipping</span> ตั้งค่าค่าขนส่ง
            </button>
        </div>

        <div class="lg:col-span-3">
            <div class="bg-white p-8 rounded-2xl relative min-h-[500px]">
                
                <div id="loadingOverlay" class="absolute inset-0 bg-white/90 z-20 flex flex-col items-center justify-center hidden">
                    <span class="material-symbols-outlined animate-spin text-red-500 text-3xl">refresh</span>
                </div>

                <form id="settingsForm" enctype="multipart/form-data" autocomplete="off">
                    
                    <div id="content-general" class="tab-content space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">ข้อมูลทั่วไปของเว็บไซต์</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm text-gray-500 mb-1">ชื่อเว็บไซต์ (Site Name)</label>
                                <input type="text" name="site_name" class="w-full font-bold bg-gray-50 border-0 rounded-full px-4 py-2.5">
                            </div>
                            <div>
                                 <label class="block text-sm text-gray-500 mb-1">สโลแกน (Tagline)</label>
                                 <input type="text" name="site_tagline" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5">
                            </div>
                            <div class="md:col-span-2">
                                 <label class="block text-sm text-gray-500 mb-1">คำอธิบายเว็บไซต์ (Site Description)</label>
                                 <textarea name="site_description" rows="3" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5" style="height:100px !important;"></textarea>
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500 mb-1">ค่า Commission (%)</label>
                                <input type="number" name="commission_rate" step="0.01" class="w-full bg-gray-50 border-0 rounded-full px-4 py-2.5">
                            </div>
                            
                            <div class="md:col-span-2 border-t pt-4">
                                 <label class="block text-sm font-bold text-gray-700 mb-2">โลโก้หลัก (Main Logo)</label>
                                 <div class="flex items-center gap-4">
                                     <div class="w-24 h-24 bg-gray-50 rounded-lg border border-dashed border-gray-300 flex items-center justify-center overflow-hidden relative">
                                         <img id="logoPreview" src="<?php echo $assets_path; ?>/images/no-image.png" class="w-full h-full object-contain p-2">
                                     </div>
                                     <div>
                                         <input type="file" name="site_logo" id="logoInput" class="hidden" accept="image/*" onchange="previewImage(this, 'logoPreview')">
                                         <button type="button" onclick="document.getElementById('logoInput').click()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg text-sm transition-colors">
                                             <span class="material-symbols-outlined align-middle text-sm mr-1">upload</span> เลือกไฟล์
                                         </button>
                                         <p class="text-xs text-gray-400 mt-2">ไฟล์ PNG, JPG (พื้นหลังใสแนะนำ)</p>
                                     </div>
                                 </div>
                            </div>


                        </div>
                    </div>

                    <div id="content-about" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">ข้อมูลเกี่ยวกับเรา (About Us)</h3>
                        <div class="grid grid-cols-1 gap-6">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">เนื้อหาหน้า "เกี่ยวกับเรา"</label>
                                <textarea name="about_us" class="summernote"></textarea>
                            </div>
                        </div>
                    </div>

                    <div id="content-contact" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">ช่องทางการติดต่อ</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div><label class="block text-sm text-gray-500 mb-1">เบอร์โทรศัพท์</label><input type="text" name="contact_phone" class="w-full bg-gray-50 border-0 rounded-full px-4 py-2.5"></div>
                            <div><label class="block text-sm text-gray-500 mb-1">อีเมลติดต่อ</label><input type="text" name="contact_email" class="w-full bg-gray-50 border-0 rounded-full px-4 py-2.5"></div>
                            <div><label class="block text-sm text-gray-500 mb-1">Line ID / Link</label><input type="text" name="social_line" class="w-full bg-gray-50 border-0 rounded-full px-4 py-2.5"></div>
                            <div><label class="block text-sm text-gray-500 mb-1">Facebook URL</label><input type="text" name="social_facebook" class="w-full bg-gray-50 border-0 rounded-full px-4 py-2.5"></div>
                            <div class="md:col-span-2">
                                <label class="block text-sm text-gray-500 mb-1">ที่อยู่ (Address)</label>
                                <textarea name="contact_address" rows="3" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5"></textarea>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm text-gray-500 mb-1">Google Map Embed Code</label>
                                <textarea name="google_map_embed" rows="3" class="w-full font-mono text-xs text-gray-500 bg-gray-50 border-0 rounded-lg px-4 py-2.5"></textarea>
                            </div>
                        </div>
                    </div>

                    <div id="content-seo" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">การตั้งค่า SEO</h3>
                        <div class="space-y-4">
                            <div><label class="block text-sm text-gray-500 mb-1">Meta Title</label><input type="text" name="seo_title" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5"></div>
                            <div><label class="block text-sm text-gray-500 mb-1">Meta Keywords</label><input type="text" name="seo_keywords" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5"></div>
                            <div><label class="block text-sm text-gray-500 mb-1">Meta Description</label><textarea name="seo_description" rows="4" class="w-full bg-gray-50 border-0 rounded-lg px-4 py-2.5"></textarea></div>
                        </div>
                    </div>

                    <div id="content-legal" class="tab-content hidden space-y-8">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">นโยบายและข้อกำหนด</h3>
                        <div><label class="block text-sm font-bold text-gray-700 mb-2">นโยบายความเป็นส่วนตัว</label><textarea id="policy_privacy" name="policy_privacy" class="summernote"></textarea></div>
                        <div><label class="block text-sm font-bold text-gray-700 mb-2">เงื่อนไขการใช้งาน</label><textarea id="policy_terms" name="policy_terms" class="summernote"></textarea></div>
                        <div><label class="block text-sm font-bold text-gray-700 mb-2">นโยบายคุกกี้</label><textarea id="policy_cookies" name="policy_cookies" class="summernote"></textarea></div>
                    </div>
                    
                    <div id="content-api" class="tab-content hidden space-y-6">
						<h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">การเชื่อมต่อระบบภายนอก (API)</h3>
						
                        <div class="bg-gray-50 border border-white rounded-xl p-6 mb-6">
							<div class="flex items-start gap-4">
								<div class="w-12 h-12 bg-white rounded-full flex items-center justify-center  text-2xl">✨</div>
								<div>
									<h4 class="font-bold text-gray-800 text-lg">OPEN AI</h4>
									<p class="text-sm text-gray-600 mt-1">ใช้สำหรับการเขียนบทความและสร้างรูปภาพ</p>
								</div>
							</div>
							<div class="mt-6">
								<label class="block text-sm font-bold text-gray-700 mb-2">OpenAI API Key</label>
								<div class="relative">
									<input type="password" autocomplete="new-password" name="openai_api_key" id="openaiKeyInput" 
										   class="w-full bg-white border-0 rounded-lg px-4 py-3 pr-12  focus:ring-2 focus:ring-blue-200 transition-all" 
										   placeholder="sk-proj-...">
									<button type="button" onclick="toggleApiKeyVisibility('openaiKeyInput', 'toggleIcon')" 
											class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-blue-600 p-2">
										<span class="material-symbols-outlined text-sm" id="toggleIcon">visibility</span>
									</button>
								</div>
							</div>
						</div>

                        <div class="bg-gradient-to-r from-slate-800 to-slate-700 text-white rounded-xl p-6 mb-6 shadow-md flex justify-between items-center">
							<div class="flex items-start gap-4">
								<div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center text-2xl backdrop-blur-sm">🤖</div>
								<div>
									<h4 class="font-bold text-lg">เปิดใช้งานระบบ AI (Ai Assistant)</h4>
									<p class="text-sm text-slate-300 mt-1">ควบคุมการทำงานของ AI ทั้งระบบ</p>
								</div>
							</div>
							<div class="flex items-center">
								<div class="relative inline-block w-12 mr-2 align-middle select-none transition duration-200 ease-in">
									<input type="checkbox" autocomplete="new-password" name="ai_feature_enable" id="aiFeatureToggle" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" value="1"/>
									<label for="aiFeatureToggle" class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
								</div>
							</div>
						</div>

                        <div class="bg-gray-50 border border-white rounded-xl p-6 mb-6">
							<div class="flex items-start gap-4 mb-4">
								<div class="w-10 h-10 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-xl"><span class="material-symbols-outlined">stars</span></div>
								<div>
									<h4 class="font-bold text-gray-800 text-lg">Google Gemini</h4>
									<p class="text-sm text-gray-500">โมเดล Gemini 2.5 Flash</p>
								</div>
							</div>
							<div class="pl-0 md:pl-14">
								<label class="block text-sm font-bold text-gray-700 mb-2">Gemini API Key</label>
								<div class="relative">
									<input type="password" name="gemini_api_key" id="googleGeminiInput" 
										   class="w-full bg-gray-50 border border-slate-200 rounded-lg px-4 py-3 pr-12 focus:ring-2 focus:ring-blue-200 focus:border-blue-400 transition-all" 
										   placeholder="AIzaSy...">
									<button type="button" onclick="toggleApiKeyVisibility('googleGeminiInput', 'googleGeminiIcon')" 
											class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-blue-600 p-2">
										<span class="material-symbols-outlined text-sm" id="googleGeminiIcon">visibility</span>
									</button>
								</div>
							</div>
						</div>
					</div>

                    <div id="content-aidb" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">ตั้งค่าฐานข้อมูลสำหรับ AI (Read-Only)</h3>
                        <div class="bg-gray-50 border border-slate-200 rounded-xl p-6 mb-6">
                            <div class="pl-0 md:pl-14 space-y-4">
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">Hostname / Port</label><input type="text" name="ai_db_host" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="localhost:3306" value="localhost:3306"></div>
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">Database Name</label><input type="text" name="ai_db_name" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="db_name"></div>
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">Username</label><input type="text" name="ai_db_user" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="db_user_read"></div>
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Password</label>
                                    <div class="relative">
                                        <input type="password" name="ai_db_pass" id="aiDbPassInput" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3 pr-12" placeholder="••••••••">
                                        <button type="button" onclick="toggleApiKeyVisibility('aiDbPassInput', 'aiDbPassIcon')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
                                            <span class="material-symbols-outlined text-sm" id="aiDbPassIcon">visibility</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="content-email" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">ตั้งค่าอีเมล (SMTP)</h3>
                        <div class="bg-gray-50 border border-white rounded-xl p-6 mb-6">
                            <div class="pl-0 md:pl-14 space-y-4">
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">SMTP Host</label><input type="text" name="smtp_host" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="mail.yourdomain.com"></div>
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">SMTP Port</label><input type="number" name="smtp_port" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="465"></div>
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">SMTP Username</label><input type="text" name="smtp_user" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="noreply@domain.com"></div>
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">SMTP Password</label>
                                    <div class="relative">
                                        <input type="password" name="smtp_pass" id="smtpPassInput" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3 pr-12" placeholder="••••••••">
                                        <button type="button" onclick="toggleApiKeyVisibility('smtpPassInput', 'smtpPassIcon')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
                                            <span class="material-symbols-outlined text-sm" id="smtpPassIcon">visibility</span>
                                        </button>
                                    </div>
                                </div>
                                <div><label class="block text-sm font-bold text-gray-700 mb-2">From Email</label><input type="text" name="smtp_from" class="w-full bg-white border border-slate-200 rounded-full px-4 py-3" placeholder="Admin <noreply@domain.com>"></div>
                            </div>
                        </div>
                    </div>

                    <!-- ★ NEW: Easy Slip API Settings - Capsule Design -->
                    <div id="content-easyslip" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">Easy Slip - ตรวจสอบสลิปโอนเงิน</h3>
                        
                        <!-- Enable/Disable Toggle -->
                        <div class="bg-gradient-to-r from-blue-600 to-blue-500 text-white rounded-2xl p-6 mb-6 flex justify-between items-center">
                            <div class="flex items-start gap-4">
                                <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center text-2xl backdrop-blur-sm">
                                    <span class="material-symbols-outlined">verified_user</span>
                                </div>
                                <div>
                                    <h4 class="font-bold text-lg">เปิดใช้งาน Easy Slip API</h4>
                                    <p class="text-sm text-blue-100 mt-1">ตรวจสอบสลิปโอนเงินอัตโนมัติ ป้องกันสลิปปลอมและสลิปซ้ำ</p>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <div class="relative inline-block w-12 mr-2 align-middle select-none transition duration-200 ease-in">
                                    <input type="checkbox" name="easyslip_enabled" id="easyslipToggle" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" value="1"/>
                                    <label for="easyslipToggle" class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                                </div>
                            </div>
                        </div>

                        <!-- API Key -->
                        <div class="bg-white rounded-2xl border border-gray-100 p-6 mb-6">
                            <div class="flex items-start gap-4 mb-4">
                                <div class="w-10 h-10 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-xl">
                                    <span class="material-symbols-outlined">key</span>
                                </div>
                                <div>
                                    <h4 class="font-bold text-gray-800 text-lg">API Configuration</h4>
                                    <p class="text-sm text-gray-500">สมัครได้ที่ <a href="https://easyslip.com" target="_blank" class="text-blue-600 hover:underline">easyslip.com</a></p>
                                </div>
                            </div>
                            <div class="pl-0 md:pl-14">
                                <label class="block text-sm font-bold text-gray-700 mb-2">Easy Slip API Key (Bearer Token)</label>
                                <div class="relative">
                                    <input type="password" 
                                           autocomplete="new-password" 
                                           name="easyslip_api_key" 
                                           id="easyslipKeyInput" 
                                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 pr-14 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all font-mono text-sm" 
                                           placeholder="ey...">
                                    <button type="button" 
                                            onclick="toggleApiKeyVisibility('easyslipKeyInput', 'easyslipIcon')" 
                                            class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 bg-gray-100 hover:bg-blue-50 text-gray-400 hover:text-blue-600 rounded-full flex items-center justify-center transition-all">
                                        <span class="material-symbols-outlined text-sm" id="easyslipIcon">visibility</span>
                                    </button>
                                </div>
                                <p class="text-xs text-gray-400 mt-2 ml-1">💡 API Key จะถูกเข้ารหัสก่อนบันทึกลง Database</p>
                            </div>
                        </div>

                        <!-- Check Duplicate Option -->
                        <div class="bg-white rounded-2xl border border-gray-100 p-6 mb-6">
                            <div class="flex items-start gap-4">
                                <div class="w-10 h-10 bg-orange-100 text-orange-600 rounded-full flex items-center justify-center text-xl shrink-0">
                                    <span class="material-symbols-outlined">content_copy</span>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-bold text-gray-800 text-lg mb-1">ตรวจสอบสลิปซ้ำ</h4>
                                    <p class="text-sm text-gray-500 mb-4">ป้องกันการใช้สลิปเดิมซ้ำหลายครั้ง</p>
                                    
                                    <label class="flex items-center gap-3 cursor-pointer group">
                                        <div class="relative">
                                            <input type="checkbox" name="easyslip_check_duplicate" value="1" class="sr-only peer">
                                            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                                        </div>
                                        <span class="text-sm font-medium text-gray-700 group-hover:text-blue-600 transition-colors">
                                            เปิดใช้งานการตรวจสอบสลิปซ้ำ (แนะนำ)
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Info Box -->
                        <div class="bg-blue-50 border-2 border-blue-200 rounded-2xl p-5">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined text-blue-600 text-2xl shrink-0">info</span>
                                <div class="text-sm text-blue-900">
                                    <p class="font-bold mb-2">ℹ️ คำแนะนำการใช้งาน:</p>
                                    <ul class="space-y-1 text-blue-800 list-disc list-inside">
                                        <li>ต้องมี Easy Slip API Key ก่อนเปิดใช้งาน</li>
                                        <li>ระบบจะตรวจสอบสลิปอัตโนมัติเมื่อ Admin กดปุ่ม "ตรวจสลิป"</li>
                                        <li>สลิปที่ตรวจสอบผ่านจะแสดงข้อมูล: จำนวนเงิน, ธนาคาร, ชื่อผู้โอน, เวลาโอน</li>
                                        <li>หาก amount ตรงกับ Order จะแสดง Badge "ตรงกับ Order ✓"</li>
                                        <li>Admin ยังต้องกด "อนุมัติ" อีกครั้งเพื่อยืนยัน (Double Confirmation)</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Pricing Info -->
                        <div class="bg-gradient-to-br from-slate-50 to-slate-100 border border-slate-200 rounded-2xl p-5">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined text-gray-600 text-2xl shrink-0">payments</span>
                                <div class="text-sm text-gray-700">
                                    <p class="font-bold mb-2">💰 ราคาแพ็กเกจ Easy Slip (อ้างอิง):</p>
                                    <ul class="space-y-1">
                                        <li>• Starter: <strong>299 บาท/เดือน</strong> (500 ครั้ง)</li>
                                        <li>• Pro: <strong>899 บาท/เดือน</strong> (2,000 ครั้ง)</li>
                                        <li>• Enterprise: ติดต่อสอบถาม</li>
                                    </ul>
                                    <p class="text-xs text-gray-500 mt-3">
                                        📌 สมัครและดูราคาล่าสุด: <a href="https://easyslip.com/pricing" target="_blank" class="text-blue-600 hover:underline font-semibold">easyslip.com/pricing</a>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ===== OAUTH LOGIN SETTINGS TAB ===== -->
                    <div id="content-oauth" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2 flex items-center gap-2">
                            <span class="material-symbols-outlined text-blue-500">key</span>
                            ตั้งค่า OAuth Login (Google & LINE)
                        </h3>

                        <!-- Google OAuth Section -->
                        <div class="bg-white rounded-2xl border border-gray-100 p-6 mb-6">
                            <div class="flex items-start justify-between mb-6">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-full bg-blue-50 flex items-center justify-center shrink-0">
                                        <svg class="w-6 h-6" viewBox="0 0 24 24">
                                            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800 text-lg mb-1">Google OAuth</h4>
                                        <p class="text-sm text-gray-500">เข้าสู่ระบบผ่าน Google Account</p>
                                    </div>
                                </div>
                                <!-- Toggle Switch -->
                                <div class="relative inline-block w-12 mr-2 align-middle select-none">
                                    <input type="checkbox" name="google_oauth_enabled" id="googleOAuthToggle" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" value="1"/>
                                    <label for="googleOAuthToggle" class="toggle-label block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                                </div>
                            </div>

                            <div class="space-y-4 pl-0 md:pl-16">
                                <!-- Google Client ID -->
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Google Client ID</label>
                                    <input type="text" 
                                           name="google_client_id" 
                                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all font-mono text-sm" 
                                           placeholder="xxxxx.apps.googleusercontent.com">
                                    <p class="text-xs text-gray-400 mt-2 ml-1">📌 สร้างได้ที่ <a href="https://console.cloud.google.com/" target="_blank" class="text-blue-600 hover:underline">Google Cloud Console</a></p>
                                </div>

                                <!-- Google Client Secret -->
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">Google Client Secret</label>
                                    <div class="relative">
                                        <input type="password" 
                                               autocomplete="new-password"
                                               name="google_client_secret" 
                                               id="googleSecretInput"
                                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 pr-14 focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all font-mono text-sm" 
                                               placeholder="GOCSPX-xxxxx">
                                        <button type="button" 
                                                onclick="toggleApiKeyVisibility('googleSecretInput', 'googleSecretIcon')" 
                                                class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 bg-gray-100 hover:bg-blue-50 text-gray-400 hover:text-blue-600 rounded-full flex items-center justify-center transition-all">
                                            <span class="material-symbols-outlined text-sm" id="googleSecretIcon">visibility</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Redirect URI Info -->
                                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4">
                                    <div class="flex gap-3">
                                        <span class="material-symbols-outlined text-blue-600 text-xl shrink-0">info</span>
                                        <div class="flex-1 text-sm">
                                            <p class="font-bold text-blue-900 mb-1">Authorized Redirect URI</p>
                                            <code class="text-xs text-blue-700 bg-blue-100 px-3 py-1 rounded-full break-all block">
                                                <?php echo BASE_URL ?? 'https://yourdomain.com'; ?>/oauth/google-callback.php
                                            </code>
                                            <p class="text-xs text-blue-600 mt-2">ต้องเพิ่ม URL นี้ใน Google Cloud Console</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- LINE OAuth Section -->
                        <div class="bg-white rounded-2xl border border-gray-100 p-6 mb-6">
                            <div class="flex items-start justify-between mb-6">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-full bg-green-50 flex items-center justify-center shrink-0">
                                        <svg class="w-6 h-6 fill-[#06C755]" viewBox="0 0 24 24">
                                            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800 text-lg mb-1">LINE Login</h4>
                                        <p class="text-sm text-gray-500">เข้าสู่ระบบผ่าน LINE Account</p>
                                    </div>
                                </div>
                                <!-- Toggle Switch -->
                                <div class="relative inline-block w-12 mr-2 align-middle select-none">
                                    <input type="checkbox" name="line_oauth_enabled" id="lineOAuthToggle" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 appearance-none cursor-pointer" value="1"/>
                                    <label for="lineOAuthToggle" class="toggle-label-green block overflow-hidden h-6 rounded-full bg-gray-300 cursor-pointer"></label>
                                </div>
                            </div>

                            <div class="space-y-4 pl-0 md:pl-16">
                                <!-- LINE Channel ID -->
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">LINE Channel ID</label>
                                    <input type="text" 
                                           name="line_channel_id" 
                                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-green-500 focus:bg-white transition-all font-mono text-sm" 
                                           placeholder="1234567890">
                                    <p class="text-xs text-gray-400 mt-2 ml-1">📌 สร้างได้ที่ <a href="https://developers.line.biz/console/" target="_blank" class="text-green-600 hover:underline">LINE Developers Console</a></p>
                                </div>

                                <!-- LINE Channel Secret -->
                                <div>
                                    <label class="block text-sm font-bold text-gray-700 mb-2">LINE Channel Secret</label>
                                    <div class="relative">
                                        <input type="password" 
                                               autocomplete="new-password"
                                               name="line_channel_secret" 
                                               id="lineSecretInput"
                                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 pr-14 focus:ring-2 focus:ring-green-500 focus:bg-white transition-all font-mono text-sm" 
                                               placeholder="xxxxxxxxxxxxx">
                                        <button type="button" 
                                                onclick="toggleApiKeyVisibility('lineSecretInput', 'lineSecretIcon')" 
                                                class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 bg-gray-100 hover:bg-green-50 text-gray-400 hover:text-green-600 rounded-full flex items-center justify-center transition-all">
                                            <span class="material-symbols-outlined text-sm" id="lineSecretIcon">visibility</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Callback URL Info -->
                                <div class="bg-green-50 border border-green-100 rounded-xl p-4">
                                    <div class="flex gap-3">
                                        <span class="material-symbols-outlined text-green-600 text-xl shrink-0">info</span>
                                        <div class="flex-1 text-sm">
                                            <p class="font-bold text-green-900 mb-1">Callback URL</p>
                                            <code class="text-xs text-green-700 bg-green-100 px-3 py-1 rounded-full break-all block">
                                                <?php echo BASE_URL ?? 'https://yourdomain.com'; ?>/oauth/line-callback.php
                                            </code>
                                            <p class="text-xs text-green-600 mt-2">ต้องเพิ่ม URL นี้ใน LINE Developers Console</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Help Section -->
                        <div class="bg-gradient-to-br from-slate-50 to-slate-100 border border-slate-200 rounded-2xl p-6">
                            <div class="flex items-start gap-4">
                                <span class="material-symbols-outlined text-gray-600 text-2xl shrink-0">help</span>
                                <div>
                                    <h4 class="font-bold text-gray-800 mb-3">คำแนะนำการตั้งค่า OAuth</h4>
                                    <div class="grid md:grid-cols-2 gap-4 text-sm">
                                        <!-- Google Guide -->
                                        <div class="bg-blue-50 rounded-[16px] p-4">
                                            <h5 class="font-bold text-blue-900 mb-2 flex items-center gap-2">
                                                <span class="text-lg">🔵</span> Google OAuth Setup
                                            </h5>
                                            <ol class="text-xs text-blue-700 space-y-1 list-decimal list-inside">
                                                <li>ไปที่ Google Cloud Console</li>
                                                <li>สร้าง OAuth 2.0 Client ID</li>
                                                <li>เพิ่ม Authorized Redirect URI</li>
                                                <li>เปิดใช้งาน Google+ API</li>
                                                <li>คัดลอก Client ID และ Secret</li>
                                            </ol>
                                        </div>

                                        <!-- LINE Guide -->
                                        <div class="bg-green-50 rounded-[16px] p-4">
                                            <h5 class="font-bold text-green-900 mb-2 flex items-center gap-2">
                                                <span class="text-lg">🟢</span> LINE Login Setup
                                            </h5>
                                            <ol class="text-xs text-green-700 space-y-1 list-decimal list-inside">
                                                <li>ไปที่ LINE Developers Console</li>
                                                <li>สร้าง LINE Login Channel</li>
                                                <li>เพิ่ม Callback URL</li>
                                                <li>เปิด Email permission (optional)</li>
                                                <li>คัดลอก Channel ID และ Secret</li>
                                            </ol>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ===== SHIPPING SETTINGS TAB ===== -->
                    <div id="content-shipping" class="tab-content hidden space-y-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2 flex items-center gap-2">
                            <span class="material-symbols-outlined text-orange-500">local_shipping</span>
                            ตั้งค่าค่าขนส่ง
                        </h3>

                        <!-- คำนวณค่าส่งตามน้ำหนัก -->
                        <div class="bg-white border border-gray-100 rounded-xl p-6 space-y-4">
                            <div class="flex items-start gap-4">
                                <div class="w-12 h-12 rounded-full bg-orange-100 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-orange-600 text-2xl">scale</span>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-bold text-gray-800 text-lg mb-1">อัตราค่าส่งต่อกิโลกรัม</h4>
                                    <p class="text-sm text-gray-500 mb-4">สำหรับสินค้าที่เลือก "คิดตามน้ำหนัก"</p>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm text-gray-500 mb-2">ค่าส่งต่อกิโลกรัม (บาท/กก.)</label>
                                            <div class="relative">
                                                <input type="number" step="0.01" name="shipping_rate_per_kg" 
                                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white text-orange-600 font-bold text-center"
                                                       placeholder="25.00" value="25">
                                                <span class="absolute right-6 top-1/2 -translate-y-1/2 text-sm text-gray-400">บาท/กก.</span>
                                            </div>
                                            <p class="text-xs text-gray-400 mt-1">ตัวอย่าง: สินค้า 2 กก. = 2 × 25 = 50 บาท</p>
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm text-gray-500 mb-2">ค่าส่งขั้นต่ำ (บาท)</label>
                                            <div class="relative">
                                                <input type="number" step="0.01" name="shipping_base_fee" 
                                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white text-orange-600 font-bold text-center"
                                                       placeholder="30.00" value="30">
                                                <span class="absolute right-6 top-1/2 -translate-y-1/2 text-sm text-gray-400">บาท</span>
                                            </div>
                                            <p class="text-xs text-gray-400 mt-1">กรณีน้ำหนักน้อยมาก ให้คิดอย่างน้อย X บาท</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ฟรีค่าส่งเมื่อซื้อครบ -->
                        <div class="bg-white border border-gray-100 rounded-xl p-6 space-y-4">
                            <div class="flex items-start gap-4">
                                <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-green-600 text-2xl">redeem</span>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-bold text-gray-800 text-lg mb-1 flex items-center gap-2">
                                        ฟรีค่าส่งเมื่อซื้อครบ
                                    </h4>
                                    <p class="text-sm text-gray-500 mb-4">กระตุ้นให้ลูกค้าซื้อสินค้าเพิ่ม</p>
                                    
                                    <!-- Toggle Enable -->
                                    <div class="mb-4">
                                        <label class="flex items-center gap-3 cursor-pointer group">
                                            <div class="relative">
                                                <input type="checkbox" name="shipping_enable_free_threshold" value="1" id="enableFreeShipping" class="sr-only peer" checked>
                                                <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-600"></div>
                                            </div>
                                            <span class="text-sm font-medium text-gray-700 group-hover:text-green-600 transition-colors">
                                                เปิดใช้งาน "ฟรีค่าส่งเมื่อซื้อครบ"
                                            </span>
                                        </label>
                                    </div>

                                    <div id="freeShippingSettings" class="space-y-4">
                                        <div>
                                            <label class="block text-sm text-gray-500 mb-2">ยอดซื้อขั้นต่ำเพื่อฟรีค่าส่ง (บาท)</label>
                                            <div class="relative">
                                                <input type="number" step="0.01" name="shipping_free_threshold" 
                                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white text-green-600 font-bold text-center"
                                                       placeholder="1000.00" value="1000">
                                                <span class="absolute right-6 top-1/2 -translate-y-1/2 text-sm text-gray-400">บาท</span>
                                            </div>
                                            <p class="text-xs text-gray-400 mt-1">เมื่อยอดสินค้ารวม ≥ จำนวนนี้ → ฟรีค่าส่ง</p>
                                        </div>

                                        <!-- Preview -->
                                        <div class="bg-green-50 border border-white rounded-xl p-4">
                                            <div class="flex items-center gap-2 mb-2">
                                                <span class="material-symbols-outlined text-green-600 text-sm">visibility</span>
                                                <span class="text-xs font-bold text-green-800">ตัวอย่างที่ลูกค้าเห็น:</span>
                                            </div>
                                            <div class="flex items-center justify-between bg-white rounded-lg px-3 py-2 text-sm">
                                                <span class="text-gray-600">ยอดรวม:</span>
                                                <span class="font-bold">฿950</span>
                                            </div>
                                            <div class="flex items-center justify-between bg-white rounded-lg px-3 py-2 text-sm mt-1">
                                                <span class="text-gray-600">ค่าจัดส่ง:</span>
                                                <span class="font-bold text-orange-600">฿50</span>
                                            </div>
                                            <div class="mt-2 text-xs text-green-700 bg-green-100 px-3 py-1.5 rounded-lg text-center">
                                                💡 ซื้อเพิ่มอีก ฿50 → ฟรีค่าส่ง!
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Info Box -->
                        <div class="bg-blue-50 border border-white rounded-2xl p-5">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined text-gray-600 text-2xl shrink-0">info</span>
                                <div class="text-sm text-blue-900">
                                    <p class="font-bold mb-2">ℹ️ วิธีการทำงาน:</p>
                                    <ul class="space-y-1 text-blue-800 list-disc list-inside">
                                        <li><strong>Flat Rate:</strong> เหมาค่าส่งต่อชิ้น (ตั้งค่าที่หน้าสินค้า)</li>
                                        <li><strong>Free Shipping:</strong> ฟรีค่าส่ง (ตั้งค่าที่หน้าสินค้า)</li>
                                        <li><strong>Weight-based:</strong> คิดตามน้ำหนัก × อัตราต่อกก. (ตั้งค่าที่นี่)</li>
                                        <li><strong>ฟรีค่าส่งเมื่อซื้อครบ:</strong> เมื่อยอดรวม ≥ ที่ตั้งไว้ → ฟรีค่าส่งทุกประเภท</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Summary Card -->
                        <div class="bg-orange-50  border border-white rounded-xl p-5">
                            <div class="flex items-start gap-3">
                                <span class="material-symbols-outlined text-orange-600 text-2xl shrink-0">calculate</span>
                                <div class="text-sm text-gray-700">
                                    <p class="font-bold mb-2">สรุปการตั้งค่า:</p>
                                    <div class="space-y-1">
                                        <div class="flex justify-between items-center bg-white rounded-lg px-3 py-2">
                                            <span>อัตราต่อกก.:</span>
                                            <span class="font-bold text-orange-600" id="summaryRatePerKg">฿25/กก.</span>
                                        </div>
                                        <div class="flex justify-between items-center bg-white rounded-lg px-3 py-2">
                                            <span>ค่าส่งขั้นต่ำ:</span>
                                            <span class="font-bold text-orange-600" id="summaryBaseFee">฿30</span>
                                        </div>
                                        <div class="flex justify-between items-center bg-white rounded-lg px-3 py-2">
                                            <span>ฟรีค่าส่งเมื่อ:</span>
                                            <span class="font-bold text-green-600" id="summaryFreeThreshold">≥ ฿1,000</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>

                <div id="content-faq" class="tab-content hidden space-y-6">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="text-lg font-bold text-gray-800">คำถามที่พบบ่อย (FAQ)</h3>
                        <button onclick="openFaqModal()" class="px-4 py-2 bg-[#e60000] hover:bg-red-700 text-white rounded-full text-sm shadow-md transition-colors flex items-center gap-1">
                            <span class="material-symbols-outlined text-sm">add</span> เพิ่มคำถาม
                        </button>
                    </div>
                    <div id="faqList" class="space-y-3">
                        <div class="text-center text-gray-400 py-10">กำลังโหลด...</div>
                    </div>
                </div>

                <div id="saveActionArea" class="mt-8 pt-6 border-t border-gray-100 flex justify-end">
                    <button onclick="saveSettings()" id="btnSaveAll" class="bg-[#e60000] hover:bg-red-700 text-white font-bold py-3 px-8 rounded-full transition-all flex items-center gap-2">
                        <span class="material-symbols-outlined text-sm">save</span> บันทึกการตั้งค่า
                    </button>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- Success Modal -->
<div id="successModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeSuccessModal()"></div>
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative bg-white rounded-2xl p-8 max-w-md w-full text-center" style="animation: fade-in 0.2s ease-out;">
            <div class="w-16 h-16 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-3xl text-emerald-600">check_circle</span>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">บันทึกสำเร็จ!</h3>
            <p class="text-gray-500 mb-6">การตั้งค่าถูกบันทึกเรียบร้อยแล้ว</p>
            <div class="flex gap-3 justify-center">
                <button onclick="closeSuccessModal()" class="px-6 py-3 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-full font-bold text-sm transition-all">
                    <span class="material-symbols-outlined text-sm align-middle mr-1">edit</span>
                    แก้ไขต่อ
                </button>
                <button onclick="goToDashboard()" class="px-6 py-3 bg-[#e60000] hover:bg-red-700 text-white rounded-full font-bold text-sm transition-all">
                    <span class="material-symbols-outlined text-sm align-middle mr-1">dashboard</span>
                    ไป Dashboard
                </button>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes fade-in { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
</style>

<div id="faqModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeFaqModal()"></div>
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative w-full max-w-lg bg-white p-6 rounded-2xl" style="animation: fade-in 0.2s ease-out;">
            <h3 class="text-xl font-bold text-gray-800 mb-4" id="faqModalTitle">เพิ่มคำถามใหม่</h3>
            <form id="faqForm">
                <input type="hidden" name="id" id="faqId">
                <div class="space-y-4">
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">คำถาม</label>
                        <input type="text" name="question" id="faqQuestion" class="w-full font-bold bg-gray-100 border-none rounded-full px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000]" required>
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">คำตอบ</label>
                        <textarea name="answer" id="faqAnswer" rows="4" class="w-full bg-gray-100 border-none rounded-xl px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000] resize-none" required></textarea>
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">ลำดับ</label>
                        <input type="number" name="sort_order" id="faqSort" value="0" class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000]">
                    </div>
                </div>
                <div class="flex gap-3 mt-6">
                    <button type="button" onclick="closeFaqModal()" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-600 py-3 rounded-full font-bold text-sm transition-all">ยกเลิก</button>
                    <button type="submit" class="flex-1 bg-[#e60000] hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all">บันทึก</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.js"></script>

<script>
// --- TAB SYSTEM ---
function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    const activeBtn = document.getElementById(`tab-${tab}`);
    if(activeBtn) activeBtn.classList.add('active'); 

    document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
    const targetContent = document.getElementById(`content-${tab}`);
    if(targetContent) targetContent.classList.remove('hidden');

    const saveArea = document.getElementById('saveActionArea');
    if(saveArea) {
        if (tab === 'faq') {
            saveArea.classList.add('hidden');
            loadFaqs();
        } else {
            saveArea.classList.remove('hidden');
        }
    }
}

// --- INITIALIZATION ---
$(document).ready(function() {
    $('.summernote').summernote({
        placeholder: 'ระบุรายละเอียด...',
        tabsize: 2,
        height: 300,
        toolbar: [
          ['style', ['style', 'bold', 'italic', 'underline', 'clear']],
          ['para', ['ul', 'ol', 'paragraph']],
          ['insert', ['link', 'hr']],
          ['view', ['fullscreen', 'codeview']]
        ]
    });
    loadSettings();
    initShippingListeners();
});

// --- SHIPPING SETTINGS LISTENERS ---
function initShippingListeners() {
    // Live update summary
    const rateInput = document.querySelector('[name="shipping_rate_per_kg"]');
    const baseInput = document.querySelector('[name="shipping_base_fee"]');
    const thresholdInput = document.querySelector('[name="shipping_free_threshold"]');
    
    if (rateInput) {
        rateInput.addEventListener('input', updateShippingSummary);
    }
    if (baseInput) {
        baseInput.addEventListener('input', updateShippingSummary);
    }
    if (thresholdInput) {
        thresholdInput.addEventListener('input', updateShippingSummary);
    }
    
    // Toggle free shipping settings
    const toggleCheckbox = document.getElementById('enableFreeShipping');
    const settingsDiv = document.getElementById('freeShippingSettings');
    
    if (toggleCheckbox && settingsDiv) {
        toggleCheckbox.addEventListener('change', function() {
            if (this.checked) {
                settingsDiv.style.opacity = '1';
                settingsDiv.style.pointerEvents = 'auto';
            } else {
                settingsDiv.style.opacity = '0.4';
                settingsDiv.style.pointerEvents = 'none';
            }
        });
    }
}

function updateShippingSummary() {
    const rate = parseFloat(document.querySelector('[name="shipping_rate_per_kg"]')?.value) || 25;
    const base = parseFloat(document.querySelector('[name="shipping_base_fee"]')?.value) || 30;
    const threshold = parseFloat(document.querySelector('[name="shipping_free_threshold"]')?.value) || 1000;
    
    const summaryRate = document.getElementById('summaryRatePerKg');
    const summaryBase = document.getElementById('summaryBaseFee');
    const summaryThreshold = document.getElementById('summaryFreeThreshold');
    
    if (summaryRate) summaryRate.textContent = `฿${rate.toFixed(2)}/กก.`;
    if (summaryBase) summaryBase.textContent = `฿${base.toFixed(0)}`;
    if (summaryThreshold) summaryThreshold.textContent = `≥ ฿${threshold.toLocaleString()}`;
}

// --- SETTINGS LOGIC ---
function loadSettings() {
    const overlay = document.getElementById('loadingOverlay');
    if(overlay) overlay.classList.remove('hidden');
    
    fetch('api.php?action=get_settings')
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                const data = res.data;
                for (const [key, value] of Object.entries(data)) {
                    const input = document.querySelector(`[name="${key}"]`);
                    if(input && input.type !== 'file') {
                        if ($(input).hasClass('summernote')) {
                            $(input).summernote('code', value);
                        } else if(input.type === 'checkbox') {
                            input.checked = (value == '1');
                        } else {
                            input.value = value;
                        }
                    }
                }
                if(data.site_logo_url) document.getElementById('logoPreview').src = data.site_logo_url;
                if(data.site_main_banner_url) document.getElementById('bannerPreview').src = data.site_main_banner_url;
            }
        })
        .finally(() => { if(overlay) overlay.classList.add('hidden'); });
}

function saveSettings() {
    if(!confirm('ยืนยันบันทึกการตั้งค่าทั้งหมด?')) return;
    
    const btn = document.getElementById('btnSaveAll');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined animate-spin text-sm">refresh</span> กำลังบันทึก...';

    const form = document.getElementById('settingsForm');
    const formData = new FormData(form);

    // Handle Toggle Checkbox (ensure '0' is sent if unchecked)
    const aiToggle = document.getElementById('aiFeatureToggle');
    if (aiToggle && !aiToggle.checked) {
        formData.append('ai_feature_enable', '0');
    }

    // Handle Summernote content
    $('.summernote').each(function() {
        formData.set(this.name, $(this).summernote('code'));
    });

    fetch('api.php?action=save_settings', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                showSuccessModal();
            } else {
                alert('❌ Error: ' + res.message);
            }
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            loadSettings(); 
        });
}

function showSuccessModal() {
    document.getElementById('successModal').classList.remove('hidden');
}

function closeSuccessModal() {
    document.getElementById('successModal').classList.add('hidden');
}

function goToDashboard() {
    window.location.href = '../../index.php';
}

function previewImage(input, targetId) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) { document.getElementById(targetId).src = e.target.result; }
        reader.readAsDataURL(input.files[0]);
    }
}

// --- FAQ LOGIC ---
function loadFaqs() {
    const list = document.getElementById('faqList');
    fetch('api.php?action=list_faqs')
        .then(r => r.json())
        .then(res => {
            if(res.success && res.data.length > 0) {
                list.innerHTML = res.data.map(item => `
                    <div class="bg-gray-50 p-4 rounded-2xl border border-gray-100 flex justify-between items-start group hover:border-red-200 transition-colors">
                        <div>
                            <h4 class="font-bold text-gray-700">❓ ${item.question}</h4>
                            <p class="text-sm text-gray-500 mt-1">${item.answer}</p>
                        </div>
                        <div class="flex gap-2 opacity-50 group-hover:opacity-100 transition-opacity">
                            <button onclick='editFaq(${JSON.stringify(item)})' class="w-8 h-8 rounded-full bg-white text-blue-500 hover:bg-blue-50 flex items-center justify-center "><span class="material-symbols-outlined text-sm">edit</span></button>
                            <button onclick="deleteFaq(${item.id})" class="w-8 h-8 rounded-full bg-white text-red-500 hover:bg-red-50 flex items-center justify-center "><span class="material-symbols-outlined text-sm">delete</span></button>
                        </div>
                    </div>
                `).join('');
            } else {
                list.innerHTML = '<div class="text-center py-8 text-gray-400 bg-gray-50 rounded-xl border border-dashed border-slate-200">ยังไม่มีคำถามที่พบบ่อย</div>';
            }
        });
}

const modal = document.getElementById('faqModal');
const faqForm = document.getElementById('faqForm');

function openFaqModal() {
    faqForm.reset();
    document.getElementById('faqId').value = 0;
    document.getElementById('faqModalTitle').innerText = 'เพิ่มคำถามใหม่';
    modal.classList.remove('hidden');
}

function editFaq(item) {
    document.getElementById('faqId').value = item.id;
    document.getElementById('faqQuestion').value = item.question;
    document.getElementById('faqAnswer').value = item.answer;
    document.getElementById('faqSort').value = item.sort_order;
    document.getElementById('faqModalTitle').innerText = 'แก้ไขคำถาม';
    modal.classList.remove('hidden');
}

function closeFaqModal() { modal.classList.add('hidden'); }

faqForm.addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    fetch('api.php?action=save_faq', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.success) { closeFaqModal(); loadFaqs(); }
        });
});

function deleteFaq(id) {
    if(!confirm('ลบคำถามนี้?')) return;
    const fd = new FormData(); fd.append('id', id);
    fetch('api.php?action=delete_faq', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => { if(res.success) loadFaqs(); });
}

function toggleApiKeyVisibility(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.innerText = 'visibility_off';
    } else {
        input.type = 'password';
        icon.innerText = 'visibility';
    }
}
</script>