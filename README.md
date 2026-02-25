================================================================================
PROJECT: gpdemo.live — GP.PARTS (Premium Motorcycle Parts Marketplace)
================================================================================
VERSION: 4.1 (Enterprise Edition - Full Specification + Order First Update)
TYPE: Consignment & Fulfillment Marketplace (รับฝากขาย + คนกลาง + ตรวจสภาพ)
TECH STACK: 
  - Frontend: HTML5, Tailwind CSS (CDN), Vanilla JS / Alpine.js
  - Backend: PHP (Native 8.0+), PDO Driver
  - Database: MySQL / MariaDB
  - Server: Apache / Nginx
================================================================================

[PART 0: ADMIN UI/UX DESIGN SYSTEM (STRICT RULES)]
*** กฎเหล็กการออกแบบหน้า Admin (ห้ามหลุดธีม) ***

1. FORM INPUTS (ช่องกรอกข้อมูล):
   - Style: "Capsule Style" (แคปซูล)
   - Class หลัก: `w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all`
   - Focus State: ห้ามมี Border แข็ง ให้ใช้ `focus:ring-2 focus:ring-[#e60000] focus:bg-white`
   - Background: ต้องใช้ `bg-gray-100` (เทาอ่อน) เพื่อให้ Input จมลงไปใน Card สีขาว

2. BUTTONS (ปุ่มกด):
   - Shape: `rounded-full` (วงกลม/รี) ทุกกรณี
   - Primary Button (Save/Add): `bg-[#e60000]` (แดง GP) + `text-white` + `shadow-lg`
   - Secondary Button (Cancel/Back): `bg-white` + `border border-gray-200` + `text-gray-500`
   - Action Button (Edit/Delete): ปุ่มวงกลม `w-9 h-9` พื้นหลัง `bg-gray-100` ไอคอน `text-gray-500`

3. CARDS & CONTAINERS:
   - Card Shape: `rounded-[24px]` หรือ `rounded-3xl` (โค้งมนมากเป็นพิเศษ)
   - Card Style: `bg-white shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none`
   - Page Background: `bg-[#f8fafc]` (Slate-50) เพื่อให้ Card สีขาวเด่นขึ้นมา

================================================================================

[PART 1: PROJECT DIRECTORY STRUCTURE (UPDATED)]
โครงสร้างไฟล์จริง (Expanded for User Dashboard & Order Flow)

/gp-parts-project
├── /assets
│   ├── /css /js /images
│   └── /uploads                # Storage จริง
│       ├── /products           # รูปสินค้า (Full Res)
│       ├── /users              # รูปโปรไฟล์ User *** NEW
│       ├── /documents          # เอกสารแนบสินค้า (PDF/Docs)
│       ├── /kyc                # เอกสารยืนยันตัวตน Seller (บัตรปชช/หน้าสมุดบัญชี)
│       ├── /slips              # สลิปโอนเงิน (Buyer)
│       ├── /qc_reports         # รูป QC จาก Admin
│       └── /refunds            # หลักฐานการคืนเงิน
│
├── /config
│   ├── app.php                 # System Config (Fees, Timeouts)
│   └── database.php            # PDO Connection
│
├── /includes                   # Frontend Components
│   ├── functions.php           # Helper Functions
│   ├── header.php / footer.php
│   ├── auth.php                # Authentication Class
│   └── user_sidebar.php        # Component เมนูข้าง Dashboard สมาชิก *** NEW
│
├── /admin                      # ระบบหลังบ้าน (Theme แยก)
│   ├── index.php               # Dashboard
│   ├── login.php               # Login (Clean UI)
│   ├── /includes               # Components Admin
│   └── /modules                # แยกตามฟีเจอร์ (Module-Based)
│       ├── /users              # จัดการสมาชิก & KYC
│       ├── /products           # สินค้า & หมวดหมู่
│       ├── /orders             # คำสั่งซื้อ & QC
│       ├── /finance            # การเงิน, Wallet, ถอนเงิน
│       ├── /inventory          # คลังสินค้า & จัดส่ง
│       ├── /support            # Ticket & Refund
│       └── /content            # บทความ & Banner
│
│-- [CORE PAGES] --
├── index.php                   # Home
├── marketplace.php             # Search & Filter
├── product-detail.php          # รายละเอียด (Slider + QC + Escrow Info)
├── cart.php                    # ตะกร้าสินค้า (With Real-time Stock Check)
├── checkout.php                # ชำระเงิน (รองรับการจองก่อนจ่าย - Order First)
├── payment.php                 # หน้าแจ้งโอนเงินย้อนหลัง *** NEW
├── dashboard.php               # หน้าหลักสมาชิก (Stats Summary) *** NEW
├── orders.php                  # ประวัติการสั่งซื้อ + สถานะ (Layout ใหม่) *** NEW
├── profile.php                 # แก้ไขข้อมูลส่วนตัว *** NEW
├── seller-center.php           # หน้าจัดการร้านค้า (สำหรับ Seller)
└── ...

================================================================================

[PART 2: DATABASE SCHEMA DESIGN (ENTERPRISE + UPDATES)]
โครงสร้างฐานข้อมูลฉบับสมบูรณ์

1. users (สมาชิก)
   - id, email, password, role (buyer/seller/admin/super_admin)
   - name, avatar, phone, address_json (หรือ address TEXT)
   - profile_image (VARCHAR) *** NEW (สำหรับรูปโปรไฟล์ Dashboard)
   - wallet_balance (DECIMAL 10,2) -- ยอดเงินคงเหลือ
   - is_verified (Boolean) -- ผ่าน KYC หรือยัง
   - status (active, suspended)

2. seller_verifications (ระบบ KYC)
   - id, user_id
   - id_card_image, selfie_image
   - bank_name, bank_account_number, bank_book_image
   - status (pending, approved, rejected), admin_note

3. categories (หมวดหมู่)
   - id, parent_id, name_th, name_en, slug

4. products (สินค้า - Listing Based)
   - id, seller_id, category_id, brand_id
   - name, description, price, original_price
   - fulfillment_type (consignment, pre_listing)
   - condition_type, condition_percent
   - compatible_models (JSON)
   - status (ENUM: 'active', 'sold', 'hidden', 'reserved') *** UPDATED ('reserved' สำหรับจอง)
   - stock_status (available, reserved, in_warehouse, shipped)
   - is_verified (Boolean)

5. product_images & product_documents
   - เก็บรูปภาพและเอกสารแนบ (แยกตารางเพื่อ Performance)

6. orders (คำสั่งซื้อ) *** UPDATED STATUS ***
   - id, order_number, user_id
   - total_amount, shipping_cost, discount
   - shipping_address (JSON/TEXT), shipping_provider, tracking_number
   - status (ENUM):
     1. 'pending_payment'    (รอชำระเงิน - สถานะแรกเมื่อกดสั่งซื้อ) *** NEW Flow
     2. 'pending_slip_check' (รอตรวจสอบสลิป - เมื่อแนบสลิปแล้ว)
     3. 'paid'               (ตรวจสอบแล้ว/จ่ายแล้ว)
     4. 'warehouse_received' (ของถึงคลัง/รอ QC)
     5. 'qc_passed'          (ผ่าน QC/แพ็คของ)
     6. 'shipping'           (กำลังจัดส่ง)
     7. 'completed'          (สำเร็จ)
     8. 'cancelled'          (ยกเลิก)
   - slip_image (Nullable - รองรับการจ่ายทีหลัง)
   - payment_method (Default: 'transfer')

7. transactions (กระเป๋าเงิน & ธุรกรรม)
   - id, user_id, amount, fee_amount (ค่าธรรมเนียมที่หัก)
   - type (deposit, withdraw, sales_income, refund, fee_deduction)
   - reference_type, reference_id
   - status (pending, completed, rejected)
   - slip_image

8. withdrawals (รายการถอนเงิน)
   - id, user_id, amount, bank_account, status, admin_slip_image

9. refunds (ระบบคืนเงิน)
   - id, order_id, user_id, amount, reason, status, admin_slip_image

================================================================================

[PART 3: DEVELOPMENT ROADMAP (PHASED)]
แผนการพัฒนาตามลำดับความสำคัญ

--------------------------------------------------------------------------------
PHASE 1: CORE MARKETPLACE & ADMIN (Base System) ✅ DONE
--------------------------------------------------------------------------------
Objective: ให้ Admin ลงสินค้าและจัดการข้อมูลพื้นฐานได้
Tasks:
1. Admin Auth & UI System.
2. Product Management.
3. Category & Brand Management.
4. User Management.

--------------------------------------------------------------------------------
PHASE 2: SELLER SYSTEM & KYC (User System.csv)
--------------------------------------------------------------------------------
Objective: เปิดรับสมัคร Seller และยืนยันตัวตน
Tasks:
1. Seller Registration & Login.
2. KYC Form: อัปโหลดบัตรปชช., สมุดบัญชี.
3. Admin KYC Check: หน้าตรวจเอกสาร กด Approve/Reject.
4. Seller Dashboard: ดูรายการสินค้าของตัวเอง, สถานะสินค้า.

--------------------------------------------------------------------------------
PHASE 3: BUYER & ORDER FLOW (UPDATED: Order First) ✅ IMPLEMENTED
--------------------------------------------------------------------------------
Objective: สั่งจองก่อนได้ -> จ่ายเงินทีหลัง -> แจ้งโอน
Tasks:
1. Frontend Marketplace: Search, Filter, Product Detail.
2. Cart (With Real-time Stock Check): เช็คสินค้าก่อนจ่ายเงิน.
3. Checkout Flow (Revised):
   - กดสั่งซื้อได้เลยโดยไม่ต้องแนบสลิป (Status: pending_payment).
   - ตัดสต็อกสินค้าชั่วคราว (Status: reserved).
4. Payment Notification:
   - หน้า 'payment.php' สำหรับแจ้งโอนเงินย้อนหลัง.
   - หน้า 'orders.php' (Dashboard) สำหรับดูสถานะและกดแจ้งโอน.
5. Admin Check: ตรวจสลิปและ Approve.

--------------------------------------------------------------------------------
PHASE 4: FULFILLMENT & OPERATIONS (Inventory/Shipping/QC)
--------------------------------------------------------------------------------
Objective: จัดการของหลังบ้าน (คลังสินค้า)
Tasks:
1. Inventory Status Flow:
   - แจ้งเตือน Seller ให้ส่งของเมื่อมี Order.
   - ปุ่ม "รับของเข้าคลัง" (Scan Barcode/QR).
   - หน้า QC Checklist (ติ๊กผ่าน/ไม่ผ่าน).
2. Shipping:
   - พิมพ์ใบปะหน้า (Packing List).
   - กรอกเลข Tracking -> แจ้งเตือนลูกค้า.

--------------------------------------------------------------------------------
PHASE 5: FINANCE & WALLET (Wallet/Fee/Refund.csv)
--------------------------------------------------------------------------------
Objective: จัดการเงิน รายได้ และค่าธรรมเนียม
Tasks:
1. Wallet System:
   - Logic หัก GP (ค่าธรรมเนียม) อัตโนมัติเมื่อ Order Complete.
   - บันทึกลงตาราง `transactions`.
2. Withdrawal System:
   - Seller กดถอนเงิน.
   - Admin เห็นยอด -> โอนนอกรอบ -> อัปโหลดสลิป -> ตัดยอด Wallet.
3. Refund System:
   - ปุ่ม Refund (คืนเงินบางส่วน/เต็มจำนวน) กรณีของมีปัญหา.

================================================================================
[PART 4: SYSTEM CONFIGURATION (Configurable Logic)]
ค่าคงที่ที่ต้องปรับจูนได้ในไฟล์ `config/app.php`

1. Fees (ค่าธรรมเนียม):
   - `COMMISSION_RATE`: 5-10% (หักจากราคาสินค้า).
   - `WITHDRAWAL_FEE`: ค่าธรรมเนียมการถอน (บาท).

2. Timeouts (เวลาจำกัด):
   - `PAYMENT_TIMEOUT`: 60 นาที หรือ 24 ชม. (ถ้าไม่จ่ายตัดออเดอร์คืนสต็อก).
   - `SHIPPING_DEADLINE`: 3 วัน (Seller ต้องส่งของเข้าคลัง).
   - `AUTO_CONFIRM`: 3 วัน (หลังของถึงมือลูกค้า ถ้าไม่แย้ง ถือว่ารับของ).

3. Shipping:
   - `SHIPPING_RATES`: Logic คำนวณค่าส่ง (ตามน้ำหนัก/ขนาด).
================================================================================








## 💰 ระบบการเงินและเบิกจ่าย (Finance & Seller Payout System)

ระบบ Finance ถูกออกแบบมาเพื่อจัดการเรื่องการจ่ายเงินให้กับร้านค้า (Seller Payout) โดยเฉพาะ โดยมี Logic การทำงานที่รัดกุมเพื่อป้องกันข้อผิดพลาดทางการเงิน

### 🔄 หลักการทำงาน (Workflow)

1. **เงื่อนไขการเกิดยอดเงิน (Earning Trigger)**
   - ยอดเงินรายรับของร้านค้า (`seller_earning`) จะถูกบันทึกทันทีที่มีการสั่งซื้อ
   - สถานะเริ่มต้นของการเบิกจ่ายคือ `payout_status = 'pending'`

2. **การกรองข้อมูลเพื่อจ่ายเงิน (Payout Filtering)**
   - ระบบจะแสดงรายการในหน้า Finance ก็ต่อเมื่อ:
     - **ออเดอร์สำเร็จ (`status = 'completed'`):** ต้องเป็นออเดอร์ที่ลูกค้าได้รับของแล้วหรือแอดมินปิดงานแล้วเท่านั้น เพื่อป้องกันการจ่ายเงินให้ออเดอร์ที่มีปัญหา
     - **ยังไม่เคยจ่าย (`payout_status = 'pending'`):** ป้องกันการโอนซ้ำ

3. **รูปแบบการแสดงผล (Data Representation)**
   - **Group by Order:** ระบบจะแยกรายการตาม "เลข Order + ร้านค้า"
     - เช่น 1 ออเดอร์ หากมีสินค้าจาก 2 ร้านค้า ระบบจะแยกเป็น 2 รายการเบิกจ่ายให้แอดมินเห็นชัดเจน
   - **Search & Filter:** สามารถค้นหาด้วย เลข Order, ชื่อร้านค้า, ชื่อบัญชี และกรองดูตามช่วงวันที่ หรือสถานะ (รอโอน/โอนแล้ว) ได้

4. **ขั้นตอนการเบิกจ่าย (Admin Process)**
   - Admin ตรวจสอบรายการในหน้า `Finance > Index`
   - คลิก "แจ้งโอน" เพื่อเข้าสู่หน้า `Detail`
   - ตรวจสอบยอดเงินสุทธิ และเลขบัญชีปลายทาง
   - ทำการโอนเงินจริงผ่านธนาคาร (External Banking App)
   - กลับมากด **"ยืนยันการโอน"** ในระบบ และบันทึก Note (เช่น เวลาโอน)
   - ระบบจะเปลี่ยนสถานะสินค้าทั้งหมดในออเดอร์นั้นเป็น `paid` และบันทึกเวลา `payout_date`

### 🛠️ โครงสร้าง Database ที่เกี่ยวข้อง

- **order_items**
  - `seller_earning` (Decimal): ยอดเงินสุทธิที่ร้านค้าจะได้รับ (ราคาขาย - GP)
  - `payout_status` (Enum): 'pending', 'paid'
  - `payout_date` (DateTime): วันที่แอดมินกดโอนเงิน
  - `commission_fee` (Decimal): ค่า GP ที่ระบบหักไว้

- **orders**
  - `status`: ต้องเป็น 'completed' เท่านั้น ข้อมูลถึงจะไปปรากฏในโมดูล Finance

### ⚠️ ข้อควรระวัง
- **ห้ามแก้ไข Database โดยตรง:** โดยเฉพาะฟิลด์ `payout_status` เพราะอาจทำให้ข้อมูลยอดเงินในระบบไม่ตรงกับการโอนจริง
- **การ Refund:** หากมีการคืนเงินลูกค้าหลังจากกด Paid ไปแล้ว ต้องดำเนินการ Manual (เพราะเงินถูกโอนออกจากระบบไปแล้ว)