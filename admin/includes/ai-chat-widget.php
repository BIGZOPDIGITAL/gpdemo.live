<!-- GP.Parts AI Assistant - Frontend Widget (Admin-inspired) -->
<!-- File: includes/ai-chat-widget.php -->

<style>
/* === GP AI Frontend - Admin Design System === */

/* Prevent zoom on mobile when chat is open */
body.gp-chat-active {
    -webkit-text-size-adjust: 100%;
    -moz-text-size-adjust: 100%;
    -ms-text-size-adjust: 100%;
    text-size-adjust: 100%;
    touch-action: manipulation;
}

#gp-ai-container {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 9999;
    font-family: -apple-system, BlinkMacSystemFont, 'Noto Sans Thai', sans-serif;
    -webkit-text-size-adjust: 100%;
    -moz-text-size-adjust: 100%;
    -ms-text-size-adjust: 100%;
    text-size-adjust: 100%;
}

/* Mobile Backdrop Overlay */
.gp-mobile-backdrop {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 9998;
    opacity: 0;
    transition: opacity 0.3s;
}

@media (max-width: 768px) {
    .gp-mobile-backdrop.active {
        display: block;
        opacity: 1;
    }
}

/* Chat Window - Responsive Design */
#gp-chat-window {
    position: absolute;
    bottom: 90px;
    right: 0;
    width: 420px;
    max-width: calc(100vw - 32px);
    height: 650px;
    max-height: calc(100vh - 120px);
    background: white;
    border-radius: 24px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    overflow: hidden;
    opacity: 0;
    transform: scale(0.9) translateY(20px);
    pointer-events: none;
    transition: all 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
}

/* Mobile Fullscreen Mode */
@media (max-width: 768px) {
    #gp-chat-window {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        width: 100vw;
        max-width: 100vw;
        height: 100vh;
        max-height: 100vh;
        border-radius: 0;
        transform: translateY(100%);
        box-shadow: none;
        -webkit-text-size-adjust: 100%;
        touch-action: pan-y;
        overflow: hidden;
    }
    
    #gp-chat-window.active {
        transform: translateY(0);
    }
}

#gp-chat-window.active {
    opacity: 1;
    transform: scale(1) translateY(0);
    pointer-events: all;
}

/* Header */
.gp-chat-header {
    background: linear-gradient(135deg, #E31E24 0%, #c41a1f 100%);
    padding: 20px 24px;
    position: relative;
    overflow: hidden;
}

/* Mobile Safe Area */
@media (max-width: 768px) {
    .gp-chat-header {
        padding: max(20px, env(safe-area-inset-top)) 24px 20px;
    }
}

/* Messages Container */
#gp-chat-content {
    height: calc(100% - 210px);
    overflow-y: auto;
    padding: 24px;
    background: #fdfdfd;
    scroll-behavior: smooth;
}

/* Mobile Full Height */
@media (max-width: 768px) {
    #gp-chat-content {
        height: calc(100vh - 240px - env(safe-area-inset-top) - env(safe-area-inset-bottom));
        padding: 16px;
    }
}

#gp-chat-content::-webkit-scrollbar { width: 5px; }
#gp-chat-content::-webkit-scrollbar-track { background: transparent; }
#gp-chat-content::-webkit-scrollbar-thumb { background: rgba(227, 30, 36, 0.15); border-radius: 10px; }

/* Message Bubbles - Admin Style */
.gp-message {
    margin-bottom: 20px;
    animation: fadeIn 0.3s ease-out;
}

@media (max-width: 768px) {
    .gp-message {
        margin-bottom: 16px;
    }
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* User Message */
.gp-message-user {
    display: flex;
    justify-content: flex-end;
}

.gp-message-user .bubble {
    background: #E31E24;
    color: white;
    padding: 12px 20px;
    border-radius: 20px;
    border-top-right-radius: 4px;
    max-width: 80%;
    font-size: 14px;
    line-height: 1.6;
    box-shadow: 0 2px 8px rgba(227, 30, 36, 0.15);
}

@media (max-width: 768px) {
    .gp-message-user .bubble {
        padding: 10px 16px;
        font-size: 13px;
        max-width: 85%;
    }
}

/* AI Message - with Robot Avatar */
.gp-message-ai {
    display: flex;
    gap: 12px;
    align-items: flex-start;
}

@media (max-width: 768px) {
    .gp-message-ai {
        gap: 10px;
    }
}

.gp-robot-avatar {
    width: 40px;
    height: 40px;
    min-width: 40px;
    background: white;
    border: 1px solid #f3f4f6;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    color: #E31E24;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}

@media (max-width: 768px) {
    .gp-robot-avatar {
        width: 36px;
        height: 36px;
        min-width: 36px;
        font-size: 16px;
    }
}

.gp-message-ai .content {
    flex: 1;
}

.gp-message-ai .bubble {
    background: white;
    color: #374151;
    padding: 14px 20px;
    border-radius: 20px;
    border-top-left-radius: 4px;
    font-size: 14px;
    line-height: 1.7;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    border: 1px solid #f3f4f6;
}

@media (max-width: 768px) {
    .gp-message-ai .bubble {
        padding: 10px 16px;
        font-size: 13px;
    }
}

/* Typing Indicator */
.gp-typing {
    display: inline-flex;
    gap: 4px;
    padding: 14px 20px;
    background: white;
    border-radius: 20px;
    border: 1px solid #f3f4f6;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}

.typing-dot {
    width: 7px;
    height: 7px;
    background: #cbd5e1;
    border-radius: 50%;
    animation: typingBounce 1.4s infinite ease-in-out;
}

.typing-dot:nth-child(1) { animation-delay: -0.32s; }
.typing-dot:nth-child(2) { animation-delay: -0.16s; }

@keyframes typingBounce {
    0%, 80%, 100% { transform: scale(0); opacity: 0.5; }
    40% { transform: scale(1); opacity: 1; }
}

/* Robot Shake Animation */
.robot-thinking {
    animation: robotShake 1.5s ease-in-out infinite;
    transform-origin: center bottom;
}

@keyframes robotShake {
    0%, 100% { transform: rotate(0deg); }
    10% { transform: rotate(-5deg); }
    30% { transform: rotate(5deg); }
    50% { transform: rotate(-3deg); }
    70% { transform: rotate(3deg); }
    90% { transform: rotate(0deg); }
}

/* Suggestions - Capsule Pills */
.gp-suggestions {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: 12px;
}

@media (max-width: 768px) {
    .gp-suggestions {
        gap: 6px;
        margin-top: 10px;
    }
}

.gp-suggestion-btn {
    background: white;
    border: 1px solid #e5e7eb;
    color: #374151;
    padding: 10px 18px;
    border-radius: 30px;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
    transition: all 0.2s;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
}

@media (max-width: 768px) {
    .gp-suggestion-btn {
        padding: 9px 15px;
        font-size: 12px;
    }
}

.gp-suggestion-btn:hover {
    background: #fff5f5;
    border-color: #E31E24;
    color: #E31E24;
    transform: translateY(-1px);
}

.gp-suggestion-btn::before {
    content: '💡 ';
}

/* Quick Actions */
.gp-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
}

@media (max-width: 768px) {
    .gp-actions {
        gap: 6px;
        margin-top: 10px;
    }
}

.gp-action-btn {
    background: #E31E24;
    color: white;
    padding: 9px 16px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(227, 30, 36, 0.2);
    text-decoration: none;
}

@media (max-width: 768px) {
    .gp-action-btn {
        padding: 8px 14px;
        font-size: 11px;
    }
}

.gp-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(227, 30, 36, 0.3);
}

/* Input Area - Capsule Style */
.gp-input-wrapper {
    background: #f8fafc;
    border-top: 1px solid #edf2f7;
    padding: 20px 24px;
}

/* Mobile Safe Area Bottom */
@media (max-width: 768px) {
    .gp-input-wrapper {
        padding: 16px 20px max(16px, env(safe-area-inset-bottom));
    }
}

.gp-input-form {
    position: relative;
    background: #f1f3f5;
    border-radius: 30px;
    padding: 5px 5px 5px 20px;
    border: 1px solid #e9ecef;
    transition: all 0.2s;
}

.gp-input-form:focus-within {
    background: white;
    border-color: rgba(227, 30, 36, 0.3);
    box-shadow: 0 0 0 3px rgba(227, 30, 36, 0.08);
}

.gp-input {
    width: 100%;
    background: transparent;
    border: none;
    padding: 12px 56px 12px 0;
    font-size: 14px;
    color: #374151;
    font-family: inherit;
}

@media (max-width: 768px) {
    .gp-input {
        padding: 11px 52px 11px 0;
        font-size: 16px; /* Prevent iOS auto-zoom */
        -webkit-text-size-adjust: 100%;
    }
}

.gp-input:focus {
    outline: none;
}

.gp-input::placeholder {
    color: #9ca3af;
}

/* Submit Button - Rounded */
.gp-submit-btn {
    position: absolute;
    right: 5px;
    top: 50%;
    transform: translateY(-50%);
    width: 44px;
    height: 44px;
    background: #E31E24;
    color: white;
    border: none;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(227, 30, 36, 0.25);
}

.gp-submit-btn:hover {
    transform: translateY(-50%) scale(1.05);
}

.gp-submit-btn:active {
    transform: translateY(-50%) scale(0.95);
}

/* Floating Button - Robot */
.gp-float-btn {
    width: 50px;
    height: 50px;
    background: #E31E24;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    box-shadow: 0 8px 24px rgba(227, 30, 36, 0.3);
    transition: all 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
    position: relative;
    border: none;
    font-size: 20px;
}

/* Hide floating button on mobile when chat is open */
@media (max-width: 768px) {
    .gp-float-btn.active {
        opacity: 0;
        pointer-events: none;
        transform: scale(0);
    }
}

.gp-float-btn:hover {
    transform: scale(1.08);
    box-shadow: 0 12px 32px rgba(227, 30, 36, 0.4);
}

.gp-float-btn.active .gp-icon-robot {
    display: none;
}

.gp-float-btn.active .gp-icon-close {
    display: block;
}

.gp-icon-close {
    display: none;
    font-size: 24px;
}


/* Robot Icon Animation - เบาๆน่ารัก */
.gp-icon-robot {
    animation: robotNod 3s ease-in-out infinite;
    transform-origin: center center;
}

@keyframes robotNod {
    0%, 100% { transform: rotate(0deg); }
    10% { transform: rotate(-8deg); }
    20% { transform: rotate(8deg); }
    30% { transform: rotate(-6deg); }
    40% { transform: rotate(6deg); }
    50%, 90% { transform: rotate(0deg); }
}

/* หรือถ้าอยากให้ส่ายแบบหยุดเด้งเบาๆ */
.gp-icon-robot {
    animation: robotGentle 4s ease-in-out infinite;
    transform-origin: center center;
}

.gp-float-btn:hover .gp-icon-robot {
    animation-play-state: paused;
}

@keyframes robotGentle {
    0%, 100% { transform: rotate(0deg) scale(1); }
    5% { transform: rotate(-5deg) scale(1.05); }
    15% { transform: rotate(5deg) scale(1.05); }
    25% { transform: rotate(-3deg) scale(1); }
    35% { transform: rotate(3deg) scale(1); }
    45% { transform: rotate(0deg) scale(1); }
    /* พัก 55% */
}


/* Badge */
.gp-badge {
    position: absolute;
    top: -2px;
    right: -2px;
    min-width: 20px;
    height: 20px;
    background: #10b981;
    color: white;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 700;
    padding: 0 5px;
    animation: badgeBounce 2s infinite;
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.4);
}

@keyframes badgeBounce {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-4px); }
}

/* Welcome Card */
.gp-welcome {
    background: linear-gradient(135deg, #fef2f2 0%, #ffffff 100%);
    border-left: 0px solid #E31E24;
    padding: 18px;
    border-radius: 16px;
    margin-bottom: 20px;
}

@media (max-width: 768px) {
    .gp-welcome {
        padding: 14px;
        border-radius: 12px;
        margin-bottom: 16px;
    }
}

.gp-welcome-title {
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 10px;
    font-size: 16px;
}

@media (max-width: 768px) {
    .gp-welcome-title {
        font-size: 15px;
        margin-bottom: 8px;
    }
}
    font-size: 15px;
}

.gp-welcome-text {
    color: #6b7280;
    font-size: 13px;
    line-height: 1.7;
}

.gp-welcome-text ul {
    margin-top: 8px;
    padding-left: 4px;
    list-style: none;
}

.gp-welcome-text li {
    padding: 4px 0;
}

/* Error Message */
.gp-error {
    background: #fee2e2;
    border-left: 0px solid #dc2626;
    color: #991b1b;
    padding: 14px 18px;
    border-radius: 12px;
    font-size: 13px;
}
</style>

<!-- Mobile Backdrop Overlay -->
<div id="gp-mobile-backdrop" class="gp-mobile-backdrop"></div>

<!-- AI Assistant HTML -->
<div id="gp-ai-container">
    <!-- Chat Window -->
    <div id="gp-chat-window" class="hidden">
        <!-- Header -->
        <div class="gp-chat-header">
            <div class="flex items-center justify-between relative z-10">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-white/20 backdrop-blur-sm rounded-full flex items-center justify-center">
                        <i class="fas fa-robot text-white text-xl"></i>
                    </div>
                    <div>
                        <div class="text-white font-bold text-base">
                            GP ASSISTANT
                            <span class="text-xs bg-white/20 px-2 py-0.5 rounded-full ml-1">PRO</span>
                        </div>
                        <div class="text-white/80 text-xs flex items-center gap-2 mt-1">
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-green-400"></span>
                            </span>
                            ผู้ช่วย GP Parts
                        </div>
                    </div>
                </div>
                <button onclick="toggleGPChat()" class="hover:bg-white/10 rounded-full p-2 transition-colors">
                    <i class="fas fa-times text-white"></i>
                </button>
            </div>
        </div>

        <!-- Messages -->
        <div id="gp-chat-content">
            <!-- Welcome Message -->
            <div class="gp-welcome">
                <div class="gp-welcome-title">สวัสดีครับ! ผมคือผู้ช่วย GP Parts</div>
                <div class="gp-welcome-text">
                    <ul>
                        <li>• หาอะไหล่และแนะนำสินค้า</li>
                        <li>• เช็คราคาและสินค้าในสต็อก</li>
                        <li>• ตอบคำถามเกี่ยวกับรถมอเตอร์ไซค์</li>
                    </ul>
                </div>
            </div>

            <!-- Initial Suggestions -->
            <div class="gp-suggestions" id="gp-initial-suggestions">
                <button class="gp-suggestion-btn" onclick="askQuestion('หาโช้ค Ohlins สำหรับ XMAX')">
                    หาโช้ค Ohlins สำหรับ XMAX
                </button>
                <button class="gp-suggestion-btn" onclick="askQuestion('แนะนำอะไหล่แต่ง PCX 160')">
                    แนะนำอะไหล่แต่ง PCX 160
                </button>
                <button class="gp-suggestion-btn" onclick="askQuestion('ราคาปั๊ม Brembo อยู่ที่เท่าไหร่')">
                    ราคาปั๊ม Brembo อยู่ที่เท่าไหร่
                </button>
            </div>
        </div>

        <!-- Input -->
        <div class="gp-input-wrapper">
            <form id="gp-ai-form" onsubmit="sendGPQuery(event)" class="gp-input-form">
                <input 
                    type="text" 
                    id="gp-user-input" 
                    class="gp-input"
                    placeholder="พิมพ์คำถามของคุณ..."
                    autocomplete="off"
                    maxlength="500"
                >
                <button type="submit" class="gp-submit-btn">
                    <i class="fas fa-arrow-up"></i>
                </button>
            </form>
            <div class="text-center mt-2 text-xs text-gray-400">
                AI อาจมีข้อผิดพลาด โปรดตรวจสอบข้อมูล
            </div>
        </div>
    </div>

    <!-- Floating Button -->
    <button onclick="toggleGPChat()" class="gp-float-btn" id="gp-float-btn">
        <i class="fas fa-robot gp-icon-robot"></i>
        <i class="fas fa-times gp-icon-close"></i>
        <div class="gp-badge" id="gp-badge">AI</div>
    </button>
</div>

<script>
// GP AI Assistant - JavaScript
class GPAIAssistant {
    constructor() {
        this.chatWindow = document.getElementById('gp-chat-window');
        this.chatContent = document.getElementById('gp-chat-content');
        this.inputField = document.getElementById('gp-user-input');
        this.floatBtn = document.getElementById('gp-float-btn');
        this.badge = document.getElementById('gp-badge');
        
        this.isOpen = false;
        this.messageCount = 0;
        
        this.init();
    }
    
    init() {
        setTimeout(() => {
            if (this.badge) this.badge.style.display = 'none';
        }, 5000);
    }
    
    toggle() {
        this.isOpen = !this.isOpen;
        const backdrop = document.getElementById('gp-mobile-backdrop');
        const isMobile = window.innerWidth <= 768;
        
        if (this.isOpen) {
            this.chatWindow.classList.remove('hidden');
            setTimeout(() => {
                this.chatWindow.classList.add('active');
            }, 10);
            this.floatBtn.classList.add('active');
            this.inputField.focus();
            
            // Mobile: Show backdrop and prevent body scroll
            if (isMobile && backdrop) {
                backdrop.classList.add('active');
                document.body.style.overflow = 'hidden';
                document.body.classList.add('gp-chat-active');
            }
            
            if (this.messageCount > 0) {
                const initialSugg = document.getElementById('gp-initial-suggestions');
                if (initialSugg) initialSugg.style.display = 'none';
            }
        } else {
            this.chatWindow.classList.remove('active');
            setTimeout(() => {
                this.chatWindow.classList.add('hidden');
            }, 300);
            this.floatBtn.classList.remove('active');
            
            // Mobile: Hide backdrop and restore body scroll
            if (backdrop) {
                backdrop.classList.remove('active');
                document.body.style.overflow = '';
                document.body.classList.remove('gp-chat-active');
            }
        }
    }
    
    addUserMessage(text) {
        const msgDiv = document.createElement('div');
        msgDiv.className = 'gp-message gp-message-user';
        msgDiv.innerHTML = `<div class="bubble">${this.escapeHtml(text)}</div>`;
        this.chatContent.appendChild(msgDiv);
        this.scrollToBottom();
    }
    
    addAIMessage(text, suggestions = [], quickActions = []) {
        const msgDiv = document.createElement('div');
        msgDiv.className = 'gp-message gp-message-ai';
        
        let html = '<div class="gp-robot-avatar"><i class="fas fa-robot"></i></div>';
        html += '<div class="content">';
        html += `<div class="bubble">${this.formatText(text)}</div>`;
        
        if (suggestions.length > 0) {
            html += '<div class="gp-suggestions">';
            suggestions.forEach(sugg => {
                html += `<button class="gp-suggestion-btn" onclick="askQuestion('${this.escapeHtml(sugg)}')">${this.escapeHtml(sugg)}</button>`;
            });
            html += '</div>';
        }
        
        if (quickActions.length > 0) {
            html += '<div class="gp-actions">';
            quickActions.forEach(action => {
                html += `<a href="${action.url}" class="gp-action-btn">${action.label}</a>`;
            });
            html += '</div>';
        }
        
        html += '</div>';
        
        msgDiv.innerHTML = html;
        this.chatContent.appendChild(msgDiv);
        this.scrollToBottom();
        this.messageCount++;
    }
    
    addTypingIndicator() {
        const typingDiv = document.createElement('div');
        typingDiv.className = 'gp-message gp-message-ai';
        typingDiv.id = 'gp-typing';
        typingDiv.innerHTML = '<div class="gp-robot-avatar robot-thinking"><i class="fas fa-robot"></i></div><div class="gp-typing"><div class="typing-dot"></div><div class="typing-dot"></div><div class="typing-dot"></div></div>';
        this.chatContent.appendChild(typingDiv);
        this.scrollToBottom();
    }
    
    removeTypingIndicator() {
        const typing = document.getElementById('gp-typing');
        if (typing) typing.remove();
    }
    
    addErrorMessage(text) {
        const msgDiv = document.createElement('div');
        msgDiv.className = 'gp-message gp-message-ai';
        msgDiv.innerHTML = '<div class="gp-robot-avatar"><i class="fas fa-robot"></i></div><div class="gp-error">' + this.escapeHtml(text) + '</div>';
        this.chatContent.appendChild(msgDiv);
        this.scrollToBottom();
    }
    
    scrollToBottom() {
        this.chatContent.scrollTop = this.chatContent.scrollHeight;
    }
    
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    formatText(text) {
        text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/\*(.*?)\*/g, '<em>$1</em>');
        text = text.replace(/\n/g, '<br>');
        return text;
    }
}

const gpAI = new GPAIAssistant();

// Backdrop click handler - Close chat on mobile
document.addEventListener('DOMContentLoaded', () => {
    const backdrop = document.getElementById('gp-mobile-backdrop');
    if (backdrop) {
        backdrop.addEventListener('click', () => {
            if (gpAI.isOpen && window.innerWidth <= 768) {
                gpAI.toggle();
            }
        });
    }
});

function toggleGPChat() {
    gpAI.toggle();
}

function askQuestion(question) {
    gpAI.inputField.value = question;
    sendGPQuery(new Event('submit'));
}

async function sendGPQuery(e) {
    e.preventDefault();
    
    const query = gpAI.inputField.value.trim();
    if (!query) return;
    
    const initialSugg = document.getElementById('gp-initial-suggestions');
    if (initialSugg) initialSugg.style.display = 'none';
    
    gpAI.addUserMessage(query);
    gpAI.inputField.value = '';
    
    gpAI.addTypingIndicator();
    
    try {
        const formData = new FormData();
        formData.append('query', query);
        
        const response = await fetch('/api/ai-assistant.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        gpAI.removeTypingIndicator();
        
        if (data.error) {
            gpAI.addErrorMessage(data.answer);
        } else {
            gpAI.addAIMessage(
                data.answer, 
                data.suggestions || [], 
                data.quick_actions || []
            );
        }
    } catch (error) {
        gpAI.removeTypingIndicator();
        gpAI.addErrorMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ กรุณาลองใหม่อีกครั้ง');
        console.error('AI Error:', error);
    }
}
</script>