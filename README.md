# E-Order — ระบบจัดเก็บคำสั่ง

โปรเจกต์ประกอบด้วย:
- **Backend:** PHP + MySQL (รันบน XAMPP / Apache) อยู่ที่ `backend/`
- **Frontend:** React + Vite + Tailwind CSS อยู่ที่ `frontend/`
- **ไฟล์อัปโหลด:** เก็บไว้ที่ `backend/uploads/`

---

## วิธีรันแบบ Development

1. **เปิด XAMPP**
   - กด Start ทั้ง **Apache** และ **MySQL**
   - ตำแหน่งโปรเจกต์ควรอยู่ที่ `c:\xampp\htdocs\e_order`

2. **ตรวจสอบฐานข้อมูล**
   - ต้องมีทั้งฐานข้อมูล `e_order` และ `e_order_test`
   - ค่าเชื่อมต่อ MySQL ตั้งไว้ที่ `backend/.env` (ดูตัวอย่างใน `backend/.env.example`)

3. **รัน Frontend**
   ```powershell
   cd frontend
   npm install   # ทำเฉพาะตอนติดตั้งครั้งแรกหรือเพิ่ม package
   npm run dev
   ```
   เปิดใช้งานที่ `http://localhost:5173`

---

## การสลับฐานข้อมูลและ API (Dev vs Prod)

ไฟล์ `backend/api/db.php` สลับฐานข้อมูลให้อัตโนมัติตาม `Origin` ของเบราว์เซอร์:

| สภาพแวดล้อม | Frontend config | API Endpoint | ฐานข้อมูลที่ใช้ |
| --- | --- | --- | --- |
| **Development** (`http://localhost:5173` / ngrok) | `frontend/.env.development` | `http://localhost/e_order/backend/api/dev/api_dev.php` | **`e_order_test`** |
| **Production** (build แล้ว) | `frontend/.env.production` | `/e_order/backend/api/` (rewrite ไป `prod/index.php`) | **`e_order`** |
| **CLI** (เช่นรันสคริปต์ PHP) | — | — | อ่าน `DB_NAME` จาก `backend/.env` |

ตัวแปรฝั่ง Frontend ที่ใช้งานจริง:
- `VITE_API_BASE_URL`
- `VITE_BACKEND_ROOT_URL`

---

## การตั้งฐานข้อมูลใหม่ (กรณีย้ายเครื่อง / DB หาย)

1. Import ไฟล์ `backend/schema.sql` ผ่าน phpMyAdmin (หรือ MySQL CLI) เพื่อสร้างฐานข้อมูล `e_order` พร้อมตาราง `users` และ `commands`
2. สร้าง `e_order_test` โดยใน phpMyAdmin เลือก **`e_order`** → แท็บ **Operations** → **Copy database to** `e_order_test` → ติ๊ก **CREATE DATABASE before copying** → กด **Go**
   > **ข้อควรระวัง:** ห้ามก๊อปโฟลเดอร์ไฟล์ใน `C:\xampp\mysql\data\` มาวางตรง ๆ เพราะอาจเกิด error `1932 Table ... doesn't exist in engine`
3. สร้างบัญชีผู้ใช้สำหรับ Login (รันจาก root ของโปรเจกต์):
   ```powershell
   php backend/scripts/create_user.php
   ```
   *(แก้ไข username/password ใน `backend/scripts/create_user.php` ก่อนรันได้)*

---

## การ Build / Production (`e_order_live`)

```powershell
cd frontend
npm run build -- --base=/e_order_live/
```
- **สำคัญ:** ต้องใส่ `-- --base=/e_order_live/` ทุกครั้ง เพราะ `src/main.jsx` ใช้ `basename={import.meta.env.BASE_URL}` และเว็บจริงเปิดที่ `http://localhost/e_order_live/` (ถ้าไม่ใส่ `--base` หน้าเว็บจะขาวเพราะหา `/assets/...` ไม่เจอ)
- หลัง build เสร็จ ให้นำ `frontend/dist/index.html` และ `frontend/dist/assets/` ไปวางทับใน `c:\xampp\htdocs\e_order_live\` *(อย่าลบ `.htaccess` และโฟลเดอร์ `Back up` ใน `e_order_live`)*
- ต้องเปิด `mod_rewrite` ใน Apache เพื่อให้ `backend/api/.htaccess` rewrite URL เข้า `prod/index.php` ได้
- ตรวจสอบให้โฟลเดอร์ `backend/uploads/` มีสิทธิ์เขียนไฟล์ได้
- ฝั่ง Backend (`backend/api/`) ไม่ต้อง build แค่แก้ไฟล์ก็ใช้งานได้ทันที

---

## เงื่อนไขปีงบประมาณและรอบการประเมิน

คำนวณใน `backend/api/helpers.php` (`compute_fiscal_from_date`) จากวันที่ในคำสั่ง (`date_received`):
- **ปีงบประมาณ (`fiscal_year`):** 1 ต.ค. – 30 ก.ย. เก็บเลขท้าย 2 หลักของปี พ.ศ. สิ้นสุดปีงบ (เช่น พ.ย. 2568 → ปีงบ `69`)
- **รอบที่ 1 (`first_half`):** 1 ต.ค. – 31 มี.ค. (เดือน 10–12 และ 1–3)
- **รอบที่ 2 (`second_half`):** 1 เม.ย. – 30 ก.ย. (เดือน 4–9)

> ค่า `fiscal_year` และ `fiscal_half` จะถูกคำนวณและบันทึกเก็บไว้ในตาราง `commands` ตอนเพิ่ม/แก้ไขข้อมูล และหน้าค้นหาจะกรองจากคอลัมน์นี้โดยตรง
